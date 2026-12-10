<?php

namespace App\Services\AiAssistant;

use App\Http\Controllers\AiUpdateController;
use App\Models\AiRequest;
use App\Models\AiUpdateJob;
use App\Models\Employee;
use App\Models\Employer;
use Throwable;

/**
 * แชทตอบผลเองเมื่อเครื่อง AI อ่านเอกสารเสร็จ (2026-12-10)
 * เช่น "ลูกจ้างรายนี้มีในโปรแกรมแล้วหรือยัง" + แนบไฟล์ → ข้อความในแชทรอสถานะ reading
 * → อ่านเสร็จ: จับคู่กับคนในระบบ (planPeople เดิม) แล้วเขียนคำตอบเป็นภาษาคน: มีแล้ว / น่าจะใช่ / ไม่พบ
 * ไม่บันทึกอะไร — การอัปเดต / สร้างใหม่ ยังต้องกดเปิดแล้วอนุมัติเหมือนเดิม
 */
class ChatFollowup
{
    public const STATUS = 'reading';

    public static function resolve(AiRequest $r): AiRequest
    {
        if ($r->status !== self::STATUS || empty($r->data['follow']['job'])) {
            return $r;
        }
        $job = AiUpdateJob::find($r->data['follow']['job']);
        $doc = $job?->docJob;
        if (! $job || ! $doc) {
            return self::finish($r, __('I could not find that job any more.'));
        }
        if ($doc->status === 'failed') {
            return self::finish($r, __('The AI computer could not read the documents: :e', ['e' => $doc->error ?: '—']));
        }
        if ($doc->status !== 'done') {
            return $r;                                                     // ยังอ่านอยู่
        }
        try {
            if ($job->status === 'queued') {
                app(AiUpdateController::class)->planPeople($job, $doc);
                $job->refresh();
            }

            return self::finish($r, self::answer($job, $r->data['follow']['mode'] ?? 'check'));
        } catch (Throwable $e) {
            report($e);

            return self::finish($r, __('Something went wrong, please try again.'));
        }
    }

    /** ผลจับคู่ → ข้อความตอบในแชท */
    public static function answer(AiUpdateJob $job, string $mode): string
    {
        $lines = $job->plan['lines'] ?? [];
        $ids = collect($lines)->flatMap(fn ($l) => array_filter(array_merge([$l['employee_id'] ?? null], $l['candidates'] ?? [])))->unique()->all();
        $people = Employee::query()->whereIn('id', $ids)->get(['id', 'employeeNameEn', 'employer_id'])->keyBy('id');
        $employers = Employer::query()->whereIn('id', $people->pluck('employer_id')->unique())->get(['id', 'employerNameTh', 'employerNameEn'])->keyBy('id');
        $who = function ($id) use ($people, $employers) {
            $p = $people[$id] ?? null;
            if (! $p) {
                return '—';
            }
            $e = $employers[$p->employer_id] ?? null;

            return $p->employeeNameEn.($e ? ' ('.($e->employerNameTh ?: $e->employerNameEn).')' : '');
        };
        $out = [];
        $notFound = 0;
        $canFill = 0;
        foreach ($lines as $l) {
            $name = $l['name'] ?: $l['file'];
            $fill = collect($l['changes'] ?? [])->where('kind', 'fill')->count();
            $renew = collect($l['changes'] ?? [])->where('kind', 'renew')->count();
            $slots = count(array_diff(array_keys($l['slots'] ?? []), $l['filled_slots'] ?? []));
            $canFill += ($fill || $renew || $slots) ? 1 : 0;
            $extra = array_filter([
                $fill ? __(':n empty field(s) can be filled from this document', ['n' => $fill]) : null,
                $renew ? __('newer document — :n field(s) can be replaced', ['n' => $renew]) : null,
                $slots ? __(':n file slot(s) still empty', ['n' => $slots]) : null,
            ]);
            $out[] = match ($l['level']) {
                'certain' => '✅ '.__(':name is already in the system: :who', ['name' => $name, 'who' => $who($l['employee_id'])]),
                'probable' => '🟡 '.__(':name — probably :who (same name, no document number in the system yet to confirm)', ['name' => $name, 'who' => $who($l['employee_id'])]),
                'ambiguous' => '⚠️ '.__(':name — several similar people: :list', ['name' => $name, 'list' => collect($l['candidates'] ?? [])->map($who)->implode(' / ')]),
                default => '❌ '.__(':name is not in the system yet', ['name' => $name]),
            }.($extra && in_array($l['level'], ['certain', 'probable'], true) ? "\n   · ".implode(' · ', $extra) : '');
            $notFound += $l['level'] === 'none' ? 1 : 0;
        }
        $next = [];
        if ($canFill) {
            $next[] = __('To update them from these documents, open the link below, check and approve.');
        }
        if ($notFound) {
            $next[] = __('To add the people not found, open the link below and press "Create … as new employees".');
        }
        if (! $next) {
            $next[] = __('Their data already matches these documents — nothing to update.');
        }
        $head = $mode === 'update' ? __('Done reading. Here is what I found:') : __('I checked the system:');

        return $head."\n".implode("\n", $out)."\n\n".implode(' ', $next).' '.__('Nothing has been saved.');
    }

    private static function finish(AiRequest $r, string $reply): AiRequest
    {
        $data = $r->data ?? [];
        unset($data['follow']);
        if (! empty($data['note'])) {                                         // เหตุผลที่สมอง AI ตีความคำสั่งแบบนี้
            $reply = '💡 '.$data['note']."\n\n".$reply;
            unset($data['note']);
        }
        $r->update(['status' => 'done', 'reply' => $reply, 'data' => $data, 'finished_at' => now()]);

        return $r;
    }
}
