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

        // ไม่มีสิทธิ์สร้าง/แก้ลูกจ้าง → ยังส่งไฟล์มาให้ดู/เก็บไว้ได้ (2026-12-17) แต่ไม่มีปุ่มงานบันทึก
        $item = $this->actingAs($this->staff(['use-ai-assistant']))->post(route('ai-assistant.intake'), ['files' => [$this->jpg()]], ['Accept' => 'application/json'])->assertOk()->json('item');
        $this->assertSame(['look', 'keep'], collect($item['data']['intake']['ask']['choices'])->pluck('value')->all());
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

    /** 2026-12-10 — "มีในโปรแกรมแล้วหรือยัง" + ไฟล์ → ไม่ถามกลับ · อ่านเสร็จแล้วแชทตอบผลเอง */
    public function test_check_exists_answers_in_chat_without_asking_back(): void
    {
        $u = $this->staff();
        $e = \App\Models\Employee::factory()->create(['employer_id' => $this->aaa->id, 'employeeNameEn' => 'DAO QUANG HUAN', 'employeePassport' => 'C1234567']);
        $item = $this->actingAs($u)->post(route('ai-assistant.intake'), [
            'message' => 'ลูกจ้างรายนี้มีอยู่ในโปรแกรมแล้วหรือยัง', 'files' => [$this->pdf('6. Mr__DAO_QUANG_HUAN_6063.pdf')],
        ], ['Accept' => 'application/json'])->assertOk()->json('item');
        $this->assertSame('reading', $item['status'], 'no question back — it waits for the reading');
        $job = AiUpdateJob::firstOrFail();
        $this->assertSame('people', $job->kind);

        // ยังอ่านไม่เสร็จ → ยังรอ
        $this->assertSame('reading', $this->getJson(route('ai-assistant.show', $item['id']))->json('item.status'));

        // อ่านเสร็จ (จำลองผลจากเครื่อง AI)
        $job->docJob->update(['status' => 'done', 'result' => ['files' => [['file' => '6. Mr__DAO_QUANG_HUAN_6063.pdf', 'owner' => 'DAO QUANG HUAN', 'pages' => [
            ['page' => 1, 'image' => 'pages/d-1.jpg', 'type' => 'passport', 'source' => 'mrz', 'confidence' => 1, 'crops' => [],
                'fields' => ['doc' => 'P', 'country' => 'VNM', 'number' => 'C1234567', 'nationality' => 'VNM', 'dob' => '900101', 'sex' => 'M', 'expiry' => '300101', 'surname' => 'DAO QUANG HUAN', 'given' => '', 'checks_ok' => true]],
        ]]]]]);
        $done = $this->getJson(route('ai-assistant.state'))->json('items');
        $last = end($done);
        $this->assertSame('done', $last['status']);
        $this->assertStringContainsString('DAO QUANG HUAN', $last['reply']);
        $this->assertStringContainsString('✅', $last['reply']);
        $this->assertSame('C1234567', $e->fresh()->employeePassport, 'nothing changed');

        // ส่งไฟล์มาเฉยๆ ไม่พิมพ์อะไร → ไม่เดาว่าเป็นคำสั่งงาน: ถามก่อนว่าจะให้ดู / ทำงาน / เก็บไว้ (2026-12-17)
        $item = $this->post(route('ai-assistant.intake'), ['message' => '', 'files' => [$this->pdf('x.pdf')]], ['Accept' => 'application/json'])->json('item');
        $this->assertSame('action', $item['data']['intake']['ask']['key']);
        $values = collect($item['data']['intake']['ask']['choices'])->pluck('value')->all();
        $this->assertSame('look', $values[0]);
        $this->assertContains('create', $values);
        $this->assertSame('keep', end($values));
    }

    /** 2026-12-10 — กฎจับคำไม่แน่ใจ → สมอง AI ตีความ (ผ่านประตูเครื่อง AI) → แชททำงานต่อเองในข้อความเดิม */
    public function test_unclear_command_goes_to_the_ai_brain_and_continues(): void
    {
        $key = str_repeat('k', 40);
        config(['services.ai_hub.key' => $key]);
        \Illuminate\Support\Facades\Cache::put(\App\Http\Controllers\AiHubController::SEEN_CHAT_KEY, now()->timestamp, 120);   // เครื่อง AI ออนไลน์
        \Illuminate\Support\Facades\Cache::put(\App\Http\Controllers\AiHubController::ONLINE_CACHE_KEY, now()->timestamp, 120);
        $u = $this->staff();
        $item = $this->actingAs($u)->post(route('ai-assistant.intake'), [
            'message' => 'คนนี้เพิ่งย้ายมาจากบริษัทอื่น ฝากจัดการให้ด้วยนะ', 'files' => [$this->pdf('1. Mr_AUNG.pdf')],
        ], ['Accept' => 'application/json'])->assertOk()->json('item');
        $this->assertSame('queued', $item['status'], 'rules unsure → asks the AI brain, not the user');
        $this->assertArrayNotHasKey('intent_req', $item['data'], 'employer list is not sent to the browser');
        $this->assertSame(0, AiDocJob::count(), 'nothing sent yet');

        $hub = fn ($m, $uri, $d = []) => $this->withHeaders(['X-AI-Hub-Key' => $key])->json($m, '/ai-hub'.$uri, $d);
        $req = $hub('POST', '/claim')->assertOk()->json('request');
        $this->assertSame($item['id'], $req['id']);
        $this->assertSame('คนนี้เพิ่งย้ายมาจากบริษัทอื่น ฝากจัดการให้ด้วยนะ', $req['intent']['text']);
        $this->assertContains('create', collect($req['intent']['choices'])->pluck('value')->all());
        $hub('POST', "/requests/{$req['id']}/reply", ['reply' => 'ย้ายมาใหม่', 'data' => ['intent' => [
            'action' => 'create', 'employer' => 'ทดสอบเอเอ', 'destination' => 'employees', 'reason' => 'ย้ายมาจากบริษัทอื่น = ลูกจ้างใหม่ของนายจ้างนี้', 'evil' => 'x']]])->assertOk();

        $items = $this->actingAs($u)->getJson(route('ai-assistant.state'))->json('items');
        $last = end($items);
        $this->assertSame('done', $last['status']);
        $this->assertSame('sent', $last['data']['intake']['status']);
        $this->assertStringContainsString('💡', $last['reply']);
        $doc = AiDocJob::firstOrFail();
        $this->assertSame('create', $doc->purpose);
        $this->assertSame($this->aaa->id, $doc->employer_id, 'employer name from the AI is checked against real employers');

        // เครื่อง AI ปิด → ใช้ค่าเดาเดิม (ตรวจว่ามีในระบบหรือยัง) ไม่ค้าง
        \Illuminate\Support\Facades\Cache::flush();
        $item = $this->post(route('ai-assistant.intake'), ['message' => 'ฝากด้วย', 'files' => [$this->pdf('y.pdf')]], ['Accept' => 'application/json'])->json('item');
        $this->assertSame('reading', $item['status']);
    }

    /** 2026-12-17 — ส่งไฟล์มาให้ "ดู" ไม่ใช่คำสั่งงาน: เครื่อง AI ดูรูปแล้วตอบ ไม่บันทึกอะไร · ถามต่อ/สั่งงานต่อกับไฟล์เดิมได้ */
    public function test_files_sent_to_look_at_are_not_commands(): void
    {
        $key = str_repeat('k', 40);
        config(['services.ai_hub.key' => $key]);
        $hub = fn ($m, $uri, $d = []) => $this->withHeaders(['X-AI-Hub-Key' => $key])->json($m, '/ai-hub'.$uri, $d);
        $u = $this->staff();

        $item = $this->actingAs($u)->post(route('ai-assistant.intake'), [
            'message' => 'รูปพาสปอร์ตนี้มีอะไรผิดไหม', 'files' => [$this->jpg(), $this->pdf('form.pdf')],
        ], ['Accept' => 'application/json'])->assertOk()->json('item');
        $this->assertSame('queued', $item['status'], 'goes to the AI computer as a question');
        $this->assertSame(0, AiDocJob::count() + AiUpdateJob::count(), 'nothing is sent to the document hub');
        $in = AiChatIntake::firstOrFail();
        $this->assertSame('asking', $in->status, 'files are kept for what comes next');
        $this->assertTrue($in->state['kept']);

        $req = $hub('POST', '/claim')->assertOk()->json('request');
        $this->assertSame('รูปพาสปอร์ตนี้มีอะไรผิดไหม', $req['look']['question']);
        $this->assertSame(['jpg', 'pdf'], collect($req['look']['files'])->pluck('ext')->all());
        $n = $req['look']['files'][0]['n'];
        $hub('GET', "/requests/{$req['id']}/look/{$n}")->assertOk();
        $hub('GET', "/requests/{$req['id']}/look/9")->assertNotFound();
        $hub('POST', "/requests/{$req['id']}/reply", ['reply' => 'วันหมดอายุพาสปอร์ตเลยมาแล้ว'])->assertOk();
        $hub('GET', "/requests/{$req['id']}/look/{$n}")->assertStatus(409);   // งานจบแล้ว โหลดไฟล์ไม่ได้

        $last = collect($this->actingAs($u)->getJson(route('ai-assistant.state'))->json('items'))->last();
        $this->assertSame('done', $last['status']);
        $this->assertSame('asking', $last['data']['intake']['status'], 'buttons to continue with the same files');
        $this->assertNotContains('look', collect($last['data']['intake']['ask']['choices'])->pluck('value')->all());

        // ถามต่อเรื่องไฟล์เดิม (ไม่แนบใหม่) → ดูไฟล์เดิมอีกรอบ
        $item = $this->postJson(route('ai-assistant.ask'), ['message' => 'แล้วชื่อในรูปสะกดถูกไหม'])->assertOk()->json('item');
        $this->assertSame('queued', $item['status']);
        $req = $hub('POST', '/claim')->json('request');
        $this->assertSame('แล้วชื่อในรูปสะกดถูกไหม', $req['look']['question']);
        $hub('POST', "/requests/{$req['id']}/reply", ['reply' => 'สะกดถูกแล้ว'])->assertOk();

        // คำถามทั่วไปที่ไม่เกี่ยวกับไฟล์ → ถามตามปกติ ไม่ไปดูไฟล์
        $item = $this->postJson(route('ai-assistant.ask'), ['message' => 'นายจ้างไหนมีลูกจ้างมากที่สุด'])->assertOk()->json('item');
        $req = $hub('POST', '/claim')->json('request');
        $this->assertNull($req['look']);
        $hub('POST', "/requests/{$req['id']}/reply", ['reply' => 'ok'])->assertOk();

        // แล้วค่อยสั่งงานกับไฟล์เดิม
        $item = $this->postJson(route('ai-assistant.ask'), ['message' => 'งั้นสร้างลูกจ้างใหม่จากไฟล์นี้ นายจ้าง ทดสอบเอเอ คนละคน'])->assertOk()->json('item');
        $this->assertSame('sent', $item['data']['intake']['status']);
        $this->assertSame('create', AiDocJob::firstOrFail()->purpose);
    }

    /** 2026-12-17 — ส่งไว้ใช้ประกอบงานรอบหลัง: รับไว้เฉยๆ ไม่ทำอะไร · เกินเวลาลบทิ้ง */
    public function test_files_kept_for_later_wait_for_a_command(): void
    {
        $key = str_repeat('k', 40);
        config(['services.ai_hub.key' => $key]);
        $u = $this->staff();
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([['Name', 'Passport No'], ['AUNG KO', 'MG111111']]);
        $x = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        (new Xlsx($book))->save($x);
        $item = $this->actingAs($u)->post(route('ai-assistant.intake'), [
            'message' => 'ส่งไว้ใช้ประกอบงานรอบหน้า ยังไม่ต้องทำอะไรนะ', 'files' => [$this->pdf('sample.pdf'), new UploadedFile($x, 'list.xlsx', null, null, true)],
        ], ['Accept' => 'application/json'])->assertOk()->json('item');
        $this->assertSame('done', $item['status']);
        $this->assertStringContainsString('sample.pdf', $item['reply']);
        $this->assertContains('look', collect($item['data']['intake']['ask']['choices'])->pluck('value')->all());
        $this->assertSame(0, AiDocJob::count() + AiUpdateJob::count());

        // กดปุ่ม "ดู" ทีหลัง
        $id = $item['data']['intake']['id'];
        $item = $this->postJson(route('ai-assistant.intake.answer', $id), ['key' => 'action', 'value' => 'look', 'label' => 'ดูไฟล์'])->assertOk()->json('item');
        $this->assertSame('queued', $item['status']);
        $this->assertSame($id, $item['data']['intake']['id']);
        $req = $this->withHeaders(['X-AI-Hub-Key' => $key])->postJson('/ai-hub/claim')->json('request');
        $this->assertSame(['pdf'], collect($req['look']['files'])->pluck('ext')->all());
        $this->assertStringContainsString('MG111111', $req['look']['sheets'][0]['text'], 'Excel is read as text here');

        // เกิน 3 ชั่วโมง → ลบไฟล์ทิ้งตอนส่งไฟล์ครั้งถัดไป
        $in = AiChatIntake::findOrFail($id);
        AiChatIntake::whereKey($id)->update(['updated_at' => now()->subHours(4)]);
        $this->post(route('ai-assistant.intake'), ['message' => 'เก็บไว้ก่อน', 'files' => [$this->pdf('b.pdf')]], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('expired', $in->fresh()->status);
        Storage::disk('local')->assertMissing($in->files[0]['path']);
    }

    public function test_purpose_of_a_message_with_files(): void
    {
        $p = fn ($t) => \App\Services\AiAssistant\ChatIntake::purpose($t);
        $this->assertSame('look', $p('รูปนี้มีอะไรผิดไหม'));
        $this->assertSame('look', $p('ช่วยดูหน่อยว่าเอกสารนี้ถูกต้องไหม'));
        $this->assertSame('look', $p('นี่คือตัวอย่างใบเสร็จที่ถูก'));
        $this->assertSame('look', $p('what is wrong with this?'));
        $this->assertSame('keep', $p('เก็บไว้ก่อน เดี๋ยวสั่ง'));
        $this->assertSame('keep', $p('ส่งไว้ใช้อ้างอิง'));
        $this->assertNull($p(''));
        $this->assertNull($p('สร้างลูกจ้างใหม่ นายจ้าง ABC'));
        // คำสั่งงานชัด ๆ ยังเป็นงานเหมือนเดิม แม้มีคำถาม
        $st = \App\Services\AiAssistant\ChatIntake::parse('ลูกจ้างรายนี้มีในระบบแล้วหรือยัง?', [['ext' => 'pdf']]);
        $this->assertSame('check_exists', $st['action']);
        $st = \App\Services\AiAssistant\ChatIntake::parse('สร้างลูกจ้างใหม่แบบนี้', [['ext' => 'pdf']]);
        $this->assertSame('create', $st['action']);
    }
}
