<?php

namespace Tests\Feature;

use App\Models\AiRequest;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * 2026-12-09 — ผู้ช่วย AI: คิวคำถาม (ฝั่งพนักงาน) + ประตูของเครื่อง AI ในออฟฟิศ (ai-hub)
 * เครื่องมือข้อมูลต้องทำงานในนามพนักงานที่ถาม และอ่านอย่างเดียว
 */
class AiAssistantTest extends TestCase
{
    use RefreshDatabase;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['super-admin', 'admin', 'staff', 'employer'] as $r) {
            Role::findOrCreate($r);
        }
        foreach (['use-ai-assistant', 'view-employees', 'view-employers'] as $p) {
            Permission::findOrCreate($p);
        }
        $this->key = str_repeat('k', 40);
        config(['services.ai_hub.key' => $this->key]);
        $this->withoutMiddleware(\App\Http\Middleware\CheckMenuAccess::class);
    }

    private function staff(bool $ai = true, bool $employees = true): User
    {
        $u = User::factory()->create();
        $u->assignRole('staff');
        if ($ai) {
            $u->givePermissionTo('use-ai-assistant');
        }
        if ($employees) {
            $u->givePermissionTo('view-employees');
        }

        return $u;
    }

    private function hub(string $method, string $uri, array $data = [])
    {
        return $this->withHeaders(['X-AI-Hub-Key' => $this->key])->json($method, '/ai-hub'.$uri, $data);
    }

    private function ask(User $u, string $msg): AiRequest
    {
        $this->actingAs($u)->postJson(route('ai-assistant.ask'), ['message' => $msg])->assertOk();

        return AiRequest::latest('id')->first();
    }

    public function test_permission_gates_widget_and_routes(): void
    {
        $no = $this->staff(ai: false);
        $this->actingAs($no)->getJson(route('ai-assistant.state'))->assertForbidden();

        $super = User::factory()->create();
        $super->assignRole('super-admin');
        $this->actingAs($super)->getJson(route('ai-assistant.state'))->assertOk()->assertJson(['online' => false]);

        // แอดมินต้องติ๊กให้รายคน (ไม่ได้มาอัตโนมัติ)
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin)->getJson(route('ai-assistant.state'))->assertForbidden();
        $admin->givePermissionTo('use-ai-assistant');
        $this->actingAs($admin->fresh())->getJson(route('ai-assistant.state'))->assertOk();
    }

    public function test_hub_door_needs_the_key(): void
    {
        $this->json('POST', '/ai-hub/claim')->assertNotFound();
        $this->withHeaders(['X-AI-Hub-Key' => 'wrong'])->json('POST', '/ai-hub/claim')->assertNotFound();
        config(['services.ai_hub.key' => '']);
        $this->withHeaders(['X-AI-Hub-Key' => ''])->json('POST', '/ai-hub/claim')->assertNotFound();
    }

    public function test_busy_hub_still_counts_as_online(): void
    {
        $u = \App\Models\User::factory()->create();
        \App\Models\AiRequest::create(['user_id' => $u->id, 'message' => 'x', 'status' => 'working', 'claimed_at' => now()->subMinutes(2)]);
        $this->assertTrue(\App\Http\Controllers\AiAssistantController::online(), 'answering a long question is not offline');
        \App\Models\AiRequest::query()->update(['claimed_at' => now()->subMinutes(8)]);
        $this->assertFalse(\App\Http\Controllers\AiAssistantController::online());
    }

    public function test_queue_claim_reply_roundtrip_and_online_flag(): void
    {
        $u = $this->staff();
        $r = $this->ask($u, 'สวัสดี');
        $this->assertSame('queued', $r->status);

        $res = $this->hub('POST', '/claim')->assertOk()->json('request');
        $this->assertSame($r->id, $res['id']);
        $this->assertSame('สวัสดี', $res['message']);
        $this->assertTrue($res['user']['can']['view-employees']);
        $this->hub('POST', '/claim')->assertOk()->assertJson(['request' => null]); // ไม่ได้งานซ้ำ

        $this->hub('POST', "/requests/{$r->id}/reply", [
            'reply' => 'สวัสดีค่ะ',
            'data' => ['export' => ['filters' => ['doc' => 'visa', 'within_days' => 30, 'evil' => 'x'], 'split' => 'employer'], 'junk' => 1],
        ])->assertOk();
        $r->refresh();
        $this->assertSame('done', $r->status);
        $this->assertSame(['doc' => 'visa', 'within_days' => 30], $r->data['export']['filters']);
        $this->assertArrayNotHasKey('junk', $r->data);

        $this->actingAs($u)->getJson(route('ai-assistant.state'))->assertOk()->assertJson(['online' => true])
            ->assertJsonPath('items.0.reply', 'สวัสดีค่ะ');
        // คนอื่นดูคำตอบของเราไม่ได้
        $this->actingAs($this->staff())->getJson(route('ai-assistant.show', $r->id))->assertNotFound();
        // ตอบซ้ำหลังเสร็จแล้วไม่ได้
        $this->hub('POST', "/requests/{$r->id}/reply", ['reply' => 'x'])->assertStatus(409);
    }

    public function test_stale_work_times_out(): void
    {
        $r = $this->ask($this->staff(), 'q');
        $r->update(['status' => 'working', 'claimed_at' => now()->subMinutes(15)]);
        $this->hub('POST', '/claim')->assertOk();
        $this->assertSame('failed', $r->fresh()->status);
    }

    public function test_employee_tool_counts_expiring_and_respects_asker_rights(): void
    {
        Carbon::setTestNow('2026-12-09 10:00:00');
        $a = Employer::factory()->create(['employerNameTh' => 'บริษัท เอ']);
        $b = Employer::factory()->create(['employerNameTh' => 'บริษัท บี']);
        Employee::factory()->create(['employer_id' => $a->id, 'employeeNameEn' => 'SOON1', 'visaExpiryDate' => '2026-12-20', 'status' => 'active']);
        Employee::factory()->create(['employer_id' => $a->id, 'employeeNameEn' => 'LATER', 'visaExpiryDate' => '2027-06-01', 'status' => 'active']);
        Employee::factory()->create(['employer_id' => $b->id, 'employeeNameEn' => 'SOON2', 'visaExpiryDate' => '2027-01-05', 'status' => 'active']);
        Employee::factory()->create(['employer_id' => $b->id, 'employeeNameEn' => 'GONE', 'visaExpiryDate' => '2026-12-15', 'status' => 'active', 'terminated_at' => now()]);
        Employee::factory()->create(['employer_id' => $b->id, 'employeeNameEn' => 'OLD', 'visaExpiryDate' => '2026-11-01', 'status' => 'active']);

        $r = $this->ask($this->staff(), 'วีซ่าหมดใน 60 วัน');
        $this->hub('POST', '/claim');
        $j = $this->hub('GET', "/requests/{$r->id}/employees?doc=visa&within_days=60")->assertOk()->json();
        $this->assertSame(2, $j['total']);
        $this->assertEqualsCanonicalizing(['SOON1', 'SOON2'], array_column($j['rows'], 'name'));
        $this->assertSame(1, $this->hub('GET', "/requests/{$r->id}/employees?doc=visa&expired=1")->json('total'));
        $this->assertSame(1, $this->hub('GET', "/requests/{$r->id}/employees?doc=visa&within_days=60&employer=".urlencode('บริษัท เอ'))->json('total'));

        // "ค้นหาไม่เจอ" — เจอคนที่แจ้งออก พร้อมบอกว่าทำไมไม่ขึ้นในเมนู
        $f = $this->hub('GET', "/requests/{$r->id}/find?q=GONE")->assertOk()->json('results.0');
        $this->assertSame('แจ้งออกแล้ว', $f['status']);
        $this->assertTrue($f['hidden_in_employee_menu']);

        // คนที่ไม่มีสิทธิ์ดูลูกจ้าง → เครื่องมือปฏิเสธ
        $r2 = $this->ask($this->staff(employees: false), 'นับลูกจ้าง');
        $this->hub('POST', '/claim');
        $this->hub('GET', "/requests/{$r2->id}/employees")->assertForbidden();
        // งานที่ไม่ได้กำลังทำ ใช้เครื่องมือไม่ได้
        $r3 = $this->ask($this->staff(), 'q');
        $this->hub('GET', "/requests/{$r3->id}/employees")->assertStatus(409);
    }

    public function test_missing_attachment_filters(): void
    {
        $e = Employer::factory()->create();
        Employee::factory()->create(['employer_id' => $e->id, 'employeePhoto' => 'photos/a.jpg', 'status' => 'active']);
        Employee::factory()->create(['employer_id' => $e->id, 'employeePhoto' => null, 'status' => 'active']);
        Employee::factory()->create(['employer_id' => $e->id, 'employeePhoto' => '', 'employee_doc_1' => 'p.pdf', 'status' => 'active']);
        $r = $this->ask($this->staff(), 'ใครยังไม่ได้แนบรูป');
        $this->hub('POST', '/claim');
        $this->assertSame(2, $this->hub('GET', "/requests/{$r->id}/employees?no_file=photo")->json('total'));
        $this->assertSame(2, $this->hub('GET', "/requests/{$r->id}/employees?no_file=passport_file")->json('total'));
        // ทุกคอลัมน์ไฟล์ต้องมีอยู่จริงในตาราง
        foreach (\App\Services\AiAssistant\EmployeeQuery::FILES as $key => [$cols]) {
            $this->assertSame(200, $this->hub('GET', "/requests/{$r->id}/employees?no_file={$key}")->status(), $key);
        }
    }

    public function test_missing_passport_number_is_not_the_same_as_missing_expiry(): void
    {
        $e = Employer::factory()->create();
        Employee::factory()->create(['employer_id' => $e->id, 'employeePassport' => 'MA111', 'passportExpiryDate' => null, 'status' => 'active']);
        Employee::factory()->create(['employer_id' => $e->id, 'employeePassport' => null, 'status' => 'active']);
        Employee::factory()->create(['employer_id' => $e->id, 'employeePassport' => '', 'status' => 'active']);
        $u = $this->staff();
        $r = $this->ask($u, 'ใครไม่มีข้อมูลพาสปอร์ต');
        $this->hub('POST', '/claim');
        $j = $this->hub('GET', "/requests/{$r->id}/employees?missing_field=passport_no")->json();
        $this->assertSame(2, $j['total']);
        $this->assertSame('ยังไม่ได้กรอกเลขพาสปอร์ต', $j['description']);

        // คำตอบเก็บตัวกรองไว้ → ปุ่มส่งออกขั้นสูงได้รายชื่อชุดเดียวกัน (ตามสิทธิ์คนกด)
        $this->hub('POST', "/requests/{$r->id}/reply", ['reply' => 'มี 2 คนค่ะ', 'data' => ['query' => [
            'filters' => ['missing_field' => 'passport_no'], 'total' => 2, 'columns' => ['employeeNameEn', 'password', 'employeePassport'],
        ]]])->assertOk();
        $r->refresh();
        $this->assertSame(['employeeNameEn', 'employeePassport'], $r->data['query']['columns']); // ไม่ติ๊กรหัสผ่านให้
        $ids = $this->actingAs($u)->getJson(route('ai-assistant.ids', $r->id))->assertOk()->json('ids');
        $this->assertCount(2, $ids);
        $this->actingAs($this->staff())->getJson(route('ai-assistant.ids', $r->id))->assertForbidden();

        // คำถามต่อไปเห็นตัวกรองของรอบก่อน (ต่องานได้)
        $r2 = $this->ask($u, 'ทำเป็น Excel ให้หน่อย');
        $hist = $this->hub('POST', '/claim')->json('request.history');
        $this->assertSame(['missing_field' => 'passport_no'], end($hist)['query']['filters']);
    }

    public function test_resolution_tab_and_billing_check(): void
    {
        Permission::findOrCreate('view-finance');
        $tab = \App\Models\ResolutionTab::create(['name' => 'ต่ออายุ ธ.ค.', 'type' => 'renewal', 'slug' => 'ren-'.uniqid()]);
        $a = Employer::factory()->create(['employerNameTh' => 'บริษัท เอ']);
        $b = Employer::factory()->create(['employerNameTh' => 'บริษัท บี']);
        Employee::factory()->count(2)->create(['employer_id' => $a->id, 'resolution_tab_id' => $tab->id, 'status' => 'renewal_pending']);
        Employee::factory()->create(['employer_id' => $a->id, 'resolution_tab_id' => $tab->id, 'status' => 'renewal_completed']);
        Employee::factory()->create(['employer_id' => $b->id, 'resolution_tab_id' => $tab->id, 'status' => 'renewal_pending']);
        Employee::factory()->create(['employer_id' => $b->id, 'status' => 'active']); // ไม่อยู่ในมติ
        $order = \App\Models\ProductionOrder::create(['employer_id' => $a->id, 'resolution_tab_id' => $tab->id, 'type' => 'employer', 'status' => 'pending']);
        \App\Models\FinancialTransaction::create(['production_order_id' => $order->id, 'type' => 'full_payment', 'amount' => 3000, 'paid_amount' => 1000, 'status' => 'partial']);

        $u = $this->staff();
        $u->givePermissionTo('view-finance');
        $r = $this->ask($u, 'ใครในมติต่ออายุยังไม่ได้วางบิล');
        $this->hub('POST', '/claim');
        $list = $this->hub('GET', "/requests/{$r->id}/resolutions?type=renewal")->assertOk()->json('tabs');
        $this->assertSame(4, collect($list)->firstWhere('resolution_tab', $tab->id)['employees']);

        $j = $this->hub('GET', "/requests/{$r->id}/resolutions?tab=".urlencode('ธ.ค.'))->assertOk()->json();
        $this->assertSame(4, $j['employees']);
        $this->assertSame(1, $j['employers_not_billed']);
        $ea = collect($j['by_employer'])->firstWhere('employer', 'บริษัท เอ');
        $this->assertSame([2, 1, 'วางบิลแล้ว'], [$ea['pending'], $ea['completed'], $ea['billed']]);
        $this->assertEquals(2000, $ea['outstanding']);

        // ลูกจ้างในแท็บที่นายจ้างยังไม่วางบิล
        $this->assertSame(1, $this->hub('GET', "/requests/{$r->id}/employees?resolution_tab={$tab->id}&billed=no")->json('total'));
        $this->assertSame(2, $this->hub('GET', "/requests/{$r->id}/employees?resolution_tab={$tab->id}&resolution_status=pending&billed=yes")->json('total'));

        // ไม่มีสิทธิ์การเงิน → ไม่เห็นยอดเงิน แต่รู้ว่าวางบิลหรือยัง
        $r2 = $this->ask($this->staff(), 'q');
        $this->hub('POST', '/claim');
        $j2 = $this->hub('GET', "/requests/{$r2->id}/resolutions?tab={$tab->id}")->json();
        $this->assertFalse($j2['finance_visible']);
        $this->assertArrayNotHasKey('outstanding', $j2['by_employer'][0]);
    }

    public function test_employer_account_only_sees_own_workers(): void
    {
        $a = Employer::factory()->create();
        $b = Employer::factory()->create();
        Employee::factory()->count(2)->create(['employer_id' => $a->id, 'status' => 'active']);
        Employee::factory()->count(3)->create(['employer_id' => $b->id, 'status' => 'active']);
        $u = User::factory()->create();
        $u->assignRole('employer');
        $u->givePermissionTo(['use-ai-assistant', 'view-employees']);
        $a->update(['user_id' => $u->id]);

        // บัญชีลูกค้า (นายจ้าง) ส่งคำถามจากหน้าเว็บไม่ได้อยู่แล้ว (RestrictCustomerWrites) — ทดสอบ scope ของเครื่องมือโดยตรง
        $r = AiRequest::create(['user_id' => $u->id, 'message' => 'นับลูกจ้าง', 'status' => 'queued']);
        $this->hub('POST', '/claim');
        $this->assertSame(2, $this->hub('GET', "/requests/{$r->id}/employees")->json('total'));
    }

    public function test_export_excel_and_zip_by_employer(): void
    {
        $a = Employer::factory()->create(['employerNameTh' => 'บริษัท เอ']);
        $b = Employer::factory()->create(['employerNameTh' => 'บริษัท บี']);
        Employee::factory()->create(['employer_id' => $a->id, 'employeePassport' => '012345', 'status' => 'active']);
        Employee::factory()->create(['employer_id' => $b->id, 'status' => 'active']);
        $u = $this->staff();
        $r = AiRequest::create(['user_id' => $u->id, 'message' => 'x', 'status' => 'done', 'reply' => 'y',
            'data' => ['export' => ['filters' => [], 'split' => null, 'label' => 'ดาวน์โหลด']]]);

        $res = $this->actingAs($u)->get(route('ai-assistant.export', $r->id))->assertOk();
        $this->assertStringContainsString('.xlsx', $res->headers->get('content-disposition'));
        $file = $res->baseResponse->getFile()->getPathname();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file)->getActiveSheet();
        $this->assertSame(2, $sheet->getHighestRow() - 2);
        $this->assertContains('012345', array_merge(...$sheet->toArray())); // เลข 0 นำหน้าไม่หาย

        $r->update(['data' => ['export' => ['filters' => [], 'split' => 'employer']]]);
        $res = $this->actingAs($u)->get(route('ai-assistant.export', $r->id))->assertOk();
        $zip = new \ZipArchive;
        $zip->open($res->baseResponse->getFile()->getPathname());
        $this->assertSame(2, $zip->numFiles);

        // คนอื่นกดลิงก์ของเราไม่ได้
        $this->actingAs($this->staff())->get(route('ai-assistant.export', $r->id))->assertForbidden();
        $this->assertDatabaseHas('activity_logs', ['action' => 'export', 'user_id' => $u->id]);
    }

    public function test_floating_button_renders_only_with_permission(): void
    {
        $this->actingAs($this->staff())->get(route('ai-assistant.state'))->assertOk();
        $html = view('partials._ai_assistant')->render();
        $this->assertStringContainsString('id="aiaFab"', $html);
        $this->actingAs($this->staff(ai: false));
        $this->assertStringNotContainsString('id="aiaFab"', view('partials._ai_assistant')->render());
    }
}
