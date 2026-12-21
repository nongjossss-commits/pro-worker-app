<?php

namespace App\Services\AiAssistant;

use App\Models\AiDocJob;
use App\Support\OtherDocumentNames;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use setasign\Fpdi\Fpdi;

/**
 * ผู้ช่วย AI — สร้างลูกจ้างจากเอกสาร: แปลงผลที่เครื่อง AI อ่านได้ (ไฟล์ละ 1 คน) เป็น "การ์ดร่าง"
 * (ค่าตั้งต้นของช่องข้อมูล + ไฟล์ที่เสนอให้แนบแต่ละช่อง) และประกอบไฟล์แนบตอนกดยืนยัน
 * ค่าทั้งหมดเป็นแค่ข้อเสนอ คนต้องตรวจ/แก้แล้วกดยืนยันเอง
 */
class DocDraft
{
    /**
     * ช่องอื่นของฟอร์มลูกจ้างที่การ์ดร่างแสดงให้กรอก/แก้ได้ (2026-12-09) — [ช่อง => [ป้าย, หมวด, ชนิด]]
     * ช่องประกัน/รหัสผ่าน/ไฟล์ ไม่อยู่ที่นี่ (มีเงื่อนไขซับซ้อน — แก้ในหน้าลูกจ้างหลังสร้าง)
     */
    public const EXTRA = [
        'employeeNameTh' => ['Full Name (TH)', 'personal', 'text'],
        'name_suffix' => ['Name suffix', 'personal', 'text'],
        'father_name' => ['Father\'s name', 'personal', 'text'],
        'mother_name' => ['Mother\'s name', 'personal', 'text'],
        'height' => ['Height', 'personal', 'text'],
        'weight' => ['Weight', 'personal', 'text'],
        'employeePhone' => ['Phone', 'personal', 'text'],
        'passport_issue_date' => ['Passport issue date', 'passport', 'date'],
        'passport_issue_place' => ['Passport issue place', 'passport', 'text'],
        'visaType' => ['Visa type', 'passport', 'text'],
        'visa_issue_place' => ['Visa issue place', 'passport', 'text'],
        'visaEndorsementNo' => ['Visa endorsement No.', 'passport', 'text'],
        'visaEndorsementDate' => ['Visa endorsement date', 'passport', 'date'],
        'department' => ['Department', 'work', 'text'],
        'job_title' => ['Job title', 'work', 'text'],
        'startDate' => ['Start date', 'work', 'date'],
        'employer_employee_id' => ['Employee code (employer)', 'work', 'text'],
        'workPermitIssueDate' => ['Work permit issue date', 'work', 'date'],
        'ninetyDayReportDate' => ['90-day report', 'work', 'date'],
        'name_list_number' => ['RA No. (outsource)', 'numbers', 'text'],
        'tax_id_number' => ['Tax ID', 'numbers', 'text'],
        'social_security_number' => ['Social security No.', 'numbers', 'text'],
        'bank_name' => ['Bank', 'numbers', 'text'],
        'bank_account_number' => ['Bank account No.', 'numbers', 'text'],
    ];

    public const NATIONALITY = ['MMR' => 'เมียนมา', 'LAO' => 'ลาว', 'KHM' => 'กัมพูชา', 'VNM' => 'เวียดนาม', 'THA' => 'ไทย'];

    /** ชื่อชนิดเอกสารที่ AI เดา (แสดงใต้รูปหน้า) — gov_receipt / temp_permit เพิ่ม 2026-12-21 (เดิมขึ้นเป็นรหัส) */
    public static function typeLabels(): array
    {
        return [
            'passport' => __('Passport'), 'ci_book' => __('CI book'), 'passport_page' => __('Passport stamp page'), 'visa' => __('Visa'),
            'work_permit_card' => __('Work permit card'), 'card_back' => __('Card back'), 'pink_card' => __('Pink card'),
            'work_permit_form' => __('Form'), 'receipt' => __('Receipt'), 'gov_receipt' => __('Government receipt'),
            'temp_permit' => __('Document used in place of a work permit'), 'appointment' => __('Appointment slip'),
            'health_certificate' => __('Medical certificate'), 'insurance' => __('Insurance'), 'photo' => __('Photo'), 'other' => __('Other'),
        ];
    }

    /** ช่องแนบที่การ์ดร่างใช้ (ชื่อเดียวกับหน้าแก้ไขลูกจ้าง) */
    public static function slots(): array
    {
        $s = [
            'employee_doc_1' => __('1. Passport'),
            'employee_doc_2' => __('2. Visa'),
            'employee_doc_3' => __('3. Work Permit Receipt'),
            'employee_doc_4' => __('4. Pink Card'),
            'employee_doc_5' => __('5. Tor Ror 38'),
            'employee_doc_6' => __('6. 90 Day Report'),
            'employee_doc_7' => __('7. Residence Notification'),
            'employee_doc_8' => __('8. Home Country Doc'),
        ];
        for ($i = 9; $i <= 18; $i++) {
            $s['employee_doc_'.$i] = $i.'. '.OtherDocumentNames::forSlot($i);
        }

        return $s;
    }

    /** ช่อง "เอกสารอื่น" ที่ Super Admin ตั้งชื่อไว้ว่าเป็นใบอนุญาตทำงาน/บัตร (ถ้ามี) */
    public static function workPermitSlot(): ?string
    {
        foreach (range(9, 18) as $i) {
            if (preg_match('/ใบอนุญาต|work\s*permit|บัตร\s*wp|wp\s*card/iu', OtherDocumentNames::forSlot($i))) {
                return 'employee_doc_'.$i;
            }
        }

        return null;
    }

    public static function date(?string $yymmdd, bool $birth): ?string
    {
        if (! $yymmdd || ! preg_match('/^(\d{2})(\d{2})(\d{2})$/', $yymmdd, $m)) {
            return null;
        }
        $yy = (int) $m[1];
        $nowYY = (int) now()->format('y');
        $year = $birth ? ($yy > $nowYY ? 1900 + $yy : 2000 + $yy) : 2000 + $yy;
        try {
            return Carbon::createFromDate($year, (int) $m[2], (int) $m[3])->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** ร่างของไฟล์หนึ่ง (= ลูกจ้าง 1 คน) */
    public static function build(array $file): array
    {
        $pages = $file['pages'] ?? [];
        $mrz = collect($pages)->first(fn ($p) => ($p['source'] ?? '') === 'mrz' && in_array($p['type'] ?? '', ['passport', 'ci_book'], true));
        $m = $mrz['fields'] ?? [];
        $country = $m['nationality'] ?? $m['country'] ?? null;

        // ชื่อ: ถ้าชื่อไฟล์ตรงกับ MRZ ใช้ลำดับตามชื่อไฟล์ (คนตั้งเอง) ไม่งั้นใช้ MRZ
        // (เวียดนามเขียนนามสกุลก่อน ประเทศอื่นเขียนชื่อก่อน)
        $mrzName = trim($country === 'VNM'
            ? ($m['surname'] ?? '').' '.($m['given'] ?? '')
            : ($m['given'] ?? '').' '.($m['surname'] ?? ''));
        $owner = trim((string) ($file['owner'] ?? ''));
        $ownerOk = $owner !== '' && $mrz && ($mrz['owner_match'] ?? 0) >= 0.8;
        $name = $ownerOk ? $owner : ($mrzName !== '' ? $mrzName : $owner);

        $sex = $m['sex'] ?? null;
        $titleEn = $file['title'] ?? null;
        if (! $titleEn && $sex) {
            $titleEn = $sex === 'M' ? 'Mr.' : ($sex === 'F' ? 'Miss' : null);
        }
        if ($sex === 'M' && $titleEn !== 'Mr.') {
            $titleEn = 'Mr.';
        }
        $titleTh = ['Mr.' => 'นาย', 'Miss' => 'นางสาว', 'Mrs.' => 'นาง'][$titleEn] ?? null;

        $visa = collect($pages)->first(fn ($p) => ($p['source'] ?? '') === 'mrz' && ($p['type'] ?? '') === 'visa' && ! isset($p['warning']));

        $fields = [
            'employeeTitleEn' => $titleEn,
            'employeeTitleTh' => $titleTh,
            'employeeGender' => $titleTh === 'นาย' ? 'ชาย' : ($titleTh ? 'หญิง' : null),
            'employeeNameEn' => $name,
            'employeeNationality' => self::NATIONALITY[$country] ?? null,
            'employeePassport' => $m['number'] ?? null,
            'passportType' => $country === 'MMR' && in_array($m['doc'] ?? '', ['PJ', 'CI'], true) ? $m['doc'] : null,
            'employeeDob' => self::date($m['dob'] ?? null, true),
            'passportExpiryDate' => self::date($m['expiry'] ?? null, false),
            // วีซ่าเก่าที่หมดไปแล้วในเล่ม ไม่ใช่วีซ่าปัจจุบัน → ไม่ใช้
            'visaExpiryDate' => ($ve = $visa ? self::date($visa['fields']['expiry'] ?? null, false) : null) && $ve >= now()->subMonths(6)->format('Y-m-d') ? $ve : null,
            'employeeWorkPermit' => null,
            'workPermitExpiryDate' => null,
            'employee_id_number' => null,
            'pinkCardNo' => null,
        ];

        // ข้อมูลจากบัตร (อ่านจากภาพบัตรที่ครอปแล้ว) — ใช้เฉพาะบัตรที่ไม่ถูกเตือนว่าเป็นของคนอื่น
        $cardUnsure = [];
        foreach ($pages as $p) {
            if (! empty($p['warning'])) {
                continue;
            }
            foreach ($p['card_fields'] ?? [] as $cf) {
                if (($cf['kind'] ?? null) === 'work_permit' && ! $fields['employeeWorkPermit']) {
                    $fields['employeeWorkPermit'] = $cf['wp_no'] ?? null;
                    $fields['workPermitExpiryDate'] = $cf['expiry'] ?? null;
                    $fields['employee_id_number'] = $cf['foreign_id'] ?? null;
                    // ยืนยันว่าเป็นบัตรของคนนี้: เลขพาสปอร์ตบนบัตรตรงกับ MRZ
                    $same = ! empty($cf['passport_no']) && ! empty($m['number'])
                        && strtoupper(str_replace(' ', '', $cf['passport_no'])) === strtoupper($m['number']);
                    if (! $same) {
                        $cardUnsure = array_merge($cardUnsure, ['employeeWorkPermit', 'workPermitExpiryDate', 'employee_id_number']);
                    }
                } elseif (($cf['kind'] ?? null) === 'pink_card' && ! $fields['pinkCardNo'] && ! empty($cf['pink_no'])) {
                    $fields['pinkCardNo'] = $cf['pink_no'];
                    $cardUnsure[] = 'pinkCardNo';
                }
            }
        }
        // ช่องที่ AI ไม่มั่นใจ → ไฮไลต์เหลือง
        $unsure = [];
        if (! $mrz || ! ($m['checks_ok'] ?? false)) {
            $unsure = array_keys($fields);
        } elseif (trim(($m['given'] ?? '').($m['surname'] ?? '')) === '' && ! $ownerOk) {
            $unsure[] = 'employeeNameEn';
        }
        $unsure = array_merge($unsure, $cardUnsure);
        if (! ($file['title'] ?? null)) {
            $unsure = array_merge($unsure, ['employeeTitleEn', 'employeeTitleTh', 'employeeGender']);
        }

        // ข้อเสนอไฟล์แนบ: path ใน out/ ของงาน
        $slots = [];
        $used = [];
        $add = function (string $slot, string $path, array $pagesUsed = []) use (&$slots, &$used) {
            $slots[$slot][] = $path;
            foreach ($pagesUsed as $pg) {
                $used[$pg] = true;
            }
        };
        $wpSlot = self::workPermitSlot() ?? 'employee_doc_4';
        $validSlots = array_keys(self::slots());
        foreach ($pages as $p) {
            $no = $p['page'];
            if (! empty($p['warning'])) {
                continue; // เอกสารของคนอื่น → กองให้คนดู
            }
            $type = $p['type'] ?? 'other';
            // คนเคยจัดหน้าแบบนี้ไว้ (บทเรียนจากคน) → ทำตามคน ยกเว้นพาสปอร์ตที่อ่าน MRZ ได้
            $learned = $p['learned_slot'] ?? null;
            if ($learned && ! (($p['source'] ?? '') === 'mrz' && in_array($type, ['passport', 'ci_book'], true))) {
                if ($learned === 'loose') {
                    continue;
                }
                if (in_array($learned, $validSlots, true)) {
                    $add($learned, $p['image'], [$no]);

                    continue;
                }
            }
            $a4 = collect($p['crops'] ?? [])->first(fn ($c) => str_contains($c['file'], 'passport-A4'));
            if (in_array($type, ['passport', 'ci_book'], true)) {
                $add('employee_doc_1', $a4['file'] ?? $p['image'], [$no]);
            } elseif (in_array($type, ['visa', 'passport_page'], true)) {
                $add('employee_doc_2', $p['image'], [$no]);
            } elseif (in_array($type, ['receipt', 'gov_receipt'], true)) {
                $add('employee_doc_3', $p['image'], [$no]);
            } elseif ($type === 'temp_permit') {
                $add($wpSlot, $p['image'], [$no]);       // "เอกสารฉบับนี้ใช้แทนใบอนุญาตทำงาน"
            }
        }
        foreach ($file['card_sheets'] ?? [] as $sh) {
            $add($sh['type'] === 'pink_card' ? 'employee_doc_4' : $wpSlot, $sh['file'], $sh['pages'] ?? []);
        }
        // หน้าบัตรที่ครอปไม่ได้ → แนบทั้งหน้า
        foreach ($pages as $p) {
            if (empty($p['warning']) && ! isset($used[$p['page']]) && in_array($p['type'] ?? '', ['work_permit_card', 'card_back', 'pink_card'], true)) {
                $add(($p['type'] === 'pink_card') ? 'employee_doc_4' : $wpSlot, $p['image'], [$p['page']]);
            }
        }
        // รูปถ่ายลูกจ้าง: ถ้าในไฟล์มีรูปถ่ายแนบมา (เช่น รูปพื้นฟ้า) ใช้รูปนั้นก่อน · ไม่มีจึงใช้รูปที่ตัดจากหน้าพาสปอร์ต
        $photo = null;
        foreach ($pages as $p) {
            $c = collect($p['crops'] ?? [])->first(fn ($c) => ($c['how'] ?? '') === 'photo_page');
            if ($c && empty($p['warning'])) {
                $photo = $c['file'];
                $used[$p['page']] = true;                         // หน้ารูปถ่ายไม่ต้องไปอยู่ "ยังไม่ได้แนบ"
                break;
            }
        }
        if (! $photo) {
            foreach ($pages as $p) {
                if (empty($p['warning']) && in_array($p['type'] ?? '', ['passport', 'ci_book'], true)) {
                    $photo = collect($p['crops'] ?? [])->first(fn ($c) => str_ends_with($c['file'], '-photo.jpg'))['file'] ?? null;
                    if ($photo) {
                        break;
                    }
                }
            }
        }
        // รูปเดียวกันที่การ์ดจอทำให้ชัดขึ้น (AI Team Hub) — ให้คนเลือกระหว่างรูปเดิมกับรูปชัด
        $photoSharp = null;
        if ($photo) {
            foreach ($pages as $p) {
                $c = collect($p['crops'] ?? [])->firstWhere('file', $photo);
                if ($c) {
                    $photoSharp = $c['sharp'] ?? null;
                    break;
                }
            }
        }
        $loose = collect($pages)->reject(fn ($p) => isset($used[$p['page']]))->values()->all();

        // ช่องเพิ่มเติม: เติมจากเอกสารราชการในไฟล์ของคนนี้ (เลข RA / เลขประจำตัว / เลขใบอนุญาตจาก บต.55) — ที่เหลือให้คนกรอก
        $extra = array_fill_keys(array_keys(self::EXTRA), null);
        foreach ($pages as $p) {
            $g = $p['gov'] ?? [];
            if (! empty($p['warning']) || ! $g) {
                continue;
            }
            $ref = strtoupper((string) ($g['foreign_ref'] ?? ''));
            if (str_starts_with($ref, 'RA') && ! $extra['name_list_number']) {
                $extra['name_list_number'] = $ref;
            } elseif (preg_match('/^6\d{12}$/', $ref) && ! $fields['employee_id_number']) {
                $fields['employee_id_number'] = $ref;
            }
            if (! empty($g['work_permit']) && ! $fields['employeeWorkPermit']) {
                $fields['employeeWorkPermit'] = $g['work_permit'];
                $unsure[] = 'employeeWorkPermit';
            }
        }
        // ภาษาไทยจากเอกสารราชการแบบพิมพ์ (AI ดูภาพ) — ใช้เฉพาะเมื่อทุกหน้าที่อ่านได้ตรงกัน และติดป้าย "ไม่แน่ใจ" เสมอ
        foreach (['name_th' => 'employeeNameTh', 'position_th' => 'job_title'] as $k => $field) {
            $t = $file['thai'][$k] ?? null;
            if (! $extra[$field] && ! empty($t['value']) && empty($t['others'])) {
                $extra[$field] = (string) $t['value'];
                $unsure[] = $field;
            }
        }
        $fields += $extra;
        // บทเรียนช่องข้อมูลจากคน (2026-12-10): ตัวอ่านหาค่าตามที่คนเคยสอน (ช่องนี้อยู่หลังคำนี้ในเอกสารแบบนี้) — ใช้เฉพาะช่องที่ยังว่าง และติดป้ายไม่แน่ใจ
        foreach ($pages as $p) {
            if (! empty($p['warning'])) {
                continue;
            }
            foreach ((array) ($p['learned_fields'] ?? []) as $f => $v) {
                if (array_key_exists($f, $fields) && ($fields[$f] === null || $fields[$f] === '') && is_scalar($v) && $v !== '') {
                    $fields[$f] = (string) $v;
                    $unsure[] = $f;
                }
            }
        }

        return ['fields' => $fields, 'unsure' => array_values(array_unique($unsure)), 'slots' => $slots, 'loose' => $loose, 'mrz' => $m, 'has_mrz' => (bool) $mrz, 'photo' => $photo, 'photo_sharp' => $photoSharp];
    }

    /**
     * ประกอบไฟล์สำหรับช่องแนบ: รูปเดียว = ใช้รูปนั้น, หลายรูป = รวมเป็น PDF (หน้าละรูป ขนาด A4)
     * คืน [ที่อยู่ไฟล์ชั่วคราว, ชื่อไฟล์, mime]
     */
    public static function assemble(AiDocJob $job, array $paths, string $tmpDir): ?array
    {
        $disk = Storage::disk(AiDocJob::DISK);
        $abs = [];
        foreach ($paths as $p) {
            if (! preg_match('#^(pages|crops)/[A-Za-z0-9_.\-]+\.(jpe?g|png)$#', $p)) {
                continue;
            }
            $full = $job->dir('out/'.$p);
            if ($disk->exists($full)) {
                $abs[] = $disk->path($full);
            }
        }
        if (! $abs) {
            return null;
        }
        if (count($abs) === 1) {
            $ext = strtolower(pathinfo($abs[0], PATHINFO_EXTENSION));
            $dst = $tmpDir.'/'.uniqid('ai').'.'.$ext;
            copy($abs[0], $dst);

            return [$dst, 'ai-doc.'.$ext, $ext === 'png' ? 'image/png' : 'image/jpeg'];
        }
        $pdf = new Fpdi('P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);
        foreach ($abs as $img) {
            [$w, $h] = getimagesize($img) ?: [1, 1];
            $pdf->AddPage();
            $k = min(210 / $w, 297 / $h);
            $pw = $w * $k;
            $ph = $h * $k;
            $pdf->Image($img, (210 - $pw) / 2, (297 - $ph) / 2, $pw, $ph);
        }
        $dst = $tmpDir.'/'.uniqid('ai').'.pdf';
        $pdf->Output('F', $dst);

        return [$dst, 'ai-doc.pdf', 'application/pdf'];
    }
}
