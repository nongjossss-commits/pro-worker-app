<?php

namespace App\Services\Expenses;

use App\Models\BankAccount;
use App\Models\EmployeeExpense;
use App\Models\ExpenseClaim;
use Illuminate\Support\Carbon;

/**
 * Expense-claim figures for a day / week / month / year (2026-11-28):
 *  - made / approved / paid in the period (count + amount)
 *  - carried forward: approved but not paid yet — at the start of the period
 *    (brought forward) and at its end (carried to the next) — so a backlog of
 *    approved, unpaid claims is visible until it is cleared (then 0)
 *  - awaiting approval at the end of the period
 *  - now: open expenses not on a claim, approved claims waiting to be paid
 *    with how many days they have waited, and the money in the company's
 *    active bank accounts (enough to pay them?)
 */
class ExpenseClaimReport
{
    public const PERIODS = ['day', 'week', 'month', 'year'];

    public function __construct(public string $period, public Carbon $from, public Carbon $to)
    {
    }

    public static function for(string $period, ?string $date): self
    {
        $period = in_array($period, self::PERIODS, true) ? $period : 'day';
        try {
            $d = $date ? Carbon::parse($date) : now();
        } catch (\Throwable $e) {
            $d = now();
        }

        return match ($period) {
            'week' => new self($period, $d->copy()->startOfWeek(Carbon::MONDAY), $d->copy()->endOfWeek(Carbon::SUNDAY)),
            'month' => new self($period, $d->copy()->startOfMonth(), $d->copy()->endOfMonth()),
            'year' => new self($period, $d->copy()->startOfYear(), $d->copy()->endOfYear()),
            default => new self($period, $d->copy()->startOfDay(), $d->copy()->endOfDay()),
        };
    }

    public function label(): string
    {
        return match ($this->period) {
            'day' => $this->from->format('d/m/Y'),
            'year' => $this->from->format('Y'),
            'month' => $this->from->format('m/Y'),
            default => $this->from->format('d/m/Y') . ' – ' . $this->to->format('d/m/Y'),
        };
    }

    public function prevDate(): string
    {
        return $this->from->copy()->subDay()->toDateString();
    }

    public function nextDate(): string
    {
        return $this->to->copy()->addDay()->toDateString();
    }

    /** made / approved / paid in the period */
    public function flows(): array
    {
        $sum = fn ($q) => ['n' => (clone $q)->count(), 'total' => round((float) (clone $q)->sum('total'), 2)];

        return [
            'made' => $sum(ExpenseClaim::whereBetween('created_at', [$this->from, $this->to])->where('status', '!=', 'cancelled')),
            'approved' => $sum(ExpenseClaim::whereBetween('approved_at', [$this->from, $this->to])->where('status', '!=', 'cancelled')),
            'paid' => $sum(ExpenseClaim::where('status', 'paid')->whereDate('paid_at', '>=', $this->from->toDateString())->whereDate('paid_at', '<=', $this->to->toDateString())),
            'cancelled' => $sum(ExpenseClaim::whereBetween('cancelled_at', [$this->from, $this->to])),
            // how they were approved (2026-11-28): in the system / signed on paper
            'approved_direct' => $sum(ExpenseClaim::whereBetween('approved_at', [$this->from, $this->to])->where('status', '!=', 'cancelled')->where(fn ($q) => $q->where('approval_method', 'direct')->orWhereNull('approval_method'))),
            'approved_paper' => $sum(ExpenseClaim::whereBetween('approved_at', [$this->from, $this->to])->where('status', '!=', 'cancelled')->where('approval_method', 'paper')),
        ];
    }

    /** Approved and not paid (nor cancelled) at the end of $at. */
    public function awaitingPaymentAt(Carbon $at): array
    {
        $q = ExpenseClaim::whereNotNull('approved_at')->where('approved_at', '<=', $at)
            ->where(fn ($q) => $q->whereNull('paid_at')->orWhereDate('paid_at', '>', $at->toDateString()))
            ->where(fn ($q) => $q->whereNull('cancelled_at')->orWhere('cancelled_at', '>', $at));

        return ['n' => (clone $q)->count(), 'total' => round((float) (clone $q)->sum('total'), 2)];
    }

    /** Made and not approved (nor cancelled) at the end of $at. */
    public function awaitingApprovalAt(Carbon $at): array
    {
        $q = ExpenseClaim::where('created_at', '<=', $at)
            ->where(fn ($q) => $q->whereNull('approved_at')->orWhere('approved_at', '>', $at))
            ->where(fn ($q) => $q->whereNull('cancelled_at')->orWhere('cancelled_at', '>', $at));

        return ['n' => (clone $q)->count(), 'total' => round((float) (clone $q)->sum('total'), 2)];
    }

    public function broughtForward(): array
    {
        return $this->awaitingPaymentAt($this->from->copy()->subSecond());
    }

    public function carriedForward(): array
    {
        return $this->awaitingPaymentAt($this->to->copy()->endOfDay());
    }

    // ── now ──────────────────────────────────────────────────────────────

    public static function openExpenses(): array
    {
        return ['n' => EmployeeExpense::open()->count(), 'people' => EmployeeExpense::open()->distinct('employee_id')->count('employee_id'), 'total' => round((float) EmployeeExpense::open()->sum('total'), 2)];
    }

    /** Approved claims not paid yet, oldest first, with days waited. */
    public static function unpaidApproved()
    {
        return ExpenseClaim::where('status', 'approved')->orderBy('approved_at')->get()
            ->each(fn ($c) => $c->setAttribute('waited_days', (int) $c->approved_at?->startOfDay()->diffInDays(now()->startOfDay())));
    }

    public static function bankBalance(): array
    {
        $accounts = BankAccount::where('is_active', true)->orderBy('bank_name')->get();

        return ['total' => round((float) $accounts->sum('current_balance'), 2), 'accounts' => $accounts];
    }

    /** Small figures for the Financial Hub. */
    public static function hubSummary(): array
    {
        $pending = ExpenseClaim::where('status', 'pending');
        $approved = ExpenseClaim::where('status', 'approved');
        $oldest = (clone $approved)->min('approved_at');

        return [
            'open' => self::openExpenses(),
            'pending' => ['n' => (clone $pending)->count(), 'total' => round((float) (clone $pending)->sum('total'), 2)],
            'approved' => ['n' => (clone $approved)->count(), 'total' => round((float) (clone $approved)->sum('total'), 2),
                'oldest_days' => $oldest ? (int) Carbon::parse($oldest)->startOfDay()->diffInDays(now()->startOfDay()) : 0],
            'paid_month' => ['n' => ExpenseClaim::where('status', 'paid')->whereDate('paid_at', '>=', now()->startOfMonth()->toDateString())->count(),
                'total' => round((float) ExpenseClaim::where('status', 'paid')->whereDate('paid_at', '>=', now()->startOfMonth()->toDateString())->sum('total'), 2)],
        ];
    }
}
