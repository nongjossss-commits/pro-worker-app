<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\EmployeeAppointment;
use App\Models\Employer;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\ResolutionTab;
use App\Models\User;
use App\Models\WorkType;
use App\Support\ProvinceMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Combined appointment calendar (top bar): typing a province finds everyone
 * whose appointment PLACE is in that province — the place is free text, so
 * it is matched by the province's names and its own district names — by
 * date, then by employer (2026-11-30).
 */
class AppointmentPlaceSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        $this->user->assignRole(Role::findOrCreate('admin'));
        $this->user->givePermissionTo(Permission::findOrCreate('edit-employees'));
    }

    private function resolutionAppt(string $type, string $employer, string $name, string $place, $when): Employee
    {
        $tab = ResolutionTab::firstOrCreate(['type' => $type, 'slug' => $type . '-place'], ['name' => 'Tab ' . $type]);
        $er = Employer::firstOrCreate(['employerNameTh' => $employer], Employer::factory()->raw(['employerNameTh' => $employer]));
        $e = Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => $name, 'status' => $type . '_pending', 'resolution_tab_id' => $tab->id]);
        EmployeeAppointment::create(['employee_id' => $e->id, 'resolution_tab_id' => $tab->id, 'appointment_date' => $when, 'appointment_location' => $place]);

        return $e;
    }

    private function workflowAppt(string $employer, string $name, string $place, $when): Employee
    {
        $er = Employer::firstOrCreate(['employerNameTh' => $employer], Employer::factory()->raw(['employerNameTh' => $employer]));
        $wt = WorkType::firstOrCreate(['slug' => 'place-wt'], ['name' => 'Place WT']);
        $order = ProductionOrder::firstOrCreate(['employer_id' => $er->id, 'work_type_id' => $wt->id, 'status' => 'active']);
        $e = Employee::factory()->create(['employer_id' => $er->id, 'employeeNameEn' => $name]);
        ProductionItem::create(['production_order_id' => $order->id, 'employee_id' => $e->id, 'status' => 'pending', 'appointment_date' => $when, 'appointment_location' => $place]);

        return $e;
    }

    private function search(string $q, string $mode = 'auto'): array
    {
        return $this->actingAs($this->user)->getJson(route('appointments.search', ['q' => $q, 'mode' => $mode]))->assertOk()->json();
    }

    public function test_province_words_are_recognised(): void
    {
        foreach (['นนทบุรี', 'จ.นนทบุรี', 'จังหวัด นนทบุรี', 'Nonthaburi', 'nonthaburi province', 'นนท'] as $q) {
            $this->assertSame('นนทบุรี', ProvinceMatcher::detect($q)['name'] ?? null, $q);
        }
        foreach (['กทม', 'กรุงเทพ', 'กรุงเทพฯ', 'Bangkok'] as $q) {
            $this->assertSame('กรุงเทพมหานคร', ProvinceMatcher::detect($q)['name'] ?? null, $q);
        }
        $this->assertSame('นครราชสีมา', ProvinceMatcher::detect('โคราช')['name'] ?? null);
        // not a province (or not one province only): searched as plain words
        foreach (['สมุทร', 'สมชาย', 'ปากเกร็ด', 'P123456', 'chon'] as $q) {
            $this->assertNull(ProvinceMatcher::detect($q), $q);
        }
        // districts that can only mean this province are words to look for; "บางใหญ่" is a place name elsewhere too
        $terms = ProvinceMatcher::detect('นนทบุรี')['terms'];
        $this->assertContains('ปากเกร็ด', $terms);
        $this->assertNotContains('บางใหญ่', $terms);
        $this->assertNotContains('พระนคร', ProvinceMatcher::detect('กทม')['terms'], 'part of "พระนครศรีอยุธยา"');
    }

    public function test_province_search_lists_everyone_with_an_appointment_there_by_date_then_employer(): void
    {
        $d1 = now()->addDays(2)->setTime(9, 0);
        $d2 = now()->addDays(5)->setTime(13, 30);
        $a = $this->resolutionAppt('registration', 'บริษัท ข จำกัด', 'NON REG ONE', 'สำนักงานจัดหางานจังหวัดนนทบุรี', $d1);
        $b = $this->resolutionAppt('renewal', 'บริษัท ก จำกัด', 'NON REN TWO', 'จ. นนทบุรี ตึกใหม่', $d1->copy()->setTime(10, 0));
        $c = $this->workflowAppt('บริษัท ข จำกัด', 'NON WF THREE', 'ศูนย์ OSS ปากเกร็ด', $d2);
        $d = $this->workflowAppt('บริษัท ค จำกัด', 'NON WF FOUR', 'Nonthaburi Immigration', $d2->copy()->setTime(8, 0));
        $out1 = $this->resolutionAppt('registration', 'บริษัท นนทบุรีพาณิชย์ จำกัด', 'BKK BUT NAMED', 'กรุงเทพฯ แจ้งวัฒนะ', $d1); // employer name only
        $out2 = $this->workflowAppt('บริษัท ข จำกัด', 'CHON ONE', 'จัดหางานชลบุรี', $d1);
        $done = $this->resolutionAppt('registration', 'บริษัท ข จำกัด', 'NON DONE', 'นนทบุรี', $d1);
        EmployeeAppointment::where('employee_id', $done->id)->update(['appointment_completed_at' => now()]);

        foreach (['นนทบุรี', 'จ.นนทบุรี', 'Nonthaburi'] as $q) {
            $res = $this->search($q);
            $html = $res['html'];
            $this->assertSame(4, $res['count'], $q);
            $this->assertSame('นนทบุรี', $res['province']);
            foreach ([$a, $b, $c, $d] as $e) {
                $this->assertStringContainsString($e->employeeNameEn, $html, $q);
            }
            foreach ([$out1, $out2, $done] as $e) {
                $this->assertStringNotContainsString($e->employeeNameEn, $html, $q);
            }
        }
        $html = $this->search('นนทบุรี')['html'];
        // the matched word shows on the card (ปากเกร็ด = a district of Nonthaburi)
        $this->assertStringContainsString('</i>ปากเกร็ด</span>', $html);
        // date 1: บริษัท ก (NON REN TWO) before บริษัท ข (NON REG ONE); date 2: ข (THREE) before ค (FOUR)
        $pos = fn ($s) => strpos($html, $s);
        $this->assertTrue($pos('NON REN TWO') < $pos('NON REG ONE'));
        $this->assertTrue($pos('NON REG ONE') < $pos('NON WF THREE'));
        $this->assertTrue($pos('NON WF THREE') < $pos('NON WF FOUR'), 'employer ข before ค on the same day, though ค is earlier in the day');
        $this->assertSame(4, substr_count($html, 'appt-employer-head'), 'ก, ข on date 1 · ข, ค on date 2');
        $this->assertStringContainsString('data-appt-search-mode="text"', $html);

        // the same words as plain text: names / numbers / place — the employer called "…นนทบุรี…" is found
        $text = $this->search('นนทบุรี', 'text');
        $this->assertStringContainsString('BKK BUT NAMED', $text['html']);
        $this->assertNull($text['province']);
        $this->assertStringContainsString('data-appt-search-mode="auto"', $text['html']);
    }

    public function test_plain_words_also_search_the_appointment_place(): void
    {
        $when = now()->addDays(3);
        $x = $this->resolutionAppt('registration', 'บริษัท ง จำกัด', 'PLACE WORD', 'ศูนย์ราชการแจ้งวัฒนะ อาคารบี', $when);
        $y = $this->workflowAppt('บริษัท ง จำกัด', 'OTHER PLACE', 'ที่อื่น', $when);
        $res = $this->search('แจ้งวัฒนะ');
        $this->assertNull($res['province']);
        $this->assertStringContainsString('PLACE WORD', $res['html']);
        $this->assertStringNotContainsString('OTHER PLACE', $res['html']);
        // names still work as before
        $this->assertStringContainsString('OTHER PLACE', $this->search('OTHER PLACE')['html']);
        // a province with no appointments: the "no results" text, not an error
        $none = $this->search('เชียงใหม่');
        $this->assertSame(0, $none['count']);
        $this->assertStringContainsString(__('No matching appointments found.'), $none['html']);
    }
}
