<?php

namespace App\Services\AiAssistant;

use App\Models\ActivityLog;
use App\Models\AiDocJob;
use App\Models\AiDocLesson;
use App\Models\AiUpdateJob;
use Illuminate\Support\Carbon;

/**
 * ความแม่นของ AI (2026-12-10): เทียบสิ่งที่ AI เสนอ กับสิ่งที่คนบันทึกจริง
 * - อ่านเอกสาร → สร้างลูกจ้าง: ทีละช่อง (ชื่อ, เลขพาสปอร์ต, วันเกิด ...) ตอนกดยืนยัน (AiDocController::confirm)
 * - จัดหน้าเอกสารเข้าช่อง: หน้าที่คนย้ายช่อง (AiDocLesson) เทียบกับหน้าที่ใช้ทั้งหมด
 * - ใบเสนอแก้ไข: กี่ใบที่คนกดบันทึก / กี่รายการที่ถูกบันทึก
 * ไม่ต้องมีตารางใหม่: ผลเทียบเก็บใน ai_doc_jobs.approvals[file].check
 */
class AiAccuracy
{
    public const SAME = 'same';       // AI ถูก คนไม่แก้

    public const FIXED = 'fixed';     // AI เติม แต่คนแก้เป็นค่าอื่น

    public const DROPPED = 'dropped'; // AI เติม แต่คนลบทิ้ง

    public const MISSED = 'missed';   // AI ไม่ได้เติม คนเติมเอง

    /** ชื่อช่องที่คนอ่านเข้าใจ (ช่องเสริมใช้ชื่อจาก DocDraft::EXTRA) */
    public static function label(string $field): string
    {
        $core = [
            'employeeTitleEn' => 'Prefix (EN)', 'employeeTitleTh' => 'Prefix (TH)', 'employeeGender' => 'Gender',
            'employeeNameEn' => 'Full Name (EN)', 'employeeNationality' => 'Nationality', 'employeePassport' => 'Passport No.',
            'passportType' => 'Passport type', 'passport_type_cambodia' => 'Passport type', 'employeeDob' => 'Date of birth',
            'passportExpiryDate' => 'Passport expiry', 'visaExpiryDate' => 'Visa expiry', 'employeeWorkPermit' => 'Work permit No.',
            'workPermitExpiryDate' => 'Work permit expiry', 'employee_id_number' => 'ID number', 'pinkCardNo' => 'Pink card No.',
        ];

        return __($core[$field] ?? (DocDraft::EXTRA[$field][0] ?? $field));
    }

    private static function norm($v): string
    {
        $v = trim((string) $v);
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $v)) {
            return substr($v, 0, 10);
        }

        return mb_strtoupper(preg_replace('/\s+/u', ' ', $v));
    }

    /** @return array<string,string> ช่อง => same|fixed|dropped|missed (ช่องที่ว่างทั้งสองฝั่งไม่นับ) */
    public static function compare(array $ai, array $final): array
    {
        $out = [];
        foreach (array_unique(array_merge(array_keys($ai), array_keys($final))) as $k) {
            $a = self::norm($ai[$k] ?? '');
            $f = self::norm($final[$k] ?? '');
            if ($a === '' && $f === '') {
                continue;
            }
            $out[$k] = match (true) {
                $a === $f => self::SAME,
                $a === '' => self::MISSED,
                $f === '' => self::DROPPED,
                default => self::FIXED,
            };
        }

        return $out;
    }

    /** สรุปย้อนหลัง $days วัน */
    public static function report(int $days = 90): array
    {
        $since = Carbon::now()->subDays($days);

        // 1) อ่านเอกสาร: ทีละช่อง
        $fields = [];
        $people = 0;
        $pages = 0;
        AiDocJob::where('updated_at', '>=', $since)->whereNotNull('approvals')->orderBy('id')
            ->each(function (AiDocJob $job) use (&$fields, &$people, &$pages) {
                foreach ($job->approvals ?? [] as $file => $a) {
                    if (! isset($a['check'])) {
                        continue;                                   // ยืนยันก่อนมีระบบวัดผล
                    }
                    $people++;
                    $pages += (int) ($a['pages'] ?? 0);
                    foreach ($a['check'] as $k => $state) {
                        $fields[$k] ??= [self::SAME => 0, self::FIXED => 0, self::DROPPED => 0, self::MISSED => 0];
                        $fields[$k][$state] = ($fields[$k][$state] ?? 0) + 1;
                    }
                }
            });
        // อัปเดตลูกจ้างเดิมจากเอกสาร (2026-12-10): ผลเทียบเก็บใน ai_update_jobs.result.checks
        AiUpdateJob::where('kind', 'people')->whereNotNull('applied_at')->where('applied_at', '>=', $since)->orderBy('id')
            ->each(function (AiUpdateJob $j) use (&$fields, &$people) {
                foreach ((array) ($j->result['checks'] ?? []) as $check) {
                    $people++;
                    foreach ((array) $check as $k => $state) {
                        $fields[$k] ??= [self::SAME => 0, self::FIXED => 0, self::DROPPED => 0, self::MISSED => 0];
                        $fields[$k][$state] = ($fields[$k][$state] ?? 0) + 1;
                    }
                }
            });
        $rows = collect($fields)->map(function ($c, $k) {
            $filled = $c[self::SAME] + $c[self::FIXED] + $c[self::DROPPED];

            return ['field' => $k, 'label' => self::label($k), 'right' => $c[self::SAME], 'fixed' => $c[self::FIXED] + $c[self::DROPPED],
                'missed' => $c[self::MISSED], 'filled' => $filled, 'rate' => $filled ? round($c[self::SAME] * 100 / $filled) : null];
        })->sortBy(fn ($r) => [$r['rate'] ?? 999, -$r['filled']])->values();
        $filled = $rows->sum('filled');

        // 2) จัดหน้าเข้าช่อง
        $moved = AiDocLesson::where('created_at', '>=', $since)->count();
        // ที่ AI จัดช่องผิดแล้วคนย้าย: AI คิดว่าเป็นเอกสารอะไร / AI วางช่องไหน → คนย้ายไปช่องไหน (2026-12-21)
        $slotNames = DocDraft::slots() + ['loose' => __('Not attached')];
        $moves = AiDocLesson::where('created_at', '>=', $since)->get(['ai_type', 'from_slot', 'slot', 'words'])
            ->groupBy(fn ($l) => ($l->ai_type ?? '').'|'.($l->from_slot ?? '').'|'.$l->slot)
            ->map(fn ($g) => ['ai_type' => $g->first()->ai_type, 'from' => $slotNames[$g->first()->from_slot] ?? ($g->first()->from_slot ?: '—'),
                'to' => $slotNames[$g->first()->slot] ?? $g->first()->slot, 'n' => $g->count(), 'words' => $g->whereNotNull('words')->count()])
            ->sortByDesc('n')->take(20)->values();

        // 3) ใบเสนอแก้ไข
        $kinds = AiUpdateJob::where('created_at', '>=', $since)->get(['kind', 'status', 'applied_at', 'result'])
            ->groupBy('kind')->map(fn ($g, $kind) => [
                'kind' => $kind,
                'made' => $g->count(),
                'saved' => $g->whereNotNull('applied_at')->count(),
                'items' => $g->sum(fn ($j) => is_array($j->result['updated'] ?? null) ? count($j->result['updated']) : (int) ($j->result['updated'] ?? 0)),
            ])->values();

        return [
            'days' => $days,
            'people' => $people,
            'fields' => $rows,
            'overall' => $filled ? round($rows->sum('right') * 100 / $filled) : null,
            'pages' => $pages,
            'pages_moved' => $moved,
            'moves' => $moves,
            'pages_rate' => $pages ? max(0, round(($pages - $moved) * 100 / $pages)) : null,
            'proposals' => $kinds,
        ];
    }

    /** ทุกการบันทึกที่มาจากงาน AI (คนอนุมัติแล้ว) — ล่าสุดก่อน */
    public static function changes(int $limit = 200)
    {
        return ActivityLog::with('user:id,name')
            ->where(fn ($q) => $q->where('properties', 'like', '%"via":"ai"%')->orWhere('description', 'like', 'ผู้ช่วย AI:%'))
            ->latest('id')->limit($limit)->get();
    }
}
