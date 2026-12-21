<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Employer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 2026-12-21 (เจ้าของ): ชื่อต่อท้ายของนายจ้างต้องขึ้นทุกที่ — นายจ้างชื่อหลักซ้ำกันจะได้แยกออก
 * เดิมหน้าที่โหลดแค่บางช่อง (get(['id','employerNameTh']) / with('employer:id,employerNameTh') / pluck) ชื่อต่อท้ายหาย
 */
class EmployerNameSuffixEverywhereTest extends TestCase
{
    use RefreshDatabase;

    private function two(): array
    {
        $a = Employer::factory()->create(['employerNameTh' => 'บริษัท ซีเคเอ็ม จำกัด', 'employerNameEn' => 'CKM CO., LTD.', 'name_suffix' => 'สาขา 1']);
        $b = Employer::factory()->create(['employerNameTh' => 'บริษัท ซีเคเอ็ม จำกัด', 'employerNameEn' => 'CKM CO., LTD.', 'name_suffix' => 'สาขา 2']);
        $c = Employer::factory()->create(['employerNameTh' => '', 'employerNameEn' => 'ONLY EN', 'name_suffix' => 'โรงงาน 3']);

        return [$a, $b, $c];
    }

    public function test_partial_column_loads_still_carry_the_suffix(): void
    {
        [$a, $b, $c] = $this->two();

        $this->assertSame('บริษัท ซีเคเอ็ม จำกัด (สาขา 2)', Employer::query()->whereKey($b->id)->get(['id', 'employerNameTh', 'employerNameEn'])->first()->employerNameTh);
        $this->assertSame('บริษัท ซีเคเอ็ม จำกัด (สาขา 1)', Employer::select('id', 'employerNameTh')->find($a->id)->employerNameTh);
        $this->assertSame(['บริษัท ซีเคเอ็ม จำกัด (สาขา 1)', 'บริษัท ซีเคเอ็ม จำกัด (สาขา 2)'],
            Employer::whereIn('id', [$a->id, $b->id])->orderBy('id')->pluck('employerNameTh')->all());
        $this->assertSame('บริษัท ซีเคเอ็ม จำกัด (สาขา 2)', Employer::orderBy('id')->pluck('employerNameTh', 'id')[$b->id]);

        $e = Employee::factory()->create(['employer_id' => $b->id]);
        $this->assertSame('บริษัท ซีเคเอ็ม จำกัด (สาขา 2)', Employee::with('employer:id,employerNameTh,employerNameEn')->find($e->id)->employer->employerNameTh);

        // ไม่มีชื่อไทย → ชื่ออังกฤษ + (ชื่อต่อท้าย)
        $this->assertSame('ONLY EN (โรงงาน 3)', Employer::query()->whereKey($c->id)->get(['id', 'employerNameTh', 'employerNameEn'])->first()->display_name);
        // ฟอร์มแก้ไขยังได้ค่าดิบ (ไม่บันทึกชื่อต่อท้ายซ้ำลงชื่อ)
        $this->assertSame('บริษัท ซีเคเอ็ม จำกัด', Employer::find($a->id)->getRawOriginal('employerNameTh'));
        $this->assertSame('CKM CO., LTD.', Employer::find($a->id)->employerNameEn);
    }

    public function test_searching_a_name_also_finds_the_suffix(): void
    {
        [$a, $b] = $this->two();

        $this->assertSame([$b->id], Employer::where('employerNameTh', 'like', '%สาขา 2%')->pluck('id')->all());
        $this->assertSame([$b->id], Employer::where('id', 0)->orWhere('employerNameEn', 'like', '%สาขา 2%')->pluck('id')->all());
        // ค้นผ่านลูกจ้าง (whereHas) ก็เจอจากชื่อต่อท้าย
        $e = Employee::factory()->create(['employer_id' => $a->id]);
        $this->assertSame([$e->id], Employee::whereHas('employer', fn ($q) => $q->where('employerNameTh', 'like', '%สาขา 1%'))->pluck('id')->all());
        // ค้นแบบเดิมยังเจอทั้งคู่
        $this->assertCount(2, Employer::where('employerNameTh', 'like', '%ซีเคเอ็ม%')->get());
        // เทียบเท่ากับ (ไม่ใช่ like) ไม่เปลี่ยน
        $this->assertCount(2, Employer::where('employerNameTh', 'บริษัท ซีเคเอ็ม จำกัด')->get());
    }
}
