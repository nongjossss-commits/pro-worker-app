<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeRenewalLink;
use App\Models\Employer;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\RegistrationStep;
use App\Models\ResolutionTab;
use App\Models\User;
use App\Models\WorkType;
use App\Models\WorkTypeStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Point at the status badge on an employee card → the job card's steps (2026-12-26 owner).
 */
class JobCardStepsTest extends TestCase
{
    use RefreshDatabase;

    private Employer $employer;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super-admin');
        $this->actingAs(User::factory()->create()->assignRole('super-admin'));
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        $this->employer = Employer::factory()->create();
    }

    private function emp(array $extra = []): Employee
    {
        return Employee::factory()->create(array_merge(['employer_id' => $this->employer->id], $extra));
    }

    private function parse(string $url): ?string
    {
        // the same reading as partials/_job_steps_popup (cardOf)
        $q = [];
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        if (empty($q['highlight_employee_id'])) {
            return null;
        }
        if (! empty($q['item'])) {
            return 'item:'.$q['item'];
        }

        return preg_match('#/production/(?:registration|renewal)/(\d+)/operations#', (string) parse_url($url, PHP_URL_PATH), $m) ? 'tab:'.$m[1] : null;
    }

    public function test_workflow_card_steps_with_the_ticked_ones_and_the_badge_names_that_card(): void
    {
        $wt = WorkType::create(['name' => 'แจ้งเข้า', 'slug' => 'notify-'.uniqid()]);
        $s1 = WorkTypeStep::create(['work_type_id' => $wt->id, 'name' => 'รับเอกสาร', 'order' => 1]);
        WorkTypeStep::create(['work_type_id' => $wt->id, 'name' => 'ยื่นเรื่อง', 'order' => 2]);
        WorkTypeStep::create(['work_type_id' => $wt->id, 'name' => 'เตรียมงาน', 'order' => 1, 'stage' => 'preparation']);
        $order = ProductionOrder::create(['employer_id' => $this->employer->id, 'work_type_id' => $wt->id, 'status' => 'active', 'type' => 'employer']);
        $emp = $this->emp();
        $item = ProductionItem::create(['production_order_id' => $order->id, 'employee_id' => $emp->id, 'status' => 'pending']);
        $item->completedWorkTypeSteps()->attach($s1->id, ['completed_at' => now()]);

        // the badge on the card points at this card
        $badge = $emp->fresh()->active_workflows->first();
        $this->assertSame('item:'.$item->id, $this->parse($badge->url));

        $this->getJson(route('job-card-steps.show', [$emp, 'ctx' => 'item:'.$item->id]))->assertOk()
            ->assertJson(['title' => 'แจ้งเข้า', 'done' => 1, 'total' => 2,
                'steps' => [['name' => 'รับเอกสาร', 'done' => true, 'color' => 'success'], ['name' => 'ยื่นเรื่อง', 'done' => false]]]);

        // someone else's card / nonsense → nothing
        $this->getJson(route('job-card-steps.show', [$this->emp(), 'ctx' => 'item:'.$item->id]))->assertNotFound();
        $this->getJson(route('job-card-steps.show', [$emp, 'ctx' => 'x']))->assertNotFound();
    }

    public function test_resolution_tab_steps_in_their_own_colour_including_a_dual_listed_employee(): void
    {
        $tab = ResolutionTab::create(['name' => 'ต่ออายุ มติ 14 ก.ค 69', 'type' => 'renewal', 'slug' => 'ren-'.uniqid()]);
        $a = RegistrationStep::create(['name' => 'รับเล่ม', 'order' => 1, 'type' => 'renewal', 'resolution_tab_id' => $tab->id, 'color' => '#EC4899']);
        RegistrationStep::create(['name' => 'แจ้งผล', 'order' => 2, 'type' => 'renewal', 'resolution_tab_id' => $tab->id]);
        $own = $this->emp(['status' => 'renewal_pending', 'resolution_tab_id' => $tab->id]);
        $own->registrationSteps()->attach($a->id, ['completed_at' => now()]);

        $badge = $own->fresh()->active_workflows->firstWhere('is_renewal', true);
        $this->assertSame('tab:'.$tab->id, $this->parse($badge->url));

        $this->getJson(route('job-card-steps.show', [$own, 'ctx' => 'tab:'.$tab->id]))->assertOk()
            ->assertJson(['done' => 1, 'total' => 2, 'steps' => [['name' => 'รับเล่ม', 'done' => true, 'color' => '#EC4899'], ['name' => 'แจ้งผล', 'done' => false, 'color' => 'primary']]]);

        // nothing ticked → all empty
        $linked = $this->emp(['status' => 'registration_pending']);
        EmployeeRenewalLink::create(['employee_id' => $linked->id, 'resolution_tab_id' => $tab->id, 'status' => 'renewal_pending']);
        $this->getJson(route('job-card-steps.show', [$linked, 'ctx' => 'tab:'.$tab->id]))->assertOk()->assertJson(['done' => 0, 'total' => 2]);

        // not in that tab
        $this->getJson(route('job-card-steps.show', [$this->emp(), 'ctx' => 'tab:'.$tab->id]))->assertNotFound();
    }

    public function test_every_page_has_the_popup(): void
    {
        $this->get(route('employees.index'))->assertOk()->assertSee('jcs-pop', false)->assertSee('/job-card-steps/', false);
    }
}
