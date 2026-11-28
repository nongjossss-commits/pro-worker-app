<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Employer;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The status badges on the Employees menu cards link to the employee's job
 * card (?order=…&item=…). The Workflow / Pre-Production lists show 20 cards a
 * page by employer code — a card past page 1 must open its own page, it used
 * to open page 1 and never reach the card (2026-11-28).
 */
class StatusBadgeLinkPageTest extends TestCase
{
    use RefreshDatabase;

    private WorkType $wt;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super-admin');
        $u = User::factory()->create();
        $u->assignRole('super-admin');
        $this->actingAs($u);
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        $this->wt = WorkType::create(['name' => 'ต่ออายุ MOU', 'slug' => 'mou-renewal-' . uniqid()]);
    }

    /** 25 cards with employer codes E001…E025, each with one employee in progress */
    private function cards(string $status): array
    {
        $items = [];
        for ($i = 1; $i <= 25; $i++) {
            $er = Employer::factory()->create(['employerId' => sprintf('E%03d', $i)]);
            $order = ProductionOrder::create(['employer_id' => $er->id, 'work_type_id' => $this->wt->id, 'status' => $status, 'type' => 'employer']);
            $items[$i] = ProductionItem::create(['production_order_id' => $order->id, 'employee_id' => Employee::factory()->create(['employer_id' => $er->id])->id, 'status' => 'pending']);
        }

        return $items;
    }

    public function test_workflow_badge_opens_the_page_of_the_card(): void
    {
        $items = $this->cards('active');
        $last = $items[25];
        $emp = $last->employee;

        // the badge link of the employee in the 25th card (sorted by employer code → page 2 of 20)
        $badge = $emp->active_workflows->firstWhere('item_id', $last->id);
        $this->assertNotNull($badge);
        $res = $this->get($badge->url);
        $res->assertRedirect();
        $this->assertStringContainsString('page=2', $res->headers->get('Location'));
        $this->assertStringContainsString('order=' . $last->production_order_id, $res->headers->get('Location'));
        $this->get($res->headers->get('Location'))->assertOk()->assertSee('id="heading-' . $last->production_order_id . '"', false);

        // a card on page 1 opens as it is (no extra hop); 50 per page → page 1
        $this->get($items[3]->employee->active_workflows->first()->url)->assertOk();
        $this->get($badge->url . '&per_page=50')->assertOk()->assertSee('id="heading-' . $last->production_order_id . '"', false);
        // an explicit page is kept; a card not in the list opens as asked
        $this->get($badge->url . '&page=1')->assertOk();
        $this->get(route('workflow.index', ['tab' => $this->wt->slug, 'order' => 999999]))->assertOk();
    }

    public function test_resolution_badge_only_while_the_card_is_shown(): void
    {
        foreach (['registration', 'renewal'] as $type) {
            $tab = \App\Models\ResolutionTab::create(['name' => 'มติ ' . $type, 'type' => $type, 'slug' => $type . '-' . uniqid()]);
            $tab->forceFill(['badge_enabled' => true])->save();
            $e = Employee::factory()->create(['employer_id' => Employer::factory()->create()->id]);
            $e->forceFill(['status' => $type . '_pending', 'resolution_tab_id' => $tab->id])->saveQuietly();
            $badge = fn () => $e->fresh()->active_workflows->firstWhere('is_' . $type, true);
            $this->assertNotNull($badge(), "$type in progress");

            // saved: the card stays 24 hours, then goes to the job history — so does the badge
            $e->forceFill(['status' => $type . '_completed', 'resolution_completed_at' => now()->subHour()])->saveQuietly();
            $this->assertNotNull($badge(), "$type saved an hour ago");
            $e->forceFill(['resolution_completed_at' => now()->subHours(25)])->saveQuietly();
            $this->assertNull($badge(), "$type saved 25 hours ago");
            // saved with no time recorded: the page lists it in the history only → no badge to a missing card
            $e->forceFill(['resolution_completed_at' => null])->saveQuietly();
            $this->assertNull($badge(), "$type saved, no time");
        }
    }

    public function test_resolution_employee_list_opens_the_page_of_the_employee(): void
    {
        foreach (['registration', 'renewal'] as $type) {
            $tab = \App\Models\ResolutionTab::create(['name' => 'มติ ' . $type, 'type' => $type, 'slug' => $type . '-' . uniqid()]);
            $er = Employer::factory()->create();
            $ids = [];
            for ($i = 1; $i <= 105; $i++) {
                $e = Employee::factory()->create(['employer_id' => $er->id]);
                $e->forceFill(['status' => $type . '_pending', 'resolution_tab_id' => $tab->id])->saveQuietly();
                $ids[] = $e->id;
            }
            $last = end($ids);
            $url = route("production.$type.employer.employees", ['resolutionTab' => $tab->id, 'employer' => $er->id]);
            // the list the card loads (100 a page): plain → page 1 without the 105th
            $this->get($url)->assertOk()->assertDontSee('id="employee-card-' . $last . '"', false);
            // opened from the 105th employee's badge → the page with that employee
            $this->get($url . '?highlight_employee_id=' . $last)->assertOk()->assertSee('id="employee-card-' . $last . '"', false);
            // an employee on page 1, or an explicit page, stays as asked
            $this->get($url . '?highlight_employee_id=' . $ids[0])->assertOk()->assertSee('id="employee-card-' . $ids[0] . '"', false);
            $this->get($url . '?highlight_employee_id=' . $last . '&page=1')->assertOk()->assertDontSee('id="employee-card-' . $last . '"', false);
        }
    }

    public function test_pre_production_badge_opens_the_page_of_the_card(): void
    {
        $items = $this->cards('pre_production');
        $last = $items[25];
        $badge = $last->employee->active_workflows->firstWhere('item_id', $last->id);
        $this->assertTrue($badge->is_pre_production);
        $res = $this->get($badge->url);
        $res->assertRedirect();
        $this->assertStringContainsString('page=2', $res->headers->get('Location'));
        $this->get($res->headers->get('Location'))->assertOk()->assertSee('id="heading-' . $last->production_order_id . '"', false);
    }
}
