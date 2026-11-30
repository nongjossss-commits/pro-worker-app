<?php

namespace Tests\Feature\Security;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\FinancialTransaction;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Security audit 2026-12-01 — what was found, kept from coming back:
 *  - nobody signs up on their own, and an account without a role can use nothing;
 *  - a customer (employer) account and a caretaker never see another customer's data
 *    on ANY page (every GET route is tried with the other customer's ids);
 *  - script / web-page files can't be uploaded anywhere;
 *  - text users type can't run as a script on the Activity Log pages.
 */
class SecurityRegressionTest extends TestCase
{
    use RefreshDatabase;

    private const MARKERS = ['LEAKEMPLOYERB', 'LEAKEMPLOYEEB', 'LEAKPASSB123', 'LEAKPROJECTB', 'LEAKBILLB', '9999988887777'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\RoleAndPermissionSeeder::class);
        Role::findOrCreate('super-admin');
        $this->withoutMiddleware(\App\Http\Middleware\EnsureBrowserSessionAlive::class);
    }

    public function test_an_account_without_a_role_is_signed_out_and_sees_nothing(): void
    {
        $er = Employer::factory()->create(['employerNameTh' => 'LEAKEMPLOYERB']);
        Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => 'LEAKEMPLOYEEB', 'employeePassport' => 'LEAKPASSB123']);
        $nobody = User::factory()->create();

        $res = $this->actingAs($nobody)->get('/employees/search?q=LEAK');
        $res->assertRedirect(route('login'));
        $this->assertGuest();
        $this->actingAs($nobody)->getJson('/finance')->assertForbidden();
        $this->assertStringNotContainsString('LEAKPASSB123', (string) $this->actingAs($nobody)->get('/dashboard')->getContent());
    }

    public function test_customers_and_caretakers_never_see_another_customers_data(): void
    {
        $empA = Employer::factory()->create(['employerNameTh' => 'นายจ้างเอ']);
        $empB = Employer::factory()->create(['employerNameTh' => 'LEAKEMPLOYERB', 'employerTaxId' => '9999988887777']);
        Employee::factory()->create(['employer_id' => $empA->id]);
        $eB = Employee::factory()->create(['employer_id' => $empB->id, 'employeeNameEn' => 'LEAKEMPLOYEEB', 'employeePassport' => 'LEAKPASSB123']);
        $oB = ProductionOrder::create(['employer_id' => $empB->id, 'work_type_id' => WorkType::create(['name' => 'Job', 'slug' => 'notify_in'])->id, 'status' => 'active', 'project_name' => 'LEAKPROJECTB']);
        $iB = ProductionItem::create(['production_order_id' => $oB->id, 'employee_id' => $eB->id, 'status' => 'pending']);
        $gB = $oB->financialGroups()->create(['name' => 'G', 'financial_data' => []]);
        $tB = FinancialTransaction::create(['production_order_id' => $oB->id, 'production_financial_group_id' => $gB->id, 'amount' => 777, 'type' => 'installment', 'status' => 'pending', 'notes' => 'LEAKBILLB']);

        $customer = User::factory()->create();
        $customer->assignRole('employer');
        $empA->forceFill(['user_id' => $customer->id])->save();
        $caretaker = User::factory()->create();
        $caretaker->assignRole('caretaker');
        $empA->caretakers()->attach($caretaker->id);

        $params = ['employer' => $empB->id, 'employerId' => $empB->id, 'owner' => $empB->id, 'employee' => $eB->id,
            'id' => $oB->id, 'order' => $oB->id, 'production' => $oB->id, 'item' => $iB->id, 'transaction' => $tB->id,
            'group' => $gB->id, 'type' => 'invoice', 'year' => 2026, 'month' => 11, 'day' => 30, 'index' => 0, 'locale' => 'th',
            'field' => 'employeePhoto', 'slot' => 'employeePhoto'];

        $leaks = [];
        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)) {
                continue;
            }
            $uri = $route->uri();
            if (str_starts_with($uri, 'api/') || str_starts_with($uri, '_') || str_contains($uri, 'logout')) {
                continue;
            }
            $url = '/' . ltrim(preg_replace('#/+#', '/', preg_replace_callback('/\{(\w+)(\?)?\}/', fn ($m) => $params[$m[1]] ?? (($m[2] ?? '') === '?' ? '' : '1'), $uri)), '/');
            foreach (['customer' => $customer, 'caretaker' => $caretaker] as $who => $u) {
                try {
                    $res = $this->actingAs($u)->get($url);
                } catch (\Throwable $e) {
                    continue;
                }
                $body = $res->baseResponse instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse ? '' : (string) $res->getContent();
                foreach (self::MARKERS as $m) {
                    if (str_contains($body, $m)) {
                        $leaks[] = "{$who} {$res->getStatusCode()} /{$uri} shows {$m}";
                    }
                }
            }
        }
        $this->assertSame([], $leaks, "Another customer's data reached a customer / caretaker:\n" . implode("\n", $leaks));
    }

    public function test_script_and_web_page_files_cannot_be_uploaded(): void
    {
        Storage::fake('public');
        $staff = User::factory()->create();
        $staff->assignRole('staff');
        $bad = [
            'shell.php' => "<?php echo 'x'; ?>",
            'shell.phtml' => "<?php echo 'x'; ?>",
            'shell.php.jpg' => "<?php echo 'x'; ?>",
            'page.html' => '<html><script>alert(1)</script></html>',
            'img.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
            'run.exe' => 'MZ',
            '.htaccess' => 'SetHandler application/x-httpd-php',
        ];
        foreach ($bad as $name => $content) {
            $this->actingAs($staff)->post('/chat/upload', ['file' => UploadedFile::fake()->createWithContent($name, $content)], ['Accept' => 'application/json'])
                ->assertStatus(422);
        }
        // a real file (its content is read, not its name): PHP code named .jpg
        @mkdir(storage_path('framework/testing'), 0775, true);
        $tmp = storage_path('framework/testing/upload-probe-' . uniqid() . '.tmp');
        file_put_contents($tmp, "<?php echo 'x'; ?>"); // harmless code — a real web-shell is quarantined by antivirus before the app can read it
        $this->actingAs($staff)->post('/chat/upload', ['file' => new UploadedFile($tmp, 'looks-like.jpg', null, null, true)], ['Accept' => 'application/json'])
            ->assertStatus(422);
        @unlink($tmp);
        $this->assertSame([], Storage::disk('public')->allFiles(), 'nothing was saved');

        // normal files still go through
        $this->actingAs($staff)->post('/chat/upload', ['file' => UploadedFile::fake()->image('photo.jpg')], ['Accept' => 'application/json'])->assertOk();
        $this->actingAs($staff)->post('/chat/upload', ['file' => UploadedFile::fake()->create('scan.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertOk();
        $this->actingAs($staff)->post('/chat/upload', ['file' => UploadedFile::fake()->createWithContent('proworker.com.txt', 'hello')], ['Accept' => 'application/json'])->assertOk();
    }

    public function test_typed_text_cannot_run_as_a_script_on_the_activity_log(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');
        $er = Employer::factory()->create();
        $emp = Employee::factory()->create(['employer_id' => $er->id]);
        ActivityLog::create([
            'user_id' => $admin->id, 'action' => 'update', 'subject_type' => 'App\\Models\\SomethingUnknown', 'subject_id' => $emp->id,
            'description' => 'Update', 'properties' => ['old' => ['note' => 'a'], 'attributes' => ['note' => '<img src=x onerror=alert(1)>']],
        ]);
        $html = (string) \App\Helpers\ActivityLogHelper::generateReadableChanges(ActivityLog::latest('id')->first())[0];
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
    }

    public function test_customers_and_caretakers_cannot_change_another_customers_data(): void
    {
        $empA = Employer::factory()->create();
        $empB = Employer::factory()->create(['employerTaxId' => '1111122223333']);
        $eB = Employee::factory()->create(['employer_id' => $empB->id, 'employeePassport' => 'PASSB777', 'employeeNameEn' => 'SECRET B']);
        $note = \App\Models\Notification::create(['employee_id' => $eB->id, 'employer_id' => $empB->id, 'type' => 'visa_expiry', 'status' => 'unread', 'message' => 'm', 'due_date' => now()->addMonth()->toDateString(), 'days_remaining' => 30]);
        $owner = \App\Models\JobOwner::create(['name' => 'Owner X']);

        $customer = User::factory()->create();
        $customer->assignRole('employer');
        $empA->forceFill(['user_id' => $customer->id])->save();
        $caretaker = User::factory()->create();
        $caretaker->assignRole('caretaker');
        $empA->caretakers()->attach($caretaker->id);

        // a customer account: no back-office writes at all
        $this->actingAs($customer)->deleteJson(route('job-owners.destroy', $owner))->assertForbidden();
        $this->actingAs($customer)->postJson(route('employees.import'), ['employer_id' => $empB->id])->assertForbidden();
        $this->actingAs($customer)->postJson(route('notifications.cancel', $note))->assertForbidden();
        $this->assertNotNull(\App\Models\JobOwner::find($owner->id));
        $this->assertSame('unread', $note->fresh()->status);

        // a caretaker: not another customer's notification, employees or numbers
        $this->actingAs($caretaker)->postJson(route('notifications.cancel', $note))->assertForbidden();
        $this->assertSame('unread', $note->fresh()->status);
        $this->actingAs($caretaker)->postJson(route('employees.store'), ['employer_id' => $empB->id, 'employeeNameEn' => 'INJECTED'])->assertForbidden();
        $this->assertFalse(Employee::withoutGlobalScopes()->where('employeeNameEn', 'INJECTED')->exists());
        $dup = $this->actingAs($caretaker)->postJson(route('employees.check_duplicate'), ['employeePassport' => 'PASSB777'])->assertOk()->json('duplicates.0.record');
        $this->assertNull($dup['id']);
        $this->assertStringNotContainsString('SECRET B', json_encode($dup));
        $dupEr = $this->actingAs($caretaker)->postJson(route('employers.check_duplicate'), ['employerTaxId' => '1111122223333'])->assertOk()->json('duplicates.0.record');
        $this->assertNull($dupEr['id']);

        // staff still see the details (they work with every customer)
        $staff = User::factory()->create();
        $staff->assignRole('staff');
        $this->assertSame($eB->id, $this->actingAs($staff)->postJson(route('employees.check_duplicate'), ['employeePassport' => 'PASSB777'])->json('duplicates.0.record.id'));
    }

    public function test_the_create_job_form_answers_instead_of_running_out_of_memory(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');
        $this->actingAs($admin)->postJson('/production', [])->assertStatus(422); // a normal validation answer
    }

    public function test_no_password_is_written_in_the_seeders(): void
    {
        foreach (glob(database_path('seeders/*.php')) as $file) {
            $this->assertDoesNotMatchRegularExpression("/Hash::make\\(\\s*['\"]/", file_get_contents($file), basename($file) . ' has a password in the code');
        }
    }
}
