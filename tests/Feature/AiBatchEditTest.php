<?php

namespace Tests\Feature;

use App\Models\AiDocJob;
use App\Models\AiRequest;
use App\Models\AiUpdateJob;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\User;
use App\Models\WorkType;
use App\Services\AiAssistant\BatchEdit;
use App\Services\AiAssistant\EmployeeQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** 2026-12-09 — Jarvis ระยะ 1: สั่งแก้ข้อมูลเป็นชุดผ่านแชท → ใบเสนอแก้ไข → คนอนุมัติ */
class AiBatchEditTest extends TestCase
{
    use RefreshDatabase;

    private Employer $bbb;

    private WorkType $change;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        Storage::fake('public');
        Role::findOrCreate('staff');
        foreach (['use-ai-assistant', 'create-employees', 'edit-employees'] as $p) {
            Permission::findOrCreate($p);
        }
        $this->bbb = Employer::factory()->create(['employerNameTh' => 'บริษัท บีบีบีการช่าง จำกัด', 'employerNameEn' => 'BBB WORKS']);
        $this->change = WorkType::create(['name' => 'เปลี่ยนนายจ้าง', 'slug' => 'change-employer', 'order' => 1]);
    }

    private function staff(): User
    {
        $u = User::factory()->create();
        $u->assignRole('staff');
        $u->givePermissionTo(['use-ai-assistant', 'create-employees', 'edit-employees']);

        return $u;
    }

    /** ชุดในฮับที่สร้างลูกจ้างแล้ว */
    private function set(User $u, int $people, int $daysAgo, ?int $workType, array $extra = []): array
    {
        $ids = [];
        for ($i = 0; $i < $people; $i++) {
            $ids['f'.$i.'.pdf'] = Employee::factory()->create(($extra[$i] ?? []) + ['employer_id' => $this->bbb->id, 'startDate' => null])->id;
        }
        $j = AiDocJob::create(['user_id' => $u->id, 'employer_id' => $this->bbb->id, 'status' => 'done', 'purpose' => 'create', 'inputs' => [],
            'options' => array_filter(['destination' => 'workflow', 'work_type_id' => $workType]), 'created_employees' => $ids]);
        $j->forceFill(['created_at' => now()->subDays($daysAgo)])->save();

        return [$j, $ids];
    }

    public function test_reads_dates_and_commands_like_people_type_them(): void
    {
        $today = Carbon::parse('2026-12-09');
        $this->assertSame('2026-12-15', BatchEdit::date('วันที่ 15', $today));
        $this->assertSame('2026-12-15', BatchEdit::date('15/12', $today));
        $this->assertSame('2026-12-15', BatchEdit::date('15/12/2569', $today));
        $this->assertSame('2027-01-05', BatchEdit::date('5 ม.ค. 2570', $today));
        $this->assertSame('2026-12-15', BatchEdit::date('15 ธันวาคม', $today));
        $this->assertNull(BatchEdit::date('ยังไม่รู้', $today));
        $this->assertNull(BatchEdit::date('31/02', $today));

        $c = BatchEdit::parse('ชุดเปลี่ยนนายจ้าง 5 คนที่นำเข้าเมื่อ 3 วันก่อน เริ่มงานวันที่ 15 อัปเดตให้ด้วย');
        $this->assertSame(now()->format('Y-m').'-15', $c['fields']['startDate']);
        $this->assertSame(['days_ago' => 3, 'count' => 5, 'work_type_id' => $this->change->id], array_intersect_key($c['ref'], array_flip(['days_ago', 'count', 'work_type_id'])));
        $this->assertSame('Packing 1', BatchEdit::parse('ชุด #12 ใส่แผนก Packing 1 ให้ด้วย')['fields']['department']);
        $this->assertSame(12, BatchEdit::ref('ชุด #12')['id']);
        // คำถาม ไม่ใช่คำสั่งแก้
        $this->assertNull(BatchEdit::parse('แผนก Packing มีกี่คน'));
        $this->assertNull(BatchEdit::parse('วันเริ่มงานของ AUNG คือวันไหน'));
    }

    public function test_chat_command_makes_a_proposal_and_only_ticked_items_are_saved(): void
    {
        $u = $this->staff();
        [$set, $ids] = $this->set($u, 3, 3, $this->change->id, [2 => ['startDate' => '2026-11-01']]);
        $this->set($u, 2, 0, null);                                  // ชุดอื่นวันนี้ — ต้องไม่ถูกเลือก

        $item = $this->actingAs($u)->postJson(route('ai-assistant.ask'), ['message' => 'ชุดเปลี่ยนนายจ้าง 3 คนเมื่อ 3 วันก่อน เริ่มงานวันที่ 15/12/2026 อัปเดตให้ด้วย'])
            ->assertOk()->json('item');
        $this->assertSame('sent', $item['data']['intake']['status'], 'one set matches → proposal straight away');
        $this->assertSame(0, AiRequest::where('status', 'queued')->count(), 'not sent to the LLM queue');
        $job = AiUpdateJob::firstOrFail();
        $this->assertSame('batch', $job->kind);
        $this->assertSame($set->id, $job->ai_doc_job_id);
        $lines = collect($job->plan['lines'])->keyBy('employee_id');
        $this->assertSame('fill', $lines[$ids['f0.pdf']]['changes']['startDate']['kind']);
        $this->assertSame('conflict', $lines[$ids['f2.pdf']]['changes']['startDate']['kind'], 'already has another date → not ticked');
        $this->assertNull(Employee::find($ids['f0.pdf'])->startDate, 'nothing saved before approval');

        $this->get(route('ai-updates.show', $job))->assertOk()->assertSee('2026-12-15');
        $pick = fn ($id) => collect($job->plan['lines'])->search(fn ($l) => $l['employee_id'] === $id);
        $this->post(route('ai-updates.apply-people', $job), ['line' => [
            $pick($ids['f0.pdf']) => ['pick' => ['startDate' => 1]],
            $pick($ids['f1.pdf']) => ['pick' => ['startDate' => 1]],
        ]])->assertRedirect();
        $this->assertSame('2026-12-15', Employee::find($ids['f0.pdf'])->startDate->format('Y-m-d'));
        $this->assertSame('2026-11-01', Employee::find($ids['f2.pdf'])->startDate->format('Y-m-d'), 'not ticked → unchanged');
        $this->assertSame('done', $job->fresh()->status);
        $this->assertSame($u->id, $job->fresh()->applied_by);
    }

    public function test_unclear_set_asks_which_one_and_typed_set_number_works(): void
    {
        $u = $this->staff();
        [$a] = $this->set($u, 2, 1, null);
        [$b] = $this->set($u, 2, 1, null);
        $item = $this->actingAs($u)->postJson(route('ai-assistant.ask'), ['message' => 'ชุดเมื่อวาน 2 คน ใส่ตำแหน่ง กรรมกร ให้ด้วย'])->assertOk()->json('item');
        $this->assertSame('set_id', $item['data']['intake']['ask']['key']);
        $this->assertCount(2, $item['data']['intake']['ask']['choices']);
        $this->assertSame(0, AiUpdateJob::count());

        $item = $this->postJson(route('ai-assistant.ask'), ['message' => 'ชุด #'.$b->id])->assertOk()->json('item');
        $this->assertSame('sent', $item['data']['intake']['status']);
        $job = AiUpdateJob::firstOrFail();
        $this->assertSame($b->id, $job->ai_doc_job_id);
        $this->assertSame('กรรมกร', $job->plan['lines'][0]['changes']['job_title']['value']);
    }

    public function test_change_employer_creation_asks_start_date_and_skip_is_fine(): void
    {
        $u = $this->staff();
        $pdf = function () {
            $p = tempnam(sys_get_temp_dir(), 'p').'.pdf';
            $f = new \setasign\Fpdi\Fpdi;
            $f->AddPage();
            $f->Output('F', $p);

            return new UploadedFile($p, 'a.pdf', 'application/pdf', null, true);
        };
        $item = $this->actingAs($u)->post(route('ai-assistant.intake'), ['message' => 'สร้างลูกจ้างคนนี้ นายจ้าง BBB WORKS เข้า workflow เปลี่ยนนายจ้าง', 'files' => [$pdf()]],
            ['Accept' => 'application/json'])->json('item');
        $this->assertSame('start_date', $item['data']['intake']['ask']['key']);
        $item = $this->postJson(route('ai-assistant.ask'), ['message' => '15/12/2026'])->assertOk()->json('item');
        $this->assertSame('sent', $item['data']['intake']['status']);
        $this->assertSame('2026-12-15', AiDocJob::latest('id')->first()->options['start_date']);

        $item = $this->post(route('ai-assistant.intake'), ['message' => 'สร้างลูกจ้างคนนี้ นายจ้าง BBB WORKS เข้า workflow เปลี่ยนนายจ้าง', 'files' => [$pdf()]],
            ['Accept' => 'application/json'])->json('item');
        $item = $this->postJson(route('ai-assistant.intake.answer', $item['data']['intake']['id']), ['key' => 'start_date', 'value' => 'skip'])->json('item');
        $this->assertSame('sent', $item['data']['intake']['status'], 'skipping is fine — add it later');

        // บอกมาในคำสั่งเลย → ไม่ถาม
        $item = $this->post(route('ai-assistant.intake'), ['message' => 'สร้างลูกจ้าง นายจ้าง BBB WORKS workflow เปลี่ยนนายจ้าง เริ่มงาน 1/1/2027', 'files' => [$pdf()]],
            ['Accept' => 'application/json'])->json('item');
        $this->assertSame('sent', $item['data']['intake']['status']);
        $this->assertSame('2027-01-01', AiDocJob::latest('id')->first()->options['start_date']);
    }

    public function test_buddhist_era_dates_are_read_and_stored_as_christian_era(): void
    {
        $today = Carbon::parse('2026-12-09');
        $this->assertSame(['2027-02-13'], array_column(BatchEdit::dates('หมดอายุวันที่13เดือน2 2027', $today), 'date'));
        $this->assertSame(['2026-12-11', '2027-12-11'], array_column(BatchEdit::dates('จาก 11 ธ.ค. 2569 เป็น 11/12/2570', $today), 'date'));
        $this->assertSame(['2027-03-31'], array_column(BatchEdit::dates('31/03/2570', $today), 'date'));

        // ทุกช่องทางที่บันทึกลูกจ้าง: ปี พ.ศ. → ค.ศ.
        $e = Employee::factory()->create(['employer_id' => $this->bbb->id, 'startDate' => '2569-12-15', 'workPermitExpiryDate' => '2570-02-13']);
        $this->assertSame('2026-12-15', $e->fresh()->startDate->format('Y-m-d'));
        $this->assertSame('2027-02-13', $e->fresh()->workPermitExpiryDate->format('Y-m-d'));
    }

    public function test_expiry_commands_select_people_by_date_and_propose_the_new_date(): void
    {
        $c = BatchEdit::parse('ลูกจ้างที่ใบอนุญาตหมดอายุ 11/12/2569 ต่ออายุแล้ว เปลี่ยนวันหมดอายุใบอนุญาตเป็น 11/12/2570');
        $this->assertSame(['workPermitExpiryDate' => '2027-12-11'], $c['fields']);
        $this->assertSame(['doc' => 'work_permit', 'expires_on' => '2026-12-11'], $c['query']);
        $c = BatchEdit::parse('ลูกจ้างที่ใบอนุญาตหมดอายุวันที่ 11/12/2026 ต่ออายุอีก 1 ปี อัปเดตให้หน่อยได้ไหม');
        $this->assertSame(['workPermitExpiryDate' => '2027-12-11'], $c['fields'], 'polite request is still a command');
        $this->assertNull(BatchEdit::parse('ลูกจ้างที่ใบอนุญาตหมดอายุวันที่ 13/2/2027 มีใครบ้าง'), 'a list question goes to the assistant');

        $u = $this->staff();
        $due = Employee::factory()->count(2)->create(['employer_id' => $this->bbb->id, 'workPermitExpiryDate' => '2026-12-11']);
        $other = Employee::factory()->create(['employer_id' => $this->bbb->id, 'workPermitExpiryDate' => '2027-02-13']);
        $this->actingAs($u);
        $this->assertSame(1, EmployeeQuery::build(EmployeeQuery::normalize(['doc' => 'work_permit', 'expires_on' => '13/02/2570']))->count(), 'list by exact expiry date');

        $item = $this->postJson(route('ai-assistant.ask'), ['message' => 'ลูกจ้างที่ใบอนุญาตหมดอายุ 11/12/2026 ต่ออายุแล้ว 1 ปี อัปเดตวันหมดอายุให้ด้วย'])->assertOk()->json('item');
        $this->assertSame('sent', $item['data']['intake']['status']);
        $job = AiUpdateJob::firstOrFail();
        $this->assertEqualsCanonicalizing($due->pluck('id')->all(), array_column($job->plan['lines'], 'employee_id'));
        $this->assertSame('conflict', $job->plan['lines'][0]['changes']['workPermitExpiryDate']['kind'], 'replacing a date is never pre-ticked');
        $this->post(route('ai-updates.apply-people', $job), ['line' => [0 => ['pick' => ['workPermitExpiryDate' => 1]]]])->assertRedirect();
        $this->assertSame('2027-12-11', Employee::find($job->plan['lines'][0]['employee_id'])->workPermitExpiryDate->format('Y-m-d'));
        $this->assertSame('2026-12-11', Employee::find($job->plan['lines'][1]['employee_id'])->workPermitExpiryDate->format('Y-m-d'));
        $this->assertSame('2027-02-13', $other->fresh()->workPermitExpiryDate->format('Y-m-d'));

        $item = $this->postJson(route('ai-assistant.ask'), ['message' => 'ลูกจ้างที่วีซ่าหมดอายุ 1/1/2030 เปลี่ยนเป็น 1/1/2031'])->json('item');
        $this->assertSame('cancelled', $item['data']['intake']['status'], 'nobody matches → says so, nothing created');
    }

    public function test_old_buddhist_era_data_can_be_cleaned_with_approval(): void
    {
        $u = $this->staff();
        $e = Employee::factory()->create(['employer_id' => $this->bbb->id]);
        DB::table('employees')->where('id', $e->id)->update(['passportExpiryDate' => '2570-01-05', 'startDate' => '2026-03-01']);
        $item = $this->actingAs($u)->postJson(route('ai-assistant.ask'), ['message' => 'แปลงวันที่ที่เป็น พ.ศ. ในระบบให้เป็น ค.ศ. ให้หน่อย'])->assertOk()->json('item');
        $this->assertSame('sent', $item['data']['intake']['status']);
        $job = AiUpdateJob::firstOrFail();
        $this->assertCount(1, $job->plan['lines']);
        $this->assertSame(['passportExpiryDate'], array_keys($job->plan['lines'][0]['changes']));
        $this->assertSame('fix', $job->plan['lines'][0]['changes']['passportExpiryDate']['kind']);
        $this->assertSame('2570-01-05', DB::table('employees')->where('id', $e->id)->value('passportExpiryDate'), 'not changed before approval');
        $this->post(route('ai-updates.apply-people', $job), ['line' => [0 => ['pick' => ['passportExpiryDate' => 1]]]])->assertRedirect();
        $this->assertSame('2027-01-05', $e->fresh()->passportExpiryDate->format('Y-m-d'));
    }
}
