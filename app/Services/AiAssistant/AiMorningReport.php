<?php

namespace App\Services\AiAssistant;

use App\Http\Controllers\AiHubController;
use App\Models\AiQuestion;
use App\Models\AiUpdateJob;
use App\Models\ResolutionTab;
use App\Models\User;
use App\Services\ExpoPushService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * รายงานตอนเช้าจาก AI (2026-12-10): ทุกเช้า AI ตรวจหาเรื่องที่ควรทำ แล้วเตรียมใบเสนอแก้ไขไว้ให้คนกดอนุมัติ
 * - เอกสารหมดอายุแล้ว / จะหมดใน 30 วัน (นับเฉพาะลูกจ้างที่ยังทำงาน)
 * - มติที่ยังมีคนยังไม่เริ่ม / ยังไม่มีวันนัด
 * - ข้อมูลสำคัญที่ยังว่าง (เลขพาสปอร์ต, วันหมดอายุ)
 * - วันที่ที่ยังเป็น พ.ศ. → เตรียมใบเสนอแปลงเป็น ค.ศ. ให้เลย (ยังไม่บันทึกจนกว่าคนกด)
 * - นัดหมายใน Workflow วันนี้ · คำถามที่ AI รอคำตอบ · เครื่อง AI ออนไลน์ไหม
 * AI ไม่แก้ข้อมูลเองจากรายงานนี้ ทุกอย่างผ่านใบเสนอแก้ไขที่คนอนุมัติ
 */
class AiMorningReport
{
    public const CACHE_KEY = 'ai_morning_report';

    public static function latest(): ?array
    {
        return Cache::get(self::CACHE_KEY);
    }

    /** @param  User|null  $owner  เจ้าของใบเสนอที่ AI เตรียม (ค่าเริ่มต้น: Super Admin คนแรก) */
    public static function build(?User $owner = null): array
    {
        $owner ??= User::role('super-admin')->orderBy('id')->first();
        $items = [];
        $add = function (string $level, string $title, int $count, ?string $ask = null, ?string $url = null) use (&$items) {
            if ($count > 0) {
                $items[] = compact('level', 'title', 'count', 'ask', 'url');
            }
        };
        $count = fn (array $q) => rescue(fn () => EmployeeQuery::build(EmployeeQuery::normalize($q))->count(), 0, false);

        // 1) เอกสารหมดอายุ / ใกล้หมด
        foreach (['work_permit', 'visa', 'passport'] as $doc) {
            $name = EmployeeQuery::DOCS[$doc][1];
            $add('danger', __(':doc already expired', ['doc' => $name]), $count(['doc' => $doc, 'expired' => true]), "ใครบ้างที่{$name}หมดอายุแล้ว");
            $add('warning', __(':doc expires within 30 days', ['doc' => $name]), $count(['doc' => $doc, 'within_days' => 30]), "ใครบ้างที่{$name}จะหมดอายุภายใน 30 วัน");
        }

        // 2) มติ: ยังไม่เริ่ม / ยังไม่มีนัด (เฉพาะคนที่ยังดำเนินการอยู่)
        foreach (ResolutionTab::query()->orderBy('type')->orderBy('sort_order')->get(['id', 'name', 'type']) as $tab) {
            $base = ['resolution_tab' => $tab->id, 'resolution_status' => 'pending'];
            $kind = $tab->type === 'renewal' ? 'มติต่ออายุ' : 'มติลงทะเบียน';
            $add('warning', __(':kind :tab — not started yet', ['kind' => $kind, 'tab' => $tab->name]), $count($base + ['resolution_step' => 0]), "{$kind} {$tab->name} ใครยังไม่เริ่ม");
            $add('info', __(':kind :tab — no appointment yet', ['kind' => $kind, 'tab' => $tab->name]), $count($base + ['missing_appointment' => true]), "{$kind} {$tab->name} ใครยังไม่มีนัด");
        }

        // 3) ข้อมูลสำคัญที่ยังว่าง
        foreach (['passport_no', 'passport_expiry', 'work_permit_expiry'] as $f) {
            $add('info', __('Missing: :field', ['field' => EmployeeQuery::FIELDS[$f][1]]), $count(['missing_field' => $f]), 'ใครบ้างที่ยังไม่มี'.EmployeeQuery::FIELDS[$f][1]);
        }

        // 4) นัดหมายใน Workflow วันนี้
        $today = rescue(fn () => WorkflowQuery::build(WorkflowQuery::normalize(['appointment_on' => now()->toDateString()]))->count(), 0, false);
        $add('info', __('Workflow appointments today'), $today, 'วันนี้มีนัดที่ไหนบ้าง');

        // 5) วันที่ที่ยังเป็น พ.ศ. → เตรียมใบเสนอให้ (ถ้ายังไม่มีใบที่รออนุมัติอยู่)
        $proposal = null;
        if ($owner) {
            $open = AiUpdateJob::where('kind', 'batch')->where('status', 'planned')->where('options->convert_be', true)->latest('id')->first();
            if ($open) {
                $proposal = $open;
            } else {
                try {
                    $proposal = BatchEdit::proposeConvertBe($owner);
                    $proposal->update(['options' => ($proposal->options ?? []) + ['from_morning' => true]]);
                } catch (Throwable $e) {
                    $proposal = null;                                       // ไม่มีวันที่ พ.ศ. เหลือ (abort 422) = ดีแล้ว
                }
            }
        }
        if ($proposal) {
            $people = count($proposal->plan['lines'] ?? []);
            $items[] = ['level' => 'proposal', 'title' => __('Dates still in B.E. — a proposal to convert them to C.E. is ready for approval'),
                'count' => $people ?: 1, 'ask' => null, 'url' => route('ai-updates.show', $proposal)];
        }

        // 6) งานของ AI เอง
        $add('info', __('Questions the AI is waiting for you to answer'), AiQuestion::where('status', 'open')->count(), null, route('ai-learning.index'));
        $hubOk = Cache::has(AiHubController::SEEN_CHAT_KEY);

        $report = ['at' => now()->toDateTimeString(), 'items' => $items, 'hub_online' => $hubOk,
            'total' => collect($items)->whereIn('level', ['danger', 'warning', 'proposal'])->count()];
        Cache::put(self::CACHE_KEY, $report, now()->addDays(3));

        return $report;
    }

    /** สรุปสั้นส่งเข้ามือถือ Super Admin */
    public static function push(array $report): void
    {
        if (! ExpoPushService::enabled() || ! $report['items']) {
            return;
        }
        $top = collect($report['items'])->sortBy(fn ($i) => ['danger' => 0, 'proposal' => 1, 'warning' => 2, 'info' => 3][$i['level']] ?? 9)->take(3)
            ->map(fn ($i) => $i['title'].' '.$i['count'])->implode(' · ');
        rescue(fn () => app(ExpoPushService::class)->toUsers(User::role('super-admin')->get(), fn () => [
            'title' => __('Morning report from the AI'),
            'body' => $top,
            'data' => ['kind' => 'ai_morning_report'],
        ]), fn ($e) => Log::warning('morning push failed', ['e' => $e->getMessage()]), false);
    }
}
