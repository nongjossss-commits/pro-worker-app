<?php

namespace Tests\Feature\Api;

use App\Models\Employee;
use App\Models\Employer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Mobile app: employee / employer records split into the website's tabs. */
class RecordTabsApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['view-employees', 'edit-employees', 'manage-tickets', 'view-employers'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        foreach (['super-admin', 'admin', 'staff', 'caretaker', 'employer', 'labor-team'] as $r) {
            Role::firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
        Role::findByName('staff', 'web')->givePermissionTo(['view-employees', 'edit-employees', 'manage-tickets', 'view-employers']);
    }

    private function headers(): array
    {
        $u = User::factory()->create(['password' => bcrypt('pw-123456'), 'status' => 'active']);
        $u->assignRole('staff');
        $token = $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'pw-123456', 'device_name' => 't'])->json('token');
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$token];
    }

    public function test_employee_has_the_websites_three_tabs_and_expiry_badges(): void
    {
        $er = Employer::factory()->create();
        $e = Employee::factory()->create([
            'employer_id' => $er->id, 'employeeNameEn' => 'TAB PERSON', 'employeePhone' => '0812345678',
            'employeePassport' => 'TB123', 'job_title' => 'กรรมกร', 'bank_name' => 'กสิกรไทย',
            'passportExpiryDate' => now()->subDay(), 'visaExpiryDate' => now()->addDays(10),
            'workPermitExpiryDate' => now()->addYear(), 'ninetyDayReportDate' => null,
        ]);
        $r = $this->getJson("/api/v1/employees/{$e->id}", $this->headers())->assertOk();

        $this->assertSame(['personal', 'passport', 'employment'], array_column($r->json('tabs'), 'key'));
        $labelsIn = fn (string $tab) => collect($r->json('tabs'))->firstWhere('key', $tab)['sections'];
        $values = fn (string $tab) => collect($labelsIn($tab))->flatMap(fn ($s) => array_column($s['rows'], 'value'))->all();
        $this->assertContains('0812345678', $values('personal'));      // phone sits in Personal like the website
        $this->assertContains('กรรมกร', $values('passport'));          // job title sits with the work permit like the website
        $this->assertContains('กสิกรไทย', $values('employment'));

        $badges = collect($r->json('header.badges'))->keyBy('key');
        $this->assertSame('expired', $badges['passport']['state']);
        $this->assertSame('soon', $badges['visa']['state']);
        $this->assertSame('ok', $badges['work_permit']['state']);
        $this->assertSame('none', $badges['ninety_day']['state']);
        $this->assertNotEmpty($r->json('sections'));                     // older app versions still work

        $form = $this->getJson("/api/v1/employees/{$e->id}/edit", $this->headers())->assertOk();
        $this->assertSame(['personal', 'passport', 'employment'], array_column($form->json('sections'), 'key'));
    }

    public function test_employer_tabs_attachments_no_passwords_and_history_filter(): void
    {
        Storage::fake('public');
        $path = UploadedFile::fake()->create('cert.pdf', 20, 'application/pdf')->store('employer_files', 'public');
        $er = Employer::factory()->create([
            'employerNameTh' => 'บริษัท แท็บ จำกัด', 'employerEmail' => 'hr@tab.example', 'outsource_re_code' => 'RE-77',
            'employerPassword' => 'secret-email-pass', 'outsource_password' => 'secret-outsource-pass',
            'signerNameTh' => 'สมชาย', 'employer_doc_company' => $path, 'employer_doc_company_expiry' => now()->subDay(),
        ]);
        $other = Employer::factory()->create();
        Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => 'GONE HERE', 'terminated_at' => now()]);
        Employee::factory()->create(['employer_id' => $other->id, 'employeeNameEn' => 'GONE ELSEWHERE', 'terminated_at' => now()]);
        $h = $this->headers();

        $r = $this->getJson("/api/v1/employers/{$er->id}", $h)->assertOk();
        $this->assertSame(['info', 'access', 'signers'], array_column($r->json('tabs'), 'key'));
        $this->assertStringNotContainsString('secret-', $r->getContent());
        $access = collect($r->json('tabs'))->firstWhere('key', 'access')['rows'];
        $this->assertContains('RE-77', array_column($access, 'value'));

        $doc = collect($r->json('documents'))->firstWhere('field', 'employer_doc_company');
        $this->assertTrue($doc['attached']);
        $this->assertTrue($doc['expired']);
        $this->assertFalse(collect($r->json('documents'))->firstWhere('field', 'employer_doc_lease')['attached']);
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->get($doc['url'])->assertOk();                               // the phone's viewer, no login
        $this->get($doc['url'].'x')->assertStatus(403);

        $this->getJson("/api/v1/employment-history?employer_id={$er->id}", $h)->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', 'GONE HERE');
    }
}
