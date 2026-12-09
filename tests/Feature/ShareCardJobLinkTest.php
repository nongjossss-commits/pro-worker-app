<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Employer;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\ResolutionTab;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-12-09: a shared employee card (copy text / share / card image) carries
 * a link straight to that employee's job card — /go/employee/{id}?ctx=… —
 * behind the login, so only someone with access can open it.
 */
class ShareCardJobLinkTest extends TestCase
{
    use RefreshDatabase;

    private Employer $er;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super-admin');
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');
        $this->actingAs($admin);
        $this->er = Employer::factory()->create();
    }

    public function test_share_data_carries_the_link_and_it_opens_the_renewal_tab_card(): void
    {
        $tab = ResolutionTab::create(['name' => 'มติต่ออายุทดสอบ', 'type' => 'renewal', 'slug' => 'ren-' . uniqid()]);
        $emp = Employee::factory()->create(['employer_id' => $this->er->id, 'employeeNameEn' => 'LINKME',
            'status' => 'renewal_pending', 'resolution_tab_id' => $tab->id]);

        $data = $this->getJson('/share-card/employee/' . $emp->id . '?context=tab:' . $tab->id)->assertOk()->json();
        $link = route('share-card.go', $emp->id) . '?ctx=tab:' . $tab->id;
        $this->assertSame($link, $data['link']['url']);
        $this->assertStringContainsString('🔗', $data['text']);
        $this->assertStringContainsString($link, $data['text']);

        $this->get($link)->assertRedirect(route('production.renewal.operations', [
            'resolutionTab' => $tab->id, 'highlight_employer_id' => $this->er->id, 'highlight_employee_id' => $emp->id,
        ]));
    }

    public function test_link_opens_the_workflow_item_it_was_shared_from(): void
    {
        $wt = WorkType::create(['name' => 'เปลี่ยนนายจ้าง', 'slug' => 'change-employer', 'order' => 1]);
        $emp = Employee::factory()->create(['employer_id' => $this->er->id]);
        $other = ProductionOrder::create(['employer_id' => $this->er->id, 'status' => 'active', 'work_type_id' => $wt->id]);
        ProductionItem::create(['production_order_id' => $other->id, 'employee_id' => $emp->id, 'status' => 'pending']);
        $order = ProductionOrder::create(['employer_id' => $this->er->id, 'status' => 'active', 'work_type_id' => $wt->id]);
        $item = ProductionItem::create(['production_order_id' => $order->id, 'employee_id' => $emp->id, 'status' => 'pending']);

        $res = $this->get(route('share-card.go', ['employee' => $emp->id, 'ctx' => 'item:' . $item->id]))->assertRedirect();
        $to = $res->headers->get('Location');
        $this->assertStringContainsString('/workflow', $to);
        $this->assertStringContainsString('item=' . $item->id, $to);
        $this->assertStringContainsString('highlight_employee_id=' . $emp->id, $to);
    }

    public function test_without_open_job_it_goes_to_the_employer_page_card_and_guests_log_in_first(): void
    {
        $emp = Employee::factory()->create(['employer_id' => $this->er->id]);
        $link = route('share-card.go', ['employee' => $emp->id, 'ctx' => 'tab:999']);

        $this->get($link)->assertRedirect(route('employees.locate', $emp->id));

        auth()->logout();
        $this->get($link)->assertRedirect(route('login'));
        $this->assertSame($link, session('url.intended'));
    }
}
