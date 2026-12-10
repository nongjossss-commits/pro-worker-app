<?php

namespace Tests\Feature\Api;

use App\Models\Employee;
use App\Models\Employer;
use App\Models\Notification;
use App\Models\SuperAdminSetting;
use App\Models\User;
use App\Services\SuperAdminService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Mobile app API — main program menus (dashboard, employees, employers,
 * notifications, menu list / menu passwords), checked against the website's
 * rules: permissions, employer/caretaker scoping, Labor-only accounts,
 * Super Admin menu visibility and menu passwords.
 */
class MainProgramApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['view-dashboard', 'view-employees', 'view-employers', 'view-notifications', 'use-chat', 'manage-tickets'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        foreach (['super-admin', 'admin', 'staff', 'caretaker', 'employer', 'labor-team'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        Role::findByName('staff', 'web')->givePermissionTo(['view-dashboard', 'view-employees', 'view-employers', 'view-notifications', 'use-chat', 'manage-tickets']);
        Role::findByName('caretaker', 'web')->givePermissionTo(['view-employees', 'view-employers']);
        Cache::forget(SuperAdminService::CACHE_KEY ?? 'super_admin_settings');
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

    public function test_menus_follow_permissions_and_labor_accounts_get_only_labor(): void
    {
        $names = fn ($h) => collect($this->getJson('/api/v1/menus', $h)->assertOk()->json('menus'))->pluck('name')->all();

        // Website sidebar order: Alerts & Checks, Records, P Production, Finance & Sales (no Tickets).
        $this->assertSame(['dashboard', 'notifications', 'incomplete', 'duplicates', 'employers', 'employees', 'history', 'groups', 'preproduction', 'workflow', 'registration', 'renewal', 'sales', 'chat'], $names($this->headers($this->user('staff'))));
        // caretakers may chat on the website too (ChatController role rule)
        $this->assertSame(['employers', 'employees', 'history', 'groups', 'preproduction', 'workflow', 'registration', 'renewal', 'chat'], $names($this->headers($this->user('caretaker'))));
        $this->assertSame(['labor'], $names($this->headers($this->user('labor-team'))));
    }

    public function test_menus_come_in_the_website_sidebar_groups_with_web_links(): void
    {
        $r = $this->getJson('/api/v1/menus', $this->headers($this->user('super-admin')))->assertOk();
        $this->assertSame(['alerts', 'data', 'production', 'finance', 'system'], array_column($r->json('groups'), 'key'));
        $menus = collect($r->json('menus'))->keyBy('name');

        $this->assertSame('alerts', $menus['notifications']['group']);
        $this->assertSame('data', $menus['employees']['group']);
        $this->assertSame('system', $menus['users']['group']);
        $this->assertArrayNotHasKey('group', $menus['dashboard']);   // shown on top, like the website
        // Menus with no app screen yet open the website page.
        $this->assertSame('/finance/books', $menus['finance_books']['web_path']);
        $this->assertSame('/super-admin/settings', $menus['super_admin']['web_path']);
        $this->assertArrayNotHasKey('web_path', $menus['employees']);
        $this->assertNotEmpty($menus['finance_books']['title']);
        $this->assertFalse($menus->has('tickets'));

        // Hidden by Super Admin on the website → hidden in the app too.
        \App\Models\SuperAdminSetting::updateOrCreate(['key' => 'finance_books'], ['is_visible' => false]);
        \Illuminate\Support\Facades\Cache::flush();
        $again = collect($this->getJson('/api/v1/menus', $this->headers($this->user('super-admin')))->json('menus'))->pluck('name');
        $this->assertNotContains('finance_books', $again);
    }

    public function test_dashboard_counts_and_permission(): void
    {
        $employer = Employer::factory()->create();
        Employee::factory()->count(3)->create(['employer_id' => $employer->id, 'status' => 'active']);

        $this->getJson('/api/v1/dashboard', $this->headers($this->user('staff')))
            ->assertOk()
            ->assertJsonPath('employees.breakdown.active', 3)
            ->assertJsonStructure(['employees' => ['total', 'active'], 'orders', 'recent_activity']);

        $this->getJson('/api/v1/dashboard', $this->headers($this->user('caretaker')))->assertStatus(403);
    }

    public function test_labor_only_account_cannot_reach_main_program(): void
    {
        $h = $this->headers($this->user('labor-team'));
        $this->getJson('/api/v1/employees', $h)->assertStatus(403);
        $this->getJson('/api/v1/employers', $h)->assertStatus(403);
    }

    public function test_employee_search_and_detail(): void
    {
        $employer = Employer::factory()->create();
        $match = Employee::factory()->create(['employer_id' => $employer->id, 'employeeNameEn' => 'AUNG MYO', 'employeePassport' => 'MC123456', 'passportExpiryDate' => now()->addDays(10)->toDateString()]);
        Employee::factory()->create(['employer_id' => $employer->id, 'employeeNameEn' => 'SOMEONE ELSE', 'employeePassport' => 'ZZ999']);
        $h = $this->headers($this->user('staff'));

        $this->getJson('/api/v1/employees?search=MC1234', $h)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $match->id);

        $detail = $this->getJson("/api/v1/employees/{$match->id}", $h)->assertOk();
        $rows = collect($detail->json('sections'))->flatMap(fn ($s) => $s['rows']);
        $passportExpiry = $rows->firstWhere('value', now()->addDays(10)->format('d/m/Y'));
        $this->assertSame('soon', $passportExpiry['expiry']['state']);
    }

    public function test_caretaker_sees_only_assigned_employers_employees(): void
    {
        $caretaker = $this->user('caretaker');
        $mine = Employer::factory()->create();
        $mine->caretakers()->attach($caretaker->id);
        $other = Employer::factory()->create();
        $myEmp = Employee::factory()->create(['employer_id' => $mine->id]);
        $otherEmp = Employee::factory()->create(['employer_id' => $other->id]);
        $h = $this->headers($caretaker);

        $ids = collect($this->getJson('/api/v1/employees', $h)->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($myEmp->id));
        $this->assertFalse($ids->contains($otherEmp->id));
        $this->getJson("/api/v1/employees/{$otherEmp->id}", $h)->assertStatus(404);

        $employerIds = collect($this->getJson('/api/v1/employers', $h)->json('data'))->pluck('id')->all();
        $this->assertSame([$mine->id], $employerIds);
    }

    public function test_document_links_are_signed_and_expire_without_signature(): void
    {
        Storage::fake('private');
        $employer = Employer::factory()->create();
        $emp = Employee::factory()->create(['employer_id' => $employer->id]);
        $path = UploadedFile::fake()->create('passport.pdf', 10, 'application/pdf')->store('employees', 'private');
        $emp->forceFill(['employee_doc_1' => $path])->save();

        $docs = $this->getJson("/api/v1/employees/{$emp->id}", $this->headers($this->user('staff')))->assertOk()->json('documents');
        $this->assertSame('employee_doc_1', $docs[0]['field']);
        $this->assertSame('pdf', $docs[0]['type']);

        $this->get($docs[0]['url'])->assertOk();
        $this->get(strtok($docs[0]['url'], '?'))->assertStatus(403); // signature removed
    }

    public function test_employer_detail_hides_passwords(): void
    {
        $employer = Employer::factory()->create(['employerPassword' => 'secret-portal-pw']);
        $res = $this->getJson("/api/v1/employers/{$employer->id}", $this->headers($this->user('staff')))->assertOk();
        $this->assertStringNotContainsString('secret-portal-pw', $res->getContent());
        $res->assertJsonPath('employer.id', $employer->id);
    }

    public function test_hidden_menu_is_blocked(): void
    {
        SuperAdminSetting::create(['key' => 'employers', 'is_visible' => false]);
        Cache::flush();
        $h = $this->headers($this->user('staff'));

        $this->getJson('/api/v1/employers', $h)->assertStatus(403)->assertJsonPath('menu_disabled', true);
        $this->assertNotContains('employers', collect($this->getJson('/api/v1/menus', $h)->json('menus'))->pluck('name')->all());
    }

    public function test_password_protected_menu_needs_unlock_per_phone(): void
    {
        SuperAdminSetting::create(['key' => 'employees', 'is_visible' => true, 'access_password' => Hash::make('menu-pass')]);
        Cache::flush();
        $staff = $this->user('staff');
        $h = $this->headers($staff);

        $this->getJson('/api/v1/employees', $h)->assertStatus(403)->assertJsonPath('locked', true);
        $this->postJson('/api/v1/menus/employees/unlock', ['password' => 'wrong'], $h)->assertStatus(422);
        $this->postJson('/api/v1/menus/employees/unlock', ['password' => 'menu-pass'], $h)->assertOk();
        $this->getJson('/api/v1/employees', $h)->assertOk();

        // Another phone (another token) still needs the password.
        $this->getJson('/api/v1/employees', $this->headers($staff))->assertStatus(403);
    }

    public function test_notifications_summary_and_list(): void
    {
        $employer = Employer::factory()->create();
        $emp = Employee::factory()->create(['employer_id' => $employer->id]);
        Notification::create(['employee_id' => $emp->id, 'type' => 'passport_expiry', 'message' => 'Passport expiring', 'due_date' => now()->addDays(5)->toDateString(), 'status' => 'pending']);
        $h = $this->headers($this->user('staff'));

        $tabs = collect($this->getJson('/api/v1/notifications/summary', $h)->assertOk()->json('tabs'));
        $this->assertSame(1, $tabs->firstWhere('type', 'passport_expiry')['count']);

        $this->getJson('/api/v1/notifications?type=passport_expiry', $h)
            ->assertOk()
            ->assertJsonPath('data.0.employee.id', $emp->id)
            ->assertJsonPath('data.0.days_remaining', 5);
        $this->getJson('/api/v1/notifications?type=nope', $h)->assertStatus(404);
    }
}
