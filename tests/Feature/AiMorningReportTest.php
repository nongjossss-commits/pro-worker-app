<?php

namespace Tests\Feature;

use App\Models\AiUpdateJob;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\User;
use App\Services\AiAssistant\AiMorningReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** 2026-12-10 — รายงานตอนเช้าจาก AI: เจอเรื่องที่ควรทำ + เตรียมใบเสนอแก้ไข (ไม่บันทึกเอง) */
class AiMorningReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_finds_work_and_prepares_one_proposal_without_saving(): void
    {
        $this->withoutVite();
        Role::findOrCreate('super-admin');
        foreach (['use-ai-assistant', 'edit-employees'] as $p) {
            Permission::findOrCreate($p);
        }
        $u = User::factory()->create();
        $u->assignRole('super-admin');
        $u->givePermissionTo(['use-ai-assistant', 'edit-employees']);
        $er = Employer::factory()->create();
        Employee::factory()->create(['employer_id' => $er->id, 'workPermitExpiryDate' => now()->subDays(3)->toDateString()]);
        $be = Employee::factory()->create(['employer_id' => $er->id]);
        DB::table('employees')->where('id', $be->id)->update(['passportExpiryDate' => '2571-01-05']);   // ยังเป็น พ.ศ.

        $r = AiMorningReport::build();
        $titles = collect($r['items'])->pluck('title')->implode(' | ');
        $this->assertStringContainsString(__(':doc already expired', ['doc' => 'ใบอนุญาตทำงาน']), $titles);
        $prop = collect($r['items'])->firstWhere('level', 'proposal');
        $this->assertNotNull($prop, 'B.E. dates → a proposal is prepared');
        $job = AiUpdateJob::where('kind', 'batch')->firstOrFail();
        $this->assertSame('planned', $job->status);
        $this->assertSame($u->id, $job->user_id);
        $this->assertSame('2571-01-05', DB::table('employees')->where('id', $be->id)->value('passportExpiryDate'), 'nothing saved before approval');

        AiMorningReport::build();
        $this->assertSame(1, AiUpdateJob::where('kind', 'batch')->count(), 'no duplicate proposal next morning');

        $this->actingAs($u)->get(route('ai-learning.index', ['tab' => 'morning']))->assertOk()->assertSee(__('Review and approve'));
        $this->actingAs($u)->post(route('ai-learning.morning'))->assertRedirect();
    }
}
