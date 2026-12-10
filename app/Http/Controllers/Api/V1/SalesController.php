<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\SalesLead;
use App\Models\SalesLeadEmployee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Sales ("Read and Sale" board) for the mobile app — read only. Same columns
 * as SalesLeadController::index on the website: quoted / deciding /
 * confirmed, and history = cancelled/transitioned + soft-deleted leads.
 * Passwords stored on a lead (employer / outsource / employee) are never
 * sent. Moving a card to the next column goes to the website's own
 * SalesLeadController::updateStatus (routes/api.php).
 */
class SalesController extends Controller
{
    public const COLUMNS = ['quoted', 'deciding', 'confirmed', 'history'];

    public function __construct()
    {
        $this->middleware('role:super-admin|admin|staff');
    }

    public function summary(): JsonResponse
    {
        $active = SalesLead::whereIn('status', ['quoted', 'deciding', 'confirmed'])
            ->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        return response()->json(['counts' => [
            'quoted' => (int) ($active['quoted'] ?? 0),
            'deciding' => (int) ($active['deciding'] ?? 0),
            'confirmed' => (int) ($active['confirmed'] ?? 0),
            'history' => SalesLead::onlyTrashed()->count()
                + SalesLead::whereIn('status', ['transitioned', 'cancelled'])->count(),
        ]]);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['status' => ['required', 'in:'.implode(',', self::COLUMNS)]]);
        $status = $request->input('status');

        $query = SalesLead::with(['quotation'])->withCount('employees');
        if ($status === 'history') {
            $query->withTrashed()->where(fn ($q) => $q->whereNotNull('deleted_at')->orWhereIn('status', ['transitioned', 'cancelled']));
        } else {
            $query->where('status', $status);
        }

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('employerNameTh', 'like', "%{$search}%")
                    ->orWhere('employerNameEn', 'like', "%{$search}%")
                    ->orWhere('name_suffix', 'like', "%{$search}%")
                    ->orWhere('employerPhone', 'like', "%{$search}%")
                    ->orWhere('employerTaxId', 'like', "%{$search}%")
                    ->orWhereHas('employees', fn ($e) => $e->where('employeeNameEn', 'like', "%{$search}%")
                        ->orWhere('employeeNameTh', 'like', "%{$search}%")
                        ->orWhere('employeePassport', 'like', "%{$search}%"));
            });
        }

        $page = $query->orderByDesc($status === 'history' ? 'deleted_at' : 'updated_at')->orderByDesc('updated_at')
            ->paginate(min(max((int) $request->input('per_page', 20), 1), 50));

        return response()->json([
            'data' => collect($page->items())->map(fn (SalesLead $l) => $this->row($l))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(int $lead): JsonResponse
    {
        $l = SalesLead::withTrashed()->with(['quotation', 'employees', 'employer'])->withCount('employees')->findOrFail($lead);
        $q = $l->quotation;

        return response()->json([
            'lead' => $this->row($l) + [
                'name_en' => $l->employerNameEn,
                'tax_id' => $l->employerTaxId,
                'job_owner' => $l->jobOwner,
                'business_type' => $l->businessType,
                'signer' => $l->signerNameTh,
                'linked_employer' => $l->employer ? ['id' => $l->employer->id, 'name' => $l->employer->employerNameTh] : null,
                'can_move' => ! $l->trashed() && in_array($l->status, ['quoted', 'deciding'], true),
                'next_status' => ['quoted' => 'deciding', 'deciding' => 'confirmed'][$l->status] ?? null,
            ],
            'quotation' => $q ? [
                'date' => $q->quotation_date?->toDateString(),
                'payment_terms' => $q->payment_terms,
                'grand_total' => (float) $q->grand_total,
                'total_paid' => (float) $q->total_paid,
                'payment_status' => $q->payment_status ?: 'unpaid',
                'items' => collect($q->items_data ?? [])->map(fn ($i) => [
                    'description' => $i['description'] ?? '',
                    'qty' => (float) ($i['qty'] ?? 0),
                    'price' => (float) ($i['price'] ?? 0),
                    'total' => (float) ($i['total'] ?? 0),
                ])->values(),
                'payments' => collect($q->payments_data ?? [])->map(fn ($p) => [
                    'amount' => (float) ($p['amount'] ?? 0),
                    'paid_at' => $p['paid_at'] ?? null,
                    'notes' => $p['notes'] ?? null,
                ])->values(),
            ] : null,
            'employees' => $l->employees->map(fn (SalesLeadEmployee $e) => [
                'id' => $e->id,
                'name' => $e->employeeNameEn ?: $e->employeeNameTh,
                'name_th' => $e->employeeNameTh,
                'nationality' => $e->employeeNationality,
                'passport' => $e->employeePassport,
                'work_permit' => $e->employeeWorkPermit,
                'job_title' => $e->job_title,
                'system_employee_id' => $e->employee_id,
            ])->values(),
        ]);
    }

    /**
     * Move a card to another active column — the website's own
     * SalesLeadController::updateStatus does the work. Only the three board
     * columns are allowed here: sending to Production/Workflow ("ส่งต่องาน")
     * and cancelling stay on the website.
     */
    public function move(Request $request, int $lead): JsonResponse
    {
        $request->validate(['status' => ['required', 'in:quoted,deciding,confirmed']]);
        $model = SalesLead::findOrFail($lead);

        return app(\App\Http\Controllers\SalesLeadController::class)->updateStatus($request, $model);
    }

    private function row(SalesLead $l): array
    {
        return [
            'id' => $l->id,
            'name' => $l->employerNameTh,
            'phone' => $l->employerPhone,
            'status' => $l->trashed() ? 'cancelled' : $l->status,
            'existing_customer' => (bool) $l->employer_id,
            'employees' => (int) $l->employees_count,
            'grand_total' => $l->quotation ? (float) $l->quotation->grand_total : null,
            'total_paid' => $l->quotation ? (float) $l->quotation->total_paid : null,
            'payment_status' => $l->quotation?->payment_status,
            'updated_at' => $l->updated_at?->toIso8601String(),
        ];
    }
}
