<?php

namespace App\Services\Approvals;

use App\Helpers\ActivityLogHelper;
use App\Models\ApprovalVote;
use App\Models\EmployeeExpense;
use App\Models\ExpenseClaim;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ตรวจใบเบิกทีละลูกจ้าง + ตีกลับให้แก้ (2026-12-23 เจ้าของ)
 *
 * ผู้มีอำนาจอนุมัติติ๊ก "ผ่าน / ไม่ผ่าน" ทีละคน (เหตุผลพิมพ์หรือไม่ก็ได้)
 *  - ผ่านหมด → นับเป็นการอนุมัติ (ExpenseClaimApprovals::vote — ครบจำนวนผู้อนุมัติแล้วเป็น "อนุมัติแล้ว")
 *  - มีคนไม่ผ่าน → ใบเบิกยัง "รออนุมัติ" แต่ "ถูกตีกลับ": หายจากกล่องอนุมัติ ไปขึ้น "ตีกลับรอแก้ไข" ของ
 *    ฝ่ายบัญชีที่ได้รับมอบหมาย + คนสร้างใบเบิก + คนที่บันทึกรายการของคนที่ไม่ผ่าน — ทุกคนเห็นรายการเดียวกัน
 *    (สถานะอยู่ที่ใบเบิก/รายการ ไม่ได้แยกต่อคน) ใครแก้ก็เห็นผลเหมือนกันหมด
 *  - แก้เสร็จ กด "ส่งตรวจอีกครั้ง" → คนที่ไม่ผ่านเป็น "แก้แล้ว รอตรวจซ้ำ" ใบเบิกกลับเข้ากล่องอนุมัติ
 *    ผู้ตรวจตรวจเฉพาะคนที่ยังไม่ผ่าน (คนที่ผ่านแล้วยังผ่านอยู่ เว้นแต่มีการแก้รายการของเขา)
 * แก้รายการของคนในใบเบิกที่รออนุมัติ → ยอดใบเบิกคำนวณใหม่ การอนุมัติที่ได้ไปแล้วบางส่วนเริ่มนับใหม่
 */
class ClaimReview
{
    /** expenses still to be ticked by the reviewer */
    public static function toReview(ExpenseClaim $claim): Collection
    {
        return $claim->expenses->filter(fn ($e) => $e->review_status !== 'passed')->values();
    }

    /**
     * The reviewer's ticks. $results = [expense_id => 'pass'|'fail'], $notes = [expense_id => text].
     * Every person not passed yet needs a tick; a passed one may be changed to "fail" too.
     */
    public static function review(ExpenseClaim $claim, User $u, array $results, array $notes = []): string
    {
        self::guardReviewer($claim, $u);
        $claim->load('expenses');
        $missing = self::toReview($claim)->filter(fn ($e) => ! in_array($results[$e->id] ?? null, ['pass', 'fail'], true));
        if ($missing->isNotEmpty()) {
            throw ValidationException::withMessages(['results' => __('Tick "pass" or "not pass" for every employee still to be checked (:n left).', ['n' => $missing->count()])]);
        }
        $failed = collect();
        DB::transaction(function () use ($claim, $u, $results, $notes, &$failed) {
            foreach ($claim->expenses as $e) {
                $r = $results[$e->id] ?? null;
                if ($r === 'fail') {
                    $e->update(['review_status' => 'failed', 'review_note' => self::note($notes[$e->id] ?? null), 'reviewed_by' => $u->id, 'reviewed_at' => now()]);
                    $failed->push($e);
                } elseif ($r === 'pass' && $e->review_status !== 'passed') {
                    $e->update(['review_status' => 'passed', 'review_note' => null, 'reviewed_by' => $u->id, 'reviewed_at' => now()]);
                }
            }
            if ($failed->isNotEmpty()) {
                $claim->update(['review_returned_at' => now(), 'review_returned_by' => $u->id]);
                ApprovalInbox::clearVotes(ExpenseClaimApprovals::KEY, $claim->id);   // after fixing, everybody approves again
            }
        });
        if ($failed->isNotEmpty()) {
            $names = $failed->map(fn ($e) => self::name($e))->implode(', ');
            ActivityLogHelper::logAction('return', "ตีกลับใบเบิก {$claim->claim_no} — ไม่ผ่าน {$failed->count()} คน: {$names}", ExpenseClaim::class, $claim->id,
                ['failed' => $failed->pluck('id')->all()]);
            self::forget();

            return __('Sent back for fixing — :n employee(s) did not pass. They show in "Returned for fixing" for accounting, the claim maker and whoever recorded them.', ['n' => $failed->count()]);
        }

        return ExpenseClaimApprovals::vote($claim->fresh(), $u, 'direct');
    }

    /** "Approve" with no ticks = everybody passes. */
    public static function approveAll(ExpenseClaim $claim, User $u): string
    {
        $claim->load('expenses');

        return self::review($claim, $u, self::toReview($claim)->mapWithKeys(fn ($e) => [$e->id => 'pass'])->all());
    }

    private static function guardReviewer(ExpenseClaim $claim, User $u): void
    {
        abort_unless($u->can('approve-expense-claims'), 403);
        if ($claim->status !== 'pending') {
            throw ValidationException::withMessages(['claim' => __('This claim is :status — that is not possible now.', ['status' => $claim->statusLabel()])]);
        }
        if ($claim->isReturned()) {
            throw ValidationException::withMessages(['claim' => __('This claim was sent back for fixing — it can be checked again after it is sent back for checking.')]);
        }
        if ((int) $claim->created_by === (int) $u->id) {
            throw ValidationException::withMessages(['claim' => __('You made this claim, so you cannot approve it yourself — another authorised approver must, or record an approval signed on paper.')]);
        }
        if (ApprovalVote::where('approvable_type', ExpenseClaimApprovals::KEY)->where('approvable_id', $claim->id)->where('user_id', $u->id)->exists()) {
            throw ValidationException::withMessages(['claim' => __('You have already approved this item — it is waiting for another approver.')]);
        }
    }

    /** Fixed → back to the reviewers. */
    public static function resubmit(ExpenseClaim $claim, User $u): string
    {
        abort_unless(self::canFix($u, $claim), 403);
        if (! $claim->isReturned()) {
            throw ValidationException::withMessages(['claim' => __('This claim is not waiting for fixes.')]);
        }
        $n = 0;
        DB::transaction(function () use ($claim, $u, &$n) {
            $n = EmployeeExpense::where('expense_claim_id', $claim->id)->where('review_status', 'failed')->update(['review_status' => 'fixed']);
            $claim->update(['review_returned_at' => null, 'review_returned_by' => null, 'resubmitted_at' => now(), 'resubmitted_by' => $u->id]);
        });
        ActivityLogHelper::logAction('resubmit', "ส่งใบเบิก {$claim->claim_no} ตรวจอีกครั้ง (แก้แล้ว {$n} คน)", ExpenseClaim::class, $claim->id, []);
        self::forget();

        return __('Sent back for checking — :no is in the approval inbox again.', ['no' => $claim->claim_no]);
    }

    /**
     * Someone changed an expense of a claim that waits for approval: the claim total follows,
     * approvals already given start again, a person already passed is to be checked again.
     */
    public static function expenseEdited(EmployeeExpense $e): void
    {
        $claim = $e->expense_claim_id ? ExpenseClaim::find($e->expense_claim_id) : null;
        if (! $claim || $claim->status !== 'pending') {
            return;
        }
        $e->refresh();
        if ($e->review_status === 'passed') {
            $e->update(['review_status' => null, 'review_note' => null]);
        }
        $expenses = EmployeeExpense::where('expense_claim_id', $claim->id)->get();
        $snapshot = $claim->snapshot ?? [];
        $snapshot['totals'] = $expenses->pluck('total', 'id')->map(fn ($t) => (string) $t)->all();
        $claim->update(['total' => round((float) $expenses->sum('total'), 2), 'snapshot' => $snapshot]);
        ApprovalInbox::clearVotes(ExpenseClaimApprovals::KEY, $claim->id);
        ActivityLogHelper::logAction('edit', "แก้รายการเบิกของ ".self::name($e)." ในใบเบิก {$claim->claim_no} (รออนุมัติ) — ยอดใบเบิก {$claim->total} บาท", ExpenseClaim::class, $claim->id, ['expense_id' => $e->id]);
        self::forget();
    }

    /** After a person is taken off a returned claim: nobody left to fix → back to the reviewers by itself. */
    public static function sync(ExpenseClaim $claim): void
    {
        if ($claim->isReturned() && ! EmployeeExpense::where('expense_claim_id', $claim->id)->where('review_status', 'failed')->exists()) {
            $claim->update(['review_returned_at' => null, 'review_returned_by' => null]);
        }
        self::forget();
    }

    // ── who sees "Returned for fixing" ─────────────────────────────────

    public static function canFix(?User $u, ExpenseClaim $claim): bool
    {
        if (! $u) {
            return false;
        }

        return FinanceFollowUp::canReceive($u) || $u->can('manage-expense-claims')
            || (int) $claim->created_by === (int) $u->id
            || EmployeeExpense::where('expense_claim_id', $claim->id)->where('review_status', 'failed')->where('created_by', $u->id)->exists();
    }

    private static function returnedQuery(User $u)
    {
        $q = ExpenseClaim::where('status', 'pending')->whereNotNull('review_returned_at');
        if (FinanceFollowUp::canReceive($u)) {
            return $q;
        }

        return $q->where(fn ($w) => $w->where('created_by', $u->id)
            ->orWhereHas('expenses', fn ($e) => $e->where('review_status', 'failed')->where('created_by', $u->id)));
    }

    public static function count(?User $u): int
    {
        if (! $u) {
            return 0;
        }
        $ver = (int) Cache::get('claim-review-ver', 0);

        return (int) Cache::remember("claim-review-count:{$ver}:{$u->id}", 60, fn () => self::returnedQuery($u)->count());
    }

    public static function returned(User $u, array $filters = []): Collection
    {
        $q = self::returnedQuery($u)->with(['creator:id,name', 'returnedBy:id,name',
            'expenses' => fn ($e) => $e->with(['lines', 'files', 'employee', 'employer', 'paymentChannel', 'creator:id,name', 'reviewer:id,name'])]);
        if (! empty($filters['q'])) {
            $s = '%'.trim($filters['q']).'%';
            $q->where(fn ($w) => $w->where('claim_no', 'like', $s)->orWhere('title', 'like', $s)->orWhere('note', 'like', $s));
        }

        return $q->orderByDesc('review_returned_at')->limit(300)->get();
    }

    public static function forget(): void
    {
        Cache::forever('claim-review-ver', (int) Cache::get('claim-review-ver', 0) + 1);
        ApprovalInbox::forget();
    }

    private static function note(?string $s): ?string
    {
        $s = trim((string) $s);

        return $s === '' ? null : mb_substr($s, 0, 1000);
    }

    public static function name(EmployeeExpense $e): string
    {
        $emp = $e->employee;

        return $emp ? ($emp->getRawOriginal('employeeNameEn') ?: $emp->employeeNameTh ?: ('#'.$e->employee_id)) : ('#'.$e->employee_id);
    }
}
