<?php

namespace Tests\Feature\Api;

use App\Models\Employer;
use App\Models\FinancialPayment;
use App\Models\FinancialTransaction;
use App\Models\LaborBill;
use App\Models\LaborBillPayment;
use App\Models\LaborLedgerEntry;
use App\Models\LaborTeam;
use App\Models\LaborTeamMember;
use App\Models\ProductionOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Mobile app API — Finance hub (admin only, same totals as the website) and
 * the Pro Walker Labor team / bill pages (same role rules as the website).
 */
class FinanceLaborApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Permission::firstOrCreate(['name' => 'manage-labor-ledger', 'guard_name' => 'web']);
        foreach (['super-admin', 'admin', 'staff', 'labor-accounting', 'labor-shareholder', 'labor-team', 'labor-member'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        Role::findByName('labor-accounting', 'web')->givePermissionTo('manage-labor-ledger');
    }

    private function user(string $role, array $attrs = []): User
    {
        $u = User::factory()->create(array_merge(['password' => bcrypt('pw-123456'), 'status' => 'active'], $attrs));
        $u->assignRole($role);

        return $u;
    }

    private function headers(User $u): array
    {
        $this->app['auth']->forgetGuards();
        $token = $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'pw-123456', 'device_name' => 't'])->json('token');
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$token];
    }

    private function bill(float $amount, float $paid, string $status, ?string $manual = null, ?string $paidAt = null): FinancialTransaction
    {
        $employer = Employer::factory()->create(['employerNameTh' => 'บริษัท การเงิน จำกัด']);
        $order = ProductionOrder::create(['employer_id' => $employer->id, 'type' => 'employer', 'project_name' => 'งานทดสอบ', 'status' => 'active', 'manual_bill_type' => $manual]);
        $t = FinancialTransaction::create(['production_order_id' => $order->id, 'type' => 'full_payment', 'amount' => $amount, 'paid_amount' => $paid, 'credit_amount' => 0, 'status' => $status]);
        if ($paid > 0) {
            FinancialPayment::create(['financial_transaction_id' => $t->id, 'amount' => $paid, 'paid_at' => $paidAt ?? now()]);
        }

        return $t;
    }

    public function test_finance_summary_list_and_detail_for_admin(): void
    {
        $partial = $this->bill(10000, 4000, 'partial');
        $this->bill(5000, 0, 'overdue');
        $this->bill(99999, 0, 'pending', 'quotation'); // quotations never count
        $h = $this->headers($this->user('admin'));

        $this->getJson('/api/v1/finance/summary', $h)->assertOk()
            ->assertJsonPath('pending_amount', 6000)
            ->assertJsonPath('overdue_amount', 5000)
            ->assertJsonPath('income_today', 4000);

        $list = $this->getJson('/api/v1/finance/transactions?status=outstanding', $h)->assertOk();
        $this->assertCount(2, $list->json('data'));

        $this->getJson("/api/v1/finance/transactions/{$partial->id}", $h)->assertOk()
            ->assertJsonPath('transaction.outstanding', 6000)
            ->assertJsonPath('payments.0.amount', 4000);
    }

    public function test_finance_is_admin_only(): void
    {
        $this->getJson('/api/v1/finance/summary', $this->headers($this->user('staff')))->assertStatus(403);
        $this->getJson('/api/v1/finance/summary', $this->headers($this->user('labor-accounting')))->assertStatus(403);
    }

    private function team(string $name): LaborTeam
    {
        $team = LaborTeam::create(['name' => $name, 'is_active' => true]);
        $m = LaborTeamMember::create(['labor_team_id' => $team->id, 'name' => "สมาชิก {$name}", 'is_active' => true]);
        LaborLedgerEntry::create(['labor_team_id' => $team->id, 'labor_team_member_id' => $m->id, 'entry_date' => '2026-09-01', 'description' => 'ค่าบริการ', 'amount' => 3000, 'quantity' => 2, 'unit_rate' => 1500]);

        return $team;
    }

    public function test_labor_team_pages_follow_web_rules(): void
    {
        $a = $this->team('ทีม A');
        $b = $this->team('ทีม B');
        $leader = $this->user('labor-team', ['labor_team_id' => $a->id]);
        $h = $this->headers($leader);

        $this->assertSame([$a->id], collect($this->getJson('/api/v1/labor/teams', $h)->assertOk()->json('teams'))->pluck('id')->all());
        $this->getJson("/api/v1/labor/teams/{$a->id}", $h)->assertOk()->assertJsonPath('outstanding', 3000)->assertJsonCount(1, 'entries');
        $this->getJson("/api/v1/labor/teams/{$b->id}", $h)->assertStatus(403);
        $this->getJson('/api/v1/labor/bills', $h)->assertStatus(403);

        $this->getJson('/api/v1/labor/teams', $this->headers($this->user('labor-member', ['labor_team_id' => $a->id])))->assertStatus(403);
        $this->assertCount(2, $this->getJson('/api/v1/labor/teams', $this->headers($this->user('labor-shareholder')))->json('teams'));
    }

    public function test_labor_bills_for_accounting(): void
    {
        $team = $this->team('ทีม A');
        $bill = LaborBill::create(['labor_team_id' => $team->id, 'bill_no' => 'LB-2026-0001', 'period_start' => '2026-09-01', 'period_end' => '2026-09-30',
            'previous_balance' => 0, 'period_charges' => 3000, 'total_due' => 3000, 'status' => 'issued', 'issued_at' => now()]);
        LaborBillPayment::create(['labor_bill_id' => $bill->id, 'amount' => 1000, 'paid_at' => now()]);
        $h = $this->headers($this->user('labor-accounting'));

        $this->getJson('/api/v1/labor/bills?payment_status=outstanding', $h)->assertOk()
            ->assertJsonPath('data.0.bill_no', 'LB-2026-0001')
            ->assertJsonPath('data.0.balance', 2000)
            ->assertJsonPath('data.0.payment_status', 'partial');
        $this->getJson("/api/v1/labor/bills/{$bill->id}", $h)->assertOk()->assertJsonPath('payments.0.amount', 1000);
        $this->getJson('/api/v1/me', $h)->assertJsonPath('user.labor.can_manage', true);
    }
}
