<?php

namespace Tests\Feature\Security;

use App\Models\Employee;
use App\Models\Employer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-12-01: /storage/... (uploaded files) only for signed-in people allowed to see that
 * customer's data; who opened personal documents is recorded. The old way (anyone with
 * the link) comes back with STORAGE_FILES_PRIVATE=false.
 */
class PrivateStorageFilesTest extends TestCase
{
    use RefreshDatabase;

    private Employer $a;
    private Employer $b;
    private array $made = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['super-admin', 'admin', 'staff', 'caretaker', 'employer', 'labor-team'] as $r) {
            Role::findOrCreate($r);
        }
        $this->withoutMiddleware(\App\Http\Middleware\EnsureBrowserSessionAlive::class);
        $this->a = Employer::factory()->create();
        $this->b = Employer::factory()->create();
    }

    protected function tearDown(): void
    {
        foreach ($this->made as $f) {
            @unlink(storage_path('app/public/' . $f));
        }
        foreach (['employee_files/' . ($this->a->id ?? 0), 'employee_files/' . ($this->b->id ?? 0), 'employer_documents', 'financial_slips', 'brand'] as $dir) {
            $full = storage_path('app/public/' . $dir);
            if (is_dir($full) && count(File::allFiles($full)) === 0 && count(File::directories($full)) === 0) {
                @rmdir($full);
            }
        }
        parent::tearDown();
    }

    private function file(string $path, string $content = 'JPEGDATA'): string
    {
        File::ensureDirectoryExists(dirname(storage_path('app/public/' . $path)));
        file_put_contents(storage_path('app/public/' . $path), $content);
        $this->made[] = $path;

        return '/storage/' . $path;
    }

    private function user(string $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);

        return $u;
    }

    public function test_who_can_open_what(): void
    {
        $passA = $this->file("employee_files/{$this->a->id}/zz-test-passport-a.jpg");
        $passB = $this->file("employee_files/{$this->b->id}/zz-test-passport-b.jpg");
        $slip = $this->file('financial_slips/zz-test-slip.jpg');
        $logo = $this->file('brand/zz-test-logo.png');

        // not signed in: the brand logo only — a page link goes to the login page
        $this->get($logo)->assertOk();
        $this->get($passA, ['Sec-Fetch-Dest' => 'image'])->assertForbidden();
        $this->get($passA)->assertRedirect(route('login'));

        // staff: everything — and it is recorded once a day per person and file
        $staff = $this->user('staff');
        $this->actingAs($staff)->get($passB)->assertOk();
        $this->actingAs($staff)->get($passB)->assertOk();
        $this->actingAs($staff)->get($slip)->assertOk();
        $row = DB::table('file_access_logs')->where('user_id', $staff->id)->where('path', "employee_files/{$this->b->id}/zz-test-passport-b.jpg")->first();
        $this->assertSame(2, (int) $row->hits);

        // caretaker of A: A's files yes, B's no
        $care = $this->user('caretaker');
        $this->a->caretakers()->attach($care->id);
        $this->actingAs($care)->get($passA)->assertOk();
        $this->actingAs($care)->get($passB)->assertForbidden();

        // customer A: own employees' files only; not B's, not the office's slips
        $cust = $this->user('employer');
        $this->a->forceFill(['user_id' => $cust->id])->save();
        $this->actingAs($cust)->get($passA)->assertOk();
        $this->actingAs($cust)->get($passB)->assertForbidden();
        $this->actingAs($cust)->get($slip)->assertForbidden();

        // an employer's own documents (no id in the address): found by owner
        $docA = $this->file('employer_documents/zz-test-company-a.pdf', '%PDF-1.4');
        $this->a->forceFill(['employer_doc_company' => 'employer_documents/zz-test-company-a.pdf'])->save();
        $this->actingAs($cust)->get($docA)->assertOk();
        $this->actingAs($care)->get($docA)->assertOk();
        $other = $this->user('employer');
        $this->b->forceFill(['user_id' => $other->id])->save();
        $this->actingAs($other)->get($docA)->assertForbidden();

        // Labor accounts: not the main office's documents
        $this->actingAs($this->user('labor-team'))->get($passA)->assertForbidden();

        // Super Admin sees who opened what — with the employee whose file it is
        Employee::factory()->create(['employer_id' => $this->b->id, 'employeeNameEn' => 'OWNER OF PASSPORT B', 'employee_doc_1' => "employee_files/{$this->b->id}/zz-test-passport-b.jpg"]);
        $page = $this->actingAs($this->user('super-admin'))->get(route('super-admin.file-access.index'))->assertOk()->getContent();
        $this->assertStringContainsString('OWNER OF PASSPORT B', $page);
        $this->assertStringContainsString($staff->name, $page);
        $this->actingAs($staff)->get(route('super-admin.file-access.index'))->assertForbidden();
    }

    public function test_no_tricks_with_the_address(): void
    {
        $staff = $this->user('staff');
        foreach (['/storage/../../.env', '/storage/..%2F..%2F.env', '/storage/.htaccess', '/storage/brand/../../../composer.json'] as $u) {
            $this->assertContains($this->actingAs($staff)->get($u)->getStatusCode(), [403, 404], $u);
        }
    }

    public function test_the_old_way_comes_back_with_the_switch(): void
    {
        $passA = $this->file("employee_files/{$this->a->id}/zz-test-old-way.jpg");
        config(['filesystems.public_files_private' => false]);
        $this->get($passA)->assertOk();
    }
}
