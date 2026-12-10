<?php

namespace Tests\Feature;

use App\Models\AiUpdateJob;
use App\Models\Employee;
use App\Models\EmployeeAppointment;
use App\Models\Employer;
use App\Models\RegistrationStep;
use App\Models\ResolutionTab;
use App\Models\User;
use App\Services\AiAssistant\EmployeeQuery;
use App\Services\AiAssistant\ResolutionEdit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** 2026-12-10 — Jarvis ระยะ 5: มติลงทะเบียน/ต่ออายุ — ถามขั้น/นัด + สั่งใส่วันนัด/ติ๊กขั้นผ่านแชท (ใบเสนอแก้ไข → คนอนุมัติ) */
class AiResolutionTest extends TestCase
{
    use RefreshDatabase;

    private User $u;

    private Employer $bbb;

    private ResolutionTab $reg;

    private ResolutionTab $ren;

    private array $p = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Role::findOrCreate('staff');
        foreach (['use-ai-assistant', 'view-employees', 'create-employees', 'edit-employees', 'update-progress-steps'] as $x) {
            Permission::findOrCreate($x);
        }
        $this->u = User::factory()->create();
        $this->u->assignRole('staff');
        $this->u->givePermissionTo(['use-ai-assistant', 'view-employees', 'create-employees', 'edit-employees', 'update-progress-steps']);
        $this->bbb = Employer::factory()->create(['employerNameTh' => 'บริษัท บีบีบีการช่าง จำกัด', 'employerNameEn' => 'BBB WORKS']);
        $this->reg = ResolutionTab::create(['name' => 'มติลงทะเบียน31/03/2027', 'type' => 'registration', 'slug' => 'reg-a']);
        $this->ren = ResolutionTab::create(['name' => 'ต่ออายุ 11/12/2026', 'type' => 'renewal', 'slug' => 'ren-a']);
        foreach ([1 => 'ยื่นคำขอ', 2 => 'ตรวจสุขภาพ', 3 => 'รับบัตร'] as $o => $n) {
            RegistrationStep::create(['name' => $n, 'order' => $o, 'type' => 'registration', 'resolution_tab_id' => $this->reg->id]);
        }
        foreach (['AUNG', 'MYA', 'HLA'] as $n) {
            $this->p[$n] = Employee::factory()->create(['employer_id' => $this->bbb->id, 'employeeNameEn' => $n, 'resolution_tab_id' => $this->reg->id, 'status' => 'registration_pending']);
        }
        $this->p['AUNG']->registrationSteps()->attach(RegistrationStep::where('order', 1)->value('id'), ['completed_at' => now()]);
        EmployeeAppointment::create(['employee_id' => $this->p['AUNG']->id, 'resolution_tab_id' => $this->reg->id, 'appointment_date' => '2026-12-18 10:00:00']);
    }

    public function test_tab_is_found_from_text_and_questions_are_not_commands(): void
    {
        $this->assertSame($this->reg->id, ResolutionEdit::tab('ใส่วันนัดให้มติลงทะเบียน 31/03/2027 นายจ้าง BBB')['tab']?->id);
        $this->assertSame($this->ren->id, ResolutionEdit::tab('มติต่ออายุ 11/12/2026')['tab']?->id);
        $this->assertNull(ResolutionEdit::parse('มติลงทะเบียน 31/03/2027 ใครยังไม่มีนัดบ้าง'));
        $c = ResolutionEdit::parse('ใส่วันนัด 20/12/2026 09:00 สถานที่ ศูนย์บริการ ให้มติลงทะเบียน 31/03/2027 นายจ้าง BBB WORKS ที่ยังไม่มีนัด');
        $this->assertSame('appointment', $c['action']);
        $this->assertSame('2026-12-20', $c['date'], 'the date in the tab name is not the appointment');
        $this->assertSame('09:00', $c['time']);
        $this->assertTrue($c['missing_appointment']);
        $this->assertSame([], $c['names']);
    }

    public function test_query_shows_step_and_appointment_in_the_tab(): void
    {
        $this->actingAs($this->u);
        $names = fn (array $f) => EmployeeQuery::build(EmployeeQuery::normalize($f + ['resolution_tab' => $this->reg->id]))->pluck('employeeNameEn')->sort()->values()->all();
        $this->assertSame(['AUNG'], $names(['resolution_step' => 1]));
        $this->assertSame(['AUNG'], $names(['resolution_step' => 'ยื่นคำขอ']));
        $this->assertSame(['HLA', 'MYA'], $names(['resolution_step' => 0]));
        $this->assertSame(['AUNG'], $names(['appointment_on' => '18/12/2026']));
        $this->assertSame(['HLA', 'MYA'], $names(['missing_appointment' => true]));
        $row = EmployeeQuery::row($this->p['AUNG'], null, ['resolution_tab' => $this->reg->id]);
        $this->assertSame('1. ยื่นคำขอ', $row['step']);
        $this->assertSame('18/12/2026 10:00', $row['appointment']);
    }

    public function test_appointment_and_tick_proposals_save_only_after_approval(): void
    {
        $this->actingAs($this->u);
        $item = $this->postJson(route('ai-assistant.ask'), ['message' => 'ใส่วันนัด 20/12/2026 09:00 สถานที่ ศูนย์บริการ ให้มติลงทะเบียน 31/03/2027 นายจ้าง BBB WORKS'])->assertOk()->json('item');
        $this->assertSame('sent', $item['data']['intake']['status']);
        $job = AiUpdateJob::where('kind', 'resolution')->latest('id')->firstOrFail();
        $lines = collect($job->plan['lines'])->keyBy('name');
        $this->assertSame('conflict', $lines['AUNG']['kind']);
        $this->assertSame('fill', $lines['MYA']['kind']);
        $this->get(route('ai-updates.show', $job))->assertOk()->assertSee('20/12/2026 09:00');
        $idx = collect($job->plan['lines'])->search(fn ($l) => $l['name'] === 'MYA');
        $this->post(route('ai-updates.apply-workflow', $job), ['pick' => [$idx => 1]])->assertRedirect();
        $ap = EmployeeAppointment::where('employee_id', $this->p['MYA']->id)->where('resolution_tab_id', $this->reg->id)->first();
        $this->assertSame('2026-12-20 09:00', $ap->appointment_date->format('Y-m-d H:i'));
        $this->assertSame('ศูนย์บริการ', $ap->appointment_location);
        $this->assertSame($this->u->id, $ap->appointment_updated_by);
        $this->assertSame('2026-12-18 10:00', EmployeeAppointment::where('employee_id', $this->p['AUNG']->id)->first()->appointment_date->format('Y-m-d H:i'));

        $item = $this->postJson(route('ai-assistant.ask'), ['message' => 'ติ๊กถึงขั้น 2 ให้ AUNG, HLA มติลงทะเบียน 31/03/2027 นายจ้าง BBB WORKS'])->assertOk()->json('item');
        $this->assertSame('sent', $item['data']['intake']['status']);
        $job = AiUpdateJob::where('kind', 'resolution')->latest('id')->firstOrFail();
        $lines = collect($job->plan['lines'])->keyBy('name');
        $this->assertSame(['AUNG', 'HLA'], $lines->keys()->sort()->values()->all());
        $this->assertSame('2. ตรวจสุขภาพ', $lines['AUNG']['tick_names']);
        $this->assertSame(0, $this->p['HLA']->registrationSteps()->count(), 'nothing before approval');
        $this->post(route('ai-updates.apply-workflow', $job), ['pick' => [0 => 1, 1 => 1]])->assertRedirect();
        $this->assertSame(2, $this->p['HLA']->registrationSteps()->count());
        $this->assertSame(2, $this->p['AUNG']->registrationSteps()->count());
        $this->assertSame('registration_pending', $this->p['HLA']->fresh()->status, 'ticking never finishes');

        $item = $this->postJson(route('ai-assistant.ask'), ['message' => 'ติ๊กขั้น 9 ให้ AUNG มติลงทะเบียน 31/03/2027 นายจ้าง BBB WORKS'])->json('item');
        $this->assertSame('cancelled', $item['data']['intake']['status'], 'no such step → says so');
        $item = $this->postJson(route('ai-assistant.ask'), ['message' => 'ใส่วันนัด 20/12/2026 09:00 ให้มติลงทะเบียน 31/03/2027 ทุกคน'])->json('item');
        $this->assertSame('cancelled', $item['data']['intake']['status'], 'must name the employer or people');
    }
}
