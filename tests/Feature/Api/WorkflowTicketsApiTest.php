<?php

namespace Tests\Feature\Api;

use App\Models\Agent;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\User;
use App\Models\WorkType;
use App\Models\WorkTypeStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Mobile app API — Workflow (tabs, job cards, step ticking) and the
 * agents/importers/delegates lists.
 */
class WorkflowTicketsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['manage-tickets', 'update-progress-steps', 'view-agents', 'view-importers', 'view-delegates', 'view-employees', 'edit-employees'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        foreach (['super-admin', 'admin', 'staff', 'caretaker', 'employer', 'labor-team'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        Role::findByName('staff', 'web')->givePermissionTo(['manage-tickets', 'update-progress-steps', 'view-agents', 'view-employees', 'edit-employees']);
        Role::findByName('caretaker', 'web')->givePermissionTo(['manage-tickets']);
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

    private function workflow(): array
    {
        $type = WorkType::create(['name' => 'ต่ออายุ', 'slug' => 'renewal-test', 'order' => 1]);
        $s1 = WorkTypeStep::create(['work_type_id' => $type->id, 'name' => 'ยื่นเอกสาร', 'order' => 1]);
        $s2 = WorkTypeStep::create(['work_type_id' => $type->id, 'name' => 'รับบัตร', 'order' => 2]);
        $employer = Employer::factory()->create(['employerNameTh' => 'บริษัท ทดสอบ จำกัด']);
        $employee = Employee::factory()->create(['employer_id' => $employer->id]);
        $order = ProductionOrder::create(['employer_id' => $employer->id, 'work_type_id' => $type->id, 'type' => 'employer', 'project_name' => 'ต่ออายุ ต.ค.', 'status' => 'active']);
        $item = ProductionItem::create(['production_order_id' => $order->id, 'employee_id' => $employee->id, 'status' => 'pending']);

        return compact('type', 's1', 's2', 'employer', 'employee', 'order', 'item');
    }

    public function test_menus_include_new_sections_for_staff(): void
    {
        $names = collect($this->getJson('/api/v1/menus', $this->headers($this->user('staff')))->assertOk()->json('menus'))->pluck('name')->all();
        foreach (['workflow', 'agents'] as $m) {
            $this->assertContains($m, $names);
        }
        $this->assertNotContains('importers', $names); // staff role here has no view-importers
        $this->assertNotContains('tickets', $names);   // Tickets is not in the app (owner's decision 2026-11-03)

        $employerNames = collect($this->getJson('/api/v1/menus', $this->headers($this->user('employer')))->json('menus'))->pluck('name')->all();
        $this->assertNotContains('tickets', $employerNames);
        $this->assertNotContains('workflow', $employerNames);
        $this->getJson('/api/v1/tickets', $this->headers($this->user('staff')))->assertNotFound();
    }

    public function test_workflow_tabs_orders_items_and_step_tick(): void
    {
        $w = $this->workflow();
        $h = $this->headers($this->user('staff'));

        $tab = collect($this->getJson('/api/v1/workflow/tabs', $h)->assertOk()->json('tabs'))->firstWhere('id', $w['type']->id);
        $this->assertSame(1, $tab['count']);

        $this->getJson('/api/v1/workflow/orders?work_type_id='.$w['type']->id, $h)
            ->assertOk()->assertJsonPath('data.0.id', $w['order']->id)->assertJsonPath('data.0.items_total', 1);

        $this->getJson("/api/v1/workflow/orders/{$w['order']->id}", $h)
            ->assertOk()->assertJsonCount(2, 'steps')->assertJsonPath('items.0.id', $w['item']->id)->assertJsonPath('can_tick', true);

        $this->postJson("/api/v1/workflow/items/{$w['item']->id}/step-toggle", ['step_id' => $w['s1']->id, 'completed' => true], $h)
            ->assertOk()->assertJsonPath('success', true);
        $this->assertTrue($w['item']->fresh()->completedWorkTypeSteps->contains($w['s1']->id));
    }

    public function test_workflow_is_closed_to_employers_and_step_tick_needs_permission(): void
    {
        $w = $this->workflow();
        $this->getJson('/api/v1/workflow/tabs', $this->headers($this->user('employer')))->assertStatus(403);

        $caretaker = $this->user('caretaker'); // workflow access but no update-progress-steps
        $w['employer']->caretakers()->attach($caretaker->id);
        $this->postJson("/api/v1/workflow/items/{$w['item']->id}/step-toggle", ['step_id' => $w['s1']->id, 'completed' => true], $this->headers($caretaker))
            ->assertStatus(403);
    }

    public function test_directory_lists_follow_permissions(): void
    {
        Agent::create(['agentNameEn' => 'Good Agency', 'agentLicense' => 'L-1']);
        $this->getJson('/api/v1/agents?search=Good', $this->headers($this->user('staff')))->assertOk()->assertJsonPath('data.0.title', 'Good Agency');
        $this->getJson('/api/v1/importers', $this->headers($this->user('staff')))->assertStatus(403);
        $this->getJson('/api/v1/agents', $this->headers($this->user('labor-team')))->assertStatus(403);
    }
}
