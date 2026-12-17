<?php

namespace Tests\Feature;

use App\Models\AiRequest;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\User;
use App\Services\AiAssistant\NameMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** 2026-12-17 (เจ้าของ): ผู้ช่วย AI หาชื่อแบบคน — พิมพ์ผิด/เว้นวรรคต่าง/"ซีเคเอ็ม" = CKM ต้องหาเจอ หรือเสนอชื่อใกล้เคียงให้ถามกลับ */
class AiNameMatchTest extends TestCase
{
    use RefreshDatabase;

    private User $u;

    private Employer $ckm;

    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Role::findOrCreate('staff');
        foreach (['use-ai-assistant', 'view-employees'] as $p) {
            Permission::findOrCreate($p);
        }
        $this->u = User::factory()->create();
        $this->u->assignRole('staff');
        $this->u->givePermissionTo(['use-ai-assistant', 'view-employees']);
        $this->ckm = Employer::factory()->create(['employerNameTh' => 'บริษัท ซี เค เอ็ม อิเล็กทรอนิกส์ (ประเทศไทย) จำกัด', 'employerNameEn' => 'CKM Electronics (Thailand) Co., Ltd.']);
        $s1 = Employer::factory()->create(['employerNameTh' => 'บริษัท ซันโค เทอร์มอล เอ็นเนอร์ยี จำกัด', 'employerNameEn' => 'Sunko Thermal Energy Co., Ltd.']);
        $s2 = Employer::factory()->create(['employerNameTh' => 'บริษัท ซันโก้ พลาสติก จำกัด', 'employerNameEn' => 'Sungo Plastic Co., Ltd.']);
        foreach (['WIN BO BO', 'MAY LWIN OO', 'SI HWAE YONG'] as $n) {
            Employee::factory()->create(['employer_id' => $this->ckm->id, 'employeeNameEn' => $n]);
        }
        Employee::factory()->create(['employer_id' => $s1->id, 'employeeNameEn' => 'AUNG MYO THU']);
        Employee::factory()->create(['employer_id' => $s2->id, 'employeeNameEn' => 'ZAW ZAW']);
        $this->key = str_repeat('k', 40);
        config(['services.ai_hub.key' => $this->key]);
    }

    public function test_scores_read_like_a_person(): void
    {
        $keys = NameMatch::keys($this->ckm->employerNameTh, $this->ckm->employerNameEn);
        foreach (['ซีเคเอ็ม', 'CKM', 'ckm electronic', 'ซี เค เอ็ม', 'ซีเคเอม'] as $q) {
            $this->assertGreaterThanOrEqual(NameMatch::SURE, NameMatch::score($q, $keys), $q);
        }
        $this->assertLessThan(NameMatch::NEAR, NameMatch::score('ABC', $keys));
        $this->assertSame('williamssmith', NameMatch::norm('Mr. WILLIAMS SMITH'), 'stop words only as whole words');
    }

    private function ask(): AiRequest
    {
        $this->actingAs($this->u)->postJson(route('ai-assistant.ask'), ['message' => 'สรุปลูกจ้างบริษัทซีเคเอ็ม'])->assertOk();
        $r = AiRequest::latest('id')->first();
        $this->withHeaders(['X-AI-Hub-Key' => $this->key])->json('POST', '/ai-hub/claim')->assertOk();

        return $r;
    }

    public function test_employees_tool_understands_thai_spelled_acronym(): void
    {
        $r = $this->ask();
        $res = $this->withHeaders(['X-AI-Hub-Key' => $this->key])->json('GET', "/ai-hub/requests/{$r->id}/employees?employer=".urlencode('ซีเคเอ็ม'))->assertOk()->json();
        $this->assertSame(3, $res['total']);
        $this->assertSame($this->ckm->id, $res['employer_interpreted']['employer_id']);
        $this->assertSame($this->ckm->id, $res['filters']['employer_id']);
        $this->assertStringContainsString('ซี เค เอ็ม', $res['description']);
    }

    public function test_employer_name_put_in_the_worker_search_box_still_works(): void
    {
        $r = $this->ask();
        $get = fn (array $q) => $this->withHeaders(['X-AI-Hub-Key' => $this->key])->json('GET', "/ai-hub/requests/{$r->id}/employees?".http_build_query($q))->assertOk()->json();
        $this->assertSame(3, $get(['q' => 'ซีเคเอ็ม', 'employer' => 'ซีเคเอ็ม'])['total']);
        $this->assertSame(3, $get(['q' => 'ckm electronic'])['total']);
        $this->assertSame(1, $get(['q' => 'MAY LWIN'])['total'], 'a real worker name stays a worker search');
        $f = \App\Services\AiAssistant\EmployeeQuery::normalize(['doc' => 'work_permit', 'within_days' => 90, 'expires_on' => '2026-12-17']);
        $this->assertArrayNotHasKey('expires_on', $f, '"within N days" wins over a stray single date');
    }

    public function test_unsure_name_returns_choices_instead_of_guessing(): void
    {
        $r = $this->ask();
        $res = $this->withHeaders(['X-AI-Hub-Key' => $this->key])->json('GET', "/ai-hub/requests/{$r->id}/employees?employer=".urlencode('sunco'))->assertOk()->json();
        $this->assertArrayNotHasKey('employer_interpreted', $res);
        $this->assertSame(0, $res['total']);
        $this->assertNotEmpty($res['employer_suggestions']);
        $this->assertStringContainsString('ถามผู้ใช้', $res['hint']);

        $emp = $this->withHeaders(['X-AI-Hub-Key' => $this->key])->json('GET', "/ai-hub/requests/{$r->id}/employers?q=".urlencode('ซีเคเอม'))->assertOk()->json();
        $this->assertSame($this->ckm->id, $emp['similar'][0]['employer_id']);
        $this->assertSame(3, $emp['similar'][0]['active_employees']);
    }

    public function test_misspelt_worker_name_gets_suggestions(): void
    {
        $r = $this->ask();
        $res = $this->withHeaders(['X-AI-Hub-Key' => $this->key])->json('GET', "/ai-hub/requests/{$r->id}/find?q=".urlencode('MAY LWIN U'))->assertOk()->json();
        $this->assertSame(0, $res['count']);
        $this->assertSame('MAY LWIN OO', $res['name_suggestions'][0]['name']);
    }

    public function test_choice_taught_by_one_user_is_used_for_everyone(): void
    {
        $r = $this->ask();
        $h = ['X-AI-Hub-Key' => $this->key];
        $first = $this->withHeaders($h)->json('GET', "/ai-hub/requests/{$r->id}/employees?employer=".urlencode('สันโก'))->assertOk()->json();
        $this->assertSame('สันโก', $first['employer_typed']);
        $this->withHeaders($h)->postJson("/ai-hub/requests/{$r->id}/alias", ['typed' => 'สันโก', 'employer' => 'บริษัท ซันโก้ พลาสติก จำกัด'])->assertOk()->assertJson(['saved' => true]);
        $again = $this->withHeaders($h)->json('GET', "/ai-hub/requests/{$r->id}/employees?employer=".urlencode('สันโก'))->assertOk()->json();
        $this->assertSame(1, $again['total'], 'the taught name now goes straight to Sungo Plastic');
        $this->assertArrayHasKey('employer_interpreted', $again);
    }

    public function test_lessons_are_shared_and_untrusted_ones_wait_for_approval(): void
    {
        $r = $this->ask();
        $h = ['X-AI-Hub-Key' => $this->key];
        $res = $this->withHeaders($h)->postJson("/ai-hub/requests/{$r->id}/learn", ['rule' => 'ถ้าถามว่าใกล้หมดอายุ ให้ดูทั้งพาสปอร์ตและวีซ่า'])->assertOk()->json();
        $this->assertTrue($res['saved']);
        $k = \App\Models\AiKnowledge::find($res['id']);
        $this->assertSame(\App\Services\AiAssistant\DocsHub::canUpdate($this->u), $k->active);
        $this->withHeaders($h)->postJson("/ai-hub/requests/{$r->id}/learn", ['rule' => 'ถ้าถามว่าใกล้หมดอายุ ให้ดูทั้งพาสปอร์ตและวีซ่า'])->assertJson(['saved' => false, 'duplicate' => true]);

        // ความรู้ที่เกี่ยวกับคำถามขึ้นก่อน แม้จะเก่า
        $k->update(['active' => true]);
        foreach (range(1, 45) as $n) {
            \App\Models\AiKnowledge::create(['rule' => "เรื่องอื่นที่ไม่เกี่ยว ข้อ {$n} ค่าธรรมเนียมรายปี", 'source' => 'team', 'active' => true]);
        }
        $lines = \App\Models\AiKnowledge::forPrompt(40, 'ลูกจ้างที่พาสปอร์ตใกล้หมดอายุมีใครบ้าง');
        $this->assertCount(40, $lines);
        $this->assertStringContainsString('พาสปอร์ตและวีซ่า', $lines[0]);
    }
}
