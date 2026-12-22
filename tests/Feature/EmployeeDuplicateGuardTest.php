<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Employer;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-12-22 (เจ้าของ): ลูกจ้างคนเดียวกันถูกสร้าง 2–3 รายการ (SEIN MYNT ×3)
 * กันที่ตัวข้อมูลลูกจ้างเอง (EmployeeCreateGuard) → ทุกเมนูที่สร้างลูกจ้างได้
 */
class EmployeeDuplicateGuardTest extends TestCase
{
    use RefreshDatabase;

    private Employer $er;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Role::findOrCreate('super-admin');
        $this->er = Employer::factory()->create(['employerNameTh' => 'บริษัท ไพศาล เจริญทรัพย์ 998 จำกัด']);
    }

    private function staff(): User
    {
        Role::findOrCreate('staff');
        foreach (['create-employees', 'view-employees', 'edit-employees'] as $p) {
            Permission::findOrCreate($p);
        }

        return User::factory()->create()->assignRole('staff')->givePermissionTo(['create-employees', 'view-employees', 'edit-employees']);
    }

    private function form(array $extra = []): array
    {
        return array_merge(['employer_id' => $this->er->id, 'employeeNameEn' => 'SEIN MYNT', 'employeeTitleEn' => 'Mrs.', 'employeePassport' => 'CC78360938'], $extra);
    }

    public function test_pressing_save_twice_makes_one_employee(): void
    {
        $u = $this->staff();
        $this->actingAs($u)->post(route('employees.store'), $this->form())->assertRedirect();
        // 2nd press (slow internet / after an error screen): refused with a message, nothing new
        $this->actingAs($u)->from(route('employees.create'))->post(route('employees.store'), $this->form())
            ->assertRedirect(route('employees.create'))->assertSessionHas('error');
        // same passport typed with spaces / dash, by another staff member, as AJAX
        $this->actingAs($this->staff())->postJson(route('employees.store'), $this->form(['employeePassport' => 'cc 7836-0938']))
            ->assertStatus(409)->assertJson(['duplicate' => true]);
        $this->assertSame(1, Employee::withoutGlobalScopes()->count());
    }

    public function test_five_staff_saving_different_people_at_once_all_succeed(): void
    {
        foreach (range(1, 5) as $i) {
            $this->actingAs($this->staff())->post(route('employees.store'), $this->form(['employeeNameEn' => "WORKER {$i}", 'employeePassport' => "MA00000{$i}"]))
                ->assertSessionHasNoErrors();
        }
        $this->assertSame(5, Employee::withoutGlobalScopes()->count());
    }

    public function test_a_save_in_progress_for_the_same_person_is_refused_but_others_are_not(): void
    {
        $lock = Cache::lock('employee-create:'.md5('i:CC78360938'), 60);
        $this->assertTrue($lock->get());   // someone else's save of this passport is running
        $this->actingAs($this->staff())->postJson(route('employees.store'), $this->form())->assertStatus(409)->assertJson(['error_code' => 'employee_duplicate_in_progress']);
        $this->actingAs($this->staff())->postJson(route('employees.store'), $this->form(['employeeNameEn' => 'OTHER', 'employeePassport' => 'MB1234567']))->assertRedirect();
        $lock->release();
        $this->actingAs($this->staff())->post(route('employees.store'), $this->form())->assertSessionHasNoErrors();
        $this->assertSame(2, Employee::withoutGlobalScopes()->count());
    }

    public function test_an_old_record_with_the_same_passport_still_follows_the_old_warning_rule(): void
    {
        Employee::factory()->create(['employer_id' => $this->er->id, 'employeePassport' => 'CC78360938', 'created_at' => now()->subHour()]);
        $this->actingAs($this->staff())->post(route('employees.store'), $this->form())->assertSessionHasNoErrors();   // "save anyway" path unchanged
        $this->assertSame(2, Employee::withoutGlobalScopes()->count());
    }

    public function test_no_document_numbers_same_name_same_employer_within_two_minutes(): void
    {
        $u = $this->staff();
        $f = $this->form(['employeePassport' => null, 'employeeNameEn' => 'AUNG AUNG']);
        $this->actingAs($u)->post(route('employees.store'), $f)->assertSessionHasNoErrors();
        $this->actingAs($u)->postJson(route('employees.store'), $f)->assertStatus(409);
        // another employer: a different person
        $this->actingAs($u)->post(route('employees.store'), ['employer_id' => Employer::factory()->create()->id] + $f)->assertSessionHasNoErrors();
        $this->travel(3)->minutes();
        $this->actingAs($u)->post(route('employees.store'), $f)->assertSessionHasNoErrors();
        $this->assertSame(3, Employee::withoutGlobalScopes()->count());
    }

    public function test_workflow_new_employee_is_all_or_nothing_and_a_second_press_is_refused(): void
    {
        $u = User::factory()->create()->assignRole('super-admin');
        $wt = WorkType::create(['name' => 'แจ้งเข้า / เปลี่ยนนายจ้าง', 'slug' => 'notify_in', 'order' => 1]);
        $order = ProductionOrder::create(['employer_id' => $this->er->id, 'work_type_id' => $wt->id, 'status' => 'active', 'type' => 'employer']);
        $post = $this->form(['production_order_id' => $order->id, 'work_type_id' => $wt->id, 'employeePhoto' => UploadedFile::fake()->image('p.jpg')]);

        // the job card step fails after the employee row → nothing is left behind (was: half-saved employee)
        ProductionItem::creating(function () {
            throw new \RuntimeException('boom');
        });
        try {
            $this->actingAs($u)->withoutExceptionHandling()->postJson(route('workflow.store'), $post);
            $this->fail('expected failure');
        } catch (\RuntimeException) {
        }
        $this->assertSame(0, Employee::withoutGlobalScopes()->count());
        ProductionItem::flushEventListeners();
        $this->withExceptionHandling();

        $this->actingAs($u)->postJson(route('workflow.store'), $post)->assertOk()->assertJson(['success' => true]);
        $this->actingAs($u)->postJson(route('workflow.store'), $post)->assertStatus(409)->assertJson(['duplicate' => true]);
        $this->assertSame(1, Employee::withoutGlobalScopes()->count());
        $this->assertSame(1, ProductionItem::count());
    }

    public function test_excel_with_the_same_person_twice_imports_once_and_reports_the_row(): void
    {
        $this->actingAs($this->staff());
        $s = new Spreadsheet();
        $sh = $s->getActiveSheet();
        foreach ([13 => 'SEIN MYNT', 14 => 'SEIN MYNT', 15 => 'OTHER ONE'] as $row => $name) {
            $sh->setCellValue("C{$row}", $name);
            $sh->setCellValue("G{$row}", 'เมียนมา');
            $sh->setCellValue("H{$row}", $row === 15 ? 'MC1111111' : 'CC78360938');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'imp');
        (new Xlsx($s))->save($tmp);
        $res = $this->post(route('employees.import'), ['employer_id' => $this->er->id, 'confirm_duplicates' => 1,
            'file' => new UploadedFile($tmp, 'x.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true)]);
        $res->assertSessionHas('success');
        $this->assertSame(2, Employee::withoutGlobalScopes()->count());
        $this->assertStringContainsString('Row 14', implode(' ', session('import_errors')));
        @unlink($tmp);
    }

    public function test_report_lists_existing_duplicates_with_how_far_apart_they_were_made(): void
    {
        $mk = fn ($at, $pp) => Employee::factory()->create(['employer_id' => $this->er->id, 'employeeNameEn' => 'SEIN MYNT', 'employeePassport' => $pp, 'created_at' => $at]);
        $mk(now()->subDays(6), 'CC78360938');
        $mk(now()->subDays(6)->addSeconds(40), 'CC 78360938');
        $mk(now()->subDays(6)->addMinutes(3), 'CC78360938');
        $mk(now()->subYear(), 'MA5555555');
        $mk(now()->subDays(2), 'MA5555555');
        Artisan::call('employees:duplicates');
        $out = Artisan::output();
        $this->assertStringContainsString('สรุป: กลุ่มซ้ำ 2 กลุ่ม (5 รายการ) · สร้างห่างกันไม่เกิน 10 นาที 1 กลุ่ม', $out);
        $this->assertStringContainsString('3 นาที 0 วินาที', file_get_contents(storage_path('logs/duplicate-employees-report.txt')));
        $this->assertSame(5, Employee::withoutGlobalScopes()->count(), 'read-only');
    }
}
