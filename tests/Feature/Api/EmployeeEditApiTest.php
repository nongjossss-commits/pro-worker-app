<?php

namespace Tests\Feature\Api;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\User;
use App\Services\ContractStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Mobile app API — editing an employee's details (saved through the
 * website's EmployeeController::update()).
 */
class EmployeeEditApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['view-employees', 'edit-employees', 'manage-tickets'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        foreach (['super-admin', 'admin', 'staff', 'caretaker', 'employer', 'labor-team'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        Role::findByName('staff', 'web')->givePermissionTo(['view-employees', 'edit-employees', 'manage-tickets']);
        Role::findByName('caretaker', 'web')->givePermissionTo(['view-employees', 'edit-employees']);
        Role::findByName('employer', 'web')->givePermissionTo(['view-employees']);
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

    private function employee(array $attrs = []): Employee
    {
        $er = Employer::factory()->create();

        return Employee::factory()->create(array_merge([
            'employer_id' => $er->id, 'employeeNameEn' => 'KYAW KYAW', 'employeePhone' => '0811111111',
            'passport_issue_place' => 'YANGON', 'insurance_type' => 'ประกันสังคม', 'sso_expiry_date' => '2027-01-31',
        ], $attrs));
    }

    public function test_form_lists_current_values_and_show_says_who_can_edit(): void
    {
        $e = $this->employee(['employeeDob' => '1990-05-04']);
        $h = $this->headers($this->user('staff'));

        $form = $this->getJson("/api/v1/employees/{$e->id}/edit", $h)->assertOk();
        $fields = collect($form->json('sections'))->flatMap(fn ($s) => $s['fields'])->keyBy('key');
        $this->assertSame('0811111111', $fields['employeePhone']['value']);
        $this->assertSame('1990-05-04', $fields['employeeDob']['value']);
        $this->assertSame(['Mr.', 'Miss', 'Mrs.'], $fields['employeeTitleEn']['options']);
        $this->assertArrayNotHasKey('password', $fields->all());
        $this->assertIsInt($form->json('loaded_at'));

        $this->getJson("/api/v1/employees/{$e->id}", $h)->assertJsonPath('can_edit', true);
        $this->getJson("/api/v1/employees/{$e->id}", $this->headers($this->user('employer')))->assertStatus(404); // not their employee
    }

    public function test_save_changes_only_sent_fields_and_logs_who_did_it(): void
    {
        $e = $this->employee();
        $staff = $this->user('staff');
        $h = $this->headers($staff);
        ActivityLog::query()->delete();

        $this->putJson("/api/v1/employees/{$e->id}", ['fields' => ['employeePhone' => ' 0899999999 ', 'workPermitExpiryDate' => '2027-12-31'], 'loaded_at' => now()->timestamp], $h)
            ->assertOk()->assertJsonPath('success', true)->assertJsonPath('employee.work_permit_expiry', '2027-12-31');

        $e->refresh();
        $this->assertSame('0899999999', $e->employeePhone);
        // Fields the app did not send are left alone (the website's quick-edit guards).
        $this->assertSame('YANGON', $e->passport_issue_place);
        $this->assertSame('KYAW KYAW', $e->employeeNameEn);
        $this->assertNotNull($e->sso_expiry_date);

        $log = ActivityLog::where('subject_type', Employee::class)->where('subject_id', $e->id)->where('action', 'update')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($staff->id, $log->user_id);
    }

    public function test_rejects_fields_the_app_may_not_edit_and_blank_name(): void
    {
        $e = $this->employee();
        $h = $this->headers($this->user('staff'));

        $this->putJson("/api/v1/employees/{$e->id}", ['fields' => ['password' => 'secret123']], $h)->assertStatus(422);
        $this->putJson("/api/v1/employees/{$e->id}", ['fields' => ['employer_id' => 999]], $h)->assertStatus(422);
        $this->putJson("/api/v1/employees/{$e->id}", ['fields' => ['employeeNameEn' => '  ']], $h)->assertStatus(422)->assertJsonValidationErrors('employeeNameEn');
        $this->putJson("/api/v1/employees/{$e->id}", ['fields' => ['employeeDob' => 'not-a-date']], $h)->assertStatus(422);
        $this->putJson("/api/v1/employees/{$e->id}", ['fields' => []], $h)->assertStatus(422);
        $this->assertSame('KYAW KYAW', $e->fresh()->employeeNameEn);
    }

    public function test_someone_elses_newer_change_is_kept(): void
    {
        $e = $this->employee(['employeePassport' => 'OLD111']);
        $h = $this->headers($this->user('staff'));
        $loadedAt = $this->getJson("/api/v1/employees/{$e->id}/edit", $h)->json('loaded_at');

        // Another person saves a new passport number after the phone opened the form.
        $this->travel(5)->seconds();
        $other = $this->user('staff');
        $this->actingAs($other);
        $e->update(['employeePassport' => 'NEW222']);
        $this->app['auth']->forgetGuards();

        // The phone re-sends the old number together with a real phone change.
        $r = $this->putJson("/api/v1/employees/{$e->id}", ['fields' => ['employeePassport' => 'OLD111', 'employeePhone' => '0822222222'], 'loaded_at' => $loadedAt], $h)->assertOk();
        $this->assertNotNull($r->json('kept_notice'));
        $this->assertSame('NEW222', $e->fresh()->employeePassport);
        $this->assertSame('0822222222', $e->fresh()->employeePhone);
    }

    public function test_permission_scope_and_read_only_mode(): void
    {
        $e = $this->employee();

        // A role that may view employees but not edit them.
        Role::create(['name' => 'viewer', 'guard_name' => 'web'])->givePermissionTo(['view-employees', 'manage-tickets']);
        $viewer = $this->headers($this->user('viewer'));
        $this->getJson("/api/v1/employees/{$e->id}", $viewer)->assertOk()->assertJsonPath('can_edit', false);
        $this->getJson("/api/v1/employees/{$e->id}/edit", $viewer)->assertStatus(403);
        $this->putJson("/api/v1/employees/{$e->id}", ['fields' => ['employeePhone' => '1']], $viewer)->assertStatus(403);

        // Caretaker with the permission, but not looking after this employer.
        $care = $this->headers($this->user('caretaker'));
        $this->putJson("/api/v1/employees/{$e->id}", ['fields' => ['employeePhone' => '1']], $care)->assertNotFound();
        $this->assertSame('0811111111', $e->fresh()->employeePhone);

        // Expired contract → read only, like the website.
        $h = $this->headers($this->user('staff'));
        Cache::put(ContractStatusService::CACHE_KEY, ['mode' => ContractStatusService::MODE_READ_ONLY, 'effective_end' => '2026-01-01'], 600);
        $this->putJson("/api/v1/employees/{$e->id}", ['fields' => ['employeePhone' => '1']], $h)->assertStatus(423);
        $this->assertSame('0811111111', $e->fresh()->employeePhone);
    }

    public function test_upload_document_photo_and_open_it_from_the_app(): void
    {
        Storage::fake('public');
        Storage::fake('private');
        $e = $this->employee();
        $h = $this->headers($this->user('staff'));

        $slots = collect($this->getJson("/api/v1/employees/{$e->id}/edit", $h)->json('documents'))->keyBy('field');
        $this->assertCount(19, $slots);
        $this->assertFalse($slots['employee_doc_1']['attached']);

        // Passport page photographed with the phone.
        $r = $this->post("/api/v1/employees/{$e->id}/documents", ['field' => 'employee_doc_1', 'file' => UploadedFile::fake()->image('passport.jpg', 1200, 800)], $h + ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('success', true);
        $this->assertTrue(collect($r->json('documents'))->firstWhere('field', 'employee_doc_1')['attached']);
        $path = $e->fresh()->employee_doc_1;
        Storage::disk('public')->assertExists($path);   // same place the website saves to

        // "Other document" slot with its name.
        $this->post("/api/v1/employees/{$e->id}/documents", ['field' => 'employee_doc_9', 'description' => 'สัญญาจ้าง', 'file' => UploadedFile::fake()->create('c.pdf', 300, 'application/pdf')], $h + ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('สัญญาจ้าง', $e->fresh()->other_doc_1_desc);

        // Profile photo.
        $this->post("/api/v1/employees/{$e->id}/documents", ['field' => 'employeePhoto', 'file' => UploadedFile::fake()->image('me.jpg', 600, 800)], $h + ['Accept' => 'application/json'])->assertOk();
        $this->assertNotNull($e->fresh()->employeePhoto);
        $this->assertSame('KYAW KYAW', $e->fresh()->employeeNameEn);   // nothing else touched

        // The app's signed file link opens files the website saved on the public disk.
        $doc = collect($this->getJson("/api/v1/employees/{$e->id}", $h)->json('documents'))->firstWhere('field', 'employee_doc_1');
        $this->assertNotNull($doc);
        // Opened by the phone's viewer: no login token, only the signed link.
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->get($doc['url'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->get($doc['url'].'x')->assertStatus(403);   // tampered link
    }

    public function test_upload_rejects_bad_slot_bad_type_and_no_permission(): void
    {
        Storage::fake('public');
        $e = $this->employee();
        $h = $this->headers($this->user('staff')) + ['Accept' => 'application/json'];

        $this->post("/api/v1/employees/{$e->id}/documents", ['field' => 'password', 'file' => UploadedFile::fake()->image('a.jpg')], $h)->assertStatus(422);
        $this->post("/api/v1/employees/{$e->id}/documents", ['field' => 'employee_doc_2', 'file' => UploadedFile::fake()->create('a.exe', 10, 'application/octet-stream')], $h)->assertStatus(422);
        $this->post("/api/v1/employees/{$e->id}/documents", ['field' => 'employee_doc_2'], $h)->assertStatus(422);
        $this->assertNull($e->fresh()->employee_doc_2);

        Role::create(['name' => 'viewer', 'guard_name' => 'web'])->givePermissionTo(['view-employees', 'manage-tickets']);
        $this->post("/api/v1/employees/{$e->id}/documents", ['field' => 'employee_doc_2', 'file' => UploadedFile::fake()->image('a.jpg')], $this->headers($this->user('viewer')) + ['Accept' => 'application/json'])->assertStatus(403);
    }
}
