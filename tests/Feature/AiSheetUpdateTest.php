<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Employer;
use App\Services\AiAssistant\SheetMapper;
use App\Services\AiAssistant\SheetUpdatePlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * 2026-12-09 — อัปเดตลูกจ้างจาก Excel ของลูกค้า: อ่านคอลัมน์ 3 ภาษา + กฎเหล็ก
 * (Excel ว่างห้ามลบ · เติมเฉพาะช่องว่างเมื่อมั่นใจ · ค่าต่างกันห้ามทับเอง · ไม่สร้างคนใหม่)
 */
class AiSheetUpdateTest extends TestCase
{
    use RefreshDatabase;

    private function plan(array $rows, array $mapping, Employer $emp)
    {
        return SheetUpdatePlan::build($rows, $mapping, Employee::where('employer_id', $emp->id)->get(),
            Employee::where('employer_id', '!=', $emp->id)->get());
    }

    public function test_reads_chinese_thai_english_headers_below_a_title_row(): void
    {
        $book = new Spreadsheet;
        $ws = $book->getActiveSheet();
        $ws->fromArray([
            ['某某公司员工名册'],
            ['序号', '工号', '姓名', '部门', '进厂日期', '护照号/CI护照', 'Passport Expire', '粉卡号码', 'Tax ID Number', 'ที่อยู่'],
            [1, 'M0001', 'MR. AUNG KO', '生产部', '2025-10-08', 'MG111111', '02/09/2027', '0092011147336', '0991024315152', 'Bangkok'],
            [2, 'M0002', 'MISS MAY', '生产部', '2025-10-09', 'CC2222222', '10/05/2031', '0092011144566', '0991024315195', 'Bangkok'],
        ]);
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        (new Xlsx($book))->save($path);

        $s = SheetMapper::read($path)[0];
        $this->assertSame(2, $s['header_row']);
        $this->assertCount(2, $s['rows']);
        $m = collect(SheetMapper::suggest($s['columns']))->keyBy('header');
        $this->assertSame('employer_employee_id', $m['工号']['field']);
        $this->assertSame('employeeNameEn', $m['姓名']['field']);
        $this->assertSame('department', $m['部门']['field']);
        $this->assertSame('startDate', $m['进厂日期']['field']);
        $this->assertSame('employeePassport', $m['护照号/CI护照']['field']);
        $this->assertSame('passportExpiryDate', $m['Passport Expire']['field'], 'passport + expire = expiry, not the number');
        $this->assertSame('pinkCardNo', $m['粉卡号码']['field']);
        $this->assertSame('tax_id_number', $m['Tax ID Number']['field']);
        $this->assertSame('high', $m['护照号/CI护照']['confidence']);
        $this->assertNull($m['ที่อยู่']['field']);
        @unlink($path);
    }

    public function test_iron_rules_blank_never_erases_fill_only_empty_conflicts_wait(): void
    {
        $emp = Employer::factory()->create();
        $a = Employee::factory()->create(['employer_id' => $emp->id, 'employeeNameEn' => 'AUNG KO', 'employeePassport' => 'MG111111',
            'pinkCardNo' => '0092011147336', 'department' => 'Packing 1', 'startDate' => null, 'tax_id_number' => null, 'employeeDob' => '1999-05-25']);
        $map = [0 => 'employeeNameEn', 1 => 'employeePassport', 2 => 'pinkCardNo', 3 => 'department', 4 => 'startDate', 5 => 'tax_id_number'];
        $rows = [['Mr. Aung Ko', '', '00 9201 114733 6', 'Packing 2', '2025/05/02', '0991024315152']];

        $line = $this->plan($rows, $map, $emp)[0];
        $this->assertSame('certain', $line['match'], 'pink card + name = same person');
        $this->assertSame($a->id, $line['employee_id']);
        $this->assertArrayNotHasKey('employeePassport', $line['changes'], 'blank passport in Excel must not erase ours');
        $this->assertSame('same', $line['changes']['pinkCardNo']['kind'], 'spaces in the number do not matter');
        $this->assertSame('fill', $line['changes']['startDate']['kind']);
        $this->assertSame('2025-05-02', $line['changes']['startDate']['value']);
        $this->assertSame('fill', $line['changes']['tax_id_number']['kind']);
        $this->assertSame('conflict', $line['changes']['department']['kind'], 'different value is never overwritten by itself');
        $this->assertSame('Packing 1', $line['changes']['department']['old']);
    }

    public function test_dates_in_different_formats_count_as_same(): void
    {
        $emp = Employer::factory()->create();
        Employee::factory()->create(['employer_id' => $emp->id, 'employeeNameEn' => 'SOE MIN LATT', 'employeePassport' => 'MG422341', 'visaExpiryDate' => '2027-02-21']);
        $line = $this->plan([['MR. SOE MIN LATT', 'MG422341', '21/02/2027']], [0 => 'employeeNameEn', 1 => 'employeePassport', 2 => 'visaExpiryDate'], $emp)[0];
        $this->assertSame('certain', $line['match']);
        $this->assertSame('same', $line['changes']['visaExpiryDate']['kind']);
    }

    public function test_one_number_but_a_different_name_is_only_probable(): void
    {
        $emp = Employer::factory()->create();
        Employee::factory()->create(['employer_id' => $emp->id, 'employeeNameEn' => 'KYAW MOE THU', 'employeePassport' => 'MK470721']);
        $line = $this->plan([['ZAW HTET NAING', 'MK470721']], [0 => 'employeeNameEn', 1 => 'employeePassport'], $emp)[0];
        $this->assertSame('probable', $line['match']);
        // ชื่อสะกดผิดนิดหน่อย + เลขตรง = แน่นอน
        $line = $this->plan([['KYAW MOE TU', 'MK470721']], [0 => 'employeeNameEn', 1 => 'employeePassport'], $emp)[0];
        $this->assertSame('certain', $line['match']);
    }

    public function test_not_found_ambiguous_and_other_employer(): void
    {
        $emp = Employer::factory()->create();
        $other = Employer::factory()->create();
        Employee::factory()->create(['employer_id' => $emp->id, 'employeeNameEn' => 'MYO HTUT WIN', 'employeeDob' => '1980-06-26']);
        Employee::factory()->create(['employer_id' => $other->id, 'employeeNameEn' => 'THU YA THU', 'employeePassport' => 'CA497980', 'employeeWorkPermit' => '0569200026467']);
        $map = [0 => 'employeeNameEn', 1 => 'employeePassport', 2 => 'employeeDob', 3 => 'employeeWorkPermit'];

        $p = $this->plan([
            ['BRAND NEW PERSON', 'MZ000001', '2000-01-01', ''],
            ['MR. MYO HTUT WIN', '', '1980-06-26', ''],
            ['THU YA THU', 'CA497980', '', '0569200026467'],
        ], $map, $emp);
        $this->assertSame('none', $p[0]['match'], 'not in the system → report only, no new employee');
        $this->assertSame([], $p[0]['changes']);
        $this->assertSame('ambiguous', $p[1]['match'], 'name + birth date only → suggest, never act');
        $this->assertNull($p[1]['employee_id']);
        $this->assertSame('other_employer', $p[2]['match']);
        $this->assertSame([], $p[2]['changes']);
    }
}
