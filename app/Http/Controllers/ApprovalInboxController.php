<?php

namespace App\Http\Controllers;

use App\Services\Approvals\ApprovalInbox;
use App\Services\Approvals\ClaimReview;
use App\Services\Approvals\FinanceFollowUp;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * กล่องอนุมัติของผู้บริหาร (2026-12-21) — งานที่รออนุมัติทุกประเภทในหน้าเดียว
 * เห็นเฉพาะคนที่มีสิทธิ์อนุมัติ · กรองตามประเภทงาน / นายจ้าง / ประเภทงานย่อย
 * ตั้งค่า "ต้องอนุมัติกี่คน" ต่อประเภท — Super Admin เท่านั้น
 */
class ApprovalInboxController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        $types = ApprovalInbox::forUser($u);
        $finance = FinanceFollowUp::canReceive($u);
        $returnedCount = ClaimReview::count($u);
        $returnedTab = $finance || $returnedCount > 0;   // ตีกลับรอแก้ไข (2026-12-23)
        abort_if($types === [] && ! $finance && ! $returnedTab, 403);
        $financeCount = $finance ? FinanceFollowUp::count($u) : 0;
        $approveCount = $types ? collect($types)->sum(fn ($t) => $t->count($u)) : 0;
        // แท็บ: approve = รออนุมัติ · returned = ตีกลับรอแก้ไข · finance = รอบัญชีตรวจ (อนุมัติ/จ่ายออนไลน์แล้ว) — 2026-12-23
        $tabs = array_filter(['approve' => $types !== [], 'returned' => $returnedTab, 'finance' => $finance]);
        $tabCounts = ['approve' => $approveCount, 'returned' => $returnedCount, 'finance' => $financeCount];
        $tab = $request->input('tab');
        if (! isset($tabs[$tab])) {
            $tab = collect(array_keys($tabs))->first(fn ($k) => $tabCounts[$k] > 0) ?? array_key_first($tabs);
        }
        $common = compact('types', 'tab', 'tabs', 'tabCounts', 'finance', 'financeCount', 'approveCount');
        if ($tab === 'returned') {
            $filters = $request->only(['q']);
            $claims = ClaimReview::returned($u, $filters);

            return view('approvals.index', $common + ['items' => collect(), 'claims' => $claims, 'options' => ['employers' => [], 'works' => []],
                'counts' => collect(), 'type' => null, 'filters' => $filters, 'isSuper' => false, 'policy' => collect()]);
        }
        if ($tab === 'finance') {
            $filters = $request->only(['employer', 'work', 'q', 'state']);
            $items = FinanceFollowUp::pending($filters);
            $options = FinanceFollowUp::filterOptions();
            $counts = collect();
            $type = null;
            $isSuper = false;
            $policy = collect();

            return view('approvals.index', $common + compact('items', 'options', 'counts', 'type', 'filters', 'isSuper', 'policy'));
        }

        $type = $request->input('type');
        $filters = $request->only(['employer', 'work', 'q']);
        $items = collect();
        $options = ['employers' => [], 'works' => []];
        foreach ($types as $key => $t) {
            $opts = $t->filterOptions($u);
            $options['employers'] += $opts['employers'] ?? [];
            $options['works'] += $opts['works'] ?? [];
            if ($type && $type !== $key) {
                continue;
            }
            $items = $items->concat($t->pending($u, $filters));
        }
        asort($options['employers']);
        $counts = collect($types)->map(fn ($t) => $t->count($u));
        $isSuper = $u->hasRole('super-admin');
        $policy = collect(ApprovalInbox::types())->map(fn ($t, $k) => ['label' => $t->label(), 'required' => ApprovalInbox::required($k)]);

        return view('approvals.index', $common + compact('items', 'options', 'counts', 'type', 'filters', 'isSuper', 'policy'));
    }

    public function approve(Request $request, string $type, int $id)
    {
        $u = $request->user();
        $t = ApprovalInbox::forUser($u)[$type] ?? null;
        abort_unless($t, 403);
        try {
            $msg = $t->approve($u, $id);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', $msg);
    }

    /** จำนวนงานรออนุมัติ (ป้ายบนแถบด้านบน — ดึงใหม่ทุก 60 วินาที) */
    public function count(Request $request)
    {
        $u = $request->user();

        return response()->json(['count' => ApprovalInbox::canOpen($u) ? ApprovalInbox::total($u) : 0]);
    }

    /** ผลตรวจรายคน: ผ่านหมด = อนุมัติ · มีคนไม่ผ่าน = ตีกลับให้แก้ (2026-12-23) */
    public function review(Request $request, \App\Models\ExpenseClaim $claim)
    {
        $data = $request->validate([
            'results' => 'nullable|array', 'results.*' => 'nullable|in:pass,fail',
            'notes' => 'nullable|array', 'notes.*' => 'nullable|string|max:1000',
        ]);
        try {
            $msg = ClaimReview::review($claim, $request->user(), $data['results'] ?? [], $data['notes'] ?? []);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', $msg);
    }

    /** แก้แล้ว — ส่งกลับให้ผู้มีอำนาจตรวจอีกครั้ง (2026-12-23) */
    public function resubmit(Request $request, \App\Models\ExpenseClaim $claim)
    {
        try {
            $msg = ClaimReview::resubmit($claim, $request->user());
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', $msg);
    }

    /** ฝ่ายบัญชีตรวจแล้ว กดเสร็จสิ้น (2026-12-23) */
    public function financeDone(Request $request, \App\Models\ExpenseClaim $claim)
    {
        try {
            $msg = FinanceFollowUp::done($request->user(), $claim);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', $msg);
    }

    public function savePolicy(Request $request)
    {
        abort_unless($request->user()->hasRole('super-admin'), 403);
        $rules = [];
        foreach (array_keys(ApprovalInbox::TYPES) as $k) {
            $rules["required.$k"] = 'required|integer|min:1|max:'.ApprovalInbox::MAX_REQUIRED;
        }
        $data = $request->validate($rules);
        ApprovalInbox::savePolicy($data['required']);
        ApprovalInbox::forget();
        \App\Helpers\ActivityLogHelper::logAction('update', 'ตั้งค่าจำนวนผู้อนุมัติ: '.json_encode($data['required']), null, null, $data['required']);

        return back()->with('success', __('Approval settings saved.'));
    }
}
