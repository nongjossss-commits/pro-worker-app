<?php

namespace App\Services\Approvals;

use App\Helpers\ActivityLogHelper;
use App\Models\ApprovalVote;
use App\Models\EmployeeExpense;
use App\Models\Employer;
use App\Models\ExpenseClaim;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * ใบเบิกที่รออนุมัติ (กล่องอนุมัติผู้บริหาร 2026-12-21)
 * - เห็นเฉพาะใบเบิกสถานะ "รออนุมัติ" ที่คนนี้ไม่ได้สร้างเอง (คนสร้างอนุมัติเองไม่ได้) และยังไม่ได้อนุมัติ
 * - ถ้าฝ่ายการเงินกดอนุมัติ/บันทึกลายเซ็นกระดาษแล้ว ใบเบิกไม่ใช่ "รออนุมัติ" แล้ว → หายจากกล่องเอง
 * - ต้องอนุมัติกี่คน = ApprovalInbox::required('expense_claim') (ค่าเริ่มต้น 1 = เหมือนเดิม)
 */
class ExpenseClaimApprovals implements ApprovalType
{
    public const KEY = 'expense_claim';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('Expense claims');
    }

    public function permission(): string
    {
        return 'approve-expense-claims';
    }

    private function base(User $u)
    {
        return ExpenseClaim::where('status', 'pending')
            ->whereNull('review_returned_at')   // sent back for fixing → not here until sent back (2026-12-23)
            ->where(fn ($q) => $q->whereNull('created_by')->orWhere('created_by', '!=', $u->id))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('approval_votes')
                ->where('approval_votes.approvable_type', self::KEY)
                ->whereColumn('approval_votes.approvable_id', 'expense_claims.id')
                ->where('approval_votes.user_id', $u->id));
    }

    public function count(User $u): int
    {
        return $this->base($u)->count();
    }

    public function pending(User $u, array $filters = []): Collection
    {
        $q = $this->base($u)->with(['creator:id,name', 'resubmittedBy:id,name', 'expenses' => fn ($e) => $e->with(['lines', 'employee', 'employer', 'paymentChannel', 'files', 'reviewer:id,name'])]);
        if (! empty($filters['employer'])) {
            $q->whereHas('expenses', fn ($e) => $e->where('employer_id', (int) $filters['employer']));
        }
        if (! empty($filters['work']) && in_array($filters['work'], EmployeeExpense::MENUS, true)) {
            $q->whereHas('expenses', fn ($e) => $e->where('menu', $filters['work']));
        }
        if (! empty($filters['q'])) {
            $s = '%'.trim($filters['q']).'%';
            $q->where(fn ($w) => $w->where('claim_no', 'like', $s)->orWhere('title', 'like', $s)->orWhere('note', 'like', $s));
        }
        $required = ApprovalInbox::required(self::KEY);

        return $q->orderBy('created_at')->limit(300)->get()->map(function (ExpenseClaim $c) use ($required) {
            $votes = ApprovalInbox::votes(self::KEY, $c->id);

            return (object) [
                'type' => self::KEY,
                'typeLabel' => $this->label(),
                'id' => $c->id,
                'no' => $c->claim_no,
                'title' => $c->title,
                'note' => $c->note,
                'total' => (float) $c->total,
                'created_at' => $c->created_at,
                'creator' => $c->creator?->name,
                'url' => route('expense-claims.show', $c),
                'employers' => $c->expenses->map(fn ($e) => $e->employer?->display_name)->filter()->unique()->values(),
                'works' => $c->expenses->map(fn ($e) => $e->menuLabel())->unique()->values(),
                'expenses' => $c->expenses,
                'votes' => $votes,
                'required' => $required,
                'resubmitted' => $c->resubmitted_at ? ($c->resubmittedBy?->name ?? '-').' · '.$c->resubmitted_at->format('d/m/Y H:i') : null,
            ];
        });
    }

    public function filterOptions(User $u): array
    {
        $ids = EmployeeExpense::whereIn('expense_claim_id', $this->base($u)->select('id'))->distinct()->pluck('employer_id')->filter();
        $employers = Employer::whereIn('id', $ids)->get(['id', 'employerNameTh', 'employerNameEn'])
            ->mapWithKeys(fn ($e) => [$e->id => $e->display_name])->sort();
        $works = collect(EmployeeExpense::MENUS)->mapWithKeys(fn ($m) => [$m => (new EmployeeExpense(['menu' => $m]))->menuLabel()]);

        return ['employers' => $employers->all(), 'works' => $works->all()];
    }

    public function approve(User $u, int $id): string
    {
        $claim = ExpenseClaim::findOrFail($id);

        return ClaimReview::approveAll($claim, $u);   // "Approve" = everybody passes (2026-12-23)
    }

    /**
     * หนึ่งการอนุมัติ (กดในระบบ หรือบันทึกลายเซ็นบนกระดาษ) — ครบจำนวนที่ตั้งไว้ → ใบเบิกเป็น "อนุมัติแล้ว"
     * $paper = ['signer' => ?User, 'signer_name', 'signed_at', 'doc_path', 'recorded_by']
     */
    public static function vote(ExpenseClaim $claim, ?User $approver, string $method, array $paper = []): string
    {
        if ($claim->status !== 'pending') {
            throw ValidationException::withMessages(['claim' => __('This claim is :status — that is not possible now.', ['status' => $claim->statusLabel()])]);
        }
        if ($claim->isReturned()) {
            throw ValidationException::withMessages(['claim' => __('This claim was sent back for fixing — it can be checked again after it is sent back for checking.')]);
        }
        if ($method === 'direct' && $approver && (int) $claim->created_by === (int) $approver->id) {
            throw ValidationException::withMessages(['claim' => __('You made this claim, so you cannot approve it yourself — another authorised approver must, or record an approval signed on paper.')]);
        }
        if ($approver && ApprovalVote::where('approvable_type', self::KEY)->where('approvable_id', $claim->id)->where('user_id', $approver->id)->exists()) {
            throw ValidationException::withMessages(['claim' => __('You have already approved this item — it is waiting for another approver.')]);
        }
        $signerName = $paper['signer_name'] ?? null;
        ApprovalVote::create([
            'approvable_type' => self::KEY, 'approvable_id' => $claim->id, 'user_id' => $approver?->id,
            'method' => $method, 'signer_name' => $signerName,
        ]);
        $required = ApprovalInbox::required(self::KEY);
        $have = ApprovalVote::where('approvable_type', self::KEY)->where('approvable_id', $claim->id)->count();
        $recorder = $paper['recorded_by'] ?? $approver?->id;

        if ($have >= $required) {
            $claim->update([
                'status' => 'approved', 'approved_by' => $approver?->id, 'approved_at' => now(),
                'approval_method' => $method,
                'approval_signer_name' => $method === 'paper' ? $signerName : null,
                'approval_signed_at' => $method === 'paper' ? ($paper['signed_at'] ?? null) : null,
                'approval_doc_path' => $method === 'paper' ? ($paper['doc_path'] ?? null) : null,
                'approval_recorded_by' => $recorder,
            ]);
            $msg = $method === 'paper'
                ? "บันทึกการอนุมัติใบเบิก {$claim->claim_no} จากเอกสารที่ลงนามโดย {$signerName}"
                : "อนุมัติใบเบิก {$claim->claim_no} (อนุมัติในระบบ)";
            ActivityLogHelper::logAction('approve', $msg, ExpenseClaim::class, $claim->id, ['method' => $method, 'approvals' => $have, 'required' => $required]);
            if ($method === 'direct') {
                FinanceFollowUp::notify($claim, $approver, 'approved');   // อนุมัติออนไลน์ → แจ้งฝ่ายบัญชี (2026-12-23)
            }
            ApprovalInbox::forget();

            return $method === 'paper' ? __('Approval recorded with the signed document.') : __('Expense claim approved.');
        }

        $who = $method === 'paper' ? $signerName : $approver?->name;
        ActivityLogHelper::logAction('approve', "อนุมัติใบเบิก {$claim->claim_no} ({$have}/{$required} คน) โดย {$who}", ExpenseClaim::class, $claim->id, ['method' => $method, 'approvals' => $have, 'required' => $required]);
        ApprovalInbox::forget();

        return __('Approved (:have of :need) — waiting for :left more approver(s).', ['have' => $have, 'need' => $required, 'left' => $required - $have]);
    }
}
