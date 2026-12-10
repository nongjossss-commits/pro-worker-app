<?php

namespace Tests\Feature;

use App\Models\AiDocJob;
use App\Models\AiSheetTemplate;
use App\Models\AiUpdateJob;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** 2026-12-09 — หน้า /ai-updates: Excel → คอลัมน์ → แผน → บันทึก และ ใบเสร็จ → การ์ดงาน (กฎเหล็กตรวจซ้ำฝั่งเซิร์ฟเวอร์) */
class AiUpdateFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        Storage::fake('public');
        Role::findOrCreate('super-admin');
        $this->user = User::factory()->create();
        $this->user->assignRole('super-admin');
    }

    private function jpg(): string
    {
        $im = imagecreatetruecolor(300, 400);
        ob_start();
        imagejpeg($im);

        return ob_get_clean();
    }

    private function xlsx(array $rows): UploadedFile
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray($rows);
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, 'list.xlsx', null, null, true);
    }

    public function test_excel_flow_fills_only_what_is_ticked_and_never_erases(): void
    {
        $er = Employer::factory()->create();
        $a = Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => 'AUNG KO', 'employeePassport' => 'MG111111',
            'pinkCardNo' => '0092011147336', 'department' => 'Packing 1', 'tax_id_number' => null, 'social_security_number' => null]);

        $this->actingAs($this->user)->post(route('ai-updates.excel'), ['employer_id' => $er->id,
            'file' => $this->xlsx([['姓名', '护照号', '粉卡号码', '部门', 'Tax ID', '社保号'], ['AUNG KO', '', '0092011147336', 'Packing 2', '0991024315152', '1234567890123']])])
            ->assertRedirect();
        $job = AiUpdateJob::firstOrFail();
        $this->assertSame('mapping', $job->status);
        $this->get(route('ai-updates.index'))->assertOk()->assertSee('list.xlsx');
        $this->get(route('ai-updates.show', $job))->assertOk()->assertSee('姓名');
        $map = collect($job->mapping)->mapWithKeys(fn ($m) => [$m['index'] => $m['field']])->all();
        $map[5] = 'social_security_number';

        $this->post(route('ai-updates.mapping', $job), ['map' => $map])->assertRedirect();
        $job->refresh();
        $this->assertSame('planned', $job->status);
        $this->assertSame(1, $job->plan['summary']['certain']);
        $this->assertSame(1, AiSheetTemplate::count(), 'column choices remembered for this employer');
        $this->get(route('ai-updates.show', $job))->assertOk()->assertSee('0991024315152');

        // ติ๊กเฉพาะเลขภาษี (ไม่ติ๊กประกันสังคม / ไม่ติ๊กแผนกที่ขัดแย้ง) + แอบส่งช่องพาสปอร์ตที่ Excel ว่างมา
        $this->post(route('ai-updates.apply-excel', $job), ['pick' => ['0:tax_id_number', '0:employeePassport']])->assertRedirect();
        $a->refresh();
        $this->assertSame('0991024315152', $a->tax_id_number);
        $this->assertNull($a->social_security_number);
        $this->assertSame('Packing 1', $a->department);
        $this->assertSame('MG111111', $a->employeePassport, 'blank Excel cell never erases');
        $this->assertSame('done', $job->fresh()->status);
        $this->assertSame($this->user->id, $job->fresh()->applied_by, 'who saved it is recorded');
        $this->get(route('ai-docs.index', ['tab' => 'done']))->assertOk()->assertSee('#U'.$job->id);
    }

    public function test_receipts_go_to_the_right_card_and_old_employer_documents_do_not(): void
    {
        $bbb = Employer::factory()->create(['employerId' => '0145563001031']);
        $e = Employee::factory()->create(['employer_id' => $bbb->id, 'employeeNameEn' => 'AUNG THU MIN', 'employee_id_number' => '6920000085177', 'employee_doc_3' => null]);
        $order = ProductionOrder::create(['employer_id' => $bbb->id, 'status' => 'pending', 'type' => 'employer']);
        $item = ProductionItem::create(['production_order_id' => $order->id, 'employee_id' => $e->id, 'status' => 'pending']);

        $doc = AiDocJob::create(['user_id' => $this->user->id, 'employer_id' => $bbb->id, 'status' => 'done', 'purpose' => 'update', 'inputs' => [], 'result' => ['files' => [[
            'file' => 'AUNG THU MIN.pdf',
            'pages' => [['page' => 5, 'image' => 'pages/a-5.jpg'], ['page' => 6, 'image' => 'pages/a-6.jpg'], ['page' => 7, 'image' => 'pages/a-7.jpg']],
            'requests' => [
                '69125200623574' => ['pages' => [5], 'kinds' => ['temp_permit'], 'employer_tax_ids' => ['0135562026928'], 'foreign_ref' => 'RA17609279281391657', 'name' => 'AUNG THU MIN', 'total' => 0],
                '69144400814344' => ['pages' => [6, 7], 'kinds' => ['gov_receipt', 'gov_receipt'], 'employer_tax_ids' => ['0145563001031'], 'foreign_ref' => '6920000085177', 'name' => 'AUNG THU MIN', 'total' => 400,
                    'appointment' => ['date' => '2026-12-18', 'time' => '11:00', 'location' => 'Nonthaburi', 'appointment_no' => 'GP1']],
            ]]]]]);
        foreach ([5, 6, 7] as $p) {
            Storage::disk('local')->put($doc->dir("out/pages/a-$p.jpg"), $this->jpg());
        }
        $job = AiUpdateJob::create(['user_id' => $this->user->id, 'employer_id' => $bbb->id, 'kind' => 'docs', 'status' => 'queued', 'ai_doc_job_id' => $doc->id,
            'file_name' => 'x', 'options' => ['menu' => 'workflow']]);

        $this->actingAs($this->user)->get(route('ai-updates.show', $job))->assertOk();
        $job->refresh();
        $lines = collect($job->plan['lines'])->keyBy('request_no');
        $this->assertSame('old_employer', $lines['69125200623574']['level']);
        $this->assertSame('certain', $lines['69144400814344']['level']);
        $this->assertSame('change_employer', $lines['69144400814344']['doc_kind']['kind'], '100 + 300 = change of employer request');
        $this->assertNull($lines['69125200623574']['doc_kind']);

        $idx = collect($job->plan['lines'])->search(fn ($l) => $l['request_no'] === '69144400814344');
        $old = collect($job->plan['lines'])->search(fn ($l) => $l['request_no'] === '69125200623574');
        $this->post(route('ai-updates.apply-docs', $job), ['line' => [
            $idx => ['go' => 1, 'request_no' => 1, 'attach' => 1, 'slot' => 'employee_doc_3', 'appointment' => 1],
            $old => ['go' => 1, 'request_no' => 1],   // เลขคำขอของนายจ้างเก่า: ส่งมาก็ไม่ลง
        ]])->assertRedirect();

        $this->assertSame('69144400814344', $item->fresh()->request_number);
        $this->assertSame('2026-12-18 11:00', $item->fresh()->appointment_date->format('Y-m-d H:i'));
        $this->assertSame('Nonthaburi', $item->fresh()->appointment_location);
        $path = $e->fresh()->employee_doc_3;
        $this->assertNotEmpty($path);
        Storage::disk('public')->assertExists($path);
        $this->assertStringEndsWith('.pdf', $path, 'two receipt pages merged into one PDF');
        $this->assertCount(1, $job->fresh()->result['updated']);
    }

    public function test_existing_file_requires_replace_or_add_choice(): void
    {
        $bbb = Employer::factory()->create(['employerId' => '0145563001031']);
        Storage::disk('public')->put('employee_files/old.jpg', $this->jpg());
        $e = Employee::factory()->create(['employer_id' => $bbb->id, 'employeeNameEn' => 'AUNG THU MIN', 'employee_id_number' => '6920000085177', 'employee_doc_3' => 'employee_files/old.jpg']);
        $order = ProductionOrder::create(['employer_id' => $bbb->id, 'status' => 'pending', 'type' => 'employer']);
        ProductionItem::create(['production_order_id' => $order->id, 'employee_id' => $e->id, 'status' => 'pending', 'request_number' => '69144400814344']);
        $doc = AiDocJob::create(['user_id' => $this->user->id, 'employer_id' => $bbb->id, 'status' => 'done', 'purpose' => 'update', 'inputs' => [], 'result' => ['files' => [[
            'file' => 'r.pdf', 'pages' => [['page' => 1, 'image' => 'pages/r-1.jpg']],
            'requests' => ['69144400814344' => ['pages' => [1], 'kinds' => ['gov_receipt'], 'employer_tax_ids' => [], 'foreign_ref' => '', 'name' => '', 'total' => 100]]]]]]);
        Storage::disk('local')->put($doc->dir('out/pages/r-1.jpg'), $this->jpg());
        $job = AiUpdateJob::create(['user_id' => $this->user->id, 'employer_id' => $bbb->id, 'kind' => 'docs', 'status' => 'queued', 'ai_doc_job_id' => $doc->id, 'file_name' => 'x', 'options' => ['menu' => 'workflow']]);
        $this->actingAs($this->user)->get(route('ai-updates.show', $job))->assertOk();
        $this->assertSame(['attach'], $job->fresh()->plan['lines'][0]['actions'], 'request no already on the card → attach only');

        // ไม่เลือกแทนที่/เพิ่ม → ไม่แตะไฟล์เดิม
        $this->post(route('ai-updates.apply-docs', $job), ['line' => [['go' => 1, 'attach' => 1, 'slot' => 'employee_doc_3']]]);
        $this->assertSame('employee_files/old.jpg', $e->fresh()->employee_doc_3);
        $this->assertNotEmpty($job->fresh()->result['errors']);

        // เลือก "เพิ่มเข้าไป" → รวมเป็น PDF (ของเดิมอยู่ก่อน)
        $job->update(['status' => 'planned']);
        $this->post(route('ai-updates.apply-docs', $job), ['line' => [['go' => 1, 'attach' => 1, 'slot' => 'employee_doc_3', 'mode' => 'append']]]);
        $this->assertStringEndsWith('.pdf', $e->fresh()->employee_doc_3);
    }

    public function test_people_update_from_their_own_documents(): void
    {
        $er = Employer::factory()->create();
        $a = Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => 'NAING LIN HTUT', 'employeePassport' => null,
            'employee_id_number' => null, 'employeeDob' => '2002-05-16', 'employee_doc_1' => null]);
        $b = Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => 'AUNG KO', 'employeePassport' => 'MK000001']);
        $page = fn ($n, $type, $extra = []) => $extra + ['page' => $n, 'image' => "pages/n-$n.jpg", 'type' => $type, 'source' => 'ai', 'confidence' => 1, 'crops' => []];
        $doc = AiDocJob::create(['user_id' => $this->user->id, 'status' => 'done', 'purpose' => 'update', 'inputs' => [], 'result' => ['files' => [
            ['file' => '1. Mr__NAING_LIN_HTUT.pdf', 'owner' => 'NAING LIN HTUT', 'pages' => [
                $page(1, 'passport', ['source' => 'mrz', 'crops' => [['file' => 'crops/n-1-passport-A4.jpg']],
                    'fields' => ['doc' => 'PJ', 'country' => 'MMR', 'number' => 'MG943954', 'nationality' => 'MMR', 'dob' => '020516', 'sex' => 'M', 'expiry' => '271208', 'surname' => 'NAING LIN HTUT', 'given' => '', 'checks_ok' => true]]),
                $page(2, 'work_permit_card', ['card_fields' => [['kind' => 'work_permit', 'foreign_id' => '6672400253646', 'wp_no' => '2400670025514', 'expiry' => '2027-03-02', 'passport_no' => 'MG943954']]]),
            ]],
            ['file' => '2. Mr__AUNG_KO.pdf', 'owner' => 'AUNG KO', 'pages' => [
                $page(1, 'passport', ['source' => 'mrz', 'fields' => ['doc' => 'PJ', 'country' => 'MMR', 'number' => 'MK000001', 'nationality' => 'MMR', 'dob' => '990101', 'sex' => 'M', 'expiry' => '300101', 'surname' => 'AUNG KO', 'given' => '', 'checks_ok' => true]]),
            ]],
        ]]]);
        foreach (['pages/n-1.jpg', 'pages/n-2.jpg', 'crops/n-1-passport-A4.jpg'] as $f) {
            Storage::disk('local')->put($doc->dir('out/'.$f), $this->jpg());
        }
        $job = AiUpdateJob::create(['user_id' => $this->user->id, 'employer_id' => null, 'kind' => 'people', 'status' => 'queued', 'ai_doc_job_id' => $doc->id, 'file_name' => '2 files']);

        $this->actingAs($this->user)->get(route('ai-updates.show', $job))->assertOk()->assertSee('NAING LIN HTUT');
        $lines = $job->fresh()->plan['lines'];
        $this->assertSame('probable', $lines[0]['level'], 'no number in the system yet — same name only, a person must confirm');
        $this->assertSame($a->id, $lines[0]['employee_id']);
        $this->assertSame('fill', $lines[0]['changes']['employeePassport']['kind']);
        $this->assertSame('certain', $lines[1]['level'], 'passport number matches');

        // ไม่ติ๊ก "ใช่ คนนี้" → ไม่แตะ
        $this->post(route('ai-updates.apply-people', $job), ['line' => [0 => ['pick' => ['employeePassport' => 1]]]]);
        $this->assertNull($a->fresh()->employeePassport);
        $job->update(['status' => 'planned']);
        $this->post(route('ai-updates.apply-people', $job), ['line' => [0 => ['person' => 1, 'pick' => ['employeePassport' => 1, 'employee_id_number' => 1],
            'attach' => ['employee_doc_1' => 1]]]])->assertRedirect();
        $a->refresh();
        $this->assertSame('MG943954', $a->employeePassport);
        $this->assertSame('6672400253646', $a->employee_id_number);
        $this->assertNotEmpty($a->employee_doc_1);
        $this->assertSame('MK000001', $b->fresh()->employeePassport);
    }
}
