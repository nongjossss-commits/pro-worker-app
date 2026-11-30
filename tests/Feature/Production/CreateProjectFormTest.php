<?php

namespace Tests\Feature\Production;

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
 * 2026-12-01: "Create Project" (production/create, opened from Employees / Employers /
 * Groups / Notifications / Tickets) used to call itself forever and crash. It now asks for
 * the work type and adds the job to Pre-Production like adding employees there does.
 */
class CreateProjectFormTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private WorkType $wt;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('staff');
        $this->staff = User::factory()->create();
        $this->staff->assignRole('staff');
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        $this->wt = WorkType::create(['name' => 'ต่ออายุ', 'slug' => 'renew-' . uniqid()]);
    }

    public function test_form_shows_work_types_and_employers(): void
    {
        $er = Employer::factory()->create(['employerNameTh' => 'นายจ้างในรายการ']);
        $e = Employee::factory()->create(['employer_id' => $er->id]);
        $html = $this->actingAs($this->staff)->get(route('production.create', ['employee_ids_json' => json_encode([$e->id])]))->assertOk()->getContent();
        $this->assertStringContainsString('name="work_type_id"', $html);
        $this->assertStringContainsString('ต่ออายุ', $html);
        $html = $this->actingAs($this->staff)->get(route('production.create'))->assertOk()->getContent();
        $this->assertStringContainsString('นายจ้างในรายการ', $html, 'the employer list is filled');
    }

    public function test_standard_project_goes_to_pre_production_of_that_work_type(): void
    {
        $er = Employer::factory()->create();
        [$a, $b] = Employee::factory()->count(2)->create(['employer_id' => $er->id]);

        $res = $this->actingAs($this->staff)->post(route('production.store'), [
            'project_name' => 'Batch 1', 'type' => 'employer', 'employer_id' => $er->id,
            'work_type_id' => $this->wt->id, 'selected_employees' => [$a->id, $b->id],
        ]);
        $res->assertRedirect();
        $res->assertSessionHas('success');
        $order = ProductionOrder::where('employer_id', $er->id)->where('work_type_id', $this->wt->id)->firstOrFail();
        $this->assertSame('pre_production', $order->status);
        $this->assertEqualsCanonicalizing([$a->id, $b->id], ProductionItem::where('production_order_id', $order->id)->pluck('employee_id')->all());

        // someone of another employer in "Standard" → told to use Independent, nothing made
        $other = Employee::factory()->create(['employer_id' => Employer::factory()->create()->id]);
        $this->actingAs($this->staff)->post(route('production.store'), [
            'type' => 'employer', 'employer_id' => $er->id, 'work_type_id' => $this->wt->id, 'selected_employees' => [$other->id],
        ])->assertSessionHas('error');
        $this->assertFalse(ProductionItem::where('employee_id', $other->id)->exists());
    }

    public function test_independent_project_makes_one_card_per_employer(): void
    {
        $er1 = Employer::factory()->create();
        $er2 = Employer::factory()->create();
        $e1 = Employee::factory()->create(['employer_id' => $er1->id]);
        $e2 = Employee::factory()->create(['employer_id' => $er2->id]);

        $this->actingAs($this->staff)->post(route('production.store'), [
            'type' => 'independent', 'work_type_id' => $this->wt->id, 'selected_employees' => [$e1->id, $e2->id],
        ])->assertSessionHas('success');
        foreach ([[$er1, $e1], [$er2, $e2]] as [$er, $e]) {
            $order = ProductionOrder::where('employer_id', $er->id)->where('work_type_id', $this->wt->id)->where('status', 'pre_production')->firstOrFail();
            $this->assertTrue(ProductionItem::where('production_order_id', $order->id)->where('employee_id', $e->id)->exists());
        }
    }

    public function test_a_work_type_is_required_and_customers_cannot_post(): void
    {
        $er = Employer::factory()->create();
        $this->actingAs($this->staff)->post(route('production.store'), ['type' => 'employer', 'employer_id' => $er->id])
            ->assertSessionHasErrors('work_type_id');
        Role::findOrCreate('employer');
        $customer = User::factory()->create();
        $customer->assignRole('employer');
        $this->actingAs($customer)->post(route('production.store'), ['type' => 'employer', 'employer_id' => $er->id, 'work_type_id' => $this->wt->id])
            ->assertForbidden();
    }
}
