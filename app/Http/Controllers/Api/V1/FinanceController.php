<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\FinancialHubController;
use App\Models\FinancialTransaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Finance hub (bills of the main program) for the mobile app — read only.
 * Same audience as the website menu (admin / super-admin, menu "finance")
 * and the same numbers: it extends the website's FinancialHubController and
 * reuses cashReceived() — income is counted by the date each payment was
 * received, quotations never count, outstanding = amount - paid - credit.
 */
class FinanceController extends FinancialHubController
{
    public function __construct()
    {
        $this->middleware('role:admin|super-admin');
    }

    private function excludeQuotations(): \Closure
    {
        return fn ($q) => $q->whereDoesntHave('productionOrder', fn ($po) => $po->where('manual_bill_type', 'quotation'));
    }

    public function summary(): JsonResponse
    {
        $today = Carbon::today();
        $exclude = $this->excludeQuotations();
        $outstanding = DB::raw('amount - paid_amount - credit_amount');

        return response()->json([
            'income_today' => $this->cashReceived($today, $today, $exclude),
            'income_month' => $this->cashReceived(Carbon::now()->startOfMonth(), $today->copy()->endOfMonth(), $exclude),
            'pending_amount' => (float) FinancialTransaction::whereIn('status', ['pending', 'partial'])->where($exclude)->sum($outstanding),
            'overdue_amount' => (float) FinancialTransaction::where('status', 'overdue')->where($exclude)->sum($outstanding),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = FinancialTransaction::query()->with('productionOrder.employer')->where($this->excludeQuotations())->latest('created_at');

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('productionOrder', fn ($po) => $po->where('project_name', 'like', "%{$search}%")
                        ->orWhereHas('employer', fn ($e) => $e->where('employerNameTh', 'like', "%{$search}%")
                            ->orWhere('employerNameEn', 'like', "%{$search}%")
                            ->orWhere('name_suffix', 'like', "%{$search}%")));
            });
        }

        $status = $request->input('status');
        if ($status === 'outstanding') {
            $query->whereIn('status', ['pending', 'partial', 'overdue']);
        } elseif (in_array($status, ['pending', 'partial', 'paid', 'overdue'], true)) {
            $query->where('status', $status);
        }

        $page = $query->paginate(min(max((int) $request->input('per_page', 25), 1), 50));

        return response()->json([
            'data' => collect($page->items())->map(fn (FinancialTransaction $t) => $this->row($t))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(int $transaction): JsonResponse
    {
        $t = FinancialTransaction::with(['productionOrder.employer', 'productionOrder.workType', 'items.employee', 'payments.bankAccount', 'creditNotes', 'bankAccount'])->findOrFail($transaction);

        return response()->json([
            'transaction' => $this->row($t) + [
                'discount' => (float) $t->discount_amount,
                'credit' => (float) $t->credit_amount,
                'withholding_tax' => (float) $t->withholding_tax_amount,
                'work_type' => $t->productionOrder?->workType?->name,
                'notes' => $t->notes,
            ],
            'employees' => $t->items->map(fn ($i) => [
                'id' => $i->employee?->id,
                'name' => $i->employee ? ($i->employee->employeeNameEn ?: $i->employee->employeeNameTh) : null,
            ])->filter(fn ($e) => $e['id'])->values(),
            'payments' => $t->payments->sortByDesc('paid_at')->map(fn ($p) => [
                'id' => $p->id,
                'amount' => (float) $p->amount,
                'paid_at' => $p->paid_at ? Carbon::parse($p->paid_at)->toDateString() : null,
                'bank' => $p->bankAccount?->bank_name ?? $p->bankAccount?->account_name ?? null,
                'notes' => $p->notes,
            ])->values(),
        ]);
    }

    private function row(FinancialTransaction $t): array
    {
        return [
            'id' => $t->id,
            'type' => $t->type,
            'status' => $t->status,
            'amount' => (float) $t->amount,
            'paid' => (float) $t->paid_amount,
            'outstanding' => max(0, (float) $t->amount - (float) $t->paid_amount - (float) $t->credit_amount),
            'due_date' => $t->due_date?->toDateString(),
            'created_at' => $t->created_at?->toDateString(),
            'project_name' => $t->productionOrder?->project_name,
            'employer' => $t->productionOrder?->employer ? ['id' => $t->productionOrder->employer->id, 'name' => $t->productionOrder->employer->employerNameTh] : null,
        ];
    }
}
