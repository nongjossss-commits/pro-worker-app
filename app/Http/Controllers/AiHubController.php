<?php

namespace App\Http\Controllers;

use App\Models\AiRequest;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\User;
use App\Services\AiAssistant\EmployeeQuery;
use App\Services\AiAssistant\WorkflowQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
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
        $base = EmployeeQuery::build($f);
        $total = (clone $base)->count();
        $byEmployer = (clone $base)->reorder()->selectRaw('employer_id, count(*) as n')->groupBy('employer_id')
            ->orderByDesc('n')->limit(50)->get();
        $names = Employer::whereIn('id', $byEmployer->pluck('employer_id')->filter())->get(['id', 'employerNameTh', 'employerNameEn'])->keyBy('id');
        $limit = max(1, min(200, (int) $request->query('limit', 50)));

        return response()->json([
            'filters' => $f,
            'description' => EmployeeQuery::describe($f),
            'total' => $total,
            'by_employer' => $byEmployer->map(fn ($r) => [
                'employer_id' => $r->employer_id,
                'employer' => $names[$r->employer_id]->employerNameTh ?? $names[$r->employer_id]->employerNameEn ?? '(ไม่มีนายจ้าง)',
                'count' => (int) $r->n,
            ])->values(),
            'rows' => $base->limit($limit)->get()->map(fn (Employee $e) => EmployeeQuery::row($e, $f['doc'] ?? null, $f))->values(),
            'rows_shown' => min($limit, $total),
        ]);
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

        return response()->json([
            'q' => $q,
            'count' => $found->count(),
            'note' => 'เมนูข้อมูลลูกจ้างซ่อนคนที่แจ้งออก/ถูกยกเลิกในมติลงทะเบียนไว้โดยอัตโนมัติ; คนในถังขยะไม่แสดงในเมนูใดเลย',
            'results' => $found->map(fn (Employee $e) => EmployeeQuery::row($e, null) + [
                'hidden_in_employee_menu' => EmployeeQuery::statusText($e) !== 'ปกติ',
            ])->values(),
        ]);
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
        ]);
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

        return response()->json(['results' => $list->map(fn ($e) => [
            'employer_id' => $e->id, 'employer' => $e->employerNameTh ?: $e->employerNameEn, 'active_employees' => $e->active_employees,
        ])]);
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
            'knowledge' => \App\Models\AiKnowledge::forPrompt(),     // สมุดความรู้ที่ทีมยืนยัน (หน้า "AI อยากถาม")
            'intent' => $r->data['intent_req'] ?? null,                  // งานตีความคำสั่งที่แนบไฟล์ (ChatIntent) — ไม่ใช่คำถามทั่วไป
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
