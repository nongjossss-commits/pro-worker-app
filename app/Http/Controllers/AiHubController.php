<?php

namespace App\Http\Controllers;

use App\Models\AiRequest;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\User;
use App\Services\AiAssistant\EmployeeQuery;
use App\Services\AiAssistant\NameMatch;
use App\Services\AiAssistant\WorkflowQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * ผู้ช่วย AI — ประตูของเครื่อง AI ในออฟฟิศ (routes/ai-hub.php, middleware ai.hub)
 *
 * เครื่องในออฟฟิศเป็นฝ่ายมารับงานเอง (ไม่ต้องเปิดพอร์ตที่ออฟฟิศ) แล้วเรียกเครื่องมือข้างล่าง
 * ซึ่งอ่านข้อมูลอย่างเดียว และทำงาน "ในนามพนักงานที่ถาม": ดูได้เท่าที่คนนั้นดูได้ในโปรแกรม
 * (permission + global scope ของ Employee/Employer) — ใช้ได้เฉพาะตอนงานนั้นกำลังทำอยู่
 */
class AiHubController extends Controller
{
    public const ONLINE_CACHE_KEY = 'ai_hub_last_seen';

    public const SEEN_CHAT_KEY = 'ai_hub_seen_chat';

    public const SEEN_DOCS_KEY = 'ai_hub_seen_docs';

    /** รับงานถัดไปในคิว (เรียกทุก 2–3 วินาที — ใช้เป็นสัญญาณว่าเครื่อง AI ออนไลน์ด้วย) */
    public function claim(): JsonResponse
    {
        Cache::put(self::ONLINE_CACHE_KEY, now()->timestamp, 120);
        Cache::put(self::SEEN_CHAT_KEY, now()->timestamp, 120);   // แยกตัวตอบแชท / ตัวอ่านเอกสาร ให้ตัวเฝ้าระบบรู้ว่าตัวไหนหยุด

        // งานที่เครื่อง AI รับไปแล้วเงียบหาย (เครื่องดับ/เน็ตหลุด) → แจ้งพนักงานว่าไม่สำเร็จ
        AiRequest::where('status', 'working')
            ->where('claimed_at', '<', now()->subMinutes(AiRequest::WORK_TIMEOUT_MINUTES))
            ->update(['status' => 'failed', 'error' => 'ผู้ช่วย AI ตอบไม่ทันเวลา ลองถามใหม่อีกครั้ง', 'finished_at' => now()]);

        for ($try = 0; $try < 3; $try++) {
            $next = AiRequest::where('status', 'queued')->orderBy('id')->first();
            if (! $next) {
                return response()->json(['request' => null]);
            }
            // กันสองเครื่องรับงานเดียวกัน: เปลี่ยนสถานะได้เฉพาะแถวที่ยัง queued
            $won = AiRequest::where('id', $next->id)->where('status', 'queued')
                ->update(['status' => 'working', 'claimed_at' => now()]);
            if ($won) {
                return response()->json(['request' => $this->payload($next->fresh('user'))]);
            }
        }

        return response()->json(['request' => null]);
    }

    public function reply(Request $request, AiRequest $aiRequest): JsonResponse
    {
        $this->mustBeWorking($aiRequest);
        $data = $request->validate([
            'reply' => 'required|string|max:20000',
            'data' => 'nullable|array',
        ]);
        $clean = $this->cleanData($data['data'] ?? null);
        if (! empty($aiRequest->data['intent_req'])) {                    // งานตีความ: เก็บคำขอเดิมไว้ให้ ChatIntent ใช้ต่อ
            $clean = ($clean ?? []) + ['intent_req' => $aiRequest->data['intent_req'], 'intake' => $aiRequest->data['intake'] ?? null];
        }
        if (! empty($aiRequest->data['look'])) {                          // ดูไฟล์เสร็จ: ปุ่มทำงานต่อกับไฟล์ชุดนี้ (ไฟล์ยังเก็บไว้)
            $clean = ($clean ?? []) + \App\Services\AiAssistant\ChatLook::after($aiRequest);
        }
        $aiRequest->update([
            'status' => 'done',
            'reply' => $data['reply'],
            'data' => $clean,
            'finished_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    public function fail(Request $request, AiRequest $aiRequest): JsonResponse
    {
        $this->mustBeWorking($aiRequest);
        $aiRequest->update([
            'status' => 'failed',
            'error' => Str::limit((string) $request->input('error', 'ผู้ช่วย AI ทำงานไม่สำเร็จ'), 480),
            'finished_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    /** ค้น/นับลูกจ้างตามตัวกรอง (ตาม EmployeeQuery) */
    public function employees(Request $request, AiRequest $aiRequest): JsonResponse
    {
        $user = $this->asAsker($aiRequest);
        if (! $user->can('view-employees')) {
            return $this->noRight('ดูข้อมูลลูกจ้าง');
        }
        $f = EmployeeQuery::normalize($request->query());
        $match = $this->resolveEmployer($f);
        $base = EmployeeQuery::build($f);
        $total = (clone $base)->count();
        // ชื่อลูกจ้างพิมพ์ผิด/ตกหล่น → เสนอชื่อใกล้เคียง (ไม่ตีความเอง เพราะเป็นตัวคน)
        if ($total === 0 && ! empty($f['q']) && mb_strlen($f['q']) >= 3 && ! preg_match('/\d{5,}/', $f['q'])) {
            $match['name_suggestions'] = NameMatch::people($f['q'], 8);
        }
        $byEmployer = (clone $base)->reorder()->selectRaw('employer_id, count(*) as n')->groupBy('employer_id')
            ->orderByDesc('n')->limit(50)->get();
        $names = Employer::whereIn('id', $byEmployer->pluck('employer_id')->filter())->get(['id', 'employerNameTh', 'employerNameEn', 'name_suffix'])->keyBy('id');
        $limit = max(1, min(200, (int) $request->query('limit', 50)));

        return response()->json([
            'filters' => $f,
            'description' => EmployeeQuery::describe($f),
            'total' => $total,
            'by_employer' => $byEmployer->map(fn ($r) => [
                'employer_id' => $r->employer_id,
                'employer' => isset($names[$r->employer_id]) ? $names[$r->employer_id]->display_name : '(ไม่มีนายจ้าง)',
                'count' => (int) $r->n,
            ])->values(),
            'rows' => $base->limit($limit)->get()->map(fn (Employee $e) => EmployeeQuery::row($e, $f['doc'] ?? null, $f))->values(),
            'rows_shown' => min($limit, $total),
        ] + $match);
    }

    /**
     * นัดหมายรวมทุกเมนู (ปฏิทินนัดหมายรวม) — 2026-12-21
     * แหล่งเดียวกับป๊อปอัปปฏิทิน (App\Services\AppointmentFeed) → ตัวเลขตรงหน้าจอเสมอ
     * on / from / to (วันที่แบบไหนก็ได้ · ไม่ใส่ = วันนี้) · employer · source (registration|renewal|workflow) · q (ชื่อ/พาสปอร์ต)
     */
    public function appointments(Request $request, AiRequest $aiRequest): JsonResponse
    {
        $user = $this->asAsker($aiRequest);
        if (! $user->can('edit-employees')) {
            return $this->noRight('ดูปฏิทินนัดหมาย');
        }
        $on = $request->query('on');
        $from = \App\Support\ThaiDate::parse((string) ($request->query('from') ?? $on ?? ''));
        $to = \App\Support\ThaiDate::parse((string) ($request->query('to') ?? $on ?? $request->query('from') ?? ''));
        if (($on || $request->query('from') || $request->query('to')) && (! $from || ! $to)) {
            return response()->json(['error' => 'อ่านวันที่นัดไม่ออก — ส่งเป็น YYYY-MM-DD หรือ วัน/เดือน/ปี']);
        }
        $from ??= now()->toDateString();
        $to ??= $from;
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        if (\Carbon\Carbon::parse($from)->diffInDays(\Carbon\Carbon::parse($to)) > 92) {
            return response()->json(['error' => 'ช่วงวันที่ยาวเกิน 3 เดือน — ถามเป็นช่วงสั้นลง']);
        }
        $items = \App\Services\AppointmentFeed::items(\Carbon\Carbon::parse($from), \Carbon\Carbon::parse($to));
        $source = in_array($request->query('source'), ['registration', 'renewal', 'workflow'], true) ? $request->query('source') : null;
        if ($source) {
            $items = $items->where('source', $source)->values();
        }
        $emp = trim((string) $request->query('employer'));
        $empMatch = [];
        if ($emp !== '') {
            $ranked = NameMatch::employers($emp, 5);
            $sure = NameMatch::sure($ranked);
            if ($sure) {
                $items = $items->where('employer_id', $sure['id'])->values();
                $empMatch = ['employer_matched' => $sure['name'] ?? $emp, 'employer_id' => $sure['id']];
            } else {
                $needle = mb_strtolower($emp);
                $items = $items->filter(fn ($i) => str_contains(mb_strtolower($i->employer_display.' '.$i->company), $needle))->values();
                if ($items->isEmpty() && $ranked) {
                    $empMatch = ['employer_suggestions' => array_column($ranked, 'name')];
                }
            }
        }
        $q = trim((string) $request->query('q'));
        if ($q !== '') {
            $needle = mb_strtolower($q);
            $items = $items->filter(fn ($i) => str_contains(mb_strtolower(implode(' ', [$i->name_en, $i->name_th, $i->passport])), $needle))->values();
        }

        $fmt = fn ($d) => \Carbon\Carbon::parse($d)->format('d/m/Y');
        $range = $from === $to ? $fmt($from) : $fmt($from).' – '.$fmt($to);
        $byEmployer = $items->groupBy(fn ($i) => $i->employer_display)->map(fn ($g, $name) => [
            'employer' => $name, 'count' => $g->count(),
            'by_menu' => $g->groupBy('source_label')->map->count()->all(),
        ])->sortByDesc('count')->values();
        $limit = max(1, min(300, (int) $request->query('limit', 200)));

        return response()->json([
            'description' => 'นัดหมายในปฏิทินนัดหมายรวม (ทุกเมนู: มติลงทะเบียน มติต่ออายุ Workflow) วันที่ '.$range
                .($source ? ' · เฉพาะ '.\App\Services\AppointmentFeed::LABELS[$source] : '')
                .($emp !== '' ? ' · นายจ้าง "'.$emp.'"' : '').($q !== '' ? ' · ค้นหา "'.$q.'"' : ''),
            'from' => $from, 'to' => $to,
            'total' => $items->count(),
            'people' => $items->pluck('employee_id')->filter()->unique()->count(),
            'employers' => $byEmployer->count(),
            'by_employer' => $byEmployer,
            'by_menu' => $items->groupBy('source_label')->map->count()->all(),
            'by_day' => $from === $to ? null : $items->groupBy(fn ($i) => \Carbon\Carbon::parse($i->appointment_date)->format('d/m/Y'))->map->count()->all(),
            'rows' => $items->take($limit)->map(fn ($i) => [
                'name' => trim(($i->title_en ? $i->title_en.' ' : '').($i->name_en ?: $i->name_th ?: '-')),
                'employer' => $i->employer_display,
                'menu' => $i->source_label.($i->work ? ' · '.$i->work : ''),
                'at' => \Carbon\Carbon::parse($i->appointment_date)->format('d/m/Y H:i'),
                'place' => (string) ($i->appointment_location ?? ''),
                'passport' => (string) ($i->passport ?? ''),
            ])->values(),
            'rows_shown' => min($limit, $items->count()),
            // ใช้กับปุ่มส่งออก/ดาวน์โหลดในแชท (EmployeeQuery: นัดในปฏิทินรวม)
            'export_filters' => array_filter(['appointment_from' => $from, 'appointment_to' => $to, 'employer_id' => $empMatch['employer_id'] ?? null]),
        ] + $empMatch);
    }

    /** "ค้นหาแล้วไม่เจอ" — หาให้ทุกสถานะ แล้วบอกว่าทำไมไม่ขึ้นในเมนูปกติ */
    public function find(Request $request, AiRequest $aiRequest): JsonResponse
    {
        $user = $this->asAsker($aiRequest);
        if (! $user->can('view-employees')) {
            return $this->noRight('ดูข้อมูลลูกจ้าง');
        }
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json(['error' => 'คำค้นสั้นเกินไป'], 422);
        }
        $build = function ($query) use ($q) {
            $term = '%'.$q.'%';

            return $query->with('employer:id,employerNameTh,employerNameEn')
                ->where(fn ($w) => $w->where('employeeNameTh', 'like', $term)->orWhere('employeeNameEn', 'like', $term)
                    ->orWhere('name_suffix', 'like', $term)->orWhere('employeePassport', 'like', $term)
                    ->orWhere('pinkCardNo', 'like', $term)->orWhere('employeeWorkPermit', 'like', $term)
                    ->orWhere('employee_id_number', 'like', $term))
                ->limit(30)->get();
        };
        $found = $build(Employee::query());
        if ($user->can('view-trash')) {
            $found = $found->concat($build(Employee::onlyTrashed()));
        }
        $similar = $found->isEmpty() && ! preg_match('/\d{5,}/', $q) ? NameMatch::people($q, 8, $user->can('view-trash')) : [];

        return response()->json([
            'q' => $q,
            'count' => $found->count(),
            'note' => 'เมนูข้อมูลลูกจ้างซ่อนคนที่แจ้งออก/ถูกยกเลิกในมติลงทะเบียนไว้โดยอัตโนมัติ; คนในถังขยะไม่แสดงในเมนูใดเลย',
            'results' => $found->map(fn (Employee $e) => EmployeeQuery::row($e, null) + [
                'hidden_in_employee_menu' => EmployeeQuery::statusText($e) !== 'ปกติ',
            ])->values(),
        ] + ($similar ? ['name_suggestions' => $similar, 'hint' => 'ไม่พบชื่อตรงตัว แต่มีชื่อใกล้เคียง (อาจพิมพ์ผิด/ตกหล่น) — ถามผู้ใช้ว่าหมายถึงคนไหน'] : []));
    }

    /**
     * มติลงทะเบียน / มติต่ออายุ: รายชื่อแท็บ หรือ (ระบุแท็บ) สรุปรายนายจ้าง — จำนวนลูกจ้างแยกสถานะ
     * และบิลของงานในแท็บนั้น (ยอดวางบิล / รับแล้ว / ค้าง) ถ้าผู้ถามมีสิทธิ์ดูการเงิน
     */
    public function resolutions(Request $request, AiRequest $aiRequest): JsonResponse
    {
        $user = $this->asAsker($aiRequest);
        if (! $user->can('view-employees')) {
            return $this->noRight('ดูข้อมูลลูกจ้าง');
        }
        $type = in_array($request->query('type'), ['registration', 'renewal'], true) ? $request->query('type') : null;
        $tabs = \App\Models\ResolutionTab::query()->when($type, fn ($q) => $q->where('type', $type))->ordered()->get(['id', 'name', 'type']);
        $name = trim((string) $request->query('tab'));
        $tab = null;
        if (is_numeric($request->query('tab'))) {
            $tab = $tabs->firstWhere('id', (int) $request->query('tab'));
        } elseif ($name !== '') {
            // ชื่อตรงทุกตัวก่อน · ถ้ามีหลายแท็บที่มีคำนี้ ให้ AI เลือก/ถามผู้ใช้ (ไม่เดาเอาแท็บแรก)
            $exact = $tabs->first(fn ($t) => mb_strtolower(trim($t->name)) === mb_strtolower($name));
            $hits = $tabs->filter(fn ($t) => mb_stripos($t->name, $name) !== false);
            $tab = $exact ?: ($hits->count() === 1 ? $hits->first() : null);
            if (! $tab && $hits->count() > 1) {
                $tabs = $hits->values();
                $name = "{$name}\" ตรงกับหลายแท็บ — ถามผู้ใช้ว่าหมายถึงแท็บไหน หรือใช้เลข resolution_tab \"";
            }
        }

        if (! $tab) {
            return response()->json([
                'note' => $name !== '' ? "ไม่พบแท็บชื่อ \"{$name}\" — เลือกจากรายการ" : 'ระบุแท็บ (tab) เพื่อดูรายละเอียด',
                'tabs' => $tabs->map(fn ($t) => [
                    'resolution_tab' => $t->id, 'name' => $t->name, 'type' => $t->type === 'renewal' ? 'มติต่ออายุ' : 'มติลงทะเบียน',
                    'employees' => EmployeeQuery::build(['resolution_tab' => $t->id])->count(),
                ])->values(),
            ]);
        }

        $rows = EmployeeQuery::build(['resolution_tab' => $tab->id])->reorder()
            ->selectRaw('employer_id, status, count(*) as n')->groupBy('employer_id', 'status')->get();
        $canFinance = $user->can('view-finance');
        $bills = collect();
        if ($canFinance) {
            $bills = \Illuminate\Support\Facades\DB::table('financial_transactions as ft')
                ->join('production_orders as po', 'po.id', '=', 'ft.production_order_id')
                ->where('po.resolution_tab_id', $tab->id)->whereNull('po.deleted_at')
                ->selectRaw('po.employer_id, count(*) as bills, sum(ft.amount - coalesce(ft.discount_amount,0) - coalesce(ft.credit_amount,0)) as billed, sum(coalesce(ft.paid_amount,0)) as paid')
                ->groupBy('po.employer_id')->get()->keyBy('employer_id');
        }
        $billedEmployers = \Illuminate\Support\Facades\DB::table('production_orders as po')->where('po.resolution_tab_id', $tab->id)->whereNull('po.deleted_at')
            ->whereExists(fn ($t) => $t->select(\Illuminate\Support\Facades\DB::raw(1))->from('financial_transactions')->whereColumn('financial_transactions.production_order_id', 'po.id'))
            ->pluck('po.employer_id')->unique()->flip();
        $names = Employer::whereIn('id', $rows->pluck('employer_id')->filter()->unique())->get(['id', 'employerNameTh', 'employerNameEn'])->keyBy('id');
        $st = fn ($s) => str_ends_with((string) $s, '_completed') ? 'completed' : (str_ends_with((string) $s, '_cancelled') ? 'cancelled' : 'pending');

        $byEmployer = $rows->groupBy('employer_id')->map(function ($g, $eid) use ($names, $bills, $canFinance, $billedEmployers, $st) {
            $counts = ['pending' => 0, 'completed' => 0, 'cancelled' => 0];
            foreach ($g as $r) {
                $counts[$st($r->status)] += (int) $r->n;
            }
            $b = $bills[$eid] ?? null;

            return [
                'employer_id' => (int) $eid,
                'employer' => $names[$eid]->employerNameTh ?? $names[$eid]->employerNameEn ?? '(ไม่มีนายจ้าง)',
                'employees' => array_sum($counts),
                'pending' => $counts['pending'], 'completed' => $counts['completed'], 'cancelled' => $counts['cancelled'],
                'billed' => isset($billedEmployers[(int) $eid]) ? 'วางบิลแล้ว' : 'ยังไม่วางบิล',
            ] + ($canFinance && $b ? ['bill_count' => (int) $b->bills, 'bill_total' => round((float) $b->billed, 2), 'paid' => round((float) $b->paid, 2), 'outstanding' => round((float) $b->billed - (float) $b->paid, 2)] : []);
        })->sortByDesc('employees')->values();

        return response()->json([
            'resolution_tab' => $tab->id,
            'tab' => $tab->name,
            'type' => $tab->type === 'renewal' ? 'มติต่ออายุ' : 'มติลงทะเบียน',
            'employees' => $byEmployer->sum('employees'),
            'employers' => $byEmployer->count(),
            'employers_not_billed' => $byEmployer->where('billed', 'ยังไม่วางบิล')->count(),
            'finance_visible' => $canFinance,
            'note' => $canFinance ? 'bill_total = ยอดวางบิลหลังหักส่วนลด/ลดหนี้ · paid = รับชำระแล้ว · outstanding = ค้าง' : 'ผู้ถามไม่มีสิทธิ์ดูการเงิน จึงไม่แสดงยอดเงิน (บอกได้แค่ว่าวางบิลแล้วหรือยัง)',
            'by_employer' => $byEmployer->take(40),
        ]);
    }

    /** งานใน Workflow / Pre-Production: ใครอยู่ขั้นไหน ยังไม่มีเลขคำขอ/วันนัด นัดวันไหน (อ่านอย่างเดียว) — 2026-12-10 */
    public function workflow(Request $request, AiRequest $aiRequest): JsonResponse
    {
        $user = $this->asAsker($aiRequest);
        if (! $user->can('view-employees')) {
            return $this->noRight('ดูข้อมูลลูกจ้าง');
        }
        $f = WorkflowQuery::normalize($request->query());
        $match = $this->resolveEmployer($f);
        $menu = $f['stage'] === 'pre_production' ? 'production' : 'workflow';
        $sa = app(\App\Services\SuperAdminService::class);
        if (! $sa->isVisible($menu) || $sa->hasPassword($menu)) {
            return response()->json(['error' => 'เมนู '.($menu === 'workflow' ? 'Workflow' : 'Pre-Production').' ถูกปิดหรือตั้งรหัสผ่านไว้ ผู้ช่วยดูข้อมูลส่วนนี้แทนไม่ได้']);
        }
        $base = WorkflowQuery::build($f);
        $total = (clone $base)->count();
        $limit = max(1, min(200, (int) $request->query('limit', 50)));
        $rows = $base->limit($limit)->get()->map(fn ($i) => WorkflowQuery::row($i))->values();
        $steps = WorkflowQuery::build($f)->limit(1000)->get()->map(fn ($i) => WorkflowQuery::row($i))
            ->groupBy(fn ($r) => $r['work_type'].' · '.$r['step'])->map->count()->sortDesc()->take(20);

        return response()->json([
            'filters' => $f,
            'description' => WorkflowQuery::describe($f),
            'total' => $total,
            'by_step' => $steps,
            'rows' => $rows,
            'rows_shown' => min($limit, $total),
            'note' => 'step = ขั้นสูงสุดที่ติ๊กแล้วในการ์ดงาน · appointment = วันนัดบนการ์ด Workflow',
        ] + $match);
    }

    public function employers(Request $request, AiRequest $aiRequest): JsonResponse
    {
        $user = $this->asAsker($aiRequest);
        if (! $user->can('view-employers') && ! $user->can('view-employees')) {
            return $this->noRight('ดูข้อมูลนายจ้าง');
        }
        $q = trim((string) $request->query('q'));
        $term = '%'.$q.'%';
        $list = Employer::query()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('employerNameTh', 'like', $term)->orWhere('employerNameEn', 'like', $term)->orWhere('name_suffix', 'like', $term)))
            ->withCount(['employees as active_employees' => fn ($e) => $e->whereNull('terminated_at')
                ->where(fn ($w) => $w->whereNotIn('status', ['registration_cancelled'])->orWhereNull('status'))])
            ->orderByDesc('active_employees')->limit(20)->get(['id', 'employerNameTh', 'employerNameEn']);

        $out = ['results' => $list->map(fn ($e) => [
            'employer_id' => $e->id, 'employer' => $e->display_name, 'active_employees' => $e->active_employees,
        ])];
        // ไม่ตรงตัวอักษร → หาชื่อใกล้เคียง (สะกดผิด/เว้นวรรคต่าง/พิมพ์ตัวย่ออังกฤษเป็นไทย เช่น ซีเคเอ็ม = CKM)
        if ($q !== '' && $list->isEmpty()) {
            $out['similar'] = array_map(fn ($m) => ['employer_id' => $m['id'], 'employer' => $m['name'], 'employer_en' => $m['name_en'],
                'active_employees' => $m['active_employees'], 'score' => $m['score']], NameMatch::employers($q, 5));
            $out['hint'] = $out['similar'] ? 'ไม่พบชื่อตรงตัว แต่มีนายจ้างชื่อใกล้เคียง' : 'ไม่พบนายจ้างชื่อนี้หรือชื่อใกล้เคียง';
        }

        return response()->json($out);
    }

    /**
     * ชื่อนายจ้างในตัวกรองไม่ตรงตัวอักษรกับนายจ้างไหนเลย (สะกดผิด / เว้นวรรคต่าง / "ซีเคเอ็ม" แทน CKM) — 2026-12-17
     * · ใกล้มากและไม่มีตัวเลือกอื่นใกล้พอกัน → ใช้นายจ้างนั้นเลย แล้วบอกในผลว่าตีความเป็นใคร (employer_interpreted)
     * · ใกล้หลายราย/ไม่มั่นใจ → ไม่กรองมั่ว ส่งรายชื่อใกล้เคียงกลับไปให้ AI ถามผู้ใช้ (employer_suggestions)
     */
    private function resolveEmployer(array &$f): array
    {
        // AI มักใส่ชื่อนายจ้างซ้ำลงช่องค้นชื่อลูกจ้าง (q) ด้วย → ไม่มีลูกจ้างชื่อนั้น ได้ 0 คน · q ที่เป็นชื่อนายจ้างชัดๆ ย้ายไปเป็นนายจ้าง
        if (! empty($f['q']) && ! preg_match('/\d{5,}/', $f['q'])) {
            if (! empty($f['employer']) && NameMatch::score($f['q'], NameMatch::keys($f['employer'])) >= NameMatch::SURE) {
                unset($f['q']);
            } elseif (! EmployeeQuery::build(['q' => $f['q'], 'include_inactive' => true])->exists()) {
                $ranked = NameMatch::employers($f['q'], 3);
                if (($sure = NameMatch::sure($ranked)) && (empty($f['employer_id']) || (int) $f['employer_id'] === $sure['id'])) {
                    $f['employer'] ??= $f['q'];
                    unset($f['q']);
                }
            }
        }
        if (empty($f['employer']) || ! empty($f['employer_id'])) {
            if (! empty($f['employer_id'])) {
                unset($f['employer']);
            }

            return [];
        }
        $name = $f['employer'];
        $term = '%'.$name.'%';
        $exact = Employer::query()->where(fn ($x) => $x->where('employerNameTh', 'like', $term)->orWhere('employerNameEn', 'like', $term)
            ->orWhere('name_suffix', 'like', $term))->exists();
        if ($exact) {
            return [];
        }
        $ranked = NameMatch::employers($name, 5);
        if ($sure = NameMatch::sure($ranked)) {
            $f['employer_id'] = $sure['id'];
            unset($f['employer']);

            return ['employer_interpreted' => ['typed' => $name, 'employer_id' => $sure['id'], 'employer' => $sure['name'], 'employer_en' => $sure['name_en'], 'score' => $sure['score']],
                'hint' => "ผู้ใช้พิมพ์ \"{$name}\" ไม่ตรงตัว — ระบบตีความเป็นนายจ้าง \"{$sure['name']}\" ให้แล้ว ให้บอกผู้ใช้ด้วยว่าใช้นายจ้างนี้"];
        }

        return ['employer_typed' => $name, 'employer_suggestions' => array_map(fn ($m) => ['employer_id' => $m['id'], 'employer' => $m['name'], 'employer_en' => $m['name_en'],
            'active_employees' => $m['active_employees']], $ranked),
            'hint' => $ranked ? "ไม่พบนายจ้างชื่อ \"{$name}\" ตรงตัว แต่มีชื่อใกล้เคียง — ถามผู้ใช้ว่าหมายถึงรายไหน (ห้ามตอบว่าไม่มีข้อมูลเฉยๆ)"
                : "ไม่พบนายจ้างชื่อ \"{$name}\" หรือชื่อใกล้เคียงเลย (หรืออยู่นอกสิทธิ์ผู้ถาม)"];
    }

    /** เมนูที่ผู้ถามเปิดได้ พร้อมลิงก์ (2026-12-17) — AI ตอบ "ไปเมนูไหน" แล้วแนบปุ่มพาไป */
    public function menus(AiRequest $aiRequest): JsonResponse
    {
        $user = $this->asAsker($aiRequest);
        \Illuminate\Support\Facades\App::setLocale('th');

        return response()->json(['menus' => \App\Services\AiAssistant\NavLinks::menus($user),
            'note' => 'เลือกลิงก์จากรายการนี้เท่านั้น (ใส่ url ใน links ของคำตอบ) · locked = เมนูที่ตั้งรหัสผ่านไว้ ต้องใส่รหัสก่อนเข้า']);
    }

    /** ลูกจ้างคนนี้อยู่ในงาน/เมนูไหนบ้าง พร้อมลิงก์แต่ละที่ (2026-12-17) */
    public function whereis(Request $request, AiRequest $aiRequest): JsonResponse
    {
        $user = $this->asAsker($aiRequest);
        if (! $user->can('view-employees')) {
            return $this->noRight('ดูข้อมูลลูกจ้าง');
        }
        \Illuminate\Support\Facades\App::setLocale('th');
        $q = trim((string) $request->query('q'));
        $found = $q !== '' ? \App\Services\AiAssistant\NavLinks::whereIs($user, $q) : [];
        $out = ['results' => $found, 'count' => count($found)];
        if (! $found && $q !== '' && ! preg_match('/\d{5,}/', $q)) {
            $out['name_suggestions'] = NameMatch::people($q, 8);
        }

        return response()->json($out);
    }

    /**
     * สอน AI จากแชท (2026-12-17): ผู้ใช้สอน/แก้คำตอบ → จดลงสมุดความรู้กลาง ทุกคนทุกแชทใช้ร่วมกัน
     * · ผู้มีสิทธิ์แก้ข้อมูล (DocsHub::canUpdate) = ใช้ได้ทันที · คนอื่น = "รอยืนยัน" ให้หัวหน้าเปิดใช้ที่หน้า "AI อยากถาม"
     */
    public function learn(Request $request, AiRequest $aiRequest)
    {
        $user = $this->asAsker($aiRequest);
        $data = $request->validate(['rule' => 'required|string|min:5|max:1000', 'topic' => 'nullable|string|max:120']);
        $rule = trim(preg_replace('/\s+/u', ' ', $data['rule']));
        $dup = \App\Models\AiKnowledge::where('rule', $rule)->first();
        if ($dup) {
            return response()->json(['saved' => false, 'duplicate' => true, 'active' => (bool) $dup->active]);
        }
        $trusted = \App\Services\AiAssistant\DocsHub::canUpdate($user);
        $k = \App\Models\AiKnowledge::create(['topic' => $data['topic'] ?? null, 'rule' => $rule, 'source' => $trusted ? 'chat' : 'suggest',
            'active' => $trusted, 'created_by' => $user->id]);
        \App\Helpers\ActivityLogHelper::logAction('create', 'ผู้ช่วย AI: จดความรู้จากแชท'.($trusted ? '' : ' (รอยืนยัน)').' — '.Str::limit($rule, 120), null, null, ['ai_knowledge_id' => $k->id]);

        return response()->json(['saved' => true, 'active' => $trusted, 'id' => $k->id]);
    }

    /** ผู้ใช้เลือกนายจ้างจากรายการที่ AI ถามกลับ → จำว่า "ชื่อที่พิมพ์" หมายถึงนายจ้างนี้ (ครั้งหน้าไม่ต้องถามอีก ทุกคน) */
    public function alias(Request $request, AiRequest $aiRequest)
    {
        $this->asAsker($aiRequest);
        $data = $request->validate(['typed' => 'required|string|min:2|max:120', 'employer' => 'required|string|max:255']);
        $typed = trim($data['typed']);
        // ชื่อที่ส่งมาอาจมีชื่อต่อท้ายแล้ว "ABC (สาขา 2)" → เทียบกับชื่อที่แสดงด้วย
        $e = Employer::query()->where(fn ($x) => $x->where('employerNameTh', $data['employer'])->orWhere('employerNameEn', $data['employer']))->first()
            ?? Employer::query()->get(['id', 'employerNameTh', 'employerNameEn', 'name_suffix'])->first(fn ($r) => $r->display_name === trim($data['employer']));
        if (! $e || NameMatch::norm($typed) === '' || isset(\App\Models\AiKnowledge::aliases()[NameMatch::norm($typed)])) {
            return response()->json(['saved' => false]);
        }
        \App\Models\AiKnowledge::create(['topic' => \App\Models\AiKnowledge::ALIAS_TOPIC, 'rule' => '"'.$typed.'" = '.($e->display_name).' (#'.$e->id.')',
            'source' => 'chat', 'active' => true, 'created_by' => $aiRequest->user_id]);

        return response()->json(['saved' => true]);
    }

    /** ไฟล์ที่ผู้ใช้ส่งมาให้ดู (ทีละไฟล์) — เฉพาะตอนงานนั้นกำลังทำ */
    public function lookFile(AiRequest $aiRequest, int $n)
    {
        $this->mustBeWorking($aiRequest);
        $f = \App\Services\AiAssistant\ChatLook::file($aiRequest, $n);
        abort_unless($f, 404);

        return Storage::disk(\App\Models\AiChatIntake::DISK)->download($f['path'], $f['name']);
    }

    // ---------------------------------------------------------------

    private function payload(AiRequest $r): array
    {
        $u = $r->user;
        $history = AiRequest::where('user_id', $u->id)->where('id', '<', $r->id)->where('status', 'done')
            ->where('created_at', '>', now()->subHours(12))->latest('id')->limit(6)->get()->reverse()
            ->map(fn ($h) => ['q' => Str::limit($h->message, 400), 'a' => Str::limit((string) $h->reply, 800), 'query' => $h->data['query'] ?? null])->values();

        return [
            'id' => $r->id,
            'message' => $r->message,
            'today' => Carbon::today()->format('Y-m-d'),
            'user' => [
                'name' => $u->name,
                'roles' => $u->getRoleNames()->values(),
                'can' => collect(['view-employees', 'view-employers', 'view-finance', 'view-trash', 'use-chat'])
                    ->mapWithKeys(fn ($p) => [$p => $u->can($p)]),
            ],
            'history' => $history,
            'knowledge' => \App\Models\AiKnowledge::forPrompt(40, $r->message),   // สมุดความรู้กลาง (ทุกคนใช้ร่วม) — ข้อที่เกี่ยวกับคำถามนี้ก่อน
            'intent' => $r->data['intent_req'] ?? null,                  // งานตีความคำสั่งที่แนบไฟล์ (ChatIntent) — ไม่ใช่คำถามทั่วไป
            'look' => \App\Services\AiAssistant\ChatLook::payload($r),     // ส่งไฟล์มาให้ดู/ถาม (2026-12-17) — ไม่ใช่คำสั่งงาน
        ];
    }

    /** เครื่องมือข้อมูลใช้ได้เฉพาะตอนงานนั้นกำลังทำ และทำงานในนามพนักงานที่ถาม */
    private function asAsker(AiRequest $r): User
    {
        $this->mustBeWorking($r);
        $user = $r->user;
        abort_unless($user && ($user->status ?? 'active') !== 'inactive', 403);
        Auth::setUser($user);

        return $user;
    }

    private function mustBeWorking(AiRequest $r): void
    {
        abort_unless($r->status === 'working' && $r->claimed_at
            && $r->claimed_at->gt(now()->subMinutes(AiRequest::WORK_TIMEOUT_MINUTES)), 409, 'งานนี้ไม่ได้อยู่ระหว่างทำ');
    }

    private function noRight(string $what): JsonResponse
    {
        return response()->json(['error' => "พนักงานคนนี้ไม่มีสิทธิ์{$what}ในโปรแกรม จึงดูข้อมูลนี้ให้ไม่ได้"], 403);
    }

    /** เก็บเฉพาะรูปแบบข้อมูลที่หน้าเว็บรู้จัก (ตาราง + ปุ่มดาวน์โหลด) */
    private function cleanData(?array $d): ?array
    {
        if (! $d) {
            return null;
        }
        $out = [];
        // ผลตีความคำสั่ง (IntentBrain) — เก็บเฉพาะช่องที่รู้จัก เป็นข้อความสั้น
        if (isset($d['intent']) && is_array($d['intent'])) {
            $out['intent'] = collect($d['intent'])->only(['action', 'employer', 'grouping', 'destination', 'work_type', 'start_date', 'question', 'reason'])
                ->filter(fn ($v) => is_string($v) && $v !== '')->map(fn ($v) => Str::limit($v, 300))->all();
        }
        if (! empty($d['table']['columns']) && is_array($d['table']['rows'] ?? null)) {
            $cols = array_slice(array_map(fn ($c) => Str::limit((string) $c, 60), (array) $d['table']['columns']), 0, 10);
            $out['table'] = [
                'columns' => $cols,
                'rows' => array_slice(array_map(fn ($row) => array_slice(array_map(fn ($c) => Str::limit((string) $c, 120), (array) $row), 0, count($cols)), $d['table']['rows']), 0, 200),
            ];
        }
        // ตัวกรองที่ใช้นับ (ใช้ต่องานในคำถามถัดไป + ปุ่มส่งออก/ดาวน์โหลดเอกสาร ซึ่งเปิดหน้าต่างเดิมของโปรแกรม)
        if (isset($d['query']['filters']) && is_array($d['query']['filters'])) {
            $f = EmployeeQuery::normalize($d['query']['filters']);
            $out['query'] = [
                'filters' => $f,
                'description' => EmployeeQuery::describe($f),
                'total' => (int) ($d['query']['total'] ?? 0),
                'columns' => array_values(array_intersect(array_slice((array) ($d['query']['columns'] ?? []), 0, 15), EmployeeQuery::EXPORT_COLUMNS)),
            ];
        }
        // ปุ่มพาไปเมนู/หน้า (2026-12-17) — เฉพาะลิงก์ของเว็บนี้ ไม่เกิน 12 ปุ่ม
        if (! empty($d['links']) && is_array($d['links'])) {
            $out['links'] = collect($d['links'])->filter(fn ($l) => is_array($l) && is_string($l['url'] ?? null)
                && \App\Services\AiAssistant\NavLinks::isOwnUrl($l['url']))
                ->map(fn ($l) => ['label' => Str::limit((string) ($l['label'] ?? 'เปิด'), 90), 'url' => (string) $l['url'],
                    'detail' => Str::limit((string) ($l['detail'] ?? ''), 60)])
                ->unique('url')->take(12)->values()->all();
        }
        if (! empty($d['export']['filters']) && is_array($d['export']['filters'])) {
            $out['export'] = [
                'filters' => EmployeeQuery::normalize($d['export']['filters']),
                'split' => ($d['export']['split'] ?? null) === 'employer' ? 'employer' : null,
                'label' => Str::limit((string) ($d['export']['label'] ?? 'ดาวน์โหลด Excel'), 80),
            ];
        }

        return $out ?: null;
    }
}
