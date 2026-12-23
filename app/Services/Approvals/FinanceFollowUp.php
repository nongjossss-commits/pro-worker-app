<?php

namespace App\Services\Approvals;

use App\Helpers\ActivityLogHelper;
use App\Models\EmployeeExpense;
use App\Models\Employer;
use App\Models\ExpenseClaim;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * กล่องฝ่ายบัญชี (2026-12-23 เจ้าของ)
 * ผู้มีอำนาจอนุมัติกด "อนุมัติ" หรือ "จ่าย" เองทางออนไลน์ → ใบเบิกเด้งเข้ากล่องของฝ่ายบัญชีที่ได้รับมอบหมาย
 * (สิทธิ์ receive-expense-claim-updates — กี่คนก็เห็นเหมือนกัน) คนใดคนหนึ่งตรวจแล้วกด "เสร็จสิ้น" → หายจากกล่องของทุกคน
 * ไม่เข้ากล่อง: บันทึกการอนุมัติจากเอกสารกระดาษ (บัญชีเป็นคนบันทึกเอง) · คนในฝ่ายบัญชีเป็นคนอนุมัติ/จ่ายเอง (รู้อยู่แล้ว)
 * จ่ายเงินภายหลังที่บัญชีกดเสร็จสิ้นไปแล้ว → เด้งเข้ามาใหม่ (มีเรื่องใหม่ให้ตรวจ)
 */
class FinanceFollowUp
{
    public const PERMISSION = 'receive-expense-claim-updates';

    public static function canReceive(?User $u): bool
    {
        return $u !== null && $u->can(self::PERMISSION);
    }

    /** เรียกหลังอนุมัติ (ครบแล้ว) / จ่าย — $reason = approved | paid */
    public static function notify(ExpenseClaim $claim, ?User $actor, string $reason): void
    {
        if (self::canReceive($actor)) {
            return;   // ฝ่ายบัญชีทำเอง ไม่ต้องแจ้งตัวเอง
        }
        $claim->forceFill(['finance_notice_at' => now(), 'finance_notice_reason' => $reason, 'finance_done_at' => null, 'finance_done_by' => null])->save();
        self::forget();
    }

    private static function base()
    {
        return ExpenseClaim::whereIn('status', ['approved', 'paid'])->whereNotNull('finance_notice_at')->whereNull('finance_done_at');
    }

    public static function count(User $u): int
    {
        if (! self::canReceive($u)) {
            return 0;
        }
        $ver = (int) Cache::get('finance-follow-up-ver', 0);

        return (int) Cache::remember('finance-follow-up-count:'.$ver, 30, fn () => self::base()->count());
    }

    public static function forget(): void
    {
        Cache::forever('finance-follow-up-ver', (int) Cache::get('finance-follow-up-ver', 0) + 1);
        ApprovalInbox::forget();
    }

    public static function pending(array $filters = []): Collection
    {
        $q = self::base()->with(['creator:id,name', 'approver:id,name', 'payer:id,name',
            'expenses' => fn ($e) => $e->with(['lines', 'files', 'employee', 'employer', 'paymentChannel'])]);
        if (! empty($filters['employer'])) {
            $q->whereHas('expenses', fn ($e) => $e->where('employer_id', (int) $filters['employer']));
        }
        if (! empty($filters['work']) && in_array($filters['work'], EmployeeExpense::MENUS, true)) {
            $q->whereHas('expenses', fn ($e) => $e->where('menu', $filters['work']));
        }
        if (! empty($filters['state']) && in_array($filters['state'], ['approved', 'paid'], true)) {
            $q->where('status', $filters['state']);
        }
        if (! empty($filters['q'])) {
            $s = '%'.trim($filters['q']).'%';
            $q->where(fn ($w) => $w->where('claim_no', 'like', $s)->orWhere('title', 'like', $s)->orWhere('note', 'like', $s));
        }

        return $q->orderByDesc('finance_notice_at')->limit(300)->get()->map(fn (ExpenseClaim $c) => (object) [
            'type' => 'finance', 'typeLabel' => __('Approved online'),
            'id' => $c->id, 'no' => $c->claim_no, 'title' => $c->title, 'note' => $c->note,
            'total' => (float) $c->total, 'created_at' => $c->created_at, 'creator' => $c->creator?->name,
            'url' => route('expense-claims.show', $c),
            'employers' => $c->expenses->map(fn ($e) => $e->employer?->display_name)->filter()->unique()->values(),
            'works' => $c->expenses->map(fn ($e) => $e->menuLabel())->unique()->values(),
            'expenses' => $c->expenses, 'votes' => collect(), 'required' => 1,
            'status' => $c->status, 'statusLabel' => $c->statusLabel(),
            'approver' => $c->approver?->name, 'approved_at' => $c->approved_at,
            'payer' => $c->payer?->name, 'paid_at' => $c->paid_at,
            'notice_at' => $c->finance_notice_at, 'reason' => $c->finance_notice_reason,
        ]);
    }

    public static function filterOptions(): array
    {
        $ids = EmployeeExpense::whereIn('expense_claim_id', self::base()->select('id'))->distinct()->pluck('employer_id')->filter();

        return [
            'employers' => Employer::whereIn('id', $ids)->get(['id', 'employerNameTh', 'employerNameEn', 'name_suffix'])
                ->mapWithKeys(fn ($e) => [$e->id => $e->display_name])->sort()->all(),
            'works' => collect(EmployeeExpense::MENUS)->mapWithKeys(fn ($m) => [$m => (new EmployeeExpense(['menu' => $m]))->menuLabel()])->all(),
        ];
    }

    /** ฝ่ายบัญชีตรวจแล้ว กดเสร็จสิ้น — บันทึกว่าใครกด */
    public static function done(User $u, ExpenseClaim $claim): string
    {
        if (! self::canReceive($u)) {
            abort(403);
        }
        if (! $claim->finance_notice_at || $claim->finance_done_at) {
            $by = $claim->financeDoneBy?->name;
            throw ValidationException::withMessages(['claim' => $claim->finance_done_at
                ? __('Already marked done by :user at :at.', ['user' => $by ?? '-', 'at' => $claim->finance_done_at->format('d/m/Y H:i')])
                : __('This claim is not waiting for accounting.')]);
        }
        $claim->forceFill(['finance_done_at' => now(), 'finance_done_by' => $u->id])->save();
        ActivityLogHelper::logAction('update', "ฝ่ายบัญชีตรวจใบเบิก {$claim->claim_no} แล้ว (เสร็จสิ้น) — ".($claim->finance_notice_reason === 'paid' ? 'อนุมัติและจ่ายออนไลน์' : 'อนุมัติออนไลน์'),
            ExpenseClaim::class, $claim->id, ['finance_done' => true]);
        self::forget();

        return __('Marked done — :no left the accounting box.', ['no' => $claim->claim_no]);
    }
}
