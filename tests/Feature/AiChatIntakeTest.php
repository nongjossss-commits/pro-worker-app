<?php

namespace Tests\Feature;

use App\Models\AiChatIntake;
use App\Models\AiDocJob;
use App\Models\AiUpdateJob;
use App\Models\Employer;
use App\Models\User;
use App\Models\WorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

/** 2026-12-09 — แชทรับไฟล์: ไฟล์ + คำสั่ง → ถามกลับถ้าไม่ครบ → ส่งงานเข้าฮับเอกสาร */
class AiChatIntakeTest extends TestCase
{
    use RefreshDatabase;

    private Employer $aaa;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        foreach (['super-admin', 'staff'] as $r) {
            Role::findOrCreate($r);
        }
        foreach (['use-ai-assistant', 'create-employees', 'edit-employees'] as $p) {
            Permission::findOrCreate($p);
        }
        $this->aaa = Employer::factory()->create(['employerNameTh' => 'บริษัท ทดสอบเอเอ จำกัด', 'employerNameEn' => 'AAA TEST CO., LTD.']);
        Employer::factory()->create(['employerNameTh' => 'บริษัท บีบีบีการช่าง จำกัด', 'employerNameEn' => 'BBB WORKS']);
    }

    private function staff(array $perms = ['use-ai-assistant', 'create-employees', 'edit-employees']): User
    {
        $u = User::factory()->create();
        $u->assignRole('staff');
        $u->givePermissionTo($perms);

        return $u;
    }

    private function jpg(): UploadedFile
    {
        $im = imagecreatetruecolor(60, 80);
        $p = tempnam(sys_get_temp_dir(), 'j').'.jpg';
        imagejpeg($im, $p);

        return new UploadedFile($p, basename($p), 'image/jpeg', null, true);
    }

    private function pdf(string $name): UploadedFile
    {
        $pdf = new \setasign\Fpdi\Fpdi;
        $pdf->AddPage();
        $p = tempnam(sys_get_temp_dir(), 'p').'.pdf';
        $pdf->Output('F', $p);

        return new UploadedFile($p, $name, 'application/pdf', null, true);
    }

    public function test_clear_command_goes_straight_to_the_hub(): void
    {
        $u = $this->staff();
        $item = $this->actingAs($u)->post(route('ai-assistant.intake'), [
            'message' => 'สร้างลูกจ้าง 2 คนนี้ให้นายจ้าง ทดสอบเอเอ',
            'files' => [$this->pdf('1. Mr__AUNG_KO.pdf'), $this->pdf('2. Miss_MAY.pdf')],
        ], ['Accept' => 'application/json'])->assertOk()->json('item');

        $job = AiDocJob::firstOrFail();
        $this->assertSame('queued', $job->status);
        $this->assertSame('create', $job->purpose);
        $this->assertSame($this->aaa->id, $job->employer_id);
        $this->assertCount(2, $job->inputs);
        $this->assertSame('employees', $job->options['destination']);
        $this->assertSame('sent', $item['data']['intake']['status']);
        $this->assertStringContainsString('/ai-docs/'.$job->id, $item['data']['intake']['links'][0]['url']);
    }

    public function test_unclear_command_asks_back_then_merges_photos_of_one_person(): void
    {
        $u = $this->staff();
        $item = $this->actingAs($u)->post(route('ai-assistant.intake'), [
            'message' => 'สร้างลูกจ้างใหม่', 'files' => [$this->jpg(), $this->jpg(), $this->jpg()],
        ], ['Accept' => 'application/json'])->assertOk()->json('item');
        $this->assertSame('employer_id', $item['data']['intake']['ask']['key'], 'no employer named → ask which');
        $this->assertCount(2, $item['data']['intake']['ask']['select']);
        $this->assertSame(0, AiDocJob::count(), 'nothing is sent while asking');

        $id = $item['data']['intake']['id'];
        $item = $this->postJson(route('ai-assistant.intake.answer', $id), ['key' => 'employer_id', 'value' => $this->aaa->id])->assertOk()->json('item');
        $this->assertSame('grouping', $item['data']['intake']['ask']['key'], '3 photos → are they one person?');
        $item = $this->postJson(route('ai-assistant.intake.answer', $id), ['key' => 'grouping', 'value' => 'one'])->assertOk()->json('item');
        $this->assertSame('sent', $item['data']['intake']['status']);

        $job = AiDocJob::firstOrFail();
        $this->assertCount(1, $job->inputs, 'three photos of one employee become one PDF');
        $this->assertStringEndsWith('.pdf', $job->inputs[0]['path']);
        $this->postJson(route('ai-assistant.intake.answer', $id), ['key' => 'grouping', 'value' => 'one'])->assertStatus(409);
    }

    public function test_receipts_to_workflow_and_excel_update(): void
    {
        $u = $this->staff();
        WorkType::create(['name' => 'เปลี่ยนนายจ้าง', 'slug' => 'change-employer', 'order' => 1]);
        $this->actingAs($u)->post(route('ai-assistant.intake'), [
            'message' => 'ใบเสร็จเปลี่ยนนายจ้าง แนบเข้า workflow นายจ้าง BBB WORKS', 'files' => [$this->pdf('r.pdf')],
        ], ['Accept' => 'application/json'])->assertOk();
        $j = AiUpdateJob::firstOrFail();
        $this->assertSame('docs', $j->kind);
        $this->assertSame('workflow', $j->options['menu']);
        $this->assertSame('update', AiDocJob::firstOrFail()->purpose);

        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([['Name', 'Passport No', 'Tax ID'], ['AUNG KO', 'MG111111', '0991024315152']]);
        $p = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        (new Xlsx($book))->save($p);
        $this->post(route('ai-assistant.intake'), ['message' => 'ของนายจ้าง ทดสอบเอเอ', 'files' => [new UploadedFile($p, 'list.xlsx', null, null, true)]],
            ['Accept' => 'application/json'])->assertOk();
        $x = AiUpdateJob::where('kind', 'excel')->firstOrFail();
        $this->assertSame('mapping', $x->status);
        $this->assertSame($this->aaa->id, $x->employer_id);
    }

    public function test_zip_folders_are_people_and_permissions_count(): void
    {
        $u = $this->staff();
        $z = tempnam(sys_get_temp_dir(), 'z').'.zip';
        $zip = new ZipArchive;
        $zip->open($z, ZipArchive::CREATE);
        foreach (['MR AUNG KO/p1.jpg', 'MR AUNG KO/p2.jpg', 'MISS MAY/p1.jpg', '../evil.jpg', 'notes.txt'] as $n) {
            $zip->addFromString($n, file_get_contents($this->jpg()->getRealPath()));
        }
        $zip->close();
        $this->actingAs($u)->post(route('ai-assistant.intake'), ['message' => 'สร้างลูกจ้างนายจ้าง ทดสอบเอเอ', 'files' => [new UploadedFile($z, 'set.zip', 'application/zip', null, true)]],
            ['Accept' => 'application/json'])->assertOk();
        $names = collect(AiDocJob::firstOrFail()->inputs)->pluck('name')->sort()->values()->all();
        $this->assertSame(['MISS MAY.jpg', 'MR AUNG KO.pdf', 'evil.jpg'], $names, 'one folder = one person; paths cannot climb out');

        $this->actingAs($this->staff(['use-ai-assistant']))->post(route('ai-assistant.intake'), ['files' => [$this->jpg()]], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_update_people_needs_no_employer_and_typed_answer_continues(): void
    {
        $u = $this->staff();
        $item = $this->actingAs($u)->post(route('ai-assistant.intake'), [
            'message' => 'อัพเดทข้อมูลลูกจ้าง 2 รายนี้หน่อย เลขพาสปอร์ตยังไม่ได้กรอก', 'files' => [$this->pdf('1. Miss_SIRAK.pdf'), $this->pdf('6. Mr_DAO.pdf')],
        ], ['Accept' => 'application/json'])->assertOk()->json('item');
        $this->assertSame('sent', $item['data']['intake']['status']);
        $j = AiUpdateJob::firstOrFail();
        $this->assertSame('people', $j->kind);
        $this->assertNull($j->employer_id);

        // พิมพ์ตอบแทนการกดปุ่ม
        $item = $this->post(route('ai-assistant.intake'), ['message' => 'สร้างลูกจ้างใหม่', 'files' => [$this->pdf('x.pdf')]], ['Accept' => 'application/json'])->json('item');
        $this->assertSame('employer_id', $item['data']['intake']['ask']['key']);
        $item = $this->postJson(route('ai-assistant.ask'), ['message' => 'นายจ้าง ทดสอบเอเอ'])->assertOk()->json('item');
        $this->assertSame('sent', $item['data']['intake']['status']);
        $this->assertSame($this->aaa->id, AiDocJob::where('purpose', 'create')->firstOrFail()->employer_id);
    }
}
