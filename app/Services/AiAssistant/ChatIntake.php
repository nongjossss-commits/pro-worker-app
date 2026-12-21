<?php

namespace App\Services\AiAssistant;

use App\Models\AiChatIntake;
use App\Models\AiDocJob;
use App\Models\AiUpdateJob;
use App\Models\Employer;
use App\Models\ResolutionTab;
use App\Models\User;
use Illuminate\Support\Carbon;
use App\Models\WorkType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;
use ZipArchive;

/**
 * แชทรับไฟล์ (2026-12-09) — ไฟล์ + คำสั่งภาษาคนในแชทผู้ช่วย AI
 *
 *  1) เก็บไฟล์ (แตก ZIP ให้เอง: โฟลเดอร์ = 1 คน)
 *  2) อ่านคำสั่งแบบกฎตายตัว: จะทำอะไร (สร้างใหม่ / แนบใบเสร็จเข้าการ์ด / อัปเดตจาก Excel) · นายจ้าง · ปลายทาง · ประเภทงาน · รูปหลายรูปเป็นคนเดียวไหม
 *  3) ขาดอะไรก็ถามกลับทีละข้อ (ปุ่มให้เลือก) — ไม่เดา
 *  4) ครบแล้วส่งงานเข้าฮับเอกสาร — การบันทึกจริงยังต้องมีคนอนุมัติในฮับเหมือนเดิม
 */
class ChatIntake
{
    public const DOC_EXT = ['pdf', 'jpg', 'jpeg', 'png'];

    public const SHEET_EXT = ['xlsx', 'xls', 'csv'];

    public const MAX_FILES = 60;

    // ───────── เก็บไฟล์ ─────────

    /** @param UploadedFile[] $uploads */
    public static function store(AiChatIntake $in, array $uploads): array
    {
        $files = [];
        $disk = Storage::disk(AiChatIntake::DISK);
        foreach ($uploads as $i => $f) {
            $ext = strtolower($f->getClientOriginalExtension());
            $name = self::cleanName($f->getClientOriginalName());
            if ($ext === 'zip') {
                foreach (self::unzip($in, $f->getRealPath(), $i) as $x) {
                    $files[] = $x;
                }

                continue;
            }
            $path = $f->storeAs($in->dir(), $i.'-'.Str::random(6).'.'.$ext, AiChatIntake::DISK);
            $files[] = ['name' => $name, 'path' => $path, 'size' => $f->getSize(), 'ext' => $ext, 'group' => null];
        }
        abort_if(count($files) > self::MAX_FILES, 422, __('Too many files (at most :n).', ['n' => self::MAX_FILES]));
        abort_if(! $files, 422, __('No usable files were found (PDF, JPG, PNG, Excel).'));
        unset($disk);

        return $files;
    }

    private static function cleanName(string $n): string
    {
        return Str::limit(preg_replace('/[^\pL\pN ._\-()]+/u', '_', basename(str_replace('\\', '/', $n))), 150, '');
    }

    /** แตก ZIP อย่างปลอดภัย: เอาเฉพาะ PDF/รูป/Excel · โฟลเดอร์แรกในไฟล์ = กลุ่ม (1 คน) */
    private static function unzip(AiChatIntake $in, string $zipPath, int $i): array
    {
        $zip = new ZipArchive;
        abort_unless($zip->open($zipPath) === true, 422, __('The ZIP file could not be opened.'));
        $out = [];
        $total = 0;
        for ($k = 0; $k < $zip->numFiles; $k++) {
            $st = $zip->statIndex($k);
            $entry = str_replace('\\', '/', $st['name']);
            if (str_ends_with($entry, '/') || str_contains($entry, '__MACOSX') || str_starts_with(basename($entry), '.')) {
                continue;
            }
            $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if (! in_array($ext, array_merge(self::DOC_EXT, self::SHEET_EXT), true)) {
                continue;
            }
            $total += $st['size'];
            abort_if($total > 300 * 1024 * 1024 || count($out) >= self::MAX_FILES, 422, __('The ZIP file is too large.'));
            $parts = array_values(array_filter(explode('/', $entry), fn ($p) => $p !== '' && $p !== '.' && $p !== '..'));
            $group = count($parts) > 1 ? self::cleanName($parts[count($parts) - 2]) : null;
            $path = $in->dir().'/z'.$i.'-'.$k.'-'.Str::random(5).'.'.$ext;
            Storage::disk(AiChatIntake::DISK)->put($path, $zip->getFromIndex($k));
            $out[] = ['name' => self::cleanName(end($parts)), 'path' => $path, 'size' => $st['size'], 'ext' => $ext, 'group' => $group];
        }
        $zip->close();

        return $out;
    }

    // ───────── อ่านคำสั่ง ─────────

    private static function norm(string $s): string
    {
        $s = mb_strtolower($s);
        $s = preg_replace('/บริษัท|ห้างหุ้นส่วนจำกัด|หจก\.?|จำกัด|\(มหาชน\)|co\.?,?|ltd\.?|limited|company|\./u', ' ', $s);

        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    private static function has(string $text, array $words): bool
    {
        foreach ($words as $w) {
            if (mb_stripos($text, $w) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * ส่งไฟล์มาเพื่ออะไร (2026-12-17) — ไม่ใช่ทุกไฟล์คือคำสั่งงาน
     *  'look' = ให้ดู/อธิบาย/ตรวจหาจุดผิด/ตอบคำถามจากรูป (ไม่บันทึกอะไร)
     *  'keep' = ส่งไว้ใช้ประกอบงานรอบถัดไป (ยังไม่ต้องทำอะไร)
     *  null   = ไม่ได้บอก หรือเป็นคำสั่งงาน
     */
    public static function purpose(string $text): ?string
    {
        $t = ' '.mb_strtolower(trim($text)).' ';
        if (trim($text) === '') {
            return null;
        }
        if (preg_match('/เก็บไว้|ไว้ก่อน|ไว้ใช้|ไว้ดู|ไว้อ้างอิง|ใช้ประกอบ|ประกอบการ|อ้างอิง|ยังไม่ต้องทำ|ยังไม่ต้องสร้าง|ยังไม่ต้องบันทึก|ไม่ต้องทำอะไร|ไม่ต้องบันทึก|เดี๋ยว(ค่อย)?สั่ง|รอสั่ง|for (your )?reference|keep (it|them|this|these)|just keep|don\'?t do anything/u', $t)) {
            return 'keep';
        }
        if (preg_match('/ดู(ให้)?(หน่อย|ที|ด้วย)|ช่วยดู|ลองดู|ดูสิ|ดูซิ|วิเคราะห์|อธิบาย|คืออะไร|อะไรบ้าง|มีอะไร|ผิด(ตรง|ไหม|มั้ย|หรือเปล่า|รึเปล่า|ป่าว|อะไร)|ถูก(ไหม|มั้ย|หรือเปล่า|รึเปล่า|ต้องไหม|ต้องมั้ย|ต้องหรือเปล่า)|ข้อผิดพลาด|จุดผิด|ผิดพลาด|สะกด|รายละเอียด|สรุป|อ่าน(ให้|ออก|ว่า)|แปล|หมายความ|หมายถึง|ยังไง|อย่างไร|ทำไม|เทียบ|ต่างกัน|ตัวอย่าง|แบบนี้|แบบไหน|เหมือน|ใช้ได้ไหม|ใช้ได้มั้ย|ชัดไหม|ชัดมั้ย|\?|explain|what is|what\'?s|analy[sz]e|translate|summar|is (it|this) (correct|right|ok)|any (error|mistake)|mistake|look at/u', $t)) {
            return 'look';
        }

        return null;
    }

    /** อ่านคำสั่ง → สิ่งที่เข้าใจ (ไม่เดา: อะไรไม่ชัดก็ปล่อยว่างให้ถาม) */
    public static function parse(string $text, array $files): array
    {
        $t = ' '.mb_strtolower($text).' ';
        $st = [];
        $sheets = collect($files)->whereIn('ext', self::SHEET_EXT)->count();
        $docs = collect($files)->whereIn('ext', self::DOC_EXT)->count();

        $wantUpdate = self::has($t, ['แนบ', 'อัปเดต', 'อัพเดท', 'อัพเดต', 'อัปเดท', 'ใบเสร็จ', 'เลขคำขอ', 'เลขที่คำขอ', 'ใบรับคำขอ', 'บต.', 'บต ', 'ใบนัด', 'เติม',
            'เพิ่มเติม', 'เอกสารเพิ่ม', 'ข้อมูลเพิ่ม', 'เล่มใหม่', 'ต่ออายุแล้ว', 'แก้ข้อมูล', 'ใส่ข้อมูล', 'attach', 'update', 'receipt']);
        $wantCreate = self::has($t, ['สร้าง', 'เพิ่มลูกจ้าง', 'ลูกจ้างใหม่', 'คนใหม่', 'บันทึกลูกจ้างใหม่', 'ลงลูกจ้างใหม่', 'เพิ่มคน', 'create', 'new employee', 'add employee']);
        // ถามว่า "มีในระบบแล้วหรือยัง" → ตรวจอย่างเดียว แล้วตอบในแชท (2026-12-10)
        $wantCheck = (bool) preg_match('/มี(อยู่)?(ใน(โปรแกรม|ระบบ|pro ?worker))?(แล้ว)?(หรือยัง|หรือเปล่า|ไหม|มั้ย|รึยัง|ยัง)|เคย(บันทึก|ลง|มี)|ซ้ำ(ไหม|มั้ย|หรือเปล่า|รึเปล่า)?|เช็ค(ว่า|ให้|ดู)|เช็ก(ว่า|ให้|ดู)|ตรวจ(ว่า|ดูว่า)|หาให้หน่อย|หาดูว่า|already in|exists?|is (he|she|this person) in/u', $t)
            && ! self::has($t, ['สลิป', 'slip']);
        // แนบเข้าการ์ดงาน (ใบเสร็จ/บต./ใบนัด) ต่างจาก อัปเดตข้อมูลลูกจ้างเดิมจากเอกสารของเขา (พาสปอร์ต/บัตร)
        $cardWords = self::has($t, ['ใบเสร็จ', 'เลขคำขอ', 'เลขที่คำขอ', 'ใบรับคำขอ', 'บต.', 'บต ', 'ใบนัด', 'การ์ด', 'workflow', 'เวิร์ก', 'เวิร์ค', 'pre-production', 'มติ', 'receipt']);
        $purpose = self::purpose($text);
        if ($purpose === 'keep' && ! $wantCreate && ! $wantUpdate) {
            $st['action'] = 'keep';                              // ส่งไว้ใช้ประกอบงานรอบถัดไป
        } elseif ($purpose === 'look' && ! $wantCreate && ! $wantUpdate && ! $wantCheck && ! self::has($t, ['สลิป', 'slip'])) {
            $st['action'] = 'look';                              // ให้ดู/อธิบาย/ตรวจ — ไม่ใช่คำสั่งงาน
        } elseif ($docs && self::has($t, ['สลิป', 'slip'])) {
            $st['action'] = 'check_slips';                       // ฝ่ายการเงิน: จับคู่สลิปกับใบเสร็จ (รายงานอย่างเดียว)
            $st['grouping'] = 'per_file';
        } elseif ($docs && ! $sheets && $wantCheck && ! $wantCreate && ! $wantUpdate) {
            $st['action'] = 'check_exists';
        } elseif (trim($text) === '') {
            // ส่งไฟล์มาเฉยๆ ไม่บอกอะไร → ไม่เดาว่าเป็นคำสั่งงาน: ถามก่อน (ดู / ทำงาน / เก็บไว้)
        } elseif ($sheets && ! $docs) {
            $st['action'] = 'update_excel';
        } elseif ($docs && ! $sheets && $wantCreate && ! $wantUpdate) {
            $st['action'] = 'create';
        } elseif ($docs && ! $sheets && $wantUpdate && ! $wantCreate) {
            $st['action'] = $cardWords ? 'update_docs' : 'update_people';
        } elseif ($docs && ! $sheets && ! $wantCreate && ! $wantUpdate) {
            // ไม่ได้บอกชัดว่าจะทำอะไร → ไม่ถามกลับ: ตรวจให้ก่อนว่าแต่ละคนมีในระบบหรือยัง แล้วเสนอ อัปเดต / สร้างใหม่ ในคำตอบ
            $st['action'] = 'check_exists';
            $st['auto'] = true;
        }

        // นายจ้าง: ชื่อนายจ้าง (ที่ผู้ใช้มองเห็น) ที่อยู่ในข้อความ
        $nt = ' '.self::norm($text).' ';
        $hits = Employer::query()->get(['id', 'employerNameTh', 'employerNameEn', 'name_suffix'])->filter(function ($e) use ($nt) {
            // ชื่อหลัก (ไม่มีชื่อต่อท้าย) / ชื่อเต็มพร้อมชื่อต่อท้าย / ชื่ออังกฤษ — ชื่อหลักซ้ำกันหลายรายจะได้หลายตัวเลือกให้ถาม
            foreach ([$e->getRawOriginal('employerNameTh'), $e->employerNameTh, $e->employerNameEn] as $n) {
                $n = self::norm((string) $n);
                if (mb_strlen($n) >= 3 && mb_strpos($nt, $n) !== false) {
                    return true;
                }
            }

            return false;
        })->pluck('id')->values()->all();
        if (count($hits) === 1) {
            $st['employer_id'] = $hits[0];
        } elseif (count($hits) > 1) {
            $st['employer_choices'] = $hits;
        }

        // ปลายทาง / เมนู
        $dest = match (true) {
            self::has($t, ['pre-production', 'pre production', 'preproduction', 'พรีโปรดักชั่น', 'พรีโปร']) => 'pre_production',
            self::has($t, ['มติลงทะเบียน', 'มติ ลงทะเบียน', 'registration']) => 'registration',
            self::has($t, ['มติต่ออายุ', 'มติ ต่ออายุ', 'renewal resolution']) => 'renewal',
            self::has($t, ['workflow', 'เวิร์กโฟลว์', 'เวิร์คโฟลว์', 'เวิร์คโฟล']) => 'workflow',
            self::has($t, ['ข้อมูลลูกจ้าง', 'เมนูลูกจ้าง', 'ไม่ต้องเข้า workflow', 'ไม่ต้องเพิ่มใน workflow', 'employee list', 'employees only']) => 'employees',
            default => null,
        };
        if ($dest) {
            $st['destination'] = $dest;
        }
        if (in_array($dest, ['workflow', 'pre_production'], true)) {
            $wt = WorkType::query()->get(['id', 'name'])->filter(fn ($w) => mb_strlen($w->name) >= 3 && mb_stripos($t, mb_strtolower($w->name)) !== false)
                ->sortByDesc(fn ($w) => mb_strlen($w->name))->first();
            if ($wt) {
                $st['work_type_id'] = $wt->id;
            }
        }
        if (in_array($dest, ['registration', 'renewal'], true)) {
            $tabs = ResolutionTab::where('type', $dest)->get(['id', 'name']);
            $tab = $tabs->count() === 1 ? $tabs->first() : $tabs->first(fn ($x) => mb_strlen($x->name) >= 3 && mb_stripos($t, mb_strtolower($x->name)) !== false);
            if ($tab) {
                $st['tab_id'] = $tab->id;
            }
        }

        // วันเริ่มงานที่ผู้ใช้บอกมาเลย เช่น "เปลี่ยนนายจ้าง เริ่มงานวันที่ 15"
        foreach (BatchEdit::FIELDS['startDate'] as $w) {
            $p = mb_strpos($t, $w);
            if ($p !== false && ($d = BatchEdit::date(mb_substr($t, $p + mb_strlen($w), 40)))) {
                $st['start_date'] = $d;
                break;
            }
        }

        // รูปหลายรูป: คนเดียวกันหรือคนละคน
        $count = preg_match('/(\d+)\s*(คน|ราย|people|persons|employees|workers)/u', $t, $m) ? (int) $m[1] : null;
        if ($count !== null && $count >= 2) {
            $st['grouping'] = 'per_file';                         // "2 คนนี้" = หลายคน
        } elseif ($count === 1 || self::has($t, ['คนเดียว', 'คนนี้', 'รายนี้', 'ลูกจ้างรายนี้', 'ของคนเดียวกัน', 'this person', 'one person', 'same person'])) {
            $st['grouping'] = 'one';
        } elseif (self::has($t, ['คนละคน', 'แต่ละไฟล์', 'ไฟล์ละคน', 'รูปละคน', 'each file', 'one per file'])) {
            $st['grouping'] = 'per_file';
        }

        return $st;
    }

    // ───────── ถามกลับ ─────────

    /** งานที่ผู้ใช้คนนี้ทำกับไฟล์ชุดนี้ได้ (ใช้ทั้งปุ่มถามกลับ และรายการให้สมอง AI เลือก) */
    public static function actionChoices(User $u, array $files): array
    {
        $files = collect($files);
        $docs = $files->whereIn('ext', self::DOC_EXT);
        $sheets = $files->whereIn('ext', self::SHEET_EXT);
        $choices = [['value' => 'look', 'label' => __('Look at these files and tell me what is in them / what is wrong (nothing is saved)')]];
        if ($docs->isNotEmpty() && DocsHub::canCreate($u)) {
            $choices[] = ['value' => 'create', 'label' => __('Create new employees from these documents')];
        }
        if ($docs->isNotEmpty() && DocsHub::canUpdate($u)) {
            $choices[] = ['value' => 'check_exists', 'label' => __('Check whether these people are already in the system')];
            $choices[] = ['value' => 'update_people', 'label' => __('Update existing employees from their own documents (passport, cards)')];
            $choices[] = ['value' => 'update_docs', 'label' => __('Attach to existing employees / job cards (receipts, forms)')];
            $choices[] = ['value' => 'check_slips', 'label' => __('Check payment slips against DOE receipts (report only)')];
        }
        if ($sheets->isNotEmpty() && DocsHub::canUpdate($u)) {
            $choices[] = ['value' => 'update_excel', 'label' => __('Update existing employees from this Excel')];
        }
        $choices[] = ['value' => 'keep', 'label' => __('Just keep them for now — I will say what to do next')];

        return $choices;
    }

    /** ข้อความนี้พูดถึงไฟล์/รูปที่ส่งไว้ไหม (ใช้ตอนมีไฟล์เก็บไว้ แล้วผู้ใช้พิมพ์ต่อโดยไม่แนบใหม่) */
    public static function refersToFiles(string $text): bool
    {
        return (bool) preg_match('/ไฟล์|รูป|ภาพ|เอกสาร|สลิป|พาสปอร์ต|บัตร|ใบ(เสร็จ|อนุญาต|นัด)|อันนี้|อันนั้น|อันเมื่อกี้|ที่ส่ง|ที่แนบ|เมื่อกี้|ตะกี้|ข้างบน|file|image|photo|picture|document|attached|this one/iu', $text);
    }

    /** คำถามข้อถัดไป หรือ null ถ้าครบแล้ว */
    public static function next(AiChatIntake $in, User $u): ?array
    {
        $st = $in->state ?? [];
        $files = collect($in->files);
        $docs = $files->whereIn('ext', self::DOC_EXT);
        $sheets = $files->whereIn('ext', self::SHEET_EXT);

        if (($st['action'] ?? '') === 'batch_edit') {
            if (! empty($st['set_id'])) {
                return null;
            }
            $sets = AiDocJob::with('employer:id,employerNameTh,employerNameEn')->whereIn('id', $st['set_choices'] ?? [])->latest('id')->get();

            return ['key' => 'set_id', 'question' => ! empty($st['set_exact']) ? __('Several sets match. Which set should I update?')
                : __('I could not find one set that matches exactly. Which set should I update?'),
                'choices' => $sets->map(fn ($j) => ['value' => $j->id, 'label' => BatchEdit::label($j)])->values()->all()];
        }
        // เดาเองว่า "ตรวจก่อน" แต่บัญชีนี้อัปเดตไม่ได้ → สร้างได้อย่างเดียวก็ไปทางสร้าง / ไม่ได้ทั้งคู่ค่อยถาม
        if (($st['action'] ?? '') === 'check_exists' && ! DocsHub::canUpdate($u)) {
            if (! empty($st['auto']) && DocsHub::canCreate($u)) {
                $st['action'] = 'create';
            } else {
                unset($st['action']);
            }
            $in->state = $st;
        }
        if (in_array($st['action'] ?? '', ['look', 'keep'], true)) {
            return null;                                         // ดู / เก็บไว้ — ไม่ต้องถามอะไรเพิ่ม
        }
        if (empty($st['action'])) {
            return ['key' => 'action', 'question' => $st['ai_question'] ?? __('What should I do with these :n file(s)?', ['n' => $files->count()]), 'choices' => self::actionChoices($u, $files->all())];
        }
        if (empty($st['employer_id']) && ! in_array($st['action'], ['update_people', 'check_slips', 'check_exists'], true)) {      // อัปเดตคนเดิม: หาเองจากทุกนายจ้างที่มองเห็น
            $ids = $st['employer_choices'] ?? [];
            $list = Employer::query()->when($ids, fn ($q) => $q->whereIn('id', $ids))->orderBy('employerNameTh')->orderBy('name_suffix')
                ->get(['id', 'employerNameTh', 'employerNameEn', 'name_suffix', 'employerId']);

            // ชื่อต่อท้ายติดมาในชื่อแล้ว (นายจ้างชื่อหลักซ้ำกันจะแยกออก) · บรรทัดรอง = ชื่ออังกฤษ · เลขนิติบุคคล ใช้ค้นในช่องค้นหาได้ (2026-12-21)
            return ['key' => 'employer_id', 'question' => $ids ? __('I found several employers in your message. Which one?') : __('Which employer is this for?'),
                ($ids ? 'choices' : 'select') => $list->map(fn ($e) => ['value' => $e->id, 'label' => $e->display_name,
                    'sub' => trim(implode(' · ', array_filter([$e->employerNameEn !== $e->display_name ? $e->employerNameEn : null, $e->employerId])))])->values()->all()];
        }
        if (in_array($st['action'], ['create', 'update_people', 'check_exists'], true) && empty($st['grouping']) && $docs->count() > 1
            && $docs->whereNotNull('group')->isEmpty() && $docs->where('ext', 'pdf')->count() < $docs->count()) {
            return ['key' => 'grouping', 'question' => __('Are these :n pictures all of one employee?', ['n' => $docs->count()]), 'choices' => [
                ['value' => 'one', 'label' => __('Yes — one employee')],
                ['value' => 'per_file', 'label' => __('No — each file is a different employee')],
            ]];
        }
        if ($st['action'] === 'create' && empty($st['destination'])) {
            $st['destination'] = 'employees';                      // ไม่ระบุ = ข้อมูลลูกจ้างอย่างเดียว (ช่องทางมาตรฐาน)
            $in->state = $st;
        }
        if ($st['action'] === 'update_docs' && (empty($st['destination']) || $st['destination'] === 'employees')) {
            return ['key' => 'destination', 'question' => __('Which menu are the job cards in?'), 'choices' => [
                ['value' => 'workflow', 'label' => 'Workflow'], ['value' => 'pre_production', 'label' => 'Pre-Production'],
                ['value' => 'registration', 'label' => __('Registration Resolution')], ['value' => 'renewal', 'label' => __('Renewal Resolution')],
            ]];
        }
        if (in_array($st['action'], ['create'], true) && in_array($st['destination'] ?? '', ['workflow', 'pre_production'], true) && empty($st['work_type_id'])) {
            return ['key' => 'work_type_id', 'question' => __('Which work type in :menu?', ['menu' => $st['destination'] === 'workflow' ? 'Workflow' : 'Pre-Production']),
                'choices' => WorkType::orderBy('order')->get(['id', 'name'])->map(fn ($w) => ['value' => $w->id, 'label' => $w->name])->all()];
        }
        // งานเปลี่ยนนายจ้าง: ถามวันเริ่มงานกับนายจ้างใหม่ (ข้ามได้ — ใส่ทีหลังหรือสั่งผ่านแชทได้)
        if ($st['action'] === 'create' && ! array_key_exists('start_date', $st) && ! empty($st['work_type_id'])
            && str_contains((string) optional(WorkType::find($st['work_type_id']))->name, 'เปลี่ยนนายจ้าง')) {
            return ['key' => 'start_date', 'question' => __('Do you know the start date with the new employer? Type the date (e.g. 15 or 15/12), or skip and add it later.'),
                'choices' => [['value' => 'skip', 'label' => __('Not yet — skip for now')]]];
        }
        if ($st['action'] === 'create' && in_array($st['destination'] ?? '', ['registration', 'renewal'], true) && empty($st['tab_id'])) {
            return ['key' => 'tab_id', 'question' => __('Which resolution tab?'),
                'choices' => ResolutionTab::where('type', $st['destination'])->orderBy('sort_order')->get(['id', 'name'])->map(fn ($x) => ['value' => $x->id, 'label' => $x->name])->all()];
        }

        return null;
    }

    /** คำตอบจากปุ่ม → ตรวจค่าแล้วเก็บ */
    public static function answer(AiChatIntake $in, string $key, $value, User $u): void
    {
        $st = $in->state ?? [];
        switch ($key) {
            case 'action':
                abort_unless(in_array($value, ['create', 'update_docs', 'update_excel', 'update_people', 'check_slips', 'check_exists', 'look', 'keep'], true), 422);
                $st['action'] = $value;
                break;
            case 'employer_id':
                abort_unless(Employer::query()->whereKey((int) $value)->exists(), 422);
                $st['employer_id'] = (int) $value;
                break;
            case 'grouping':
                abort_unless(in_array($value, ['one', 'per_file'], true), 422);
                $st['grouping'] = $value;
                break;
            case 'destination':
                abort_unless(in_array($value, CardMatcher::MENUS, true), 422);
                $st['destination'] = $value;
                break;
            case 'work_type_id':
                abort_unless(WorkType::whereKey((int) $value)->exists(), 422);
                $st['work_type_id'] = (int) $value;
                break;
            case 'tab_id':
                abort_unless(ResolutionTab::whereKey((int) $value)->exists(), 422);
                $st['tab_id'] = (int) $value;
                break;
            case 'set_id':
                abort_unless(in_array((int) $value, array_map('intval', $st['set_choices'] ?? []), true), 422);
                $st['set_id'] = (int) $value;
                break;
            case 'start_date':
                $d = $value === 'skip' ? null : BatchEdit::date((string) $value);
                abort_if($value !== 'skip' && ! $d, 422, __('I could not read that date. Please type it like 15/12/2026.'));
                $st['start_date'] = $d;
                break;
            default:
                abort(422);
        }
        $in->state = $st;
    }

    /** สรุปสิ่งที่เข้าใจ (แสดงในแชท) */
    public static function summary(AiChatIntake $in): string
    {
        $st = $in->state ?? [];
        $er = isset($st['employer_id']) ? Employer::find($st['employer_id']) : null;
        $lines = [];
        $lines[] = match ($st['action'] ?? '') {
            'create' => __('Create new employees'),
            'update_docs' => __('Attach to existing employees / job cards'),
            'update_excel' => __('Update existing employees from Excel'),
            'update_people' => __('Update existing employees from their documents'),
            'check_slips' => __('Check payment slips against DOE receipts (report only)'),
            'check_exists' => __('Check whether these people are already in the system'),
            'batch_edit' => __('Update a set of employees'),
            default => '—',
        };
        if (($st['action'] ?? '') === 'batch_edit') {
            $label = ['startDate' => __('Start date'), 'department' => __('Department'), 'job_title' => __('Job title'), 'workPermitExpiryDate' => __('Work permit expiry'),
                'visaExpiryDate' => __('Visa expiry'), 'passportExpiryDate' => __('Passport expiry'), 'ninetyDayReportDate' => __('90-day report')];
            if (($st['mode'] ?? '') === 'convert_be') {
                $lines[] = __('B.E. dates → C.E.');
            }
            if (($st['mode'] ?? '') === 'resolution') {
                $c = $st['cmd'];
                $tab = ResolutionEdit::tab($c['text'])['tab'];
                $lines[] = ($c['action'] === 'tick' ? __('Tick step :s', ['s' => $c['step']]).($c['upto'] ? ' ('.__('and all steps before').')' : '')
                    : __('Appointment').': '.Carbon::parse($c['date'])->format('d/m/Y').' '.($c['time'] ?? '').($c['location'] ? ' · '.$c['location'] : ''));
                $lines[] = ($tab ? $tab->name : '?').($c['names'] ? ' · '.implode(', ', $c['names']) : '');
            }
            if (($st['mode'] ?? '') === 'tick') {
                $c = $st['cmd'];
                $lines[] = __('Tick step :s', ['s' => $c['step']]).($c['upto'] ? ' ('.__('and all steps before').')' : '').($c['names'] ? ' · '.implode(', ', $c['names']) : '');
                $lines[] = __('Who: :what', ['what' => WorkflowQuery::describe(WorkflowQuery::normalize($c['filters'])).(! empty($c['set_id']) ? ' · #'.$c['set_id'] : '')]);
            }
            if (($st['mode'] ?? '') === 'appointment') {
                $c = $st['cmd'];
                $lines[] = __('Appointment').': '.Carbon::parse($c['date'])->format('d/m/Y').' '.($c['time'] ?? '').($c['location'] ? ' · '.$c['location'] : '');
                $lines[] = __('Who: :what', ['what' => WorkflowQuery::describe(WorkflowQuery::normalize($c['filters'])).(! empty($c['set_id']) ? ' · #'.$c['set_id'] : '')]);
            }
            if (($st['mode'] ?? '') === 'query') {
                $lines[] = __('Who: :what', ['what' => EmployeeQuery::describe(EmployeeQuery::normalize($st['query']))]);
            }
            foreach ($st['fields'] ?? [] as $f => $v) {
                $lines[] = ($label[$f] ?? $f).': '.$v;
            }
            if (is_int($st['set_id'] ?? null) && ($j = AiDocJob::find($st['set_id']))) {
                $lines[] = BatchEdit::label($j);
            }

            return '- '.implode("\n- ", $lines);
        }
        if (! empty($st['start_date'])) {
            $lines[] = __('Start date').': '.$st['start_date'];
        }
        if ($er) {
            $lines[] = __('Employer: :name', ['name' => $er->display_name]);
        }
        $menu = ['employees' => __('Employee list only'), 'workflow' => 'Workflow', 'pre_production' => 'Pre-Production',
            'registration' => __('Registration Resolution'), 'renewal' => __('Renewal Resolution')][$st['destination'] ?? ''] ?? null;
        if ($menu && ($st['action'] ?? '') !== 'update_people') {
            $wt = isset($st['work_type_id']) ? optional(WorkType::find($st['work_type_id']))->name : null;
            $tab = isset($st['tab_id']) ? optional(ResolutionTab::find($st['tab_id']))->name : null;
            $lines[] = __('Menu: :menu', ['menu' => $menu.($wt ? ' → '.$wt : '').($tab ? ' → '.$tab : '')]);
        }

        return '- '.implode("\n- ", $lines);
    }

    // ───────── ส่งงานเข้าฮับ ─────────

    public static function dispatch(AiChatIntake $in, User $u): array
    {
        $st = $in->state;
        $files = collect($in->files);
        $disk = Storage::disk(AiChatIntake::DISK);
        $jobs = [];

        if ($st['action'] === 'batch_edit') {
            abort_unless(DocsHub::canUpdate($u) && DocsHub::canCreate($u), 403);
            $job = match ($st['mode'] ?? 'set') {
                'query' => BatchEdit::proposeQuery($u, $st['query'], $st['fields'], $in->id),
                'appointment' => WorkflowEdit::propose($u, $st['cmd'], $in->id),
                'tick' => WorkflowEdit::proposeStep($u, $st['cmd'], $in->id),
                'resolution' => ResolutionEdit::propose($u, $st['cmd'], $in->id),
                'convert_be' => BatchEdit::proposeConvertBe($u, $in->id),
                default => (function () use ($u, $st, $in) {
                    $set = DocsHub::docJobs($u)->firstWhere('id', (int) $st['set_id']);
                    abort_unless($set && ! empty($set->created_employees), 422, __('That set has no created employees.'));

                    return BatchEdit::propose($u, $set, $st['fields'], $in->id);
                })(),
            };

            return [['type' => 'update', 'id' => $job->id, 'url' => route('ai-updates.show', $job), 'label' => $job->file_name]];
        }
        if ($st['action'] === 'check_exists') {
            abort_unless(DocsHub::canUpdate($u), 403);              // ตรวจ = งานอัปเดตคนเดิม (ยังไม่บันทึกอะไร) แล้วสรุปผลในแชท
        }
        if ($st['action'] === 'update_excel') {
            abort_unless(DocsHub::canUpdate($u), 403);
            foreach ($files->whereIn('ext', self::SHEET_EXT) as $f) {
                $sheets = SheetMapper::read($disk->path($f['path']));
                if (! $sheets) {
                    continue;
                }
                $path = 'ai-updates/'.Str::random(24).'.'.$f['ext'];
                $disk->copy($f['path'], $path);
                $si = collect($sheets)->sortByDesc(fn ($s) => count($s['rows']))->keys()->first();
                $job = AiUpdateJob::create(['user_id' => $u->id, 'employer_id' => $st['employer_id'], 'kind' => 'excel', 'status' => 'mapping',
                    'file_name' => $f['name'], 'file_path' => $path, 'options' => ['sheet' => $si, 'from_chat' => $in->id]]);
                $job->update(['mapping' => self::suggestMapping($job, $sheets[$si])]);
                $jobs[] = ['type' => 'update', 'id' => $job->id, 'url' => route('ai-updates.show', $job), 'label' => $f['name']];
            }
            abort_if(! $jobs, 422, __('No table with recognisable column headers was found in this file.'));

            return $jobs;
        }

        $persons = self::persons($files->whereIn('ext', self::DOC_EXT)->values(), $st['grouping'] ?? null);
        $purpose = $st['action'] === 'create' ? 'create' : 'update';
        abort_unless($purpose === 'create' ? DocsHub::canCreate($u) : DocsHub::canUpdate($u), 403);
        $doc = AiDocJob::create(['user_id' => $u->id, 'employer_id' => $st['employer_id'] ?? null, 'status' => 'uploading', 'purpose' => $purpose, 'inputs' => [],
            'options' => array_intersect_key($st, array_flip(['destination', 'work_type_id', 'tab_id', 'start_date'])) + ['from_chat' => $in->id]]);
        $inputs = [];
        foreach ($persons as $i => $p) {
            $dest = $doc->dir('in').'/'.$i.'-'.Str::random(6).'.'.$p['ext'];
            Storage::disk(AiDocJob::DISK)->put($dest, file_get_contents($p['file']));
            $inputs[] = ['name' => $p['name'], 'size' => filesize($p['file']), 'path' => $dest];
            if (! empty($p['tmp'])) {
                @unlink($p['file']);
            }
        }
        $doc->update(['inputs' => $inputs, 'status' => 'queued']);
        if ($purpose === 'create') {
            return [['type' => 'docs', 'id' => $doc->id, 'url' => route('ai-docs.show', $doc), 'label' => __(':n file(s)', ['n' => count($inputs)])]];
        }
        $job = AiUpdateJob::create(['user_id' => $u->id, 'employer_id' => $st['employer_id'] ?? null,
            'kind' => ['update_people' => 'people', 'check_exists' => 'people', 'check_slips' => 'finance'][$st['action']] ?? 'docs', 'status' => 'queued',
            'file_name' => count($inputs) === 1 ? $inputs[0]['name'] : __(':n file(s)', ['n' => count($inputs)]), 'ai_doc_job_id' => $doc->id,
            'options' => array_intersect_key(['menu' => $st['destination'] ?? null] + $st, array_flip(['menu', 'work_type_id', 'tab_id'])) + ['from_chat' => $in->id]]);

        return [['type' => 'update', 'id' => $job->id, 'url' => route('ai-updates.show', $job), 'label' => $job->file_name]];
    }

    private static function suggestMapping(AiUpdateJob $job, array $sheet): array
    {
        $sug = SheetMapper::suggest($sheet['columns']);
        $tpl = \App\Models\AiSheetTemplate::where('employer_id', $job->employer_id)
            ->where('signature', \App\Models\AiSheetTemplate::signatureOf(array_column($sheet['columns'], 'header')))->first();
        foreach ($tpl ? $sug : [] as $k => $s) {
            if (array_key_exists((string) $s['index'], $tpl->mapping)) {
                $sug[$k]['field'] = $tpl->mapping[(string) $s['index']] ?: null;
                $sug[$k]['confidence'] = $sug[$k]['field'] ? 'high' : 'none';
            }
        }

        return $sug;
    }

    /**
     * ไฟล์ → รายคน: โฟลเดอร์ใน ZIP = 1 คน · "คนเดียว" = รวมทุกไฟล์เป็น 1 คน · ไม่งั้น 1 ไฟล์ = 1 คน
     * หลายไฟล์ของคนเดียวกัน → รวมเป็น PDF เดียว (เรียงตามชื่อไฟล์)
     */
    private static function persons($docs, ?string $grouping): array
    {
        $disk = Storage::disk(AiChatIntake::DISK);
        if ($grouping === 'one') {
            $groups = ['' => $docs->all()];
        } elseif ($docs->whereNotNull('group')->isNotEmpty()) {
            $groups = $docs->groupBy(fn ($f) => $f['group'] ?? $f['name'])->map->all()->all();
        } else {
            $groups = $docs->mapWithKeys(fn ($f, $i) => [$i.'|'.$f['name'] => [$f]])->all();
        }
        $out = [];
        foreach ($groups as $key => $fs) {
            usort($fs, fn ($a, $b) => strnatcasecmp($a['name'], $b['name']));
            if (count($fs) === 1) {
                $name = ! empty($fs[0]['group']) && $grouping !== 'one' ? $fs[0]['group'].'.'.$fs[0]['ext'] : $fs[0]['name'];   // ชื่อโฟลเดอร์ = ชื่อลูกจ้าง
                $out[] = ['name' => $name, 'ext' => $fs[0]['ext'], 'file' => $disk->path($fs[0]['path'])];

                continue;
            }
            $pdf = new Fpdi('P', 'mm', 'A4');
            $pdf->SetAutoPageBreak(false);
            foreach ($fs as $f) {
                self::addToPdf($pdf, $disk->path($f['path']), $f['ext']);
            }
            $tmp = tempnam(sys_get_temp_dir(), 'aip').'.pdf';
            $pdf->Output('F', $tmp);
            $name = is_string($key) && str_contains($key, '|') ? explode('|', $key, 2)[1] : ($key !== '' ? $key : pathinfo($fs[0]['name'], PATHINFO_FILENAME));
            $out[] = ['name' => preg_replace('/\.pdf$/i', '', $name).'.pdf', 'ext' => 'pdf', 'file' => $tmp, 'tmp' => true];
        }

        return $out;
    }

    private static function addToPdf(Fpdi $pdf, string $src, string $ext): void
    {
        if ($ext === 'pdf') {
            $n = $pdf->setSourceFile($src);
            for ($p = 1; $p <= $n; $p++) {
                $tpl = $pdf->importPage($p);
                $s = $pdf->getTemplateSize($tpl);
                $pdf->AddPage($s['width'] > $s['height'] ? 'L' : 'P', [$s['width'], $s['height']]);
                $pdf->useTemplate($tpl);
            }

            return;
        }
        [$w, $h] = getimagesize($src) ?: [1, 1];
        $pdf->AddPage('P', 'A4');
        $k = min(210 / $w, 297 / $h);
        $pdf->Image($src, (210 - $w * $k) / 2, (297 - $h * $k) / 2, $w * $k, $h * $k, $ext === 'png' ? 'PNG' : 'JPG');
    }
}
