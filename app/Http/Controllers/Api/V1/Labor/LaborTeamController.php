<?php

namespace App\Http\Controllers\Api\V1\Labor;

use App\Http\Controllers\Controller;
use App\Models\LaborBill;
use App\Models\LaborTeam;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pro Walker Labor — teams and bills for the mobile app (read only).
 * Same rules as the website:
 *  - labor-member ("ลูกทีม") only ever has their own dashboard
 *    (RestrictLaborMemberAccess);
 *  - a team page: labor-team sees only their own team, everyone else in
 *    the module may view any team (LaborTeamController::show);
 *  - the bills list / bill page: manage-labor-ledger only (LaborBillController).
 */
class LaborTeamController extends Controller
{
    public function teams(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->blockMember($user);

        $query = LaborTeam::withSum('ledgerEntries as total_owed', 'amount')->orderBy('name');
        if ($user->hasLaborPosition('labor-team')) {
            $query->whereKey($user->labor_team_id);
        }

        return response()->json(['teams' => $query->get()->map(fn ($t) => [
            'id' => $t->id,
            'name' => $t->name,
            'is_active' => (bool) $t->is_active,
            'outstanding' => (float) ($t->total_owed ?? 0),
        ])->values()]);
    }

    public function team(Request $request, LaborTeam $team): JsonResponse
    {
        $user = $request->user();
        $this->blockMember($user);
        if ($user->hasLaborPosition('labor-team') && $user->labor_team_id !== $team->id) {
            abort(403, 'คุณดูได้เฉพาะยอดของทีมตัวเองเท่านั้น');
        }

        $entries = $team->ledgerEntries()->with('member')->orderByDesc('entry_date')->orderByDesc('id')
            ->paginate(min(max((int) $request->input('per_page', 30), 1), 50));

        $members = $team->members()->withCount('ledgerEntries')->withSum('ledgerEntries as total_amount', 'amount')->orderBy('name')->get();
        $bills = $team->bills()->orderByDesc('issued_at')->orderByDesc('id')->limit(20)->get();
        $customers = $team->customers()->orderBy('name')->get();

        return response()->json([
            'team' => ['id' => $team->id, 'name' => $team->name, 'is_active' => (bool) $team->is_active],
            'outstanding' => (float) $team->ledgerEntries()->sum('amount'),
            'members' => $members->map(fn ($m) => [
                'id' => $m->id, 'name' => $m->name, 'is_active' => (bool) $m->is_active,
                'entries' => (int) $m->ledger_entries_count, 'total' => (float) ($m->total_amount ?? 0),
            ])->values(),
            'bills' => $bills->map(fn (LaborBill $b) => $this->billRow($b))->values(),
            'customers' => $customers->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'tax_id' => $c->tax_id, 'contact' => trim(($c->contact_name ?? '').' '.($c->contact_phone ?? '')) ?: null,
            ])->values(),
            'entries' => collect($entries->items())->map(fn ($e) => [
                'id' => $e->id,
                'date' => $e->entry_date ? \Illuminate\Support\Carbon::parse($e->entry_date)->toDateString() : null,
                'description' => $e->description,
                'request_number' => $e->request_number,
                'member' => $e->member?->name,
                'quantity' => $e->quantity !== null ? (int) $e->quantity : null,
                'amount' => (float) $e->amount,
            ])->values(),
            'entries_meta' => ['current_page' => $entries->currentPage(), 'last_page' => $entries->lastPage(), 'total' => $entries->total()],
        ]);
    }

    public function bills(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('manage-labor-ledger'), 403);

        $query = LaborBill::query()->with('team')->withSum('payments as paid_sum', 'amount')->orderByDesc('issued_at')->orderByDesc('id');
        if ($request->filled('team_id')) {
            $query->where('labor_team_id', (int) $request->input('team_id'));
        }
        $paid = 'COALESCE((select sum(amount) from labor_bill_payments where labor_bill_payments.labor_bill_id = labor_bills.id and labor_bill_payments.deleted_at is null), 0)';
        if ($request->input('payment_status') === 'outstanding') {
            $query->where('status', '!=', 'void')->whereRaw("total_due - {$paid} > 0");
        } elseif ($request->input('payment_status') === 'paid') {
            $query->where('status', '!=', 'void')->whereRaw("total_due - {$paid} <= 0");
        }
        if ($search = trim((string) $request->input('search'))) {
            $query->where(fn ($q) => $q->where('bill_no', 'like', "%{$search}%")->orWhereHas('team', fn ($t) => $t->where('name', 'like', "%{$search}%")));
        }

        $page = $query->paginate(min(max((int) $request->input('per_page', 25), 1), 50));

        return response()->json([
            'data' => collect($page->items())->map(fn (LaborBill $b) => $this->billRow($b))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function bill(Request $request, LaborBill $bill): JsonResponse
    {
        abort_unless($request->user()->can('manage-labor-ledger'), 403);
        $bill->load(['team', 'payments' => fn ($q) => $q->orderByDesc('paid_at')->orderByDesc('id'), 'payments.bankAccount']);

        return response()->json([
            'bill' => $this->billRow($bill) + [
                'previous_balance' => (float) $bill->previous_balance,
                'period_charges' => (float) $bill->period_charges,
                'void_reason' => $bill->void_reason,
            ],
            'payments' => $bill->payments->map(fn ($p) => [
                'id' => $p->id,
                'amount' => (float) $p->amount,
                'paid_at' => $p->paid_at ? \Illuminate\Support\Carbon::parse($p->paid_at)->toDateString() : null,
                'method' => $p->payment_method,
                'reference' => $p->reference_no,
                'receipt_no' => $p->receipt_no,
            ])->values(),
        ]);
    }

    private function billRow(LaborBill $b): array
    {
        return [
            'id' => $b->id,
            'bill_no' => $b->bill_no,
            'team' => $b->team ? ['id' => $b->team->id, 'name' => $b->team->name] : null,
            'period_start' => $b->period_start ? \Illuminate\Support\Carbon::parse($b->period_start)->toDateString() : null,
            'period_end' => $b->period_end ? \Illuminate\Support\Carbon::parse($b->period_end)->toDateString() : null,
            'issued_at' => $b->issued_at ? \Illuminate\Support\Carbon::parse($b->issued_at)->toDateString() : null,
            'status' => $b->status,
            'total_due' => (float) $b->total_due,
            'paid' => $b->total_paid,
            'balance' => $b->status === 'void' ? 0.0 : max(0, $b->balance_due),
            'payment_status' => $b->status === 'void' ? 'void' : $b->payment_status,
        ];
    }

    private function blockMember(User $user): void
    {
        abort_if($user->hasLaborPosition('labor-member'), 403);
    }
}
