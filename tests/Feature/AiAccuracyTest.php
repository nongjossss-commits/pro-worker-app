<?php

namespace Tests\Feature;

use App\Helpers\ActivityLogHelper;
use App\Models\AiDocJob;
use App\Models\AiUpdateJob;
use App\Models\User;
use App\Services\AiAssistant\AiAccuracy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** 2026-12-10 — ความแม่นของ AI (เทียบค่าที่ AI เสนอกับที่คนบันทึก) + หน้ารวมทุกการบันทึกที่มาจากงาน AI */
class AiAccuracyTest extends TestCase
{
    use RefreshDatabase;

    public function test_compare_states(): void
    {
        $c = AiAccuracy::compare(
            ['employeeNameEn' => 'naing  lin', 'employeePassport' => 'MG1', 'employeeDob' => '1990-01-02', 'visaType' => 'NV', 'pinkCardNo' => ''],
            ['employeeNameEn' => 'NAING LIN', 'employeePassport' => 'MG2', 'employeeDob' => '1990-01-02 00:00:00', 'employeeWorkPermit' => '123']
        );
        $this->assertSame(['employeeNameEn' => 'same', 'employeePassport' => 'fixed', 'employeeDob' => 'same', 'visaType' => 'dropped', 'employeeWorkPermit' => 'missed'], $c);
    }

    public function test_report_and_pages(): void
    {
        $this->withoutVite();
        Role::findOrCreate('super-admin');
        foreach (['use-ai-assistant', 'edit-employees'] as $p) {
            Permission::findOrCreate($p);
        }
        $u = User::factory()->create();
        $u->assignRole('super-admin');
        $u->givePermissionTo(['use-ai-assistant', 'edit-employees']);

        AiDocJob::create(['user_id' => $u->id, 'status' => 'done', 'inputs' => [], 'approvals' => [
            'a.pdf' => ['by' => $u->id, 'pages' => 4, 'check' => ['employeePassport' => 'same', 'employeeDob' => 'fixed']],
            'b.pdf' => ['by' => $u->id, 'pages' => 3, 'check' => ['employeePassport' => 'same', 'employeeDob' => 'same', 'employeeWorkPermit' => 'missed']],
            'old.pdf' => ['by' => $u->id],                                        // ก่อนมีระบบวัดผล — ไม่นับ
        ]]);
        AiUpdateJob::create(['user_id' => $u->id, 'kind' => 'batch', 'status' => 'done', 'applied_at' => now(), 'result' => ['updated' => [1, 2, 3]]]);
        AiUpdateJob::create(['user_id' => $u->id, 'kind' => 'batch', 'status' => 'ready']);

        $r = AiAccuracy::report();
        $this->assertSame(2, $r['people']);
        $this->assertSame(75.0, (float) $r['overall']);                         // 3 ถูก จาก 4 ช่องที่ AI เติม (ช่องที่ AI ไม่ได้เติมไม่นับ)
        $dob = $r['fields']->firstWhere('field', 'employeeDob');
        $this->assertSame([1, 1, 50.0], [$dob['right'], $dob['fixed'], (float) $dob['rate']]);
        $this->assertSame(1, $r['fields']->firstWhere('field', 'employeeWorkPermit')['missed']);
        $this->assertSame(['kind' => 'batch', 'made' => 2, 'saved' => 1, 'items' => 3], $r['proposals']->first());

        $this->actingAs($u)->get(route('ai-learning.index', ['tab' => 'accuracy']))->assertOk()->assertSee('75%');

        // หน้ารวมการบันทึกจากงาน AI
        $this->actingAs($u);
        ActivityLogHelper::logAction('update', 'ผู้ช่วย AI: แก้ข้อมูล 3 คน (คนอนุมัติ)', null, null, []);
        ActivityLogHelper::logAction('update', 'แก้เองไม่เกี่ยวกับ AI', null, null, []);
        $this->get(route('ai-learning.index', ['tab' => 'changes']))->assertOk()
            ->assertSee('ผู้ช่วย AI: แก้ข้อมูล 3 คน')->assertDontSee('แก้เองไม่เกี่ยวกับ AI');
    }
}
