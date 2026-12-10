<?php

namespace App\Http\Controllers;

use App\Helpers\ActivityLogHelper;
use App\Models\AiDocJob;
use App\Models\AiSheetTemplate;
use App\Models\AiUpdateJob;
use App\Models\Employee;
use App\Models\EmployeeRequestNumber;
use App\Models\Employer;
use App\Models\ProductionItem;
use App\Models\ResolutionTab;
use App\Models\WorkType;
use App\Services\AiAssistant\CardMatcher;
use App\Services\AiAssistant\ReceiptKind;
use App\Services\AiAssistant\DocDraft;
use App\Services\AiAssistant\DocsHub;
use App\Services\AiAssistant\SheetMapper;
use App\Services\AiAssistant\SheetUpdatePlan;
use App\Support\TenantGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use setasign\Fpdi\Fpdi;

/**
 * ผู้ช่วย AI — อัปเดตลูกจ้างที่มีอยู่แล้ว (หน้า /ai-updates) — 2026-12-09
 *
 * ก) Excel ของลูกค้า: อ่านคอลัมน์ (ไทย/อังกฤษ/จีน) → คนยืนยันการจับคู่คอลัมน์ → สรุปแผน → คนติ๊กเลือก → บันทึก
 * ข) ใบเสร็จ/ใบรับคำขอ: เครื่อง AI อ่าน → จับคู่การ์ดงานที่เปิดอยู่ → คนติ๊กเลือก → กรอกเลขคำขอ + แนบไฟล์
 *
 * กฎเหล็ก (ตรวจซ้ำตอนบันทึกเสมอ ไม่เชื่อค่าจากหน้าเว็บ):
 *  - Excel ว่างไม่ลบ · เติมเฉพาะช่องว่าง · ค่าต่างกันทับได้เฉพาะที่คนติ๊กเองทีละจุด · แก้เฉพาะคนที่จับคู่ "แน่นอน"
 *  - ไม่สร้างลูกจ้าง/การ์ดใหม่ · เลขคำขอลงการ์ดได้เมื่อการ์ดยังว่าง · ไฟล์เดิมในช่อง ต้องเลือกแทนที่/เพิ่มทุกครั้ง
 */
class AiUpdateController extends Controller
{
    /** ฮับ (2026-12-09): ทีมที่มีสิทธิ์ช่วยกันตรวจ/บันทึกได้ — เห็นเฉพาะนายจ้างที่ตัวเองดูแล */
    private function mine(AiUpdateJob $job): void
    {
        $u = Auth::user();
        abort_unless($job->user_id === $u->id || $u->hasRole('super-admin') || DocsHub::canSeeEmployer($job->employer_id), 404);
    }

    public function index()
    {
        return view('ai-updates.index', [
            'jobs' => DocsHub::updateJobs(Auth::user())->take(20),
            'employers' => Employer::orderBy('employerNameTh')->get(['id', 'employerNameTh', 'employerNameEn']),
            'workTypes' => WorkType::orderBy('order')->get(['id', 'name']),
            'tabs' => ResolutionTab::orderBy('type')->orderBy('sort_order')->get(['id', 'name', 'type']),
        ]);
    }

    // ───────────── ก) Excel ─────────────

    public function storeExcel(Request $request)
    {
        $data = $request->validate([
            'file' => 'required|file|mimes:xlsx,xls,csv|max:10240',
            'employer_id' => 'required|integer',
        ]);
        TenantGuard::employerOrAbort($data['employer_id']);
        $f = $request->file('file');
        $path = $f->storeAs('ai-updates', Str::random(24).'.'.strtolower($f->getClientOriginalExtension()), 'local');
        try {
            $sheets = SheetMapper::read(Storage::disk('local')->path($path));
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);

            return back()->with('error', __('Could not read this Excel file.'));
        }
        if (! $sheets) {
            Storage::disk('local')->delete($path);

            return back()->with('error', __('No table with recognisable column headers was found in this file.'));
        }
        // แผ่นงานที่มีแถวข้อมูลมากที่สุด (เปลี่ยนได้ในหน้าถัดไป)
        $si = collect($sheets)->sortByDesc(fn ($s) => count($s['rows']))->keys()->first();
        $job = AiUpdateJob::create(['user_id' => Auth::id(), 'employer_id' => $data['employer_id'], 'kind' => 'excel', 'status' => 'mapping',
            'file_name' => Str::limit($f->getClientOriginalName(), 150, ''), 'file_path' => $path, 'options' => ['sheet' => $si]]);
        $job->update(['mapping' => $this->suggest($job, $sheets[$si])]);

        return redirect()->route('ai-updates.show', $job);
    }

    private function suggest(AiUpdateJob $job, array $sheet): array
    {
        $sug = SheetMapper::suggest($sheet['columns']);
        $tpl = AiSheetTemplate::where('employer_id', $job->employer_id)
            ->where('signature', AiSheetTemplate::signatureOf(array_column($sheet['columns'], 'header')))->first();
        if ($tpl) {   // เคยยืนยันแบบไฟล์นี้แล้ว → ใช้ตามที่คนเลือกครั้งก่อน
            foreach ($sug as &$s) {
                if (array_key_exists((string) $s['index'], $tpl->mapping)) {
                    $s['field'] = $tpl->mapping[(string) $s['index']] ?: null;
                    $s['confidence'] = $s['field'] ? 'high' : 'none';
                    $s['why'] = 'saved template';
                }
            }
            unset($s);
        }

        return $sug;
    }

    private function sheet(AiUpdateJob $job): array
    {
        $sheets = SheetMapper::read(Storage::disk('local')->path($job->file_path));

        return $sheets[$job->options['sheet'] ?? 0] ?? $sheets[0];
    }

    public function show(AiUpdateJob $job)
    {
        $this->mine($job);
        if (in_array($job->kind, ['docs', 'people', 'finance'], true) && $job->status === 'queued') {
            $doc = $job->docJob;
            if ($doc && $doc->status === 'done' && $job->kind === 'finance') {
                // รายงานอย่างเดียว: จบที่ "done" ทันที (ไม่มีอะไรให้บันทึก)
                $job->update(['status' => 'done', 'plan' => \App\Services\AiAssistant\SlipMatch::plan($doc->result ?? [])]);
            } elseif ($doc && $doc->status === 'done') {
                $job->kind === 'people' ? $this->planPeople($job, $doc) : $this->planDocs($job, $doc);
            } elseif ($doc && $doc->status === 'failed') {
                $job->update(['status' => 'failed', 'result' => ['error' => $doc->error]]);
            }
        }
        $view = ['job' => $job->fresh(), 'fields' => SheetMapper::FIELDS, 'slots' => DocDraft::slots()];
        if ($job->kind === 'excel' && $job->status === 'mapping') {
            $sheets = SheetMapper::read(Storage::disk('local')->path($job->file_path));
            $view['sheets'] = array_map(fn ($s) => ['name' => $s['name'], 'rows' => count($s['rows'])], $sheets);
        }
        if (in_array($job->status, ['planned', 'done'], true)) {
            $ids = collect($job->plan['lines'] ?? [])->flatMap(fn ($l) => array_merge([$l['employee_id'] ?? null, $l['card']['employee_id'] ?? null], $l['candidates'] ?? []))->filter()->unique();
            $view['people'] = Employee::whereIn('id', $ids)->get(['id', 'employeeNameEn', 'employer_id'])->keyBy('id');
        }

        return view('ai-updates.show', $view);
    }

    public function sheetSwitch(Request $request, AiUpdateJob $job)
    {
        $this->mine($job);
        abort_unless($job->kind === 'excel' && $job->status === 'mapping', 409);
        $i = (int) $request->input('sheet');
        $sheets = SheetMapper::read(Storage::disk('local')->path($job->file_path));
        abort_unless(isset($sheets[$i]), 422);
        $job->update(['options' => ['sheet' => $i] + ($job->options ?? []), 'mapping' => $this->suggest($job, $sheets[$i])]);

        return redirect()->route('ai-updates.show', $job);
    }

    /** คนยืนยันการจับคู่คอลัมน์ → จำแบบไฟล์ → ทำแผน (ยังไม่บันทึก) */
    public function mapping(Request $request, AiUpdateJob $job)
    {
        $this->mine($job);
        abort_unless($job->kind === 'excel' && in_array($job->status, ['mapping', 'planned'], true), 409);
        $chosen = array_map(fn ($v) => $v ?: null, (array) $request->input('map', []));
        $valid = array_keys(SheetMapper::FIELDS);
        $map = [];
        foreach ($chosen as $col => $field) {
            if ($field !== null && ! in_array($field, $valid, true)) {
                abort(422);
            }
            $map[(string) (int) $col] = $field;
        }
        $used = array_filter($map);
        if (count($used) !== count(array_unique($used))) {
            return back()->with('error', __('Two columns point to the same field. Please choose only one.'));
        }
        if (! array_intersect($used, SheetUpdatePlan::STRONG)) {
            return back()->with('error', __('Please map at least one identifying number column (passport, work permit, ID no., pink card, tax ID, social security or employee code).'));
        }
        $sheet = $this->sheet($job);
        AiSheetTemplate::updateOrCreate(
            ['employer_id' => $job->employer_id, 'signature' => AiSheetTemplate::signatureOf(array_column($sheet['columns'], 'header'))],
            ['mapping' => $map, 'user_id' => Auth::id()]);

        $scope = Employee::where('employer_id', $job->employer_id)->get();
        $others = Employee::where('employer_id', '!=', $job->employer_id)->get();
        $lines = SheetUpdatePlan::build($sheet['rows'], array_filter($map), $scope, $others);
        $count = fn ($k) => collect($lines)->where('match', $k)->count();
        $fills = [];
        foreach ($lines as $l) {
            foreach ($l['changes'] as $f => $c) {
                if ($l['match'] === 'certain' && $c['kind'] === 'fill') {
                    $fills[$f] = ($fills[$f] ?? 0) + 1;
                }
            }
        }
        $job->update(['status' => 'planned', 'mapping' => collect($job->mapping)->map(function ($s) use ($map) {
            $s['field'] = $map[(string) $s['index']] ?? null;

            return $s;
        })->all(), 'plan' => ['lines' => $lines, 'summary' => [
            'rows' => count($lines), 'certain' => $count('certain'), 'probable' => $count('probable'), 'ambiguous' => $count('ambiguous'),
            'none' => $count('none'), 'other_employer' => $count('other_employer'), 'fills' => $fills,
            'conflicts' => collect($lines)->where('match', 'certain')->sum(fn ($l) => collect($l['changes'])->where('kind', 'conflict')->count()),
            'same' => collect($lines)->where('match', 'certain')->sum(fn ($l) => collect($l['changes'])->where('kind', 'same')->count()),
        ]]]);

        return redirect()->route('ai-updates.show', $job);
    }

    /** บันทึกเฉพาะรายการที่คนติ๊ก — ตรวจกฎเหล็กซ้ำกับค่าปัจจุบันในฐานข้อมูล */
    public function applyExcel(Request $request, AiUpdateJob $job)
    {
        $this->mine($job);
        abort_unless($job->kind === 'excel' && $job->status === 'planned', 409);
        $picked = array_flip((array) $request->input('pick', []));   // "แถว:ช่อง"
        $done = [];
        $skipped = 0;
        DB::transaction(function () use ($job, $picked, &$done, &$skipped) {
            foreach ($job->plan['lines'] as $l) {
                if ($l['match'] !== 'certain' || ! $l['employee_id']) {
                    continue;                                             // ไม่มั่นใจ = ห้ามแก้
                }
                $e = Employee::where('employer_id', $job->employer_id)->find($l['employee_id']);
                if (! $e) {
                    continue;
                }
                $changed = [];
                foreach ($l['changes'] as $field => $c) {
                    if (! isset($picked[$l['row'].':'.$field]) || ! in_array($c['kind'], ['fill', 'conflict'], true) || $c['value'] === '') {
                        continue;
                    }
                    $now = SheetUpdatePlan::canon($field, $e->{$field} ?? '');
                    $was = SheetUpdatePlan::canon($field, $c['old']);
                    if ($c['kind'] === 'fill' && $now !== '') {
                        $skipped++;                                       // มีคนกรอกไปแล้วระหว่างนี้ → ไม่ทับ

                        continue;
                    }
                    if ($c['kind'] === 'conflict' && $now !== $was) {
                        $skipped++;                                       // ค่าในระบบเปลี่ยนไปจากตอนทำแผน → ไม่ทับ

                        continue;
                    }
                    $value = in_array($field, SheetUpdatePlan::DATE_FIELDS, true) ? $c['value'] : $c['new'];
                    $changed[$field] = ['old' => $e->{$field} instanceof \DateTimeInterface ? $e->{$field}->format('Y-m-d') : $e->{$field}, 'new' => $value];
                    $e->{$field} = $value;
                }
                if ($changed) {
                    $e->save();
                    ActivityLogHelper::logAction('update', 'ผู้ช่วย AI: อัปเดตข้อมูลจาก Excel ('.$job->file_name.') '.$e->employeeNameEn, Employee::class, $e->id,
                        ['ai_update_job_id' => $job->id, 'changes' => $changed]);
                    $done[] = ['employee_id' => $e->id, 'changes' => $changed];
                }
            }
        });
        $job->update(['status' => 'done', 'applied_at' => now(), 'applied_by' => Auth::id(), 'result' => ['updated' => $done, 'skipped' => $skipped]]);
        DocsHub::forget();

        return redirect()->route('ai-updates.show', $job)->with('success', __(':n employee(s) updated.', ['n' => count($done)]));
    }

    // ───────────── ข) ใบเสร็จ / ใบรับคำขอ → การ์ดงาน ─────────────

    public function storeDocs(Request $request)
    {
        $data = $request->validate([
            'files' => 'required|array|min:1|max:20',
            'files.*' => 'file|mimes:pdf,jpg,jpeg,png|max:40960',
            'menu' => 'required|in:'.implode(',', CardMatcher::MENUS),
            'employer_id' => 'required|integer',
            'work_type_id' => 'nullable|integer',
            'tab_id' => 'nullable|integer',
        ]);
        TenantGuard::employerOrAbort($data['employer_id']);
        $doc = AiDocJob::create(['user_id' => Auth::id(), 'employer_id' => $data['employer_id'], 'status' => 'uploading', 'purpose' => 'update', 'inputs' => []]);
        $inputs = [];
        foreach ($request->file('files') as $i => $f) {
            $name = Str::limit(preg_replace('/[^\pL\pN ._\-()]+/u', '_', $f->getClientOriginalName()), 150, '');
            $inputs[] = ['name' => $name, 'size' => $f->getSize(),
                'path' => $f->storeAs($doc->dir('in'), $i.'-'.Str::random(6).'.'.strtolower($f->getClientOriginalExtension()), AiDocJob::DISK)];
        }
        $doc->update(['inputs' => $inputs, 'status' => 'queued']);
        $job = AiUpdateJob::create(['user_id' => Auth::id(), 'employer_id' => $data['employer_id'], 'kind' => 'docs', 'status' => 'queued',
            'file_name' => count($inputs) === 1 ? $inputs[0]['name'] : __(':n file(s)', ['n' => count($inputs)]), 'ai_doc_job_id' => $doc->id,
            'options' => array_intersect_key($data, array_flip(['menu', 'work_type_id', 'tab_id']))]);
        ActivityLogHelper::logAction('upload', 'ผู้ช่วย AI: ส่งใบเสร็จ/ใบรับคำขอ '.count($inputs).' ไฟล์ เพื่อแนบเข้าการ์ดงาน', null, null, ['ai_update_job_id' => $job->id]);

        return redirect()->route('ai-updates.show', $job);
    }

    /** ฝ่ายการเงิน: สลิปโอน/ชำระเงิน + ใบเสร็จ → รายงานจับคู่ (ไม่แก้ข้อมูล) — 2026-12-10 */
    public function storeSlips(Request $request)
    {
        $request->validate(['files' => 'required|array|min:1|max:40', 'files.*' => 'file|mimes:pdf,jpg,jpeg,png|max:40960']);
        $doc = AiDocJob::create(['user_id' => Auth::id(), 'status' => 'uploading', 'purpose' => 'update', 'inputs' => []]);
        $inputs = [];
        foreach ($request->file('files') as $i => $f) {
            $name = Str::limit(preg_replace('/[^\pL\pN ._\-()]+/u', '_', $f->getClientOriginalName()), 150, '');
            $inputs[] = ['name' => $name, 'size' => $f->getSize(),
                'path' => $f->storeAs($doc->dir('in'), $i.'-'.Str::random(6).'.'.strtolower($f->getClientOriginalExtension()), AiDocJob::DISK)];
        }
        $doc->update(['inputs' => $inputs, 'status' => 'queued']);
        $job = AiUpdateJob::create(['user_id' => Auth::id(), 'kind' => 'finance', 'status' => 'queued', 'ai_doc_job_id' => $doc->id,
            'file_name' => __('Slips vs receipts').' · '.__(':n file(s)', ['n' => count($inputs)]), 'options' => []]);
        ActivityLogHelper::logAction('upload', 'ผู้ช่วย AI: ส่งสลิป/ใบเสร็จ '.count($inputs).' ไฟล์ เพื่อจับคู่', null, null, ['ai_update_job_id' => $job->id]);

        return redirect()->route('ai-updates.show', $job);
    }

    /** ผลอ่านเอกสาร → ชุดตามเลขคำขอ → จับคู่การ์ด */
    public function planDocs(AiUpdateJob $job, AiDocJob $doc): void
    {
        // ชุดตามเลขคำขอ แยกต่อไฟล์ (เลข บต.52 ใบเดียวใช้ร่วมหลายคน — ไฟล์ของแต่ละคนต้องไม่ถูกรวมกัน)
        $groups = [];
        foreach ($doc->result['files'] ?? [] as $f) {
            foreach ($f['requests'] ?? [] as $no => $g) {
                $pages = collect($f['pages'] ?? [])->whereIn('page', $g['pages'])->pluck('image')->values()->all();
                $groups[$no.'|'.$f['file']] = $g + ['request_no' => (string) $no, 'file' => $f['file'], 'images' => $pages];
            }
        }
        // บต.56 ไม่มีชื่อลูกจ้าง: ถ้าในชุดที่ส่งมามี บต.55 เลขรับเดียวกันของคนเดียว → ยืมตัวตนจากใบนั้น
        foreach ($groups as $k => $g) {
            if (($g['name'] ?? '') === '' && empty($g['people']) && ($g['foreign_ref'] ?? '') === '' && ($g['work_permit'] ?? '') === '') {
                $twins = collect($groups)->filter(fn ($x, $kk) => $kk !== $k && $x['request_no'] === $g['request_no'] && (($x['name'] ?? '') !== '' || ($x['work_permit'] ?? '') !== ''));
                if ($twins->count() === 1) {
                    $t = $twins->first();
                    $groups[$k] = array_merge($g, ['name' => $t['name'] ?? '', 'work_permit' => $t['work_permit'] ?? '', 'foreign_ref' => $t['foreign_ref'] ?? '']);
                }
            }
        }
        $o = $job->options ?? [];
        $cards = CardMatcher::cards($o['menu'], $job->employer_id, $o['work_type_id'] ?? null, $o['tab_id'] ?? null);
        $lines = CardMatcher::plan($groups, $cards);
        $typeName = ! empty($o['work_type_id']) ? optional(WorkType::find($o['work_type_id']))->name : null;
        foreach ($lines as &$l) {
            // ประเภทงานจากใบเสร็จ/แบบฟอร์ม (100+300 = เปลี่ยนนายจ้าง, 1,800 = ต่ออายุ MOU, บต. = แจ้งเข้า) — เตือนเฉยๆ ไม่บล็อก
            $l['doc_kind'] = ReceiptKind::guess($l['doc']);
            if (ReceiptKind::contradicts($l['doc_kind'], $typeName)) {
                $l['notes'][] = 'kind_mismatch';
            }
            $l['employee_id'] = $l['card']['employee_id'] ?? null;
            $l['candidates'] = array_values(array_filter(array_map(fn ($c) => $c['employee_id'] ?? null, $l['candidates'])));
            if ($l['employee_id']) {   // ช่องที่มีไฟล์อยู่แล้ว → ต้องถามแทนที่/เพิ่ม
                $e = Employee::find($l['employee_id']);
                $l['filled_slots'] = collect(DocDraft::slots())->keys()->filter(fn ($s) => ! empty($e->{$s}))->values()->all();
            }
        }
        unset($l);
        $job->update(['status' => 'planned', 'plan' => ['lines' => $lines, 'unread_files' => collect($doc->result['files'] ?? [])->filter(fn ($f) => empty($f['requests']))->pluck('file')->all()]]);
    }

    public function applyDocs(Request $request, AiUpdateJob $job)
    {
        $this->mine($job);
        abort_unless($job->kind === 'docs' && $job->status === 'planned', 409);
        $doc = $job->docJob;
        $in = (array) $request->input('line', []);
        $slots = DocDraft::slots();
        $done = [];
        $errors = [];
        foreach ($job->plan['lines'] as $i => $l) {
            $want = $in[$i] ?? [];
            if (empty($want['go']) || empty($l['card']) || ! $l['actions']) {
                continue;                                              // กำกวม/ไม่พบ/ขัดแย้งที่ไม่ใช่คนเดียวกัน → ไม่มีอะไรให้ทำ
            }
            $c = $l['card'];
            $e = Employee::where('employer_id', $job->employer_id)->find($c['employee_id']);
            if (! $e) {
                continue;
            }
            $did = [];
            if (! empty($want['request_no']) && in_array('set_request_no', $l['actions'], true)) {
                if ($this->setRequestNo($c['key'], $e, $l['request_no'])) {
                    $did['request_no'] = $l['request_no'];
                } else {
                    $errors[] = $e->employeeNameEn.': '.__('the card already has a request number — not overwritten');
                }
            }
            if (! empty($want['appointment']) && in_array('set_appointment', $l['actions'], true) && preg_match('/^item:(\d+)$/', $c['key'], $m)) {
                $item = ProductionItem::where('employee_id', $e->id)->find($m[1]);
                $ap = $l['doc']['appointment'] ?? [];
                if ($item && ! $item->appointment_date && ! empty($ap['date'])) {   // กรอกเฉพาะการ์ดที่ยังไม่มีวันนัด
                    $item->update(['appointment_date' => $ap['date'].' '.($ap['time'] ?? '00:00'),
                        'appointment_location' => $item->appointment_location ?: ($ap['location'] ?? null)]);
                    $did['appointment'] = $ap;
                }
            }
            $slot = $want['slot'] ?? '';
            if (! empty($want['attach']) && isset($slots[$slot]) && in_array('attach', $l['actions'], true)) {
                $mode = $want['mode'] ?? '';
                if (! empty($e->{$slot}) && ! in_array($mode, ['replace', 'append'], true)) {
                    $errors[] = $e->employeeNameEn.': '.__('slot already has a file — choose Replace or Add');
                } else {
                    $path = $this->attach($doc, $e, $slot, $l['doc']['images'] ?? [], empty($e->{$slot}) ? 'replace' : $mode);
                    if ($path) {
                        $did['attach'] = ['slot' => $slot, 'mode' => $mode ?: 'new'];
                    }
                }
            }
            if ($did) {
                ActivityLogHelper::logAction('update', 'ผู้ช่วย AI: แนบใบเสร็จ/ใบรับคำขอ เลข '.$l['request_no'].' → '.$e->employeeNameEn, Employee::class, $e->id,
                    ['ai_update_job_id' => $job->id, 'card' => $c['key'], 'done' => $did]);
                $done[] = ['employee_id' => $e->id, 'request_no' => $l['request_no'], 'done' => $did];
            }
        }
        $job->update(['status' => 'done', 'applied_at' => now(), 'applied_by' => Auth::id(), 'result' => ['updated' => $done, 'errors' => $errors]]);
        DocsHub::forget();

        return redirect()->route('ai-updates.show', $job)->with('success', __(':n employee(s) updated.', ['n' => count($done)]));
    }

    // ───────── ค) เอกสารของลูกจ้างเอง (พาสปอร์ต/บัตร) → อัปเดตคนเดิม ─────────

    /** ช่องที่อัปเดตจากเอกสารของลูกจ้างได้ (อ่านจาก MRZ/บัตร/เอกสารราชการ) */
    public const PEOPLE_FIELDS = ['employeePassport', 'passportType', 'passportExpiryDate', 'employeeDob', 'employeeNationality', 'visaExpiryDate',
        'employeeWorkPermit', 'workPermitExpiryDate', 'employee_id_number', 'pinkCardNo', 'name_list_number', 'employeeNameTh', 'job_title'];

    private const PEOPLE_KEYS = ['employeePassport', 'employeeWorkPermit', 'employee_id_number', 'pinkCardNo', 'name_list_number'];

    /** แต่ละไฟล์ → การ์ดร่าง → หาคนเดิมในระบบ (ทุกนายจ้างที่มองเห็น) → แผน เติม/ตรงแล้ว/ไม่ตรง + ไฟล์เข้าช่อง */
    public function planPeople(AiUpdateJob $job, AiDocJob $doc): void
    {
        $lines = [];
        foreach ($doc->result['files'] ?? [] as $f) {
            $d = DocDraft::build($f);
            $x = array_filter(array_intersect_key($d['fields'], array_flip(self::PEOPLE_FIELDS)), fn ($v) => $v !== null && $v !== '');
            $name = $d['fields']['employeeNameEn'] ?: ($f['owner'] ?? '');
            $m = $this->findPerson($name, $x, $job->employer_id, $d['fields']['employeeDob'] ?? null);
            $line = ['file' => $f['file'], 'name' => $name, 'level' => $m['level'], 'employee_id' => $m['id'], 'evidence' => $m['evidence'],
                'candidates' => $m['candidates'], 'changes' => [], 'slots' => $d['slots'], 'unsure' => $d['unsure'], 'filled_slots' => []];
            if ($m['id']) {
                $e = Employee::find($m['id']);
                foreach ($x as $field => $val) {
                    $new = SheetUpdatePlan::canon($field, $val);
                    $old = SheetUpdatePlan::canon($field, $e->{$field} ?? '');
                    $kind = $old === '' ? 'fill' : ($old === $new ? 'same' : 'conflict');
                    $line['changes'][$field] = ['kind' => $kind, 'old' => SheetUpdatePlan::canon($field, $e->{$field} ?? '') === '' ? '' : (string) ($e->{$field} instanceof \DateTimeInterface ? $e->{$field}->format('Y-m-d') : $e->{$field}),
                        'new' => (string) $val, 'value' => in_array($field, SheetUpdatePlan::DATE_FIELDS, true) || str_ends_with($field, 'Date') ? $new : (string) $val,
                        'unsure' => in_array($field, $d['unsure'], true)];
                }
                $line['filled_slots'] = collect(DocDraft::slots())->keys()->filter(fn ($k) => ! empty($e->{$k}))->values()->all();
            }
            $lines[] = $line;
        }
        $job->update(['status' => 'planned', 'plan' => ['lines' => $lines]]);
    }

    /** หาคนเดิม: เลขสำคัญตรง = แน่นอน · ไม่มีเลขตรงแต่ชื่อตรงคนเดียว = "น่าจะใช่" (คนต้องติ๊กยืนยันคนก่อน) */
    private function findPerson(string $name, array $x, ?int $employerId, ?string $dob): array
    {
        $q = Employee::query()->when($employerId, fn ($q) => $q->where('employer_id', $employerId));
        $keys = [];
        foreach (self::PEOPLE_KEYS as $k) {
            if (! empty($x[$k])) {
                $keys[$k] = SheetUpdatePlan::canon($k, $x[$k]);
            }
        }
        $byKey = collect();
        foreach ($keys as $k => $v) {
            $byKey = $byKey->merge((clone $q)->whereRaw('UPPER(REPLACE(REPLACE('.$k.", ' ', ''), '-', '')) = ?", [$v])->get());
        }
        $byKey = $byKey->unique('id');
        if ($byKey->count() === 1) {
            $e = $byKey->first();
            $ns = $name !== '' ? SheetUpdatePlan::nameScore($name, $e->employeeNameEn ?? '') : null;

            return ['level' => ($ns === null || $ns >= 0.6) ? 'certain' : 'probable', 'id' => $e->id, 'evidence' => array_merge(array_keys($keys), $ns !== null ? ['name:'.$ns] : []), 'candidates' => []];
        }
        if ($byKey->count() > 1) {
            return ['level' => 'ambiguous', 'id' => null, 'evidence' => [], 'candidates' => $byKey->pluck('id')->take(5)->all()];
        }
        $tok = collect(explode(' ', SheetUpdatePlan::canon('employeeNameEn', $name)))->filter(fn ($t) => mb_strlen($t) >= 3)->sortByDesc(fn ($t) => mb_strlen($t))->first();
        if (! $tok) {
            return ['level' => 'none', 'id' => null, 'evidence' => [], 'candidates' => []];
        }
        $cands = (clone $q)->where('employeeNameEn', 'like', '%'.$tok.'%')->limit(200)->get()
            ->filter(fn ($e) => SheetUpdatePlan::nameScore($name, $e->employeeNameEn ?? '') >= 0.95)
            ->filter(fn ($e) => ! $dob || ! $e->employeeDob || SheetUpdatePlan::canon('employeeDob', $e->employeeDob) === $dob)->values();
        if ($cands->count() === 1) {
            return ['level' => 'probable', 'id' => $cands[0]->id, 'evidence' => ['name'], 'candidates' => []];
        }

        return ['level' => $cands->count() ? 'ambiguous' : 'none', 'id' => null, 'evidence' => [], 'candidates' => $cands->pluck('id')->take(5)->all()];
    }

    public function applyPeople(Request $request, AiUpdateJob $job)
    {
        $this->mine($job);
        abort_unless(in_array($job->kind, ['people', 'batch'], true) && $job->status === 'planned', 409);
        $in = (array) $request->input('line', []);
        $slots = DocDraft::slots();
        $done = [];
        $errors = [];
        $skipped = 0;
        foreach ($job->plan['lines'] as $i => $l) {
            $want = $in[$i] ?? [];
            if (! $l['employee_id'] || ! in_array($l['level'], ['certain', 'probable'], true)) {
                continue;
            }
            if ($l['level'] === 'probable' && empty($want['person'])) {
                continue;                                              // ชื่อตรงอย่างเดียว: ต้องติ๊ก "ใช่ คนนี้" ก่อน
            }
            $e = Employee::query()->find($l['employee_id']);
            if (! $e) {
                continue;
            }
            $changed = [];
            foreach ($l['changes'] as $field => $c) {
                if (empty($want['pick'][$field]) || ! in_array($c['kind'], ['fill', 'conflict', 'fix'], true)) {
                    continue;
                }
                $now = SheetUpdatePlan::canon($field, $e->{$field} ?? '');
                if (($c['kind'] === 'fill' && $now !== '') || (in_array($c['kind'], ['conflict', 'fix'], true) && $now !== SheetUpdatePlan::canon($field, $c['old']))) {
                    $skipped++;

                    continue;
                }
                $changed[$field] = ['old' => $e->{$field} instanceof \DateTimeInterface ? $e->{$field}->format('Y-m-d') : $e->{$field}, 'new' => $c['value']];
                $e->{$field} = $c['value'];
            }
            if ($changed) {
                $e->save();
            }
            $attached = [];
            foreach ($l['slots'] as $slot => $images) {
                if (empty($want['attach'][$slot]) || ! isset($slots[$slot]) || ! $images) {
                    continue;
                }
                $mode = $want['mode'][$slot] ?? '';
                if (! empty($e->{$slot}) && ! in_array($mode, ['replace', 'append'], true)) {
                    $errors[] = $e->employeeNameEn.': '.$slots[$slot].' — '.__('slot already has a file — choose Replace or Add');

                    continue;
                }
                if ($this->attach($job->docJob, $e, $slot, $images, empty($e->{$slot}) ? 'replace' : $mode)) {
                    $attached[$slot] = $mode ?: 'new';
                }
            }
            if ($changed || $attached) {
                ActivityLogHelper::logAction('update', ($job->kind === 'batch' ? 'ผู้ช่วย AI: แก้ข้อมูลเป็นชุด (สั่งผ่านแชท) ' : 'ผู้ช่วย AI: อัปเดตจากเอกสารของลูกจ้าง ('.$l['file'].') ').$e->employeeNameEn, Employee::class, $e->id,
                    ['ai_update_job_id' => $job->id, 'changes' => $changed, 'attached' => $attached, 'match' => $l['level']]);
                $done[] = ['employee_id' => $e->id, 'changes' => $changed, 'attached' => $attached];
            }
        }
        $job->update(['status' => 'done', 'applied_at' => now(), 'applied_by' => Auth::id(), 'result' => ['updated' => $done, 'skipped' => $skipped, 'errors' => $errors]]);
        DocsHub::forget();

        return redirect()->route('ai-updates.show', $job)->with('success', __(':n employee(s) updated.', ['n' => count($done)]));
    }

    /** วันนัดในการ์ด Workflow ที่สั่งผ่านแชท — บันทึกเฉพาะที่ติ๊ก และเฉพาะการ์ดที่ค่ายังเหมือนตอนเสนอ (2026-12-10) */
    public function applyWorkflow(Request $request, AiUpdateJob $job)
    {
        $this->mine($job);
        abort_unless(in_array($job->kind, ['workflow', 'resolution'], true) && $job->status === 'planned', 409);
        $pick = (array) $request->input('pick', []);
        if ($job->kind === 'resolution') {
            [$done, $errors] = \App\Services\AiAssistant\ResolutionEdit::apply($job, $pick, Auth::user());
            $job->update(['status' => 'done', 'applied_at' => now(), 'applied_by' => Auth::id(), 'result' => ['updated' => $done, 'errors' => $errors]]);
            DocsHub::forget();

            return redirect()->route('ai-updates.show', $job)->with('success', __(':n card(s) updated.', ['n' => count($done)]))
                ->with('error', $errors ? implode(' · ', $errors) : null);
        }
        if (($job->options['action'] ?? '') === 'tick') {
            return $this->applyWorkflowTick($job, $pick);
        }
        $ap = $job->options['appointment'] ?? [];
        $done = [];
        $errors = [];
        foreach ($job->plan['lines'] as $i => $l) {
            if (empty($pick[$i]) || ! in_array($l['kind'], ['fill', 'conflict'], true)) {
                continue;
            }
            $item = ProductionItem::query()->visibleToUser()->find($l['item_id']);
            $now = $item?->appointment_date ? \Illuminate\Support\Carbon::parse($item->appointment_date)->format('Y-m-d H:i') : '';
            if (! $item || $now !== $l['old_date']) {
                $errors[] = $l['name'].': '.__('the card changed after the proposal — skipped');

                continue;
            }
            $item->update(['appointment_date' => $ap['date'], 'appointment_location' => $ap['location'] ?: $item->appointment_location,
                'appointment_updated_by' => Auth::id(), 'appointment_updated_at' => now()]);
            ActivityLogHelper::logAction('update', 'ผู้ช่วย AI: ใส่วันนัด Workflow (สั่งผ่านแชท) '.$l['name'].' → '.$ap['date'], ProductionItem::class, $item->id,
                ['ai_update_job_id' => $job->id, 'old' => $l['old_date'], 'new' => $ap['date'], 'location' => $ap['location'] ?? null]);
            $done[] = ['item_id' => $item->id, 'employee' => $l['name']];
        }
        $job->update(['status' => 'done', 'applied_at' => now(), 'applied_by' => Auth::id(), 'result' => ['updated' => $done, 'errors' => $errors]]);
        DocsHub::forget();

        return redirect()->route('ai-updates.show', $job)->with('success', __(':n card(s) updated.', ['n' => count($done)]))
            ->with('error', $errors ? implode(' · ', $errors) : null);
    }

    /** ติ๊กขั้นงานที่สั่งผ่านแชท — ติ๊กอย่างเดียว (เหมือนติ๊กเองในหน้า Workflow) ไม่ปิดงาน ไม่ย้ายนายจ้าง */
    private function applyWorkflowTick(AiUpdateJob $job, array $pick)
    {
        abort_unless(Auth::user()->can('update-progress-steps'), 403);
        $done = [];
        $errors = [];
        foreach ($job->plan['lines'] as $i => $l) {
            if (empty($pick[$i]) || $l['kind'] !== 'fill' || empty($l['tick'])) {
                continue;
            }
            $item = ProductionItem::with('order.workType', 'employee')->visibleToUser()->find($l['item_id']);
            if (! $item || $item->order?->workType?->isNotifyInReport() || in_array($item->status, ['completed', 'cancelled'], true)) {
                $errors[] = $l['name'].': '.__('the card changed after the proposal — skipped');

                continue;
            }
            $valid = \App\Models\WorkTypeStep::where('work_type_id', $item->order->work_type_id)->whereIn('id', $l['tick'])->get();
            foreach ($valid as $step) {
                $item->completedWorkTypeSteps()->syncWithoutDetaching([$step->id => ['completed_at' => now(), 'completed_by' => Auth::id()]]);
                $name = $item->employee?->employeeNameTh ?: ($item->employee?->employeeNameEn ?: 'ID:'.$item->employee_id);
                ActivityLogHelper::logAction('update', 'ติ๊กขั้นตอน "'.$step->name.'" (Workflow) ลูกจ้าง '.$name.' — ผู้ช่วย AI (สั่งผ่านแชท)', Employee::class, $item->employee_id,
                    ['step_id' => $step->id, 'step_name' => $step->name, 'completed' => true, 'production_item_id' => $item->id, 'ai_update_job_id' => $job->id]);
            }
            $item->touch();
            $done[] = ['item_id' => $item->id, 'employee' => $l['name'], 'steps' => $valid->pluck('id')->all()];
        }
        $job->update(['status' => 'done', 'applied_at' => now(), 'applied_by' => Auth::id(), 'result' => ['updated' => $done, 'errors' => $errors]]);
        DocsHub::forget();

        return redirect()->route('ai-updates.show', $job)->with('success', __(':n card(s) updated.', ['n' => count($done)]))
            ->with('error', $errors ? implode(' · ', $errors) : null);
    }

    /** เลขคำขอลงการ์ด — เฉพาะการ์ดที่ยังว่าง (ไม่ทับเลขเดิม) */
    private function setRequestNo(string $key, Employee $e, string $no): bool
    {
        if (preg_match('/^item:(\d+)$/', $key, $m)) {
            $item = ProductionItem::where('employee_id', $e->id)->find($m[1]);
            if (! $item || CardMatcher::digits($item->request_number) !== '') {
                return false;
            }
            $item->update(['request_number' => $no]);

            return true;
        }
        if (preg_match('/^tab:(\d+):(\d+)$/', $key, $m) && (int) $m[2] === $e->id) {
            $row = EmployeeRequestNumber::firstOrNew(['employee_id' => $e->id, 'resolution_tab_id' => (int) $m[1]]);
            if (CardMatcher::digits($row->request_number) !== '') {
                return false;
            }
            $row->request_number = $no;
            $row->save();

            return true;
        }

        return false;
    }

    /** แนบหน้าเอกสารเข้าช่องของลูกจ้าง: แทนที่ หรือ เพิ่มต่อท้ายไฟล์เดิม (รวมเป็น PDF เดียว ของเดิมอยู่ก่อน) */
    private function attach(AiDocJob $doc, Employee $e, string $slot, array $images, string $mode): ?string
    {
        $tmp = storage_path('app/ai-tmp/'.Str::random(10));
        @mkdir($tmp, 0775, true);
        try {
            $new = DocDraft::assemble($doc, $images, $tmp);
            if (! $new) {
                return null;
            }
            $public = Storage::disk('public');
            $old = $e->{$slot};
            if ($mode === 'append' && $old && $public->exists($old)) {
                $pdf = new Fpdi('P', 'mm', 'A4');
                $pdf->SetAutoPageBreak(false);
                foreach ([$public->path($old), $new[0]] as $src) {
                    self::addToPdf($pdf, $src);
                }
                $out = $tmp.'/merged.pdf';
                $pdf->Output('F', $out);
                $ext = 'pdf';
            } else {
                $out = $new[0];
                $ext = strtolower(pathinfo($out, PATHINFO_EXTENSION));
            }
            $dest = 'employee_files/'.$e->employer_id.'/'.Str::random(20).'.'.$ext;
            $public->put($dest, file_get_contents($out));
            $e->{$slot} = $dest;
            $e->save();

            return $dest;
        } finally {
            foreach (glob($tmp.'/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($tmp);
        }
    }

    private static function addToPdf(Fpdi $pdf, string $src): void
    {
        if (strtolower(pathinfo($src, PATHINFO_EXTENSION)) === 'pdf') {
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
        $pdf->Image($src, (210 - $w * $k) / 2, (297 - $h * $k) / 2, $w * $k, $h * $k);
    }

    /** รูปหน้าเอกสารของงานนี้ (จากเครื่อง AI) — ไม่ต้องมีสิทธิ์สร้างลูกจ้าง */
    public function file(AiUpdateJob $job, string $path)
    {
        $this->mine($job);
        abort_unless($job->ai_doc_job_id && preg_match('#^(pages|crops)/[A-Za-z0-9_.\-]+\.(jpe?g|png)$#', $path), 404);
        $full = 'ai-doc-jobs/'.$job->ai_doc_job_id.'/out/'.$path;
        abort_unless(Storage::disk(AiDocJob::DISK)->exists($full), 404);

        return response()->file(Storage::disk(AiDocJob::DISK)->path($full), ['Cache-Control' => 'private, max-age=86400']);
    }

    public function destroy(AiUpdateJob $job)
    {
        $this->mine($job);
        abort_unless($job->user_id === Auth::id() || Auth::user()->hasRole('super-admin'), 403);
        if ($job->file_path) {
            Storage::disk('local')->delete($job->file_path);
        }
        $job->delete();

        return redirect()->route('ai-updates.index');
    }
}
