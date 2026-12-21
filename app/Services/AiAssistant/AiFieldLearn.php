<?php

namespace App\Services\AiAssistant;

use App\Models\AiDocJob;
use App\Models\AiDocLesson;
use App\Models\AiFieldLesson;
use Illuminate\Support\Facades\Auth;

/**
 * เรียนรู้จากที่คนแก้ตอนอนุมัติ (2026-12-10)
 * 1) ช่องข้อมูล: คนกรอกค่าที่ AI ไม่ได้เติม/เติมผิด → หาค่านั้นในตัวหนังสือของหน้าเอกสาร (OCR)
 *    เจอ → จำ "ช่อง F อยู่หลังคำ X ในเอกสารชนิด T รูปแบบ S" (ไม่เก็บค่าจริง) · ไม่เจอ = ข้อมูลจากที่อื่น ไม่ต้องจำ
 * 2) ช่องไฟล์: คนย้ายหน้าเอกสารไปช่องอื่น → จำลายนิ้วมือหน้า (AiDocLesson) ให้ครั้งหน้าจัดเหมือนคน
 */
class AiFieldLearn
{
    public const DATE_FIELDS = ['employeeDob', 'passportExpiryDate', 'visaExpiryDate', 'workPermitExpiryDate', 'passport_issue_date', 'visaEndorsementDate',
        'startDate', 'workPermitIssueDate', 'ninetyDayReportDate'];

    /** รูปแบบค่า: วันที่ → date · อื่น ๆ ตัวอักษร → A ตัวเลข → 9 (ตัด ช่องว่าง - / .) */
    public static function shape(string $field, string $value): ?string
    {
        if (in_array($field, self::DATE_FIELDS, true)) {
            return 'date';
        }
        $v = strtoupper(preg_replace('/[\s\-\/.]/u', '', $value));
        if (mb_strlen($v) < 4 || mb_strlen($v) > 30 || ! preg_match('/^[A-Z0-9]+$/', $v) || ! preg_match('/\d/', $v)) {
            return null;                                                     // ชื่อ / ภาษาไทย / ไม่มีตัวเลข / สั้นเกิน — ไม่เรียนแบบนี้ (เรียนเฉพาะเลขเอกสารและวันที่)
        }

        return preg_replace(['/[A-Z]/', '/[0-9]/'], ['A', '9'], $v);
    }

    /** หน้าตาค่านี้ในเอกสาร (เช่น วันที่หลายแบบ พ.ศ./ค.ศ.) — เทียบแบบตัดช่องว่างและเครื่องหมาย */
    private static function needles(string $field, string $value): array
    {
        if (in_array($field, self::DATE_FIELDS, true) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            $out = [];
            foreach ([(int) $m[1], (int) $m[1] + 543] as $y) {
                foreach (['%02d%02d%04d', '%d%d%04d'] as $f) {
                    $out[] = sprintf($f, (int) $m[3], (int) $m[2], $y);
                }
            }
            $out[] = $m[1].$m[2].$m[3];

            return array_unique($out);
        }

        return [strtolower(preg_replace('/[\s\-\/.]/u', '', $value))];
    }

    private static function squash(string $t): string
    {
        return strtolower(preg_replace('/[\s\-\/.]/u', '', $t));
    }

    /** หาค่าในหน้าเอกสารของไฟล์นี้ → ['page' => P, 'before' => ป้ายหน้าค่า] หรือ null */
    public static function locate(array $file, string $field, string $value, ?string $prefer = null): ?array
    {
        $needles = array_filter(self::needles($field, $value), fn ($n) => mb_strlen($n) >= 4);
        $pages = $file['pages'] ?? [];
        // หน้าที่คนเปิดดูอยู่ตอนกรอกช่องนี้ (แผงดูเอกสาร) → หาในหน้านั้นก่อน
        if ($prefer && ($pp = self::pageOf($file, $prefer))) {
            $pages = array_merge([$pp], array_values(array_filter($pages, fn ($p) => ($p['page'] ?? null) !== ($pp['page'] ?? null))));
        }
        foreach ($pages as $p) {
            $lines = array_values(array_filter((array) ($p['ocr'] ?? []), 'is_string'));
            foreach ($lines as $i => $line) {
                $sq = self::squash($line);
                foreach ($needles as $n) {
                    $k = mb_strpos($sq, $n);
                    if ($k === false) {
                        continue;
                    }
                    $before = trim(mb_substr($sq, max(0, $k - 30), min($k, 30)));
                    if (mb_strlen(preg_replace('/[^\p{L}]/u', '', $before)) < 2) {
                        $before = mb_substr(self::squash($lines[$i - 1] ?? ''), -30);   // ค่าอยู่ต้นบรรทัด → ใช้บรรทัดก่อนหน้าเป็นป้าย
                    }
                    if (mb_strlen(preg_replace('/[^\p{L}]/u', '', $before)) < 2) {
                        return null;
                    }

                    return ['page' => $p, 'before' => $before];
                }
            }
        }

        return null;
    }

    /** คนกรอก/แก้ค่าช่องนี้ตอนอนุมัติ → จำไว้ถ้าเจอในเอกสาร · คืน true ถ้าจำ */
    public static function learnField(AiDocJob $doc, array $file, string $field, string $value, ?string $seenImage = null): bool
    {
        $shape = self::shape($field, $value);
        if (! $shape || ! ($hit = self::locate($file, $field, $value, $seenImage))) {
            return false;
        }
        $type = $hit['page']['type'] ?? null;
        AiFieldLesson::firstOrCreate(['field' => $field, 'doc_type' => $type, 'before' => mb_substr($hit['before'], 0, 80), 'shape' => $shape],
            ['user_id' => Auth::id(), 'ai_doc_job_id' => $doc->id]);

        return true;
    }

    /** หน้าที่เป็นเจ้าของรูปนี้ (รูปหน้า / ครอป / แผ่นบัตร) */
    public static function pageOf(array $file, string $image): ?array
    {
        foreach ($file['pages'] ?? [] as $p) {
            if ($p['image'] === $image || in_array($image, array_column($p['crops'] ?? [], 'file'), true)) {
                return $p;
            }
        }
        foreach ($file['card_sheets'] ?? [] as $sh) {
            if ($sh['file'] === $image) {
                return collect($file['pages'] ?? [])->firstWhere('page', $sh['pages'][0] ?? null);
            }
        }

        return null;
    }

    /** คนย้ายรูปไปช่องอื่นจากที่ AI วาง → จำลายนิ้วมือหน้า */
    public static function learnSlot(AiDocJob $doc, array $file, string $image, string $slot): bool
    {
        $p = self::pageOf($file, $image);
        if (! $p || empty($p['sig'])) {
            return false;
        }
        AiDocLesson::create(['sig' => $p['sig'], 'slot' => $slot, 'ai_type' => $p['type'] ?? null,
            'words' => self::pageWords($p['ocr'] ?? []) ?: null, 'user_id' => Auth::id(), 'ai_doc_job_id' => $doc->id]);

        return true;
    }

    /** ตัวคั่นคำ — ต้องตรงกับ page_words() ใน tools/docai/pipeline.py ของ AI Team Hub */
    private const WORD_SPLIT = '/[\s0-9๐-๙.,:;\/\\()\[\]{}"\'|_#*+=<>!?@&%$~^`-]+/u';

    /** คำของข้อความ (ตัวเล็ก ยาว ≥ 3 ตัวอักษร ไม่มีตัวเลข) */
    public static function words(string $text): array
    {
        $out = [];
        foreach (preg_split(self::WORD_SPLIT, mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $w) {
            if (mb_strlen($w) >= 3) {
                $out[$w] = true;
            }
        }

        return array_keys($out);
    }

    /**
     * คำบนหน้าเอกสาร (จาก OCR) สำหรับจำว่าเอกสารแบบนี้คนจัดไว้ช่องไหน (2026-12-21)
     * ตัดชื่อเจ้าของเอกสาร (ชื่อ/ชื่อพ่อ/ชื่อแม่) และตัวเลขทั้งหมดออก → เหลือคำของแบบฟอร์ม ไม่ใช่ข้อมูลของคน
     */
    public static function pageWords(array $ocrLines, array $fields = []): string
    {
        $drop = [];
        foreach (['employeeNameEn', 'employeeNameTh', 'father_name', 'mother_name', 'name_suffix'] as $f) {
            foreach (self::words((string) ($fields[$f] ?? '')) as $w) {
                $drop[$w] = true;
            }
        }
        $keep = array_values(array_filter(self::words(implode(' ', array_map('strval', $ocrLines))), fn ($w) => ! isset($drop[$w])));

        return implode(' ', array_slice($keep, 0, 80));
    }

    /**
     * บทเรียนเก่า (ก่อน 2026-12-21) ยังไม่มีคำบนหน้า / ช่องที่ AI วางไว้ → เติมจากผลการอ่านของชุดเอกสารเดิม
     * ชื่อเจ้าของตัดออกด้วยชื่อลูกจ้างที่สร้างจากไฟล์นั้น · คืนจำนวนที่เติมได้
     */
    public static function backfillLessons(): int
    {
        $n = 0;
        AiDocLesson::whereNull('words')->whereNotNull('ai_doc_job_id')->orderBy('id')->get()->groupBy('ai_doc_job_id')
            ->each(function ($lessons, $jobId) use (&$n) {
                $job = AiDocJob::find($jobId);
                if (! $job) {
                    return;
                }
                foreach ($job->result['files'] ?? [] as $file) {
                    $bySig = collect($file['pages'] ?? [])->keyBy(fn ($p) => $p['sig'] ?? '');
                    $empId = ($job->created_employees ?? [])[$file['file'] ?? ''] ?? null;
                    $emp = $empId ? \App\Models\Employee::withTrashed()->find($empId) : null;
                    $names = $emp ? ['employeeNameEn' => $emp->getRawOriginal('employeeNameEn'), 'employeeNameTh' => $emp->getRawOriginal('employeeNameTh'),
                        'father_name' => $emp->father_name ?? null, 'mother_name' => $emp->mother_name ?? null] : [];
                    $draft = null;
                    foreach ($lessons as $l) {
                        $p = $bySig[$l->sig] ?? null;
                        if (! $p) {
                            continue;
                        }
                        $draft ??= DocDraft::build($file);
                        $paths = array_merge([$p['image'] ?? ''], array_column($p['crops'] ?? [], 'file'));
                        $from = 'loose';
                        foreach ($draft['slots'] ?? [] as $slot => $items) {
                            if (array_intersect($paths, (array) $items)) {
                                $from = $slot;
                                break;
                            }
                        }
                        $l->update(['words' => self::pageWords($p['ocr'] ?? [], $names) ?: '', 'from_slot' => $l->from_slot ?? $from]);
                        $n++;
                    }
                }
            });

        return $n;
    }
}
