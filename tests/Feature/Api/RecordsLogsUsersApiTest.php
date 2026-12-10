<?php

namespace Tests\Feature\Api;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\EmployeeGroup;
use App\Models\EmployeeTeam;
use App\Models\Employer;
use App\Models\SystemConfig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Mobile app API — Employment History, Incomplete Data, Group & Team,
 * Activity Logs and the user list (all read only).
 */
class RecordsLogsUsersApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['manage-tickets', 'view-employees', 'view-employers', 'manage-users'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        foreach (['super-admin', 'admin', 'staff', 'caretaker', 'employer', 'labor-team'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        Role::findByName('staff', 'web')->givePermissionTo(['manage-tickets', 'view-employees']);
        Role::findByName('admin', 'web')->givePermissionTo(['manage-tickets', 'view-employees', 'manage-users']);
        Role::findByName('caretaker', 'web')->givePermissionTo(['view-employees']);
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

    public function test_employment_history_lists_only_terminated(): void
    {
        $er = Employer::factory()->create();
        Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => 'STILL WORKING']);
        Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => 'LEFT EARLY', 'terminated_at' => now()->subMonth(), 'termination_reason' => 'ลาออก']);
        Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => 'LEFT LATE', 'terminated_at' => now()->subDay()]);
        $h = $this->headers($this->user('staff'));

        $r = $this->getJson('/api/v1/employment-history', $h)->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertStringContainsString('LEFT LATE', $r->json('data.0.name'));   // newest termination first
        $this->getJson('/api/v1/employment-history?search=EARLY', $h)->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.termination_reason', 'ลาออก');

        $this->getJson('/api/v1/employment-history', $this->headers($this->user('employer')))->assertForbidden();
    }

    public function test_incomplete_uses_mandatory_fields_and_names_what_is_missing(): void
    {
        $er = Employer::factory()->create();
        SystemConfig::create(['key' => 'employee_mandatory_fields', 'value' => json_encode(['employeePassport', 'employeePhone', 'not_a_column'])]);
        Employee::factory()->create(['employer_id' => $er->id, 'employeePassport' => 'P1', 'employeePhone' => '081']);
        Employee::factory()->create(['employer_id' => $er->id, 'employeePassport' => 'P2', 'employeePhone' => null, 'employeeNameEn' => 'NO PHONE']);
        Employee::factory()->create(['employer_id' => $er->id, 'employeePassport' => null, 'employeePhone' => null, 'terminated_at' => now()]);

        $r = $this->getJson('/api/v1/incomplete-employees', $this->headers($this->user('staff')))->assertOk()->assertJsonPath('meta.total', 1);
        $this->assertCount(1, $r->json('data.0.missing'));
        $this->assertCount(2, $r->json('mandatory_fields'));   // unknown column dropped, like the website

        $this->getJson('/api/v1/incomplete-employees', $this->headers($this->user('caretaker')))->assertForbidden();
    }

    public function test_groups_affiliated_and_independent_with_members(): void
    {
        $er = Employer::factory()->create(['employerNameTh' => 'บริษัท กลุ่ม จำกัด']);
        $e1 = Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => 'MEMBER ONE']);
        $g = EmployeeGroup::create(['name' => 'กะเช้า', 'type' => 'affiliated', 'employer_id' => $er->id]);
        $t = EmployeeTeam::create(['name' => 'ทีม A', 'employee_group_id' => $g->id]);
        $t->employees()->attach($e1->id);
        EmployeeGroup::create(['name' => 'กลุ่มอิสระ', 'type' => 'independent']);
        $h = $this->headers($this->user('staff'));

        $this->getJson('/api/v1/groups?type=affiliated', $h)->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.members', 1)->assertJsonPath('data.0.teams', 1);
        $this->getJson('/api/v1/groups?type=independent', $h)->assertJsonPath('data.0.name', 'กลุ่มอิสระ');
        $this->getJson('/api/v1/groups?type=affiliated&search='.urlencode('กลุ่ม จำกัด'), $h)->assertJsonPath('meta.total', 1);

        $this->getJson("/api/v1/groups/{$g->id}", $h)->assertOk()->assertJsonPath('teams.0.name', 'ทีม A')
            ->assertJsonPath('teams.0.members.0.id', $e1->id);

        // A caretaker who does not look after this employer cannot open its group.
        $this->getJson("/api/v1/groups/{$g->id}", $this->headers($this->user('caretaker')))->assertNotFound();
    }

    public function test_activity_logs_days_and_day_for_admins_only(): void
    {
        $admin = $this->user('admin');
        $er = Employer::factory()->create();
        $emp = Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => 'LOGGED PERSON', 'employeePassport' => 'ZZ999']);
        ActivityLog::query()->delete();
        $log = new ActivityLog(['user_id' => $admin->id, 'action' => 'update', 'description' => 'แก้ไขข้อมูล', 'subject_type' => Employee::class, 'subject_id' => $emp->id,
            'properties' => ['old' => ['employeePhone' => '081'], 'attributes' => ['employeePhone' => '082']]]);
        $log->created_at = now()->setTime(10, 0);
        $log->save();
        $h = $this->headers($admin);
        $today = now()->toDateString();

        $this->getJson('/api/v1/activity-logs/days', $h)->assertOk()->assertJsonFragment(['date' => $today]);
        $day = $this->getJson('/api/v1/activity-logs?date='.$today.'&action=update', $h)->assertOk();
        $row = collect($day->json('data'))->firstWhere('id', $log->id);
        $this->assertNotNull($row);
        $this->assertSame($emp->id, $row['subject']['employee_id']);
        $this->assertNotEmpty($row['changes']);
        $this->assertStringNotContainsString('<strong>', implode(' ', $row['changes']));

        // Website search: an employee's passport finds the logs about them.
        $this->getJson('/api/v1/activity-logs?date='.$today.'&search=ZZ999', $h)->assertJsonFragment(['id' => $log->id]);

        $this->getJson('/api/v1/activity-logs/days', $this->headers($this->user('staff')))->assertForbidden();
    }

    public function test_user_list_hides_super_admins_from_admins(): void
    {
        $this->user('super-admin', ['name' => 'Hidden Boss']);
        $this->user('staff', ['name' => 'Staff One']);
        $admin = $this->user('admin');

        $r = $this->getJson('/api/v1/users?role=staff', $this->headers($admin))->assertOk();
        $r->assertJsonPath('data.0.name', 'Staff One');
        $this->assertArrayNotHasKey('super-admin', $r->json('counts'));
        $this->getJson('/api/v1/users?role=super-admin', $this->headers($admin))->assertJsonPath('meta.total', 0);
        $this->assertStringNotContainsString('password', $r->getContent());

        $this->getJson('/api/v1/users', $this->headers($this->user('staff')))->assertForbidden();
    }
}
