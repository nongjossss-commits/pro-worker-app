<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\AiKnowledge;
use App\Models\AiQuestion;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\User;
use App\Services\AiAssistant\AiApply;
use App\Services\AiAssistant\AiObserver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** 2026-12-10 — Jarvis ระยะ 3–4: AI สังเกตการใช้งาน → ตั้งคำถาม → ทีมตอบ → สมุดความรู้ */
class AiLearningTest extends TestCase
{
    use RefreshDatabase;

    private User $u;

    private Employer $er;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Role::findOrCreate('staff');
        foreach (['use-ai-assistant', 'create-employees', 'edit-employees'] as $p) {
            Permission::findOrCreate($p);
        }
        $this->u = User::factory()->create();
        $this->u->assignRole('staff');
        $this->u->givePermissionTo(['use-ai-assistant', 'create-employees', 'edit-employees']);
        $this->er = Employer::factory()->create();
    }

    public function test_ai_saves_are_marked_and_human_corrections_become_a_question(): void
    {
        $this->actingAs($this->u);
        $people = Employee::factory()->count(2)->create(['employer_id' => $this->er->id, 'employeeNameTh' => null]);
        foreach ($people as $e) {
            AiApply::run(fn () => $e->update(['employeeNameTh' => 'สิรัก นเหบ']));      // AI เติม (คนอนุมัติ)
        }
        $this->assertSame('ai', ActivityLog::where('subject_id', $people[0]->id)->where('action', 'update')->latest('id')->first()->properties['via']);
        foreach ($people as $e) {
            $e->update(['employeeNameTh' => 'สิรัก เญบ']);                               // คนแก้ทีหลัง
        }
        $this->assertArrayNotHasKey('via', ActivityLog::where('subject_id', $people[0]->id)->latest('id')->first()->properties);

        $r = AiObserver::run();
        $this->assertSame(2, $r['corrections']);
        $q = AiQuestion::where('fingerprint', 'correction:employeeNameTh')->firstOrFail();
        $this->assertSame('correction', $q->kind);
        $this->assertSame(2, $q->seen_count);
        $this->assertStringContainsString('สิรัก นเหบ', $q->body);
        $this->assertSame(0, AiObserver::run()['questions'], 'same thing is not asked twice');
    }

    public function test_pattern_and_contradiction_questions(): void
    {
        $this->actingAs($this->u);
        foreach (Employee::factory()->count(5)->create(['employer_id' => $this->er->id]) as $i => $e) {
            $e->update(['visaType' => 'NON-LA '.$i, 'visaExpiryDate' => '2028-01-0'.($i + 1)]);   // แก้คู่กันทุกครั้ง
        }
        $odd = Employee::factory()->create(['employer_id' => $this->er->id]);
        $odd->update(['workPermitExpiryDate' => '2027-02-12']);                                  // ใกล้กลุ่ม 13/02/2027 แต่ไม่ตรง
        AiObserver::run();
        $this->assertTrue(AiQuestion::where('kind', 'pattern')->where('fingerprint', 'like', 'pattern:visaExpiryDate>visaType')->exists()
            || AiQuestion::where('fingerprint', 'pattern:visaType>visaExpiryDate')->exists());
        $c = AiQuestion::where('fingerprint', 'contradiction:workPermitExpiryDate:2027-02-13')->firstOrFail();
        $this->assertStringContainsString('13/02/2027', $c->body);
        $this->assertStringContainsString('12/02/2027', $c->body);
    }

    public function test_team_answers_become_knowledge_that_the_ai_reads(): void
    {
        $this->actingAs($this->u);
        $q = AiQuestion::create(['kind' => 'contradiction', 'fingerprint' => 'x', 'title' => 'วันหมดอายุไม่ตรงกลุ่ม', 'body' => '…', 'status' => 'open']);
        $this->get(route('ai-learning.index'))->assertOk()->assertSee('วันหมดอายุไม่ตรงกลุ่ม');
        $this->post(route('ai-learning.answer', $q), ['answer' => 'ถ้าบัตรเขียนมาตรา 59 MOU วันหมดอายุไม่ต้องตรงกลุ่ม', 'remember' => 1])->assertRedirect();
        $this->assertSame('answered', $q->fresh()->status);
        $this->assertSame($this->u->id, $q->fresh()->answered_by);
        $this->assertStringContainsString('มาตรา 59 MOU', AiKnowledge::forPrompt()[0]);

        $q2 = AiQuestion::create(['kind' => 'pattern', 'fingerprint' => 'y', 'title' => 't', 'body' => 'b', 'status' => 'open']);
        $this->post(route('ai-learning.dismiss', $q2))->assertRedirect();
        $this->assertSame('dismissed', $q2->fresh()->status);

        // สอนผ่านแชท
        $item = $this->postJson(route('ai-assistant.ask'), ['message' => 'จำไว้ว่า กลุ่มมติหมดอายุพร้อมกันทั้งกลุ่ม'])->assertOk()->json('item');
        $this->assertSame('done', $item['status']);
        $this->assertSame('chat', AiKnowledge::latest('id')->first()->source);
        $this->get(route('ai-learning.index', ['tab' => 'knowledge']))->assertOk()->assertSee('กลุ่มมติหมดอายุพร้อมกันทั้งกลุ่ม');
        $this->get(route('ai-learning.index', ['tab' => 'week']))->assertOk();

        $k = AiKnowledge::latest('id')->first();
        $this->post(route('ai-learning.knowledge.toggle', $k));
        $this->assertNotContains('กลุ่มมติหมดอายุพร้อมกันทั้งกลุ่ม', AiKnowledge::forPrompt(), 'turned off = AI no longer uses it');
    }

    public function test_approving_ai_work_marks_history_as_ai(): void
    {
        $this->actingAs($this->u);
        $e = Employee::factory()->create(['employer_id' => $this->er->id, 'startDate' => null]);
        $job = \App\Models\AiUpdateJob::create(['user_id' => $this->u->id, 'kind' => 'batch', 'status' => 'planned', 'file_name' => 'x', 'options' => [],
            'plan' => ['lines' => [['file' => 'x', 'name' => 'x', 'level' => 'certain', 'employee_id' => $e->id, 'evidence' => [], 'candidates' => [], 'slots' => [], 'unsure' => [], 'filled_slots' => [],
                'changes' => ['startDate' => ['kind' => 'fill', 'old' => '', 'new' => '2026-12-15', 'value' => '2026-12-15', 'unsure' => false]]]]]]);
        $this->post(route('ai-updates.apply-people', $job), ['line' => [0 => ['pick' => ['startDate' => 1]]]])->assertRedirect();
        $this->assertSame('2026-12-15', optional($e->fresh()->startDate)->format('Y-m-d'), session('error') ?? '');
        $log = ActivityLog::where('subject_id', $e->id)->where('action', 'update')->where('description', 'Update Employee')->latest('id')->first();
        $this->assertSame('ai', $log->properties['via'] ?? null);
        $this->assertFalse(AiApply::$active, 'flag is reset after the request');
    }
}
