<?php

namespace App\Services\AiAssistant;

use App\Helpers\ActivityLogHelper;
use App\Models\ActivityLog;
use App\Models\AiKnowledge;
use App\Models\AiQuestion;
use App\Models\Employee;
use App\Models\ResolutionTab;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * "ตา" + "ปาก" ของผู้ช่วย AI (Jarvis ระยะ 3–4, 2026-12-10)
 * อ่านประวัติการแก้ลูกจ้างของคน (activity_logs) แล้วตั้งคำถามเมื่อสงสัย — ไม่แก้ข้อมูลเอง
 *  1) correction    — ค่าที่ AI เติม (งานที่คนอนุมัติ, via=ai) แล้วมีคนมาแก้ทีหลัง → ช่องนี้ AI อ่านผิดแบบไหน
 *  2) pattern       — คนแก้ช่อง A แล้วมักแก้ช่อง B ด้วย → เป็นขั้นตอนปกติไหม ควรให้ AI เสนอไหม
 *  3) contradiction — วันหมดอายุที่คนกรอก ใกล้วันหมดอายุของกลุ่มมติแต่ไม่ตรง → พิมพ์ผิด หรือมีกรณีพิเศษ
 * เรื่องเดียวกันถามครั้งเดียว (fingerprint) · ตอบ/ปิดแล้วไม่เปิดใหม่ แค่นับว่าเห็นอีกกี่ครั้ง
 */
class AiObserver
{
    public const DAYS = 90;            // ดูย้อนหลัง

    public const MIN_CORRECTIONS = 2;  // แก้ค่าที่ AI เติมกี่ครั้งถึงถาม

    public const MIN_PAIR = 5;         // แก้คู่กันกี่ครั้งถึงถาม

    public const PAIR_SHARE = 0.6;     // และต้องเป็นสัดส่วนเท่าไรของครั้งที่แก้ช่องแรก

    /** วันหมดอายุของกลุ่มมติที่เจ้าของยืนยัน (docs/ai-knowledge/e-workpermit.md ข้อ 8) + ที่ตั้งไว้ในชื่อแท็บมติ */
    public const GROUP_DATES = ['2026-12-11', '2027-02-13', '2027-03-31', '2027-12-11'];

    /** ช่องที่ไม่ใช่ข้อมูลงาน (ไม่เอามาตั้งคำถาม) */
    private const IGNORE = ['id', 'updated_at', 'created_at', 'deleted_at', 'employee_status_updated_at', 'search_name', 'remember_token', 'last_login_at'];

    public static function groupDates(): array
    {
        $dates = self::GROUP_DATES;
        foreach (ResolutionTab::query()->pluck('name') as $n) {
            foreach (BatchEdit::dates((string) $n) as $d) {
                $dates[] = $d['date'];
            }
        }

        return array_values(array_unique($dates));
    }

    /** @return array{logs:int, corrections:int, questions:int} */
    public static function run(?Carbon $now = null): array
    {
        $now ??= now();
        $type = (new Employee)->getMorphClass();
        $since = $now->copy()->subDays(self::DAYS);
        $aiSet = [];          // [employee][field] => ['value' => v, 'at' => time]
        $corrections = [];    // field => [examples]
        $fieldCount = [];
        $pairCount = [];
        $near = [];           // contradiction examples
        $groups = self::groupDates();
        $logs = 0;

        ActivityLog::query()->where('subject_type', $type)->whereIn('action', ['create', 'update'])
            ->where('created_at', '>=', $since)->orderBy('id')
            ->chunk(500, function ($chunk) use (&$aiSet, &$corrections, &$fieldCount, &$pairCount, &$near, &$logs, $groups) {
                foreach ($chunk as $log) {
                    $logs++;
                    $p = $log->properties ?? [];
                    $attrs = array_diff_key((array) ($p['attributes'] ?? []), array_flip(self::IGNORE));
                    $old = (array) ($p['old'] ?? []);
                    $byAi = ($p['via'] ?? null) === 'ai';
                    $id = (int) $log->subject_id;
                    if ($byAi) {
                        foreach ($attrs as $f => $v) {
                            if ($v !== null && $v !== '' && ! is_array($v)) {
                                $aiSet[$id][$f] = ['value' => (string) $v, 'at' => $log->created_at];
                            }
                        }

                        continue;
                    }
                    if ($log->action !== 'update' || ! $log->user_id || ! $attrs) {
                        continue;
                    }
                    // 1) คนแก้ค่าที่ AI เติม (ภายใน 30 วัน)
                    foreach ($attrs as $f => $v) {
                        $was = $aiSet[$id][$f] ?? null;
                        if ($was && self::same($was['value'], $old[$f] ?? null) && ! self::same($was['value'], $v)
                            && $log->created_at->lte($was['at']->copy()->addDays(30))) {
                            $corrections[$f][] = ['employee_id' => $id, 'from' => Str::limit((string) $was['value'], 60), 'to' => Str::limit((string) $v, 60),
                                'user_id' => $log->user_id, 'at' => $log->created_at->format('Y-m-d H:i'), 'log_id' => $log->id];
                            unset($aiSet[$id][$f]);
                        }
                    }
                    // 2) แก้คู่กัน
                    $fs = array_keys($attrs);
                    sort($fs);
                    foreach ($fs as $a) {
                        $fieldCount[$a] = ($fieldCount[$a] ?? 0) + 1;
                    }
                    foreach ($fs as $i => $a) {
                        foreach (array_slice($fs, $i + 1) as $b) {
                            $pairCount[$a.'|'.$b] = ($pairCount[$a.'|'.$b] ?? 0) + 1;
                        }
                    }
                    // 3) วันหมดอายุใกล้วันของกลุ่มมติแต่ไม่ตรง (1–7 วัน)
                    foreach (['workPermitExpiryDate', 'visaExpiryDate'] as $f) {
                        if (empty($attrs[$f]) || ! preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $attrs[$f])) {
                            continue;
                        }
                        $d = Carbon::parse(substr((string) $attrs[$f], 0, 10));
                        foreach ($groups as $g) {
                            $diff = abs($d->diffInDays(Carbon::parse($g)));
                            if ($diff >= 1 && $diff <= 7) {
                                $near[$f.'|'.$g][] = ['employee_id' => $id, 'value' => $d->toDateString(), 'user_id' => $log->user_id, 'at' => $log->created_at->format('Y-m-d H:i'), 'log_id' => $log->id];
                            }
                        }
                    }
                }
            });

        $asked = 0;
        foreach ($corrections as $f => $ex) {
            if (count($ex) >= self::MIN_CORRECTIONS) {
                $label = ActivityLogHelper::getFieldLabel($f);
                $sample = collect($ex)->take(3)->map(fn ($e) => '"'.$e['from'].'" → "'.$e['to'].'"')->implode(', ');
                $asked += self::ask('correction', 'correction:'.$f, "คนแก้ \"{$label}\" ที่ AI กรอกให้ ".count($ex).' ครั้ง',
                    "ช่อง \"{$label}\" ที่ AI กรอกจากเอกสาร (และคนอนุมัติแล้ว) ถูกแก้ทีหลัง ".count($ex)." ครั้ง เช่น {$sample}\n"
                    .'AI อ่านผิดแบบไหน หรือควรดูจากเอกสาร/ช่องไหนแทน? ถ้ามีกติกา ช่วยบอกไว้ให้ AI จดจำ', ['field' => $f, 'examples' => array_slice($ex, 0, 10)], count($ex), $now);
            }
        }
        foreach ($pairCount as $k => $n) {
            [$a, $b] = explode('|', $k);
            foreach ([[$a, $b], [$b, $a]] as [$x, $y]) {
                if ($n >= self::MIN_PAIR && $n / max(1, $fieldCount[$x]) >= self::PAIR_SHARE) {
                    $lx = ActivityLogHelper::getFieldLabel($x);
                    $ly = ActivityLogHelper::getFieldLabel($y);
                    $asked += self::ask('pattern', 'pattern:'.$x.'>'.$y, "แก้ \"{$lx}\" แล้วมักแก้ \"{$ly}\" ด้วย",
                        "สังเกตว่าเวลาคนแก้ \"{$lx}\" จะแก้ \"{$ly}\" ไปพร้อมกัน {$n} จาก {$fieldCount[$x]} ครั้ง ใน ".self::DAYS." วันที่ผ่านมา\n"
                        ."เป็นขั้นตอนปกติไหม? ทั้งสองช่องเกี่ยวกันอย่างไร ควรให้ AI เสนอแก้ \"{$ly}\" ทุกครั้งที่มีคนแก้ \"{$lx}\" ไหม",
                        ['first' => $x, 'then' => $y, 'together' => $n, 'first_total' => $fieldCount[$x]], $n, $now);
                    break;
                }
            }
        }
        foreach ($near as $k => $ex) {
            [$f, $g] = explode('|', $k);
            $label = ActivityLogHelper::getFieldLabel($f);
            $gd = Carbon::parse($g)->format('d/m/Y');
            $vals = collect($ex)->pluck('value')->unique()->take(3)->map(fn ($v) => Carbon::parse($v)->format('d/m/Y'))->implode(', ');
            $asked += self::ask('contradiction', 'contradiction:'.$f.':'.$g, "\"{$label}\" ใกล้วันกลุ่มมติ {$gd} แต่ไม่ตรง",
                "จดไว้ว่ากลุ่มมติหมดอายุพร้อมกันวันที่ {$gd} แต่มีคนบันทึก \"{$label}\" เป็น {$vals} (".count($ex)." ครั้ง)\n"
                .'พิมพ์ผิด หรือมีกรณีพิเศษ (เช่น เป็น MOU / กลุ่มอื่น)? ถ้ามีวิธีสังเกต ช่วยบอกไว้', ['field' => $f, 'group_date' => $g, 'examples' => array_slice($ex, 0, 10)], count($ex), $now);
        }

        return ['logs' => $logs, 'corrections' => array_sum(array_map('count', $corrections)), 'questions' => $asked];
    }

    private static function same($a, $b): bool
    {
        $n = fn ($v) => preg_replace('/\s+/u', ' ', mb_strtolower(trim(preg_replace('/^(\d{4}-\d{2}-\d{2})[ T].*$/', '$1', (string) $v))));

        return $n($a) === $n($b);
    }

    /** ถามใหม่ หรือนับว่าเห็นอีก (ตอบ/ปิดแล้วไม่เปิดใหม่) — คืน 1 ถ้าเป็นคำถามใหม่ */
    private static function ask(string $kind, string $fp, string $title, string $body, array $evidence, int $count, Carbon $now): int
    {
        $q = AiQuestion::where('fingerprint', $fp)->first();
        if ($q) {
            $q->update(['seen_count' => $count, 'last_seen_at' => $now] + ($q->status === 'open' ? ['title' => $title, 'body' => $body, 'evidence' => $evidence] : []));

            return 0;
        }
        AiQuestion::create(['kind' => $kind, 'fingerprint' => $fp, 'title' => Str::limit($title, 250), 'body' => $body, 'evidence' => $evidence,
            'seen_count' => $count, 'status' => 'open', 'last_seen_at' => $now]);

        return 1;
    }

    /** สรุปรายสัปดาห์ (หน้า "AI อยากถาม") */
    public static function weekly(?Carbon $now = null): array
    {
        $now ??= now();
        $from = $now->copy()->subDays(7);
        $type = (new Employee)->getMorphClass();
        $ai = ActivityLog::where('subject_type', $type)->where('created_at', '>=', $from)->where('properties->via', 'ai');

        return [
            'from' => $from,
            'ai_created' => (clone $ai)->where('action', 'create')->count(),
            'ai_updated' => (clone $ai)->where('action', 'update')->count(),
            'new_questions' => AiQuestion::where('created_at', '>=', $from)->count(),
            'open_questions' => AiQuestion::where('status', 'open')->count(),
            'answered' => AiQuestion::where('answered_at', '>=', $from)->count(),
            'learned' => AiKnowledge::where('created_at', '>=', $from)->where('active', true)->count(),
            'corrections' => AiQuestion::where('kind', 'correction')->where('status', 'open')->get(['title', 'seen_count']),
        ];
    }
}
