<?php

namespace Tests\Feature;

use App\Models\AiDocJob;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\User;
use App\Services\AiAssistant\DocDraft;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-12-09 — ผู้ช่วย AI: สร้างลูกจ้างจากเอกสาร
 * อัปโหลด → เครื่อง AI รับงาน/ส่งผล (ai-hub) → การ์ดร่าง → คนยืนยัน → สร้างผ่าน EmployeeController::store
 */
class AiDocTest extends TestCase
{
    use RefreshDatabase;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['super-admin', 'admin', 'staff', 'employer'] as $r) {
            Role::findOrCreate($r);
        }
        foreach (['use-ai-assistant', 'create-employees', 'view-employees'] as $p) {
            Permission::findOrCreate($p);
        }
        $this->key = str_repeat('k', 40);
        config(['services.ai_hub.key' => $this->key]);
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
        Storage::fake('local');
        Storage::fake('public');
        $this->withoutVite();
    }

    private function upload(int $job, string $path, string $body)
    {
        return $this->call('POST', "/ai-hub/doc-jobs/{$job}/output?path=".urlencode($path), [], [], [],
            ['CONTENT_TYPE' => 'application/octet-stream', 'HTTP_X_AI_HUB_KEY' => $this->key, 'HTTP_ACCEPT' => 'application/json'], $body);
    }

    private function staff(bool $create = true): User
    {
        $u = User::factory()->create();
        $u->assignRole('staff');
        $u->givePermissionTo('use-ai-assistant');
        if ($create) {
            $u->givePermissionTo('create-employees');
        }

        return $u;
    }

    private function hub(string $method, string $uri, array $data = [])
    {
        return $this->withHeaders(['X-AI-Hub-Key' => $this->key])->json($method, '/ai-hub'.$uri, $data);
    }

    private function jpeg(): string
    {
        $im = imagecreatetruecolor(40, 30);
        ob_start();
        imagejpeg($im);

        return ob_get_clean();
    }

    /** ผลจำลองจากเครื่อง AI: พาสปอร์ตเมียนมา (MRZ) + หน้าวีซ่า + ใบเสร็จ + บัตรหน้า-หลัง + หน้าที่ไม่รู้จัก */
    private function fakeResult(): array
    {
        return ['files' => [[
            'file' => '1. Mr__NAING_LIN_HTUT_1234.pdf', 'owner' => 'NAING LIN HTUT', 'title' => 'Mr.',
            'card_sheets' => [['type' => 'work_permit_card', 'file' => 'crops/k-work_permit_card-1-A4.jpg', 'pages' => [4]]],
            'pages' => [
                ['page' => 1, 'image' => 'pages/k-1.jpg', 'thumb' => 'pages/k-1-t.jpg', 'type' => 'passport', 'source' => 'mrz', 'confidence' => 0.99, 'owner_match' => 1.0,
                    'crops' => [['file' => 'crops/k-1-passport-A4.jpg'], ['file' => 'crops/k-1-photo.jpg', 'how' => 'photo', 'sharp' => 'crops/k-1-photo-sharp.jpg']],
                    'fields' => ['doc' => 'PJ', 'country' => 'MMR', 'number' => 'MG943954', 'nationality' => 'MMR', 'dob' => '020516', 'sex' => 'M', 'expiry' => '271208', 'surname' => 'NAING LIN HTUT', 'given' => '', 'checks_ok' => true]],
                ['page' => 2, 'image' => 'pages/k-2.jpg', 'type' => 'visa', 'source' => 'ai', 'confidence' => 0.95, 'crops' => []],
                ['page' => 3, 'image' => 'pages/k-3.jpg', 'type' => 'receipt', 'source' => 'ai', 'confidence' => 1, 'crops' => []],
                ['page' => 4, 'image' => 'pages/k-4.jpg', 'type' => 'work_permit_card', 'source' => 'ai', 'confidence' => 1, 'crops' => [['file' => 'crops/k-4-card1.png']],
                    'card_fields' => [['kind' => 'work_permit', 'foreign_id' => '6672400253646', 'wp_no' => '2400670025514', 'expiry' => '2027-03-02', 'passport_no' => 'MG943954']]],
                ['page' => 5, 'image' => 'pages/k-5.jpg', 'type' => 'other', 'source' => 'ai', 'confidence' => 0.3, 'crops' => [], 'sig' => 'SIG-FORM-X',
                    'ocr' => ['ใบรับคำขอ', 'Name: NAING LIN HTUT', 'Department of Employment form 12/345']],
                ['page' => 6, 'image' => 'pages/k-6.jpg', 'type' => 'visa', 'source' => 'mrz', 'confidence' => 0.99, 'crops' => [],
                    'warning' => 'ชื่อในเอกสาร (PHOTHISANE) ไม่ตรงกับเจ้าของไฟล์', 'fields' => ['expiry' => '240918']],
            ],
        ]]];
    }

    /** อัปโหลด + เครื่อง AI ทำงานจนเสร็จ */
    private function readyJob(User $u, Employer $emp): AiDocJob
    {
        $this->actingAs($u)->post(route('ai-docs.store'), [
            'employer_id' => $emp->id,
            'files' => [UploadedFile::fake()->create('1. Mr__NAING_LIN_HTUT_1234.pdf', 100, 'application/pdf')],
        ])->assertRedirect();
        $job = AiDocJob::latest('id')->first();
        $this->assertSame('queued', $job->status);

        $claim = $this->hub('POST', '/doc-jobs/claim')->assertOk()->json('job');
        $this->assertSame($job->id, $claim['id']);
        $this->assertSame('1. Mr__NAING_LIN_HTUT_1234.pdf', $claim['files'][0]['name']);
        $this->withHeaders(['X-AI-Hub-Key' => $this->key])->get("/ai-hub/doc-jobs/{$job->id}/input/0")->assertOk();

        foreach (['pages/k-1.jpg', 'pages/k-1-t.jpg', 'pages/k-2.jpg', 'pages/k-3.jpg', 'pages/k-4.jpg', 'pages/k-5.jpg', 'pages/k-6.jpg', 'crops/k-1-passport-A4.jpg', 'crops/k-1-photo.jpg', 'crops/k-1-photo-sharp.jpg', 'crops/k-work_permit_card-1-A4.jpg'] as $p) {
            $this->upload($job->id, $p, $this->jpeg())->assertOk();
        }
        $this->hub('POST', "/doc-jobs/{$job->id}/result", ['result' => $this->fakeResult()])->assertOk();

        return $job->fresh();
    }

    public function test_hub_door_needs_key_and_working_job(): void
    {
        $this->json('POST', '/ai-hub/doc-jobs/claim')->assertNotFound();
        $u = $this->staff();
        $job = AiDocJob::create(['user_id' => $u->id, 'status' => 'queued', 'inputs' => []]);
        // ยังไม่ได้รับงาน → ส่งผลไม่ได้
        $this->hub('POST', "/doc-jobs/{$job->id}/result", ['result' => ['files' => []]])->assertStatus(409);
        // path แปลกๆ ถูกปฏิเสธ
        $this->hub('POST', '/doc-jobs/claim')->assertOk();
        $this->upload($job->id, '../../.env', $this->jpeg())->assertStatus(422);
        $this->upload($job->id, 'pages/x.jpg', 'not an image')->assertStatus(422);
    }

    public function test_needs_ai_and_create_permissions(): void
    {
        $this->actingAs($this->staff(create: false))->get(route('ai-docs.index'))->assertForbidden();
        $this->actingAs($this->staff())->get(route('ai-docs.index'))->assertOk()->assertSee('ai-docs', false);
    }

    public function test_draft_reads_mrz_and_suggests_slots(): void
    {
        $d = DocDraft::build($this->fakeResult()['files'][0]);
        $this->assertSame('NAING LIN HTUT', $d['fields']['employeeNameEn']);
        $this->assertSame('MG943954', $d['fields']['employeePassport']);
        $this->assertSame('เมียนมา', $d['fields']['employeeNationality']);
        $this->assertSame('PJ', $d['fields']['passportType']);
        $this->assertSame('2002-05-16', $d['fields']['employeeDob']);
        $this->assertSame('2027-12-08', $d['fields']['passportExpiryDate']);
        $this->assertSame('นาย', $d['fields']['employeeTitleTh']);
        $this->assertNull($d['fields']['visaExpiryDate'], 'visa of someone else must not be used');
        // บัตรใบอนุญาตทำงาน: เลขพาสปอร์ตบนบัตรตรงกับ MRZ → ไม่ต้องไฮไลต์
        $this->assertSame('2400670025514', $d['fields']['employeeWorkPermit']);
        $this->assertSame('2027-03-02', $d['fields']['workPermitExpiryDate']);
        $this->assertSame('6672400253646', $d['fields']['employee_id_number']);
        $this->assertNotContains('employeeWorkPermit', $d['unsure']);
        $this->assertSame(['crops/k-1-passport-A4.jpg'], $d['slots']['employee_doc_1']);
        $this->assertSame('crops/k-1-photo.jpg', $d['photo']);
        $this->assertSame(['pages/k-2.jpg'], $d['slots']['employee_doc_2']);
        $this->assertSame(['pages/k-3.jpg'], $d['slots']['employee_doc_3']);
        $this->assertContains('crops/k-work_permit_card-1-A4.jpg', $d['slots']['employee_doc_4']);
        $loose = array_column($d['loose'], 'image');
        $this->assertContains('pages/k-5.jpg', $loose);
        $this->assertContains('pages/k-6.jpg', $loose, 'someone else\'s page goes to the pile');
        // เวียดนาม: นามสกุลขึ้นก่อน
        $vn = DocDraft::build(['owner' => '', 'pages' => [['page' => 1, 'image' => 'pages/a.jpg', 'type' => 'passport', 'source' => 'mrz', 'owner_match' => null,
            'fields' => ['country' => 'VNM', 'nationality' => 'VNM', 'number' => 'C1', 'surname' => 'DAO', 'given' => 'QUANG HUAN', 'sex' => 'M', 'checks_ok' => true]]]]);
        $this->assertSame('DAO QUANG HUAN', $vn['fields']['employeeNameEn']);
    }

    public function test_review_page_and_confirm_creates_employee_with_files(): void
    {
        $u = $this->staff();
        $emp = Employer::factory()->create();
        $job = $this->readyJob($u, $emp);
        $this->assertSame('done', $job->status);

        $this->actingAs($u)->get(route('ai-docs.show', $job))->assertOk()->assertSee('MG943954')->assertSee('NAING LIN HTUT');
        $this->actingAs($u)->get(route('ai-docs.file', [$job, 'pages/k-1-t.jpg']))->assertOk();
        // ฮับ (2026-12-09): เพื่อนในทีมที่มีสิทธิ์เปิดช่วยตรวจได้ · คนไม่มีสิทธิ์สร้างลูกจ้างเปิดไม่ได้
        $this->actingAs($this->staff())->get(route('ai-docs.show', $job))->assertOk();
        $this->actingAs($this->staff(create: false))->get(route('ai-docs.show', $job))->assertForbidden();

        $d = DocDraft::build($job->result['files'][0]);
        $slots = $d['slots'];
        $slots['employee_doc_2'][] = 'pages/k-5.jpg'; // คนย้ายหน้าที่ไม่รู้จักไปช่องวีซ่า → 2 รูป = PDF
        $res = $this->actingAs($u)->postJson(route('ai-docs.confirm', $job), [
            'file' => $d['file'] ?? '1. Mr__NAING_LIN_HTUT_1234.pdf', 'employer_id' => $emp->id,
            'fields' => ['employeeDob' => '1990-01-02'] + $d['fields'], 'slots' => $slots, 'photo' => $d['photo_sharp'], // คนเลือกรูปที่การ์ดจอทำให้ชัด
        ])->assertOk()->json();

        // ความแม่นของ AI: เก็บผลเทียบทีละช่องไว้ตอนยืนยัน (คนแก้วันเกิด)
        $check = $job->fresh()->approvals['1. Mr__NAING_LIN_HTUT_1234.pdf']['check'];
        $this->assertSame('same', $check['employeePassport']);
        $this->assertContains($check['employeeDob'], ['fixed', 'missed']);

        $e = Employee::find($res['employee_id']);
        $this->assertSame('NAING LIN HTUT', $e->employeeNameEn);
        $this->assertSame('MG943954', $e->employeePassport);
        $this->assertSame($emp->id, (int) $e->employer_id);
        $this->assertSame('2400670025514', $e->employeeWorkPermit);
        $this->assertStringEndsWith('.jpg', $e->employee_doc_1);
        $this->assertNotEmpty($e->employeePhoto);
        Storage::disk('public')->assertExists($e->employeePhoto);
        $this->assertStringEndsWith('.pdf', $e->employee_doc_2);
        Storage::disk('public')->assertExists($e->employee_doc_1);
        Storage::disk('public')->assertExists($e->employee_doc_2);
        $this->assertSame($e->id, $job->fresh()->created_employees['1. Mr__NAING_LIN_HTUT_1234.pdf']);

        // คนย้ายหน้า 5 จาก "ยังไม่ได้แนบ" ไปช่องวีซ่า → ระบบจำเป็นบทเรียน แล้วส่งให้เครื่อง AI งานถัดไป
        $this->assertDatabaseHas('ai_doc_lessons', ['sig' => 'SIG-FORM-X', 'slot' => 'employee_doc_2', 'ai_type' => 'other']);
        $this->assertSame(1, \App\Models\AiDocLesson::count(), 'pages left where the AI put them teach nothing');
        AiDocJob::create(['user_id' => $u->id, 'status' => 'queued', 'inputs' => [['name' => 'x.pdf', 'path' => 'x', 'size' => 1]]]);
        $lessons = $this->hub('POST', '/doc-jobs/claim')->assertOk()->json('job.lessons');
        // + ชนิดที่ AI เดา และคำบนหน้า (ชื่อเจ้าของและตัวเลขถูกตัดออก) — 2026-12-21
        $this->assertSame([['sig' => 'SIG-FORM-X', 'slot' => 'employee_doc_2', 'ai_type' => 'other', 'words' => 'ใบรับคำขอ name department employment form']], $lessons);
        $this->assertDatabaseHas('ai_doc_lessons', ['sig' => 'SIG-FORM-X', 'from_slot' => 'loose']);
        // หน้าที่ระบบจำได้ → วางตามที่คนเคยจัด
        $f = $this->fakeResult()['files'][0];
        $f['pages'][4]['learned_slot'] = 'employee_doc_9';
        $this->assertContains('pages/k-5.jpg', DocDraft::build($f)['slots']['employee_doc_9']);

        // ยืนยันซ้ำไม่ได้
        $this->actingAs($u)->postJson(route('ai-docs.confirm', $job), [
            'file' => '1. Mr__NAING_LIN_HTUT_1234.pdf', 'employer_id' => $emp->id, 'fields' => $d['fields'],
        ])->assertStatus(409);
    }

    public function test_duplicate_passport_asks_first_and_validation_errors_come_back(): void
    {
        $u = $this->staff();
        $emp = Employer::factory()->create();
        // created long ago (a person saved a few minutes earlier is "already saved", not a duplicate to confirm — EmployeeCreateGuard)
        Employee::factory()->create(['employer_id' => $emp->id, 'employeePassport' => 'MG943954', 'employeeNameEn' => 'OLD ONE', 'created_at' => now()->subDay()]);
        $job = $this->readyJob($u, $emp);
        $fields = DocDraft::build($job->result['files'][0])['fields'];
        $file = '1. Mr__NAING_LIN_HTUT_1234.pdf';

        $this->actingAs($u)->postJson(route('ai-docs.confirm', $job), ['file' => $file, 'employer_id' => $emp->id, 'fields' => $fields])
            ->assertStatus(409)->assertJson(['duplicate' => true]);
        // ชื่อว่าง → ข้อความจากการตรวจข้อมูลเดิมของฟอร์ม
        $this->actingAs($u)->postJson(route('ai-docs.confirm', $job), ['file' => $file, 'employer_id' => $emp->id, 'fields' => ['employeeNameEn' => ''] + $fields, 'force' => true])
            ->assertStatus(422);
        $this->actingAs($u)->postJson(route('ai-docs.confirm', $job), ['file' => $file, 'employer_id' => $emp->id, 'fields' => $fields, 'force' => true])
            ->assertOk();
        $this->assertSame(2, Employee::where('employeePassport', 'MG943954')->count());
    }

    public function test_hub_team_approves_records_who_and_moves_to_approved(): void
    {
        $a = $this->staff();
        $a->forceFill(['name' => 'Importer A'])->save();
        $b = $this->staff();
        $b->forceFill(['name' => 'Helper B'])->save();
        $emp = Employer::factory()->create();
        $job = $this->readyJob($a, $emp);

        $this->assertSame(1, \App\Services\AiAssistant\DocsHub::pendingCount($b), 'the waiting set counts for the whole team');
        $this->actingAs($b)->get(route('ai-docs.index'))->assertOk()->assertSee('#'.$job->id)->assertSee('Importer A');

        $d = DocDraft::build($job->result['files'][0]);
        $this->actingAs($b)->postJson(route('ai-docs.confirm', $job), [
            'file' => '1. Mr__NAING_LIN_HTUT_1234.pdf', 'employer_id' => $emp->id, 'fields' => $d['fields'], 'slots' => $d['slots'],
        ])->assertOk();
        $job->refresh();
        $this->assertSame($b->id, $job->approvals['1. Mr__NAING_LIN_HTUT_1234.pdf']['by']);
        $this->assertSame($b->id, $job->closed_by, 'every file created → the set closes by itself');

        // อีกชุดที่สร้างไม่ครบ → กด "ปิดชุด" ได้
        $job2 = $this->readyJob($a, $emp);
        $this->actingAs($b)->post(route('ai-docs.close', $job2))->assertRedirect();
        $this->assertSame($b->id, $job2->fresh()->closed_by);
        \Illuminate\Support\Facades\Cache::flush();
        $this->assertSame(0, \App\Services\AiAssistant\DocsHub::pendingCount($a));
        $this->actingAs($a)->get(route('ai-docs.index', ['tab' => 'done']))->assertOk()->assertSee('Helper B');
        $this->actingAs($a)->get(route('ai-docs.index', ['tab' => 'pending']))->assertDontSee('#'.$job->id.' ', false);

        // ลบได้เฉพาะคนนำเข้า
        $this->actingAs($b)->delete(route('ai-docs.destroy', $job))->assertForbidden();
    }

    public function test_confirm_creates_into_workflow_or_resolution_tab(): void
    {
        $u = $this->staff();
        $u->givePermissionTo(Permission::findOrCreate('edit-employees'));
        $emp = Employer::factory()->create();
        $wt = \App\Models\WorkType::create(['name' => 'เปลี่ยนนายจ้าง', 'slug' => 'change_employer', 'order' => 1]);
        $job = $this->readyJob($u, $emp);
        $d = DocDraft::build($job->result['files'][0]);
        $post = ['file' => '1. Mr__NAING_LIN_HTUT_1234.pdf', 'employer_id' => $emp->id, 'fields' => $d['fields'], 'slots' => $d['slots']];

        $this->actingAs($u)->postJson(route('ai-docs.confirm', $job), $post + ['destination' => 'workflow'])->assertStatus(422);   // ต้องเลือกประเภทงาน
        $res = $this->actingAs($u)->postJson(route('ai-docs.confirm', $job), $post + ['destination' => 'workflow', 'work_type_id' => $wt->id])->assertOk()->json();
        $this->assertNull($res['warning']);
        $item = \App\Models\ProductionItem::where('employee_id', $res['employee_id'])->with('order')->firstOrFail();
        $this->assertSame($wt->id, (int) $item->order->work_type_id);
        $this->assertSame($emp->id, (int) $item->order->employer_id);
        $this->assertNotSame('pre_production', $item->order->status);
        $this->assertSame('workflow', $job->fresh()->approvals['1. Mr__NAING_LIN_HTUT_1234.pdf']['destination']);

        $tab = \App\Models\ResolutionTab::create(['name' => 'มติ ทดสอบ', 'type' => 'registration', 'slug' => 'reg-ai']);
        $this->travel(11)->minutes();   // same documents again later (within 10 minutes it is "already saved" — EmployeeCreateGuard)
        $job2 = $this->readyJob($u, $emp);
        $post['fields']['employeePassport'] = 'MG000002';
        $res = $this->actingAs($u)->postJson(route('ai-docs.confirm', $job2), $post + ['destination' => 'registration', 'tab_id' => $tab->id])->assertOk()->json();
        $e = Employee::findOrFail($res['employee_id']);
        $this->assertSame($tab->id, (int) $e->resolution_tab_id);
        $this->assertSame('registration_pending', $e->status);
    }

    public function test_more_fields_filled_from_documents_and_saved(): void
    {
        $f = $this->fakeResult()['files'][0];
        $f['pages'][] = ['page' => 9, 'type' => 'request_receipt', 'image' => 'pages/k-6.jpg', 'gov' => ['request_no' => '69125300235853', 'foreign_ref' => 'RA17609279281391657']];
        $d = DocDraft::build($f);
        $this->assertSame('RA17609279281391657', $d['fields']['name_list_number']);
        $this->assertArrayHasKey('department', $d['fields']);

        $u = $this->staff();
        $emp = Employer::factory()->create();
        $job = $this->readyJob($u, $emp);
        $d = DocDraft::build($job->result['files'][0]);
        $fields = array_merge($d['fields'], ['department' => 'Packing 2', 'startDate' => '2026-12-01', 'name_list_number' => 'RA17609279281391657', 'employeePassword' => 'x']);
        $res = $this->actingAs($u)->postJson(route('ai-docs.confirm', $job), [
            'file' => '1. Mr__NAING_LIN_HTUT_1234.pdf', 'employer_id' => $emp->id, 'fields' => $fields, 'slots' => $d['slots'],
        ])->assertOk()->json();
        $e = Employee::findOrFail($res['employee_id']);
        $this->assertSame('Packing 2', $e->department);
        $this->assertSame('2026-12-01', substr((string) $e->startDate, 0, 10));
        $this->assertSame('RA17609279281391657', $e->name_list_number);
        $this->assertEmpty($e->password ?? null, 'fields outside the list are ignored');
    }

    /** จดจำการพิมพ์ (2026-12-21): ค่าที่คนพิมพ์เองในช่องที่ซ้ำได้ → ครั้งหน้าให้เลือก · ช่องเฉพาะตัวคนไม่จำ */
    public function test_typed_values_are_remembered_and_offered_next_time(): void
    {
        $u = $this->staff();
        $emp = Employer::factory()->create();
        $job = $this->readyJob($u, $emp);
        $d = DocDraft::build($job->result['files'][0]);
        $this->actingAs($u)->postJson(route('ai-docs.confirm', $job), [
            'file' => '1. Mr__NAING_LIN_HTUT_1234.pdf', 'employer_id' => $emp->id, 'slots' => $d['slots'],
            'fields' => ['visaType' => 'Non-LA', 'visaExpiryDate' => '2027-02-13', 'father_name' => 'U MYINT'] + $d['fields'],
        ])->assertOk();

        $this->assertDatabaseHas('ai_typed_values', ['field' => 'visaType', 'value' => 'Non-LA', 'uses' => 1]);
        $this->assertDatabaseHas('ai_typed_values', ['field' => 'visaExpiryDate', 'value' => '2027-02-13']);
        $this->assertDatabaseMissing('ai_typed_values', ['field' => 'father_name']);            // เฉพาะตัวคน ไม่จำ
        $this->assertDatabaseMissing('ai_typed_values', ['field' => 'employeePassport']);       // AI อ่านได้เอง + เฉพาะตัวคน

        $job2 = $this->readyJob($u, $emp);
        $this->actingAs($u)->get(route('ai-docs.show', $job2))->assertOk()->assertSee('Non-LA')->assertSee('typedPicker', false);

        $this->actingAs($u)->postJson(route('ai-docs.typed.forget'), ['field' => 'visaType', 'value' => 'Non-LA'])->assertOk()->assertJson(['ok' => true]);
        $this->assertDatabaseMissing('ai_typed_values', ['field' => 'visaType']);
        $this->actingAs($u)->postJson(route('ai-docs.typed.forget'), ['field' => 'employeePassport', 'value' => 'X'])->assertStatus(422);
    }

    /** บทเรียนเก่าที่ยังไม่มีคำบนหน้า → เติมจากผลการอ่านเดิม (ตัดชื่อลูกจ้างที่สร้างจากไฟล์นั้น) */
    public function test_old_lessons_get_words_from_the_stored_job(): void
    {
        $u = $this->staff();
        $emp = Employer::factory()->create();
        $job = $this->readyJob($u, $emp);
        $e = Employee::factory()->create(['employeeNameEn' => 'NAING LIN HTUT']);
        $job->update(['created_employees' => ['1. Mr__NAING_LIN_HTUT_1234.pdf' => $e->id]]);
        $l = \App\Models\AiDocLesson::create(['sig' => 'SIG-FORM-X', 'slot' => 'employee_doc_2', 'ai_type' => 'other', 'ai_doc_job_id' => $job->id]);

        $this->assertSame(1, \App\Services\AiAssistant\AiFieldLearn::backfillLessons());
        $l->refresh();
        $this->assertSame('ใบรับคำขอ name department employment form', $l->words);
        $this->assertSame('loose', $l->from_slot);
    }
}
