<?php

namespace Tests\Feature;

use App\Models\AiRequest;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\ResolutionTab;
use App\Models\User;
use App\Models\WorkType;
use App\Services\AiAssistant\EmployeeQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-12-21 (เจ้าของ): "นัดวันที่ 25 มีกี่ราย นายจ้างไหนบ้าง" — AI ต้องนับจากปฏิทินนัดหมายรวม (ทุกเมนู)
 * เดิมดูแค่ Workflow (ได้ 2 จาก 5) หรือส่งวันนัดให้ข้อมูลลูกจ้างแล้วได้ทั้งโปรแกรม (4,145)
 */
class AiAppointmentsTest extends TestCase
{
    use RefreshDatabase;

    private User $u;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Role::findOrCreate('staff');
        foreach (['use-ai-assistant', 'view-employees', 'edit-employees'] as $p) {
            Permission::findOrCreate($p);
        }
        $this->u = User::factory()->create()->assignRole('staff');
        $this->u->givePermissionTo(['use-ai-assistant', 'view-employees', 'edit-employees']);
        $this->key = str_repeat('k', 40);
        config(['services.ai_hub.key' => $this->key]);

        // มติต่ออายุ: 3 คน 2 นายจ้าง นัด 25/12 · + 1 คนนัดเสร็จแล้ว + 1 คนนัดวันอื่น
        $tab = ResolutionTab::create(['name' => 'มติ 13/02/2027', 'type' => 'renewal', 'slug' => 'r-1302']);
        $wimol = Employer::factory()->create(['employerNameTh' => 'นางวิมล อินนะใจ', 'employerNameEn' => null]);
        $peera = Employer::factory()->create(['employerNameTh' => 'นางสาว พีรภาว์ แหวนสุข', 'employerNameEn' => null]);
        $appt = function ($name, Employer $er, $at, $done = null) use ($tab) {
            $e = Employee::factory()->create(['employeeNameEn' => $name, 'employer_id' => $er->id, 'resolution_tab_id' => $tab->id, 'status' => 'renewal_pending']);
            DB::table('employee_appointments')->insert(['employee_id' => $e->id, 'resolution_tab_id' => $tab->id, 'appointment_date' => $at,
                'appointment_location' => 'ศูนย์บริการ นนทบุรี', 'appointment_completed_at' => $done, 'created_at' => now(), 'updated_at' => now()]);
        };
        $appt('NAW PHAW SAY WAR', $wimol, '2026-12-25 12:00:00');
        $appt('NAW PHAW SUU MUU', $wimol, '2026-12-25 12:00:00');
        $appt('NAN SU SU KYI', $peera, '2026-12-25 12:00:00');
        $appt('DONE ALREADY', $peera, '2026-12-25 09:00:00', now());
        $appt('OTHER DAY', $peera, '2026-12-24 12:00:00');

        // Workflow: 2 คน หจก. แสงทอง โกลด์ นัด 25/12 · + 1 คนยกเลิก
        $gold = Employer::factory()->create(['employerNameTh' => 'ห้างหุ้นส่วนจำกัด แสงทอง โกลด์', 'employerNameEn' => 'SAENGTHONG GOLD']);
        $wt = WorkType::create(['name' => 'MOU นำเข้า', 'slug' => 'mou-in', 'order' => 1]);
        $o = ProductionOrder::create(['employer_id' => $gold->id, 'work_type_id' => $wt->id, 'status' => 'active', 'type' => 'employer']);
        foreach (['VANNA SOUPHAPHONE' => 'pending', 'PHOY SIPASEUTH' => 'pending', 'CANCELLED ONE' => 'cancelled'] as $n => $st) {
            ProductionItem::create(['production_order_id' => $o->id, 'status' => $st, 'appointment_date' => '2026-12-25 12:00:00',
                'appointment_location' => 'ศูนย์แรกรับ หนองคาย', 'employee_id' => Employee::factory()->create(['employer_id' => $gold->id, 'employeeNameEn' => $n])->id]);
        }
        Employee::factory()->count(3)->create();   // คนอื่นในโปรแกรม (ต้องไม่ถูกนับ)
    }

    private ?AiRequest $req = null;

    private function hub(string $path, array $q = []): array
    {
        if (! $this->req) {
            $this->actingAs($this->u)->postJson(route('ai-assistant.ask'), ['message' => 'นัดวันที่ 25 ธันวาคม มีกี่ราย นายจ้างไหนบ้าง'])->assertOk();
            $this->req = AiRequest::latest('id')->first();
            $this->withHeaders(['X-AI-Hub-Key' => $this->key])->json('POST', '/ai-hub/claim')->assertOk();
        }
        $r = $this->req;

        return $this->withHeaders(['X-AI-Hub-Key' => $this->key])->json('GET', "/ai-hub/requests/{$r->id}/{$path}?".http_build_query($q))->assertOk()->json();
    }

    public function test_appointments_tool_counts_every_menu_like_the_combined_calendar(): void
    {
        $res = $this->hub('appointments', ['on' => '25 ธันวาคม 2026']);
        $this->assertSame(5, $res['total']);
        $this->assertSame(3, $res['employers']);
        $by = collect($res['by_employer'])->pluck('count', 'employer')->all();
        $this->assertSame(2, $by['นางวิมล อินนะใจ']);
        $this->assertSame(1, $by['นางสาว พีรภาว์ แหวนสุข']);
        $this->assertSame(2, $by['ห้างหุ้นส่วนจำกัด แสงทอง โกลด์']);
        $this->assertSame(['มติต่ออายุ' => 3, 'Workflow' => 2], $res['by_menu']);
        $names = array_column($res['rows'], 'name');
        $this->assertNotContains('DONE ALREADY', $names);
        $this->assertNotContains('OTHER DAY', $names);
        $this->assertNotContains('CANCELLED ONE', $names);
        $this->assertSame('25/12/2026 12:00', $res['rows'][0]['at']);
        $this->assertSame(['appointment_from' => '2026-12-25', 'appointment_to' => '2026-12-25'], $res['export_filters']);

        // same people as the calendar popup's day list
        $html = $this->actingAs($this->u)->getJson(route('appointments.by-date', ['date' => '2026-12-25']))->assertOk()->json('html');
        foreach (['NAW PHAW SAY WAR', 'NAN SU SU KYI', 'VANNA SOUPHAPHONE', 'PHOY SIPASEUTH'] as $n) {
            $this->assertStringContainsString($n, $html);
        }

        // only one menu / one employer when asked
        $this->assertSame(2, $this->hub('appointments', ['on' => '2026-12-25', 'source' => 'workflow'])['total']);
        $gold = $this->hub('appointments', ['on' => '25/12/2569', 'employer' => 'แสงทอง โกลด์']);
        $this->assertSame(2, $gold['total']);
        $this->assertArrayHasKey('employer_id', $gold['export_filters']);
        // a date it cannot read is an error, never "everyone"
        $this->assertArrayHasKey('error', $this->hub('appointments', ['on' => 'วันคริสต์มาส']));
        // range
        $this->assertSame(6, $this->hub('appointments', ['from' => '2026-12-24', 'to' => '2026-12-25'])['total']);
    }

    public function test_employee_list_with_an_appointment_date_uses_the_calendar_not_everyone(): void
    {
        $this->actingAs($this->u);
        $count = fn (array $f) => EmployeeQuery::build(EmployeeQuery::normalize($f))->count();
        $this->assertSame(5, $count(['appointment_on' => '2026-12-25']));          // was: everyone (11)
        $this->assertSame(5, $count(['appointment_on' => '25 ธันวาคม 2026']));
        $this->assertSame(0, $count(['appointment_on' => 'วันคริสต์มาส']));        // unreadable date → nobody, not everyone
        $this->assertStringContainsString('ปฏิทินนัดหมายรวม', EmployeeQuery::describe(EmployeeQuery::normalize(['appointment_on' => '2026-12-25'])));

        // the hub "employees" tool the old way: no longer 4,145
        $res = $this->hub('employees', ['appointment_on' => '2026-12-25']);
        $this->assertSame(5, $res['total']);
    }
}
