<?php

namespace Tests\Feature;

use App\Models\AiRequest;
use App\Models\AiUpdateJob;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\User;
use App\Models\WorkType;
use App\Models\WorkTypeStep;
use App\Services\AiAssistant\WorkflowEdit;
use App\Services\AiAssistant\WorkflowQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** 2026-12-10 — Jarvis ระยะ 5: ผู้ช่วย AI ดูงานใน Workflow + สั่งใส่วันนัดผ่านแชท (ใบเสนอแก้ไข → คนอนุมัติ) */
class AiWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private User $u;

    private Employer $bbb;

    private Employer $other;

    private WorkType $change;

    private array $items = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Role::findOrCreate('staff');
        foreach (['use-ai-assistant', 'view-employees', 'create-employees', 'edit-employees'] as $p) {
            Permission::findOrCreate($p);
        }
        $this->u = User::factory()->create();
        $this->u->assignRole('staff');
        $this->u->givePermissionTo(['use-ai-assistant', 'view-employees', 'create-employees', 'edit-employees']);
        $this->bbb = Employer::factory()->create(['employerNameTh' => 'บริษัท บีบีบีการช่าง จำกัด', 'employerNameEn' => 'BBB WORKS']);
        $this->other = Employer::factory()->create(['employerNameTh' => 'บริษัท อื่น จำกัด', 'employerNameEn' => 'OTHER CO']);
        $this->change = WorkType::create(['name' => 'เปลี่ยนนายจ้าง', 'slug' => 'change-employer', 'order' => 1]);
        $s1 = WorkTypeStep::create(['work_type_id' => $this->change->id, 'name' => 'ยื่นคำขอ', 'order' => 1]);
        WorkTypeStep::create(['work_type_id' => $this->change->id, 'name' => 'แจ้งเข้า', 'order' => 2]);
        $order = ProductionOrder::create(['employer_id' => $this->bbb->id, 'work_type_id' => $this->change->id, 'status' => 'active', 'type' => 'employer']);
        foreach (['AUNG', 'MYA', 'HLA'] as $n) {
            $e = Employee::factory()->create(['employer_id' => $this->bbb->id, 'employeeNameEn' => $n]);
            $this->items[$n] = ProductionItem::create(['production_order_id' => $order->id, 'employee_id' => $e->id, 'status' => 'pending']);
        }
        $this->items['AUNG']->completedWorkTypeSteps()->attach($s1->id, ['completed_at' => now()]);
        $this->items['AUNG']->update(['request_number' => '69144400814344', 'appointment_date' => '2026-12-12 09:00:00']);
        $o2 = ProductionOrder::create(['employer_id' => $this->other->id, 'work_type_id' => $this->change->id, 'status' => 'active', 'type' => 'employer']);
        ProductionItem::create(['production_order_id' => $o2->id, 'employee_id' => Employee::factory()->create(['employer_id' => $this->other->id])->id, 'status' => 'pending']);
    }

    public function test_workflow_query_answers_who_is_where(): void
    {
        $this->actingAs($this->u);
        $names = fn (array $f) => WorkflowQuery::build(WorkflowQuery::normalize($f))->get()->map(fn ($i) => $i->employee->employeeNameEn)->sort()->values()->all();
        $this->assertSame(['HLA', 'MYA'], $names(['employer' => 'BBB', 'status' => 'not_started']));
        $this->assertSame(['AUNG'], $names(['employer' => 'BBB', 'step' => 1]));
        $this->assertSame(['AUNG'], $names(['employer' => 'BBB', 'step' => 'ยื่นคำขอ']));
        $this->assertSame(['HLA', 'MYA'], $names(['employer' => 'BBB', 'missing' => 'request_number']));
        $this->assertSame(['AUNG'], $names(['appointment_on' => '12/12/2569']));
        $this->assertCount(4, $names(['work_type' => 'เปลี่ยนนายจ้าง']));
        $row = WorkflowQuery::row($this->items['AUNG']->fresh());
        $this->assertSame('1. ยื่นคำขอ', $row['step']);
        $this->assertSame('12/12/2026 09:00', $row['appointment']);
    }

    public function test_ai_hub_workflow_tool_uses_the_askers_rights(): void
    {
        $key = str_repeat('k', 40);
        config(['services.ai_hub.key' => $key]);
        $this->actingAs($this->u)->postJson(route('ai-assistant.ask'), ['message' => 'งานเปลี่ยนนายจ้างของ BBB ใครยังไม่มีเลขคำขอบ้าง'])->assertOk();
        $r = AiRequest::latest('id')->first();
        $this->withHeaders(['X-AI-Hub-Key' => $key])->json('POST', '/ai-hub/claim')->assertOk();
        $res = $this->withHeaders(['X-AI-Hub-Key' => $key])->json('GET', "/ai-hub/requests/{$r->id}/workflow?".http_build_query(['employer' => 'BBB', 'missing' => 'request_number']))->assertOk()->json();
        $this->assertSame(2, $res['total']);
        $this->assertStringContainsString('ยังไม่มีเลขที่คำขอ', $res['description']);
    }

    /** 2026-12-17: ลูกจ้างอยู่ในงานไหนบ้าง + เมนูที่ผู้ถามเปิดได้ → ลิงก์พาไป (เฉพาะลิงก์ของเว็บนี้) */
    public function test_whereis_and_menus_give_links_to_the_right_pages(): void
    {
        $key = str_repeat('k', 40);
        config(['services.ai_hub.key' => $key]);
        $this->actingAs($this->u)->postJson(route('ai-assistant.ask'), ['message' => 'AUNG อยู่ในงานไหนบ้าง'])->assertOk();
        $r = AiRequest::latest('id')->first();
        $h = ['X-AI-Hub-Key' => $key];
        $this->withHeaders($h)->json('POST', '/ai-hub/claim')->assertOk();

        $w = $this->withHeaders($h)->json('GET', "/ai-hub/requests/{$r->id}/whereis?q=AUNG")->assertOk()->json();
        $this->assertSame(1, $w['count']);
        $urls = array_column($w['results'][0]['places'], 'url');
        $this->assertTrue(collect($urls)->contains(fn ($u) => str_contains($u, '/employees/'.$this->items['AUNG']->employee_id)));
        $wf = collect($w['results'][0]['places'])->first(fn ($p) => str_starts_with($p['label'], 'Workflow'));
        $this->assertNotNull($wf, 'the change-employer card is listed');
        $this->assertStringContainsString('employee_pick_id='.$this->items['AUNG']->employee_id, $wf['url']);
        $this->assertStringContainsString('tab=change-employer', $wf['url']);
        $this->assertStringContainsString('ยื่นคำขอ', $wf['detail']);

        $m = $this->withHeaders($h)->json('GET', "/ai-hub/requests/{$r->id}/menus")->assertOk()->json();
        $this->assertNotEmpty($m['menus']);
        foreach ($m['menus'] as $menu) {
            $this->assertTrue(\App\Services\AiAssistant\NavLinks::isOwnUrl($menu['url']));
        }

        // คำตอบ: เก็บเฉพาะลิงก์ของเว็บนี้
        $this->withHeaders($h)->postJson("/ai-hub/requests/{$r->id}/reply", ['reply' => 'AUNG อยู่ใน Workflow เปลี่ยนนายจ้าง', 'data' => ['links' => [
            ['label' => 'Workflow', 'url' => $wf['url']], ['label' => 'evil', 'url' => 'https://evil.example/x']]]])->assertOk();
        $links = $r->fresh()->data['links'];
        $this->assertCount(1, $links);
        $this->assertSame($wf['url'], $links[0]['url']);
    }

    public function test_appointment_command_makes_a_proposal_and_saves_only_ticked_cards(): void
    {
        $c = WorkflowEdit::parse('ใส่วันนัด 15/12/2026 เวลา 09:30 สถานที่ จัดหางานพื้นที่ 3 ให้ Workflow เปลี่ยนนายจ้าง นายจ้าง BBB WORKS');
        $this->assertSame('2026-12-15', $c['date']);
        $this->assertSame('09:30', $c['time']);
        $this->assertSame('จัดหางานพื้นที่ 3', $c['location']);
        $this->assertSame($this->bbb->id, $c['filters']['employer_id']);
        $this->assertSame('14:00', WorkflowEdit::time('นัดบ่าย 2'));
        $this->assertSame('15:12', WorkflowEdit::time('เวลา 15.12'));
        $this->assertNull(WorkflowEdit::time('15.12.2026'), 'a date is not a time');
        $this->assertNull(WorkflowEdit::parse('วันนัดของ AUNG คือวันไหน'));

        $this->actingAs($this->u);
        $item = $this->postJson(route('ai-assistant.ask'), ['message' => 'ใส่วันนัด 15/12/2026 09:00 สถานที่ จัดหางานพื้นที่ 3 ให้ Workflow เปลี่ยนนายจ้าง นายจ้าง BBB WORKS'])->assertOk()->json('item');
        $this->assertSame('sent', $item['data']['intake']['status']);
        $job = AiUpdateJob::firstOrFail();
        $this->assertSame('workflow', $job->kind);
        $lines = collect($job->plan['lines'])->keyBy('name');
        $this->assertCount(3, $lines, 'only BBB cards');
        $this->assertSame('conflict', $lines['AUNG']['kind'], 'already has another appointment → not ticked');
        $this->assertSame('fill', $lines['MYA']['kind']);
        $this->assertNull($this->items['MYA']->fresh()->appointment_date, 'nothing saved before approval');

        $this->get(route('ai-updates.show', $job))->assertOk()->assertSee('15/12/2026 09:00');
        $idx = collect($job->plan['lines'])->search(fn ($l) => $l['name'] === 'MYA');
        $this->post(route('ai-updates.apply-workflow', $job), ['pick' => [$idx => 1]])->assertRedirect();
        $this->assertSame('2026-12-15 09:00', $this->items['MYA']->fresh()->appointment_date->format('Y-m-d H:i'));
        $this->assertSame('จัดหางานพื้นที่ 3', $this->items['MYA']->fresh()->appointment_location);
        $this->assertSame($this->u->id, $this->items['MYA']->fresh()->appointment_updated_by);
        $this->assertNull($this->items['HLA']->fresh()->appointment_date, 'not ticked → unchanged');
        $this->assertSame('2026-12-12 09:00', $this->items['AUNG']->fresh()->appointment_date->format('Y-m-d H:i'));
        $this->assertSame('done', $job->fresh()->status);
    }

    public function test_appointment_needs_an_employer_or_a_set(): void
    {
        $this->actingAs($this->u);
        $item = $this->postJson(route('ai-assistant.ask'), ['message' => 'ใส่วันนัด 15/12/2026 09:00 ให้ Workflow เปลี่ยนนายจ้างทุกคน'])->assertOk()->json('item');
        $this->assertSame('cancelled', $item['data']['intake']['status']);
        $this->assertSame(0, AiUpdateJob::count());
    }

    public function test_tick_step_command_ticks_only_after_approval_and_never_finishes(): void
    {
        Permission::findOrCreate('update-progress-steps');
        $c = WorkflowEdit::parseStep('ติ๊กขั้น 1 ให้ MYA, HLA นายจ้าง BBB WORKS');
        $this->assertSame(1, $c['step']);
        $this->assertSame(['MYA', 'HLA'], $c['names'], 'employer English name is not taken as an employee');
        $this->assertSame('แจ้งเข้า', WorkflowEdit::parseStep('ติ๊กขั้น แจ้งเข้า ให้ชุด #3')['step']);
        $this->assertTrue(WorkflowEdit::parseStep('ติ๊กถึงขั้น 2 ให้นายจ้าง BBB WORKS')['upto']);
        $this->assertNull(WorkflowEdit::parseStep('ใครยังไม่ได้ติ๊กขั้น 1'));
        $this->assertNull(WorkflowEdit::parseStep('ยกเลิกติ๊กขั้น 1 ให้ AUNG'));

        $this->actingAs($this->u);
        $item = $this->postJson(route('ai-assistant.ask'), ['message' => 'ติ๊กขั้น 1 ให้ MYA, HLA นายจ้าง BBB WORKS'])->assertOk()->json('item');
        $this->assertSame('cancelled', $item['data']['intake']['status'], 'no right to tick steps → nothing');
        $this->u->givePermissionTo('update-progress-steps');

        $item = $this->postJson(route('ai-assistant.ask'), ['message' => 'ติ๊กถึงขั้น 2 ให้ AUNG, MYA นายจ้าง BBB WORKS'])->assertOk()->json('item');
        $this->assertSame('sent', $item['data']['intake']['status']);
        $job = AiUpdateJob::where('kind', 'workflow')->latest('id')->firstOrFail();
        $lines = collect($job->plan['lines'])->keyBy('name');
        $this->assertSame(['AUNG', 'MYA'], $lines->keys()->sort()->values()->all());
        $this->assertSame('2. แจ้งเข้า', $lines['AUNG']['tick_names'], 'step 1 already ticked');
        $this->assertSame('1. ยื่นคำขอ, 2. แจ้งเข้า', $lines['MYA']['tick_names']);
        $this->assertSame(0, $this->items['MYA']->completedWorkTypeSteps()->count(), 'nothing before approval');

        $this->get(route('ai-updates.show', $job))->assertOk()->assertSee('แจ้งเข้า');
        $idx = collect($job->plan['lines'])->search(fn ($l) => $l['name'] === 'MYA');
        $this->post(route('ai-updates.apply-workflow', $job), ['pick' => [$idx => 1]])->assertRedirect();
        $this->assertSame(2, $this->items['MYA']->completedWorkTypeSteps()->count());
        $this->assertSame($this->u->id, (int) $this->items['MYA']->completedWorkTypeSteps()->first()->pivot->completed_by);
        $this->assertSame('pending', $this->items['MYA']->fresh()->status, 'ticking never finishes the job');
        $this->assertSame(1, $this->items['AUNG']->completedWorkTypeSteps()->count(), 'not picked → unchanged');
    }
}
