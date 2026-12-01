<?php

namespace Tests\Feature\Pdf;

use App\Models\Employee;
use App\Models\EmployeeRequestNumber;
use App\Models\Employer;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\ResolutionTab;
use App\Models\User;
use App\Models\WorkType;
use App\Services\PdfGeneratorService;
use App\Support\RequestNumberContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-12-01 "เลขที่คำขอ" on printed documents comes from where the employee was ticked:
 * Workflow / Pre-Production job card, Registration / Renewal tab — or, ticked in the
 * Employees menu, the employee's own number. Each menu keeps its own number, so one
 * person can have several at once. Read-only: printing never writes a number.
 */
class RequestNumberContextTest extends TestCase
{
    use RefreshDatabase;

    private Employee $emp;
    private ProductionItem $item;
    private ResolutionTab $tab;

    protected function setUp(): void
    {
        parent::setUp();
        $er = Employer::factory()->create();
        $this->emp = Employee::factory()->create(['employer_id' => $er->id, 'request_number' => 'EMP-OWN-1']);
        $order = ProductionOrder::create(['employer_id' => $er->id, 'work_type_id' => WorkType::create(['name' => 'Job', 'slug' => 'job-' . uniqid()])->id, 'status' => 'active']);
        $this->item = ProductionItem::create(['production_order_id' => $order->id, 'employee_id' => $this->emp->id, 'status' => 'pending', 'request_number' => 'WF-CARD-7']);
        $this->tab = ResolutionTab::create(['name' => 'ต่ออายุ 2569', 'type' => 'renewal']);
        EmployeeRequestNumber::create(['employee_id' => $this->emp->id, 'resolution_tab_id' => $this->tab->id, 'request_number' => 'REN-TAB-3']);
    }

    public function test_each_menu_gives_its_own_number(): void
    {
        $this->assertSame('WF-CARD-7', RequestNumberContext::resolve($this->emp, 'item:' . $this->item->id));
        $this->assertSame('REN-TAB-3', RequestNumberContext::resolve($this->emp, 'tab:' . $this->tab->id));
        $this->assertSame('EMP-OWN-1', RequestNumberContext::resolve($this->emp, null));
        $this->assertSame('EMP-OWN-1', RequestNumberContext::resolve($this->emp, 'nonsense'));

        // another employee's card id → not used (falls back to the employee's own)
        $other = Employee::factory()->create(['employer_id' => $this->emp->employer_id]);
        $foreign = ProductionItem::create(['production_order_id' => $this->item->production_order_id, 'employee_id' => $other->id, 'status' => 'pending', 'request_number' => 'NOT-MINE']);
        $this->assertSame('EMP-OWN-1', RequestNumberContext::resolve($this->emp, 'item:' . $foreign->id));

        // a card / tab with no number: empty — never another menu's number
        $this->item->update(['request_number' => null]);
        $this->assertNull(RequestNumberContext::resolve($this->emp, 'item:' . $this->item->id));
        $tab2 = ResolutionTab::create(['name' => 'ลงทะเบียน', 'type' => 'registration']);
        $this->assertNull(RequestNumberContext::resolve($this->emp, 'tab:' . $tab2->id));

        // nothing was written anywhere
        $this->assertSame('EMP-OWN-1', $this->emp->fresh()->request_number);
        $this->assertSame('REN-TAB-3', EmployeeRequestNumber::where('employee_id', $this->emp->id)->value('request_number'));
    }

    public function test_the_document_field_uses_the_context(): void
    {
        $svc = app(PdfGeneratorService::class);
        $resolve = new \ReflectionMethod($svc, 'resolveValue');
        $resolve->setAccessible(true);

        $this->assertSame('EMP-OWN-1', $resolve->invoke($svc, $this->emp, 'request_number'));
        $svc->setRequestContexts([$this->emp->id => 'item:' . $this->item->id]);
        $this->assertSame('WF-CARD-7', $resolve->invoke($svc, $this->emp, 'request_number'));
        $svc->setRequestContexts([(string) $this->emp->id => 'tab:' . $this->tab->id, 'x' => 'bad', 99 => 'evil']);
        $this->assertSame('REN-TAB-3', $resolve->invoke($svc, $this->emp, 'request_number'));
        $svc->setRequestContexts([]);
        $this->assertSame('EMP-OWN-1', $resolve->invoke($svc, $this->emp, 'request_number'));
    }

    public function test_pages_carry_the_context(): void
    {
        Role::findOrCreate('super-admin');
        $u = User::factory()->create();
        $u->assignRole('super-admin');
        $this->actingAs($u);
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);

        // the Workflow card's checkbox says which card it is
        $html = view('workflow.partials._item_card', ['item' => $this->item->load('employee', 'order'), 'order' => $this->item->order, 'steps' => collect()])->render();
        $this->assertStringContainsString('data-request-context="item:' . $this->item->id . '"', $html);

        // the print page keeps a context the page sent, for the process step
        \Spatie\Permission\Models\Permission::findOrCreate('view-pdf-templates');
        $page = $this->post(route('admin.pdf-templates.generate.modal'), [
            'employees' => [$this->emp->id],
            'request_contexts' => json_encode([$this->emp->id => 'tab:' . $this->tab->id]),
        ])->assertOk()->getContent();
        $this->assertStringContainsString('id="requestContextsInput"', $page);
        $this->assertStringContainsString('tab:' . $this->tab->id, html_entity_decode($page));
    }
}
