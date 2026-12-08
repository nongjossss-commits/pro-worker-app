<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Employer;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\User;
use App\Models\WorkType;
use App\Models\WorkTypeStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-12-08: a step badge in Workflow / Pre-Production must list exactly the
 * cards it counts. People finished < 24h ago (green card still shown) count
 * and are listed; people already in the Job History popup (finished > 24h
 * ago, or before finish dates were kept) neither count nor bring their card in.
 */
class WorkflowStepFilterMatchesBadgeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('super-admin');
        $u = User::factory()->create();
        $u->assignRole('super-admin');
        $this->actingAs($u);
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
    }

    /** @dataProvider menus */
    public function test_step_badge_count_matches_the_cards_it_filters(string $route, string $orderStatus, ?string $stage): void
    {
        $wt = WorkType::create(['name' => 'งานทดสอบ', 'slug' => 'wt-' . uniqid()]);
        $s1 = WorkTypeStep::create(['work_type_id' => $wt->id, 'name' => 'ขั้น 1', 'order' => 1] + ($stage ? ['stage' => $stage] : []));
        $s2 = WorkTypeStep::create(['work_type_id' => $wt->id, 'name' => 'ได้ประกัน', 'order' => 2] + ($stage ? ['stage' => $stage] : []));

        $card = function (string $status, $completedAt) use ($wt, $orderStatus, $s1, $s2) {
            $er = Employer::factory()->create();
            $o = ProductionOrder::create(['employer_id' => $er->id, 'work_type_id' => $wt->id, 'status' => $orderStatus, 'type' => 'employer']);
            $i = ProductionItem::create(['production_order_id' => $o->id, 'employee_id' => Employee::factory()->create(['employer_id' => $er->id])->id, 'status' => $status]);
            $i->forceFill(['completed_at' => $completedAt])->saveQuietly();
            $i->completedWorkTypeSteps()->attach([$s1->id => ['completed_at' => now()], $s2->id => ['completed_at' => now()]]);
            return $o;
        };
        $doing = $card('pending', null);
        $fresh = $card('completed', now()->subHours(2));
        $card('completed', now()->subDays(3));
        $card('completed', null);

        $res = $this->get(route($route, ['tab' => $wt->slug, 'filter' => $s2->id]))->assertOk();
        $ids = collect($res->viewData('orders')->items())->pluck('id')->sort()->values()->all();

        $this->assertSame([$doing->id, $fresh->id], $ids);
        $this->assertSame(2, $res->viewData('stats')['step_stats'][$s2->id]);
    }

    public function test_pre_production_card_lists_only_people_currently_on_the_step(): void
    {
        $wt = WorkType::create(['name' => 'งานทดสอบ', 'slug' => 'wt-' . uniqid()]);
        $s1 = WorkTypeStep::create(['work_type_id' => $wt->id, 'name' => 'ขั้น 1', 'order' => 1, 'stage' => 'preparation']);
        $s2 = WorkTypeStep::create(['work_type_id' => $wt->id, 'name' => 'ขั้น 2', 'order' => 2, 'stage' => 'preparation']);
        $er = Employer::factory()->create();
        $o = ProductionOrder::create(['employer_id' => $er->id, 'work_type_id' => $wt->id, 'status' => 'pre_production', 'type' => 'employer']);
        $item = function (string $name, array $steps) use ($o, $er) {
            $i = ProductionItem::create([
                'production_order_id' => $o->id, 'status' => 'pending',
                'employee_id' => Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => $name])->id,
            ]);
            $i->completedWorkTypeSteps()->attach(collect($steps)->mapWithKeys(fn ($s) => [$s->id => ['completed_at' => now()]])->all());
        };
        $item('ATSTEPONE', [$s1]);
        $item('MOVEDON', [$s1, $s2]);

        $html = $this->get(route('production.order.employees', $o->id) . '?filter=' . $s1->id)->assertOk()->getContent();
        $this->assertStringContainsString('ATSTEPONE', $html);
        $this->assertStringNotContainsString('MOVEDON', $html);
    }

    public static function menus(): array
    {
        return [
            'workflow' => ['workflow.index', 'active', null],
            'pre-production' => ['production.index', 'pre_production', 'preparation'],
        ];
    }
}
