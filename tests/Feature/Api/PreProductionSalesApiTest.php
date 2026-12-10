<?php

namespace Tests\Feature\Api;

use App\Models\Employee;
use App\Models\Employer;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\SalesLead;
use App\Models\SalesLeadEmployee;
use App\Models\User;
use App\Models\WorkType;
use App\Models\WorkTypeStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Mobile app API — Pre-Production job cards (preparation steps, ticking)
 * and the Sales board (columns, lead detail, moving a card).
 */
class PreProductionSalesApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['manage-tickets', 'update-progress-steps', 'view-employees'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        foreach (['super-admin', 'admin', 'staff', 'caretaker', 'employer', 'labor-team'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        Role::findByName('staff', 'web')->givePermissionTo(['manage-tickets', 'update-progress-steps', 'view-employees']);
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['password' => bcrypt('pw-123456'), 'status' => 'active']);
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

    private function jobs(): array
    {
        $type = WorkType::create(['name' => 'นำเข้า MOU', 'slug' => 'mou-test', 'order' => 1]);
        $prep = WorkTypeStep::create(['work_type_id' => $type->id, 'name' => 'รวบรวมเอกสาร', 'order' => 1, 'stage' => 'preparation']);
        $flow = WorkTypeStep::create(['work_type_id' => $type->id, 'name' => 'ยื่นคำร้อง', 'order' => 1]);
        $employer = Employer::factory()->create(['employerNameTh' => 'บริษัท เตรียมงาน จำกัด']);
        $employee = Employee::factory()->create(['employer_id' => $employer->id, 'employeeNameTh' => 'นายเตรียม']);
        $pre = ProductionOrder::create(['employer_id' => $employer->id, 'work_type_id' => $type->id, 'type' => 'employer', 'project_name' => 'MOU รอบ ต.ค.', 'status' => 'pre_production']);
        $item = ProductionItem::create(['production_order_id' => $pre->id, 'employee_id' => $employee->id, 'status' => 'pending']);
        $active = ProductionOrder::create(['employer_id' => $employer->id, 'work_type_id' => $type->id, 'type' => 'employer', 'project_name' => 'อยู่ใน Workflow แล้ว', 'status' => 'active']);

        return compact('type', 'prep', 'flow', 'employer', 'pre', 'item', 'active');
    }

    public function test_pre_production_lists_only_pre_production_orders_with_preparation_steps(): void
    {
        $d = $this->jobs();
        $h = $this->headers($this->user('staff'));

        $tab = collect($this->getJson('/api/v1/pre-production/tabs', $h)->assertOk()->json('tabs'))->firstWhere('id', $d['type']->id);
        $this->assertSame(1, $tab['count']);

        $this->getJson("/api/v1/pre-production/orders?work_type_id={$d['type']->id}", $h)->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.project_name', 'MOU รอบ ต.ค.');

        $this->getJson("/api/v1/pre-production/orders/{$d['pre']->id}", $h)->assertOk()
            ->assertJsonCount(1, 'steps')->assertJsonPath('steps.0.name', 'รวบรวมเอกสาร');

        // An order already in Workflow is not a Pre-Production card…
        $this->getJson("/api/v1/pre-production/orders/{$d['active']->id}", $h)->assertNotFound();
        // …and Workflow still never lists Pre-Production orders.
        $this->getJson("/api/v1/workflow/orders?work_type_id={$d['type']->id}", $h)->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.project_name', 'อยู่ใน Workflow แล้ว');
    }

    public function test_pre_production_tick_uses_website_toggle(): void
    {
        $d = $this->jobs();
        $this->postJson("/api/v1/pre-production/items/{$d['item']->id}/step-toggle", ['step_id' => $d['prep']->id, 'completed' => true], $this->headers($this->user('staff')))
            ->assertOk();
        $this->assertTrue($d['item']->fresh()->completedWorkTypeSteps->contains('id', $d['prep']->id));
    }

    public function test_pre_production_not_for_employers(): void
    {
        $this->jobs();
        $this->getJson('/api/v1/pre-production/tabs', $this->headers($this->user('employer')))->assertForbidden();
    }

    private function leads(): array
    {
        $quoted = SalesLead::create(['employerNameTh' => 'ร้าน เสนอราคา', 'employerPhone' => '081-111-1111', 'status' => 'quoted', 'employerPassword' => 'secret-pw', 'outsource_password' => 'secret-out']);
        SalesLeadEmployee::create(['sales_lead_id' => $quoted->id, 'employeeNameEn' => 'MR. SALE ONE', 'employeePassport' => 'PX123', 'employeePassword' => 'emp-secret']);
        $quoted->quotation()->create(['quotation_date' => '2026-10-20', 'grand_total' => 15000, 'total_paid' => 5000, 'payment_status' => 'partial',
            'items_data' => [['description' => 'ค่าดำเนินการ', 'qty' => 3, 'price' => 5000, 'total' => 15000]],
            'payments_data' => [['id' => 1, 'amount' => 5000, 'paid_at' => '2026-10-21', 'notes' => 'มัดจำ']]]);
        $deciding = SalesLead::create(['employerNameTh' => 'บริษัท รอตัดสินใจ', 'status' => 'deciding']);
        $done = SalesLead::create(['employerNameTh' => 'ส่งต่องานแล้ว', 'status' => 'transitioned']);
        $trashed = SalesLead::create(['employerNameTh' => 'ทิ้งแล้ว', 'status' => 'cancelled']);
        $trashed->delete();

        return compact('quoted', 'deciding', 'done', 'trashed');
    }

    public function test_sales_board_columns_and_detail(): void
    {
        $d = $this->leads();
        $h = $this->headers($this->user('staff'));

        $this->getJson('/api/v1/sales/summary', $h)->assertOk()
            ->assertJsonPath('counts.quoted', 1)->assertJsonPath('counts.deciding', 1)->assertJsonPath('counts.confirmed', 0)->assertJsonPath('counts.history', 2);

        $this->getJson('/api/v1/sales?status=quoted', $h)->assertOk()->assertJsonPath('data.0.name', 'ร้าน เสนอราคา')
            ->assertJsonPath('data.0.employees', 1)->assertJsonPath('data.0.grand_total', 15000);
        $this->getJson('/api/v1/sales?status=history', $h)->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/sales?status=quoted&search=PX123', $h)->assertJsonPath('meta.total', 1);

        $show = $this->getJson("/api/v1/sales/{$d['quoted']->id}", $h)->assertOk()
            ->assertJsonPath('quotation.total_paid', 5000)->assertJsonPath('quotation.items.0.qty', 3)
            ->assertJsonPath('employees.0.passport', 'PX123')->assertJsonPath('lead.next_status', 'deciding');
        foreach (['secret-pw', 'secret-out', 'emp-secret'] as $secret) {
            $this->assertStringNotContainsString($secret, $show->getContent());
        }
    }

    public function test_move_card_only_between_board_columns(): void
    {
        $d = $this->leads();
        $staff = $this->user('staff');
        $h = $this->headers($staff);

        $this->putJson("/api/v1/sales/{$d['deciding']->id}/status", ['status' => 'confirmed'], $h)->assertOk()->assertJsonPath('success', true);
        $fresh = $d['deciding']->fresh();
        $this->assertSame('confirmed', $fresh->status);
        $this->assertSame($staff->id, $fresh->confirmed_by);

        // Sending to production / cancelling stays on the website.
        $this->putJson("/api/v1/sales/{$d['quoted']->id}/status", ['status' => 'transitioned'], $h)->assertStatus(422);
    }

    public function test_sales_not_for_caretakers(): void
    {
        $this->leads();
        $this->getJson('/api/v1/sales?status=quoted', $this->headers($this->user('caretaker')))->assertForbidden();
    }
}
