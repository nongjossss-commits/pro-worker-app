<?php

namespace App\Http\Controllers;

use App\Helpers\ActivityLogHelper;
use App\Models\AiDocJob;
use App\Models\Employee;
use App\Models\Employer;
use App\Services\AiAssistant\DocDraft;
use App\Services\AiAssistant\DocsHub;
use App\Support\TenantGuard;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * ผู้ช่วย AI — สร้างลูกจ้างจากเอกสาร (หน้า /ai-docs)
 * 1) พนักงานอัปโหลด PDF/รูป (ไฟล์ละ 1 คน) + เลือกนายจ้าง
 * 2) เครื่อง AI ในออฟฟิศมารับไปอ่าน (AiHubDocController) แล้วส่งผลกลับ
 * 3) หน้านี้แสดง "การ์ดร่าง" ต่อคน: ข้อมูลที่อ่านได้ + ไฟล์ที่เสนอให้แนบแต่ละช่อง
 * 4) คนตรวจ/แก้ แล้วกด "ยืนยันสร้างลูกจ้าง" → บันทึกผ่าน EmployeeController::store เดิม
 *    (ตรวจข้อมูล สิทธิ์นายจ้าง ที่เก็บไฟล์ ค่าเริ่มต้นต่างๆ เหมือนกรอกฟอร์มเอง)
 */
class AiDocController extends Controller
{
    /** ฮับ (2026-12-09): ทีมที่มีสิทธิ์ช่วยกันตรวจ/อนุมัติได้ — เห็นเฉพาะนายจ้างที่ตัวเองดูแล */
    private function mine(AiDocJob $job): void
    {
        $u = Auth::user();
        abort_unless($job->user_id === $u->id || $u->hasRole('super-admin') || DocsHub::canSeeEmployer($job->employer_id), 404);
    }

    /** ลบได้เฉพาะคนที่นำเข้า หรือ Super Admin */
    private function owner(AiDocJob $job): void
    {
        $u = Auth::user();
        abort_unless($job->user_id === $u->id || $u->hasRole('super-admin'), 403);
    }

    /** ฮับเอกสาร AI: คิวงานร่วมของทีม · แท็บ รออนุมัติ / อนุมัติแล้ว · ตัวกรอง งานของฉัน / ทั้งหมด */
    public function index(Request $request)
    {
        $u = Auth::user();
        $tab = $request->query('tab') === 'done' ? 'done' : 'pending';
        $who = $request->query('who') === 'mine' ? 'mine' : 'all';
        $docs = DocsHub::docJobs($u);
        $updates = DocsHub::updateJobs($u);
        if ($who === 'mine') {
            $docs = $docs->where('user_id', $u->id);
            $updates = $updates->where('user_id', $u->id);
        }
        $reading = $docs->filter(fn ($j) => in_array($j->status, ['uploading', 'queued', 'working'], true))->values();
        $failed = $docs->where('status', 'failed')->values();
        $rows = $docs->map(fn ($j) => ['kind' => 'docs', 'job' => $j, 'pending' => $j->isPending(), 'done' => $j->status === 'done' && ! $j->isPending(), 'at' => $j->created_at])
            ->concat($updates->map(fn ($j) => ['kind' => 'update', 'job' => $j, 'pending' => DocsHub::updatePending($j), 'done' => $j->status === 'done', 'at' => $j->created_at]));
        $pending = $rows->where('pending', true)->sortByDesc('at')->values();
        $done = $rows->where('done', true)->sortByDesc(fn ($r) => $r['kind'] === 'docs' ? ($r['job']->closed_at ?? $r['job']->updated_at) : $r['job']->applied_at)->values();
        $seen = (int) Cache::get(AiHubController::ONLINE_CACHE_KEY, 0);

        return view('ai-docs.index', [
            'tab' => $tab, 'who' => $who, 'reading' => $reading, 'failed' => $failed,
            'pending' => $pending, 'done' => $done->take(100),
            'canUpdate' => DocsHub::canUpdate($u),
            'employers' => Employer::orderBy('employerNameTh')->get(['id', 'employerNameTh', 'employerNameEn']),
            'online' => $seen > now()->timestamp - 30,
        ]);
    }

    /** ปิดชุด (คนที่เหลือไม่ต้องสร้าง) → ย้ายไปแท็บ "อนุมัติแล้ว" */
    public function close(AiDocJob $job)
    {
        $this->mine($job);
        abort_unless($job->status === 'done', 409);
        $job->update(['closed_at' => now(), 'closed_by' => Auth::id()]);
        DocsHub::forget();
        ActivityLogHelper::logAction('update', 'ผู้ช่วย AI: ปิดชุดเอกสาร #'.$job->id.' (สร้างแล้ว '.count($job->created_employees ?? []).' จาก '.count($job->inputs ?? []).' ไฟล์)', null, null, ['ai_doc_job_id' => $job->id]);

        return redirect()->route('ai-docs.index')->with('success', __('Document set #:id moved to Approved.', ['id' => $job->id]));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'files' => 'required|array|min:1|max:20',
            'files.*' => 'file|mimes:pdf,jpg,jpeg,png|max:40960',
            'employer_id' => 'nullable|integer',
        ]);
        if (! empty($data['employer_id'])) {
            TenantGuard::employerOrAbort($data['employer_id']);
        }
        $pending = AiDocJob::where('user_id', Auth::id())->whereIn('status', ['queued', 'working'])->count();
        if ($pending >= 3) {
            return back()->with('error', __('You already have :n document sets waiting. Please wait for them to finish.', ['n' => $pending]));
        }

        $job = AiDocJob::create(['user_id' => Auth::id(), 'employer_id' => $data['employer_id'] ?? null, 'status' => 'uploading', 'inputs' => []]);
        $inputs = [];
        foreach ($request->file('files') as $i => $f) {
            // เก็บชื่อเดิมไว้ใช้เดาเจ้าของเอกสาร (คนในออฟฟิศตั้งชื่อไฟล์เป็นชื่อลูกจ้าง)
            $name = Str::limit(preg_replace('/[^\pL\pN ._\-()]+/u', '_', $f->getClientOriginalName()), 150, '');
            $path = $f->storeAs($job->dir('in'), $i.'-'.Str::random(6).'.'.strtolower($f->getClientOriginalExtension()), AiDocJob::DISK);
            $inputs[] = ['name' => $name, 'path' => $path, 'size' => $f->getSize()];
        }
        $job->update(['inputs' => $inputs, 'status' => 'queued']);
        ActivityLogHelper::logAction('upload', 'ผู้ช่วย AI: ส่งเอกสาร '.count($inputs).' ไฟล์ให้อ่านเพื่อสร้างลูกจ้าง', null, null, ['ai_doc_job_id' => $job->id]);

        return redirect()->route('ai-docs.show', $job);
    }

    public function show(AiDocJob $job)
    {
        $this->mine($job);
        $drafts = [];
        foreach ($job->result['files'] ?? [] as $f) {
            $d = DocDraft::build($f);
            if (! empty($job->options['start_date']) && empty($d['fields']['startDate'])) {   // วันเริ่มงานที่ผู้ใช้บอกในแชท
                $d['fields']['startDate'] = $job->options['start_date'];
            }
            $drafts[] = ['file' => $f['file'], 'owner' => $f['owner'] ?? '', 'pages' => $f['pages'] ?? []] + $d;
        }
        $seen = (int) Cache::get(AiHubController::ONLINE_CACHE_KEY, 0);

        return view('ai-docs.show', [
            'job' => $job,
            'drafts' => $drafts,
            'slots' => DocDraft::slots(),
            'employers' => Employer::orderBy('employerNameTh')->get(['id', 'employerNameTh', 'employerNameEn']),
            'online' => $seen > now()->timestamp - 30,
            'queuedAhead' => $job->status === 'queued' ? AiDocJob::where('status', 'queued')->where('id', '<', $job->id)->count() : 0,
            'typed' => \App\Services\AiAssistant\AiTypedMemory::suggestions(),   // จดจำการพิมพ์ (2026-12-21)
        ]);
    }

    public function status(AiDocJob $job)
    {
        $this->mine($job);

        return response()->json(['status' => $job->status, 'error' => $job->error]);
    }

    /** ภาพผลลัพธ์ (หน้าเอกสาร/ภาพครอป) — เปิดได้เฉพาะเจ้าของงาน */
    public function file(AiDocJob $job, string $path)
    {
        $this->mine($job);
        abort_unless(preg_match('#^(pages|crops)/[A-Za-z0-9_.\-]+\.(jpe?g|png)$#', $path), 404);
        $full = $job->dir('out/'.$path);
        abort_unless(Storage::disk(AiDocJob::DISK)->exists($full), 404);

        return response()->file(Storage::disk(AiDocJob::DISK)->path($full), ['Cache-Control' => 'private, max-age=86400']);
    }

    /** ยืนยันการ์ดร่าง 1 ใบ → สร้างลูกจ้างผ่าน EmployeeController::store เดิม */
    public function confirm(Request $request, AiDocJob $job)
    {
        $this->mine($job);
        abort_unless($job->status === 'done', 409);
        $in = $request->validate([
            'file' => 'required|string|max:200',
            'employer_id' => 'required|integer',
            'fields' => 'required|array',
            'slots' => 'nullable|array',
            'slots.*' => 'array|max:30',
            'slots.*.*' => 'string|max:200',
            'force' => 'nullable|boolean',
            'photo' => 'nullable|string|max:200',
            'destination' => 'nullable|in:employees,workflow,pre_production,registration,renewal',
            'work_type_id' => 'nullable|integer|exists:work_types,id',
            'tab_id' => 'nullable|integer|exists:resolution_tabs,id',
            'seen' => 'nullable|array',                                    // ช่อง → หน้าเอกสารที่เปิดดูอยู่ตอนกรอก (แผงดูเอกสาร)
            'seen.*' => 'nullable|string|max:200',
        ]);
        // ปลายทาง (2026-12-09): ค่าจากหน้าการ์ดร่าง หรือที่สั่งไว้ตอนส่งไฟล์ (แชท) · ไม่ระบุ = ข้อมูลลูกจ้างอย่างเดียว
        $dest = $in['destination'] ?? ($job->options['destination'] ?? 'employees');
        $workTypeId = $in['work_type_id'] ?? ($job->options['work_type_id'] ?? null);
        $tabId = $in['tab_id'] ?? ($job->options['tab_id'] ?? null);
        if (in_array($dest, ['workflow', 'pre_production'], true) && ! $workTypeId) {
            return response()->json(['ok' => false, 'message' => __('Please choose the work type for :menu.', ['menu' => $dest === 'workflow' ? 'Workflow' : 'Pre-Production'])], 422);
        }
        if (in_array($dest, ['registration', 'renewal'], true)) {
            if (! $tabId || ! \App\Models\ResolutionTab::where('id', $tabId)->where('type', $dest)->exists()) {
                return response()->json(['ok' => false, 'message' => __('Please choose the resolution tab.')], 422);
            }
        }
        TenantGuard::employerOrAbort($in['employer_id']);
        $done = $job->created_employees ?? [];
        if (isset($done[$in['file']])) {
            return response()->json(['ok' => false, 'message' => __('This person was already created.'), 'employee_id' => $done[$in['file']]], 409);
        }

        $allowed = ['employeeTitleEn', 'employeeTitleTh', 'employeeGender', 'employeeNameEn', 'employeeNationality', 'employeePassport',
            'passportType', 'passport_type_cambodia', 'employeeDob', 'passportExpiryDate', 'visaExpiryDate', 'employeeNameTh',
            'employeeWorkPermit', 'workPermitExpiryDate', 'employee_id_number', 'pinkCardNo', ...array_keys(DocDraft::EXTRA)];
        $fields = array_filter(array_intersect_key($in['fields'], array_flip($allowed)), fn ($v) => $v !== null && $v !== '');
        $fields = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $fields);

        // เลขพาสปอร์ตซ้ำกับคนที่มีอยู่แล้ว → ถามก่อน
        if (! ($in['force'] ?? false) && ! empty($fields['employeePassport'])) {
            $dupe = Employee::where('employeePassport', $fields['employeePassport'])->first(['id', 'employeeNameEn']);
            if ($dupe) {
                return response()->json(['ok' => false, 'duplicate' => true,
                    'message' => __('Passport :no already belongs to :name. Create anyway?', ['no' => $fields['employeePassport'], 'name' => $dupe->employeeNameEn])], 409);
            }
        }

        // ประกอบไฟล์แนบแต่ละช่อง
        $tmp = storage_path('app/tmp/ai-doc-'.Str::random(8));
        @mkdir($tmp, 0777, true);
        $files = [];
        $validSlots = array_keys(DocDraft::slots());
        foreach ($in['slots'] ?? [] as $slot => $paths) {
            if (! in_array($slot, $validSlots, true) || ! $paths) {
                continue;
            }
            $built = DocDraft::assemble($job, $paths, $tmp);
            if ($built) {
                [$path, $name, $mime] = $built;
                $files[$slot] = new UploadedFile($path, $name, $mime, null, true);
            }
        }

        // รูปถ่ายลูกจ้าง (ตัดจากพาสปอร์ต) — เฉพาะเมื่อคนติ๊กใช้
        if (! empty($in['photo']) && preg_match('#^crops/[A-Za-z0-9_.\-]+-photo(-sharp)?\.jpg$#', $in['photo'])) {
            $built = DocDraft::assemble($job, [$in['photo']], $tmp);
            if ($built) {
                $files['employeePhoto'] = new UploadedFile($built[0], 'photo.jpg', 'image/jpeg', null, true);
            }
        }

        // มติลงทะเบียน / มติต่ออายุ: สร้างผ่านช่องทางของเมนูนั้นเอง (ลูกจ้างขึ้นในแท็บมติ และในข้อมูลลูกจ้างอัตโนมัติ)
        $target = match ($dest) {
            'registration' => [route('production.registration.store', ['resolutionTab' => $tabId]), fn ($r) => app(\App\Http\Controllers\Production\RegistrationController::class)->store($r, $tabId)],
            'renewal' => [route('production.renewal.store', ['resolutionTab' => $tabId]), fn ($r) => app(\App\Http\Controllers\Production\RenewalController::class)->store($r, $tabId)],
            default => [route('employees.store'), fn ($r) => app(EmployeeController::class)->store($r)],
        };
        $sub = Request::create($target[0], 'POST', $fields + ['employer_id' => $in['employer_id']], [], $files);
        $sub->setUserResolver(fn () => Auth::user());
        $sub->setLaravelSession($request->session());

        $created = null;
        $listener = function (Employee $e) use (&$created) {
            $created = $created ?? $e;
        };
        Employee::created($listener);
        try {
            ($target[1])($sub);
        } catch (ValidationException $e) {
            $this->cleanup($tmp);

            return response()->json(['ok' => false, 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()], 422);
        }
        $this->cleanup($tmp);
        abort_unless($created, 500, 'Employee was not created');

        // Workflow / Pre-Production: ดึงลูกจ้างที่เพิ่งสร้างเข้าการ์ดงาน ผ่าน "เพิ่มลูกจ้างเดิม" ของเมนูนั้นเอง
        $placed = null;
        if (in_array($dest, ['workflow', 'pre_production'], true)) {
            $wf = Request::create(route('workflow.store'), 'POST', ['employee_ids' => [$created->id], 'employer_id' => $in['employer_id'],
                'work_type_id' => $workTypeId, 'is_pre_production' => $dest === 'pre_production' ? 1 : 0]);
            $wf->headers->set('Accept', 'application/json');
            $wf->headers->set('X-Requested-With', 'XMLHttpRequest');
            $wf->setUserResolver(fn () => Auth::user());
            $wf->setLaravelSession($request->session());
            try {
                app(\App\Http\Controllers\WorkflowController::class)->store($wf);
            } catch (\Throwable $e) {
                report($e);
            }
            $placed = \App\Models\ProductionItem::where('employee_id', $created->id)
                ->whereHas('order', fn ($q) => $q->where('work_type_id', $workTypeId)->where('status', $dest === 'pre_production' ? '=' : '!=', 'pre_production'))->exists();
        } elseif (in_array($dest, ['registration', 'renewal'], true)) {
            $placed = (int) $created->fresh()->resolution_tab_id === (int) $tabId;
        }

        $this->learn($job, $in['file'], $in['slots'] ?? [], $in['photo'] ?? null, $fields);
        $done[$in['file']] = $created->id;
        $approvals = $job->approvals ?? [];
        $approvals[$in['file']] = ['by' => Auth::id(), 'name' => Auth::user()->name, 'at' => now()->toDateTimeString(), 'destination' => $dest, 'placed' => $placed];
        // ความแม่นของ AI: ค่าที่ AI อ่านได้ เทียบกับค่าที่คนกดยืนยันจริง ทีละช่อง
        $srcFile = collect($job->result['files'] ?? [])->firstWhere('file', $in['file']);
        if ($srcFile) {
            $aiFields = array_intersect_key(DocDraft::build($srcFile)['fields'] ?? [], array_flip($allowed));
            $approvals[$in['file']]['check'] = \App\Services\AiAssistant\AiAccuracy::compare($aiFields, $fields);
            $approvals[$in['file']]['pages'] = count($srcFile['pages'] ?? []);
            // จดจำการพิมพ์ (2026-12-21): ค่าที่คนพิมพ์เอง ครั้งหน้ากดเลือกได้
            \App\Services\AiAssistant\AiTypedMemory::remember($aiFields, $fields);
            // ช่องที่คนกรอก/แก้เอง → AI จำว่าค่านั้นอยู่ตรงไหนในเอกสาร (2026-12-10)
            foreach ($fields as $f => $v) {
                if (is_scalar($v) && \App\Services\AiAssistant\SheetUpdatePlan::canon($f, $aiFields[$f] ?? '') !== \App\Services\AiAssistant\SheetUpdatePlan::canon($f, $v)) {
                    \App\Services\AiAssistant\AiFieldLearn::learnField($job, $srcFile, $f, (string) $v, $in['seen'][$f] ?? null);
                }
            }
        }
        $all = count($done) >= count($job->inputs ?? []);
        $job->update(['created_employees' => $done, 'approvals' => $approvals] + ($all ? ['closed_at' => now(), 'closed_by' => Auth::id()] : []));
        DocsHub::forget();
        ActivityLogHelper::logAction('create', 'ผู้ช่วย AI: สร้างลูกจ้าง '.$created->employeeNameEn.' จากเอกสาร (คนตรวจและยืนยันแล้ว)', Employee::class, $created->id,
            ['ai_doc_job_id' => $job->id, 'file' => $in['file'], 'imported_by' => $job->user_id, 'approved_by' => Auth::id(), 'destination' => $dest, 'placed' => $placed]);

        return response()->json(['ok' => true, 'employee_id' => $created->id, 'url' => route('employees.edit', $created->id),
            'warning' => $placed === false ? __('The employee was created, but could not be added to :menu (they may already have an open card of this work type). Please check that menu.', ['menu' => $dest]) : null]);
    }

    /** ลบค่าที่จำไว้ออกจากรายการเลือก (เช่น เคยพิมพ์ผิด) — 2026-12-21 */
    public function forgetTyped(Request $request)
    {
        $data = $request->validate(['field' => 'required|string|in:'.implode(',', \App\Services\AiAssistant\AiTypedMemory::FIELDS), 'value' => 'required|string|max:191']);
        $ok = \App\Services\AiAssistant\AiTypedMemory::forget($data['field'], $data['value']);
        if ($ok) {
            ActivityLogHelper::logAction('delete', 'ผู้ช่วย AI: ลบค่าที่จำไว้ของช่อง '.$data['field'], null, null, ['field' => $data['field']]);
        }

        return response()->json(['ok' => $ok]);
    }

    public function destroy(AiDocJob $job)
    {
        $this->mine($job);
        $this->owner($job);
        Storage::disk(AiDocJob::DISK)->deleteDirectory($job->dir());
        $job->delete();

        return redirect()->route('ai-docs.index')->with('success', __('Document set deleted.'));
    }

    /**
     * บทเรียนจากคน: หน้าที่คนย้ายไปช่องอื่นจากที่ AI เสนอ (หรือเอาออก) → จำลายนิ้วมือ + ช่องที่คนเลือก
     */
    private function learn(AiDocJob $job, string $fileName, array $finalSlots, ?string $photo, array $fields = []): void
    {
        $file = collect($job->result['files'] ?? [])->firstWhere('file', $fileName);
        if (! $file) {
            return;
        }
        $draft = DocDraft::build($file);
        $where = function (array $slots, array $page): string {
            $paths = array_merge([$page['image']], array_column($page['crops'] ?? [], 'file'));
            foreach ($slots as $slot => $items) {
                if (array_intersect($paths, (array) $items)) {
                    return $slot;
                }
            }

            return 'loose';
        };
        foreach ($file['pages'] ?? [] as $p) {
            if (empty($p['sig']) || ! empty($p['warning'])) {
                continue;
            }
            $before = $where($draft['slots'], $p);
            $after = $where($finalSlots, $p);
            if ($before !== $after) {
                // + ช่องที่ AI จัดไว้ตอนแรก และคำบนหน้า (ตัดชื่อเจ้าของ/ตัวเลขออก) ให้จำเอกสารแบบเดียวกันที่สแกนต่างกันได้ (2026-12-21)
                \App\Models\AiDocLesson::create(['sig' => $p['sig'], 'slot' => $after, 'from_slot' => $before, 'ai_type' => $p['type'] ?? null,
                    'words' => \App\Services\AiAssistant\AiFieldLearn::pageWords($p['ocr'] ?? [], $fields) ?: null,
                    'user_id' => Auth::id(), 'ai_doc_job_id' => $job->id]);
            }
        }
    }

    private function cleanup(string $dir): void
    {
        foreach (glob($dir.'/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($dir);
    }
}
