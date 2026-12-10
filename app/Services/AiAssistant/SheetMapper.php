<?php

namespace App\Services\AiAssistant;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;

/**
 * ผู้ช่วย AI — อัปเดตลูกจ้างจาก Excel ของลูกค้า: "อ่านตาราง + เดาว่าคอลัมน์ไหนคือข้อมูลอะไร"
 *
 * ไฟล์ของแต่ละบริษัทเรียงคอลัมน์ไม่เหมือนกัน ตั้งชื่อหัวคอลัมน์เป็นไทย/อังกฤษ/จีนปนกัน
 * จึงดู 2 อย่างพร้อมกัน: (1) คำในหัวคอลัมน์ (3 ภาษา) (2) หน้าตาข้อมูลจริงในคอลัมน์
 * (เช่น ตัวอักษร 1–2 ตัว + เลข 7–8 หลัก = พาสปอร์ต, เลข 13 หลักขึ้นต้น 00 = บัตรชมพู)
 * ได้ทั้งสองอย่าง = มั่นใจ · ได้อย่างเดียวหรือกำกวม = ถามคน — ไม่เดาเอง
 */
class SheetMapper
{
    /**
     * ข้อมูลที่ระบบรู้จัก: คำในหัวคอลัมน์ (ตัวเล็ก ไม่มีช่องว่าง) + ชนิดข้อมูล
     * exclude = ถ้าหัวคอลัมน์มีคำนี้ ไม่ใช่ช่องนี้ (เช่น "passport expire" ไม่ใช่เลขพาสปอร์ต)
     */
    public const FIELDS = [
        'employer_employee_id' => ['label' => 'Employee code (employer)', 'kw' => ['工号', 'empid', 'empcode', 'employeeid', 'employeecode', 'staffid', 'รหัสพนักงาน', 'รหัสคนงาน', 'idno'], 'type' => 'code'],
        'employeeNameEn' => ['label' => 'Full Name (EN)', 'kw' => ['name', '姓名', 'ชื่อ'], 'exclude' => ['中文', 'father', 'mother', 'บิดา', 'มารดา', 'company', 'บริษัท'], 'type' => 'name'],
        'department' => ['label' => 'Department', 'kw' => ['部门', 'แผนก', 'department', 'dept', 'section'], 'type' => 'text'],
        'job_title' => ['label' => 'Job title', 'kw' => ['职位', '岗位', 'ตำแหน่ง', 'position', 'jobtitle', 'designation'], 'type' => 'text'],
        'startDate' => ['label' => 'Start date', 'kw' => ['进厂', '入职', 'startdate', 'jobstatdate', 'jobstartdate', 'joindate', 'datejoin', 'hiredate', 'วันเริ่ม', 'วันเข้างาน', 'วันที่เริ่มงาน'], 'type' => 'date'],
        'employeeDob' => ['label' => 'Date of birth', 'kw' => ['出生', 'birth', 'dob', 'วันเกิด', 'วันเดือนปี'], 'type' => 'dob'],
        'employeePassport' => ['label' => 'Passport No.', 'kw' => ['passport', '护照', 'พาสปอร์ต', 'หนังสือเดินทาง'], 'exclude' => ['exp', '到期', '有效', 'หมดอายุ', 'issue'], 'type' => 'passport'],
        'passportExpiryDate' => ['label' => 'Passport expiry', 'kw' => ['passportexp', '护照到期', '护照有效', 'พาสปอร์ตหมดอายุ', 'หมดอายุพาสปอร์ต'], 'type' => 'date'],
        'visaExpiryDate' => ['label' => 'Visa expiry', 'kw' => ['visaexp', 'vissaexp', '签证到期', 'วีซ่าหมดอายุ', 'หมดอายุวีซ่า'], 'type' => 'date'],
        'employeeWorkPermit' => ['label' => 'Work permit No.', 'kw' => ['workpermit', '工作证', 'ใบอนุญาตทำงาน', 'wpno'], 'exclude' => ['exp', '到期', 'หมดอายุ'], 'type' => 'digits13'],
        'workPermitExpiryDate' => ['label' => 'Work permit expiry', 'kw' => ['workpermitexp', '工作证到期', 'ใบอนุญาตทำงานหมดอายุ', 'wpexp'], 'type' => 'date'],
        'social_security_number' => ['label' => 'Social security No.', 'kw' => ['sso', '社保', 'ประกันสังคม', 'socialsecurity'], 'type' => 'digits'],
        'tax_id_number' => ['label' => 'Tax ID', 'kw' => ['tax', '税号', 'ผู้เสียภาษี'], 'type' => 'digits13'],
        'pinkCardNo' => ['label' => 'Pink card No.', 'kw' => ['pinkcard', '粉卡', '粉红', 'บัตรชมพู'], 'exclude' => ['地址', 'ที่อยู่', 'address'], 'type' => 'digits13'],
        'employee_id_number' => ['label' => 'ID number', 'kw' => ['คนต่างด้าว', 'foreignid', 'alienid', 'เลขประจำตัว', '外劳号'], 'exclude' => ['ผู้เสียภาษี', 'tax'], 'type' => 'digits13'],
        'ninetyDayReportDate' => ['label' => '90-day report', 'kw' => ['90day', '90天', '90วัน'], 'type' => 'date'],
        'bank_account_number' => ['label' => 'Bank account', 'kw' => ['银行', 'bank', 'บัญชี'], 'type' => 'digits'],
        'employeePhone' => ['label' => 'Phone', 'kw' => ['联系', 'phone', 'tel', 'โทร', 'mobile'], 'type' => 'phone'],
    ];

    /** ช่องที่ใช้จับคู่คน (ไม่ใช่ช่องที่จะเอาไปอัปเดต) */
    public const MATCH_KEYS = ['employeePassport', 'employeeWorkPermit', 'employee_id_number', 'pinkCardNo', 'employeeNameEn', 'employeeDob', 'employer_employee_id', 'social_security_number', 'tax_id_number'];

    public static function norm(string $s): string
    {
        return mb_strtolower(preg_replace('/[\s\.\-_:\/\(\)（）]+/u', '', $s));
    }

    /** อ่านทุกชีต: หาแถวหัวตาราง (ข้ามแถวชื่อบริษัทด้านบน) แล้วคืนคอลัมน์ + แถวข้อมูล */
    public static function read(string $path): array
    {
        $book = IOFactory::load($path);
        $sheets = [];
        foreach ($book->getWorksheetIterator() as $ws) {
            $rows = [];
            $maxCol = min(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($ws->getHighestDataColumn()), 80);
            foreach ($ws->getRowIterator(1, min($ws->getHighestDataRow(), 5000)) as $r) {
                $vals = [];
                for ($c = 1; $c <= $maxCol; $c++) {
                    $cell = $ws->getCell([$c, $r->getRowIndex()]);
                    $v = $cell->getValue();
                    if (is_string($v) && str_starts_with($v, '=')) {
                        $v = $cell->getOldCalculatedValue(); // สูตร → ใช้ค่าที่ Excel คำนวณเก็บไว้
                    }
                    if (is_numeric($v) && XlDate::isDateTime($cell) && $v > 1000) {
                        $v = XlDate::excelToDateTimeObject($v)->format('Y-m-d');
                    } elseif ($v instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
                        $v = $v->getPlainText();
                    } elseif (is_float($v) && floor($v) == $v && abs($v) > 1e6) {
                        $v = number_format($v, 0, '', ''); // เลขยาวที่ Excel เก็บเป็นตัวเลข
                    }
                    $vals[] = trim((string) ($v ?? ''));
                }
                $rows[] = $vals;
            }
            $header = self::headerRow($rows);
            if ($header === null) {
                continue;
            }
            $cols = [];
            foreach ($rows[$header] as $i => $h) {
                $samples = [];
                for ($r = $header + 1; $r < count($rows) && count($samples) < 40; $r++) {
                    if (($rows[$r][$i] ?? '') !== '') {
                        $samples[] = $rows[$r][$i];
                    }
                }
                if ($h === '' && ! $samples) {
                    continue;
                }
                $cols[] = ['index' => $i, 'header' => preg_replace('/\s+/u', ' ', $h), 'samples' => $samples];
            }
            $data = array_values(array_filter(array_slice($rows, $header + 1), fn ($r) => count(array_filter($r, fn ($v) => $v !== '')) >= 2));
            $sheets[] = ['name' => $ws->getTitle(), 'header_row' => $header + 1, 'columns' => $cols, 'rows' => $data];
        }

        return $sheets;
    }

    /** แถวหัวตาราง = แถวแรก (ใน 10 แถวแรก) ที่มีข้อความหลายช่อง และแถวถัดไปมีข้อมูล */
    private static function headerRow(array $rows): ?int
    {
        $best = null;
        $bestScore = 0;
        foreach (array_slice($rows, 0, 10, true) as $i => $r) {
            $text = count(array_filter($r, fn ($v) => $v !== '' && ! is_numeric($v)));
            $known = 0;
            foreach ($r as $v) {
                if ($v !== '' && self::headerHit(self::norm($v))) {
                    $known++;
                }
            }
            $score = $text + 3 * $known;
            // หัวตารางจริงต้องมีคำที่รู้จักอย่างน้อย 2 คำ (ชีตที่ไม่มีหัวตาราง เช่น ชีตคนลาออก → ข้าม)
            if ($text >= 3 && $known >= 2 && $score > $bestScore) {
                $best = $i;
                $bestScore = $score;
            }
        }

        return $best;
    }

    private static function headerHit(string $h): ?string
    {
        $hit = null;
        $len = 0;
        foreach (self::FIELDS as $f => $def) {
            foreach ($def['kw'] as $kw) {
                $k = self::norm($kw);
                if ($k !== '' && str_contains($h, $k) && ! self::excluded($h, $def) && mb_strlen($k) > $len) {
                    $hit = $f;
                    $len = mb_strlen($k); // คำที่ยาวกว่า = เจาะจงกว่า ("passportexp" ชนะ "passport")
                }
            }
        }

        return $hit;
    }

    private static function excluded(string $h, array $def): bool
    {
        foreach ($def['exclude'] ?? [] as $x) {
            if (str_contains($h, self::norm($x))) {
                return true;
            }
        }

        return false;
    }

    /** ค่าในคอลัมน์เข้ากับชนิดข้อมูลแค่ไหน (0–1) */
    public static function fit(string $type, array $samples): float
    {
        if (! $samples) {
            return 0;
        }
        $ok = 0;
        foreach ($samples as $v) {
            $d = preg_replace('/[\s\-]/', '', $v);
            $ok += match ($type) {
                'passport' => (bool) preg_match('/^[A-Z]{1,2}\d{6,8}$/i', $d),
                'digits13' => (bool) preg_match('/^\d{13}$/', $d),
                'digits' => (bool) preg_match('/^\d{8,16}$/', $d),
                'date', 'dob' => self::date($v) !== null && (! ($type === 'dob') || (int) substr(self::date($v), 0, 4) < (int) date('Y') - 14),
                'code' => (bool) preg_match('/^[A-Z0-9\-]{2,15}$/i', $d) && ! preg_match('/^\d{13}$/', $d),
                'name' => (bool) preg_match('/^[\pL .\'-]{3,}$/u', $v) && preg_match('/[A-Za-z]{2,}/', $v),
                'phone' => (bool) preg_match('/^\+?\d{9,12}$/', $d),
                default => true,
            } ? 1 : 0;
        }

        return round($ok / count($samples), 2);
    }

    /** แปลงวันที่หลายรูปแบบ (2025-05-02, 2025/05/02, 02/09/2027, 2001-07-18 00:00:00) → Y-m-d */
    public static function date(string $v): ?string
    {
        $v = trim($v);
        if (preg_match('/^(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})/', $v, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})$/', $v, $m)) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]]; // ไทยใช้ วัน/เดือน/ปี
        } else {
            return null;
        }
        if ($y > 2400) {
            $y -= 543; // พ.ศ.
        }

        return checkdate($mo, $d, $y) && $y > 1900 && $y < 2100 ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : null;
    }

    /**
     * เสนอการจับคู่คอลัมน์ → ช่องในโปรแกรม
     * คืนต่อคอลัมน์: field | null, confidence high/medium/none, เหตุผล
     */
    public static function suggest(array $columns): array
    {
        $out = [];
        foreach ($columns as $c) {
            $h = self::norm($c['header']);
            $byHeader = $h !== '' ? self::headerHit($h) : null;
            $field = $byHeader;
            $fit = $field ? self::fit(self::FIELDS[$field]['type'], $c['samples']) : 0;
            $conf = 'none';
            $why = '';
            if ($field && $fit >= 0.8) {
                $conf = 'high';
                $why = 'header+values';
            } elseif ($field && (! $c['samples'] || $fit >= 0.4)) {
                $conf = 'medium';
                $why = $c['samples'] ? 'header, some values odd' : 'header only (empty column)';
            } elseif ($field) {
                $conf = 'medium';
                $why = 'header says so but values do not look like it';
            } elseif ($c['samples']) {
                // หัวคอลัมน์ไม่รู้จัก: ลองดูจากหน้าตาข้อมูลอย่างเดียว (เสนอ แต่ให้คนยืนยัน)
                $guess = self::guessByValues($c['samples']);
                if ($guess) {
                    $field = $guess;
                    $conf = 'medium';
                    $why = 'values only';
                }
            }
            $out[] = ['index' => $c['index'], 'header' => $c['header'], 'samples' => array_slice($c['samples'], 0, 3),
                'field' => $field, 'confidence' => $conf, 'why' => $why, 'fit' => $fit];
        }
        // สองคอลัมน์ชี้ช่องเดียวกัน → ให้คนเลือก (ยกเว้นคอลัมน์ว่างทั้งคอลัมน์)
        $seen = [];
        foreach ($out as $i => $o) {
            if ($o['field']) {
                $seen[$o['field']][] = $i;
            }
        }
        foreach ($seen as $f => $idx) {
            if (count($idx) > 1) {
                usort($idx, fn ($a, $b) => [$out[$b]['confidence'] === 'high', $out[$b]['fit']] <=> [$out[$a]['confidence'] === 'high', $out[$a]['fit']]);
                foreach (array_slice($idx, 1) as $i) {
                    $out[$i]['confidence'] = 'medium';
                    $out[$i]['why'] = 'another column looks like the same field';
                }
            }
        }

        return $out;
    }

    /** เดาจากค่าอย่างเดียว — เฉพาะรูปแบบที่ชัดมาก */
    private static function guessByValues(array $samples): ?string
    {
        if (self::fit('passport', $samples) >= 0.8) {
            return 'employeePassport';
        }
        if (self::fit('digits13', $samples) >= 0.8) {
            $pre = array_count_values(array_map(fn ($v) => substr(preg_replace('/\D/', '', $v), 0, 2), $samples));
            arsort($pre);
            $top = array_key_first($pre);

            return match (true) {
                $top === '00' => 'pinkCardNo',
                $top === '09' => 'tax_id_number',
                default => null, // เลข 13 หลักอื่นๆ กำกวม (WP / เลขประจำตัว / ประกันสังคม) → ถามคน
            };
        }

        return null;
    }
}
