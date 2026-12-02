<?php

namespace App\Http\Controllers;

use App\Helpers\ActivityLogHelper;
use App\Models\BankAccount;
use App\Models\Employee;
use App\Models\EmployeeExpense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseClaim;
use App\Services\Expenses\ExpenseClaimListPdfService;
use App\Services\Expenses\ExpenseClaimPdfService;
use App\Jobs\ProcessExpenseClaimPdf;
use App\Models\DownloadTask;
use App\Services\LedgerService;
use App\Support\UploadLimit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Expense claims (ใบเบิก) — 2026-11-27. Accounting ticks employees in any job
 * menu → "Create expense claim" → their open work expenses (picked in a
 * popup) become ONE claim. Then: approve → record payment (bank account +
 * date + slip; one expense posted to the books) → paid. A claim not paid yet
 * can be cancelled: its expenses are open again. Undoing a payment reverses
 * the book entry (refused for a closed accounting day).
 */
class ExpenseClaimController extends Controller
{
    private function can(string $ability): bool
    {
        return (bool) auth()->user()?->can($ability);
    }

    private function canSee(): bool
    {
        return $this->can('view-finance') || $this->can('manage-expense-claims') || $this->can('approve-expense-claims');
    }

    public function index(Request $request)
    {
        abort_unless($this->canSee(), 403);
        $status = $request->input('status');
        [$from, $to] = $this->claimDateRange($request);
        $claims = $this->filteredClaims($request)->with(['creator', 'approver'])->withCount(['expenses', 'proofs'])
            ->orderByDesc('id')->paginate(25)->withQueryString();
        $totals = ExpenseClaim::selectRaw('status, count(*) as n, sum(total) as total')->groupBy('status')->get()->keyBy('status');
        $openTotal = (float) EmployeeExpense::open()->sum('total');
        $openCount = EmployeeExpense::open()->count();

        // day / week / month / year figures with what is carried forward (2026-11-28)
        $report = \App\Services\Expenses\ExpenseClaimReport::for((string) $request->input('period', 'day'), $request->input('date'));
        $unpaid = \App\Services\Expenses\ExpenseClaimReport::unpaidApproved();
        $bank = \App\Services\Expenses\ExpenseClaimReport::bankBalance();

        // expenses recorded on job cards, not on a claim yet — claim them from here (2026-11-28)
        $wq = trim((string) $request->input('wq'));
        $wmenu = $request->input('wmenu');
        $waiting = EmployeeExpense::open()->with(['lines', 'files', 'paymentChannel', 'employee', 'employer', 'creator'])
            ->when(in_array($wmenu, EmployeeExpense::MENUS, true), fn ($q) => $q->where('menu', $wmenu))
            ->when($wq !== '', function ($q) use ($wq) {
                $q->where(function ($q) use ($wq) {
                    $q->whereHas('employee', fn ($e) => $e->withTrashed()->where(fn ($e) => $e->where('employeeNameEn', 'like', "%{$wq}%")->orWhere('employeeNameTh', 'like', "%{$wq}%")
                        ->orWhere('employeePassport', 'like', "%{$wq}%")->orWhere('employeeWorkPermit', 'like', "%{$wq}%")))
                      ->orWhereHas('employer', fn ($e) => $e->withTrashed()->where(fn ($e) => $e->where('employerNameTh', 'like', "%{$wq}%")->orWhere('employerNameEn', 'like', "%{$wq}%")))
                      ->orWhere('context_label', 'like', "%{$wq}%");
                });
            })
            ->orderBy('employer_id')->orderBy('employee_id')->orderBy('id')->limit(500)->get();

        return view('expense_claims.index', compact('claims', 'totals', 'status', 'from', 'to', 'openTotal', 'openCount', 'report', 'unpaid', 'bank', 'waiting', 'wq', 'wmenu'));
    }

    public function show(ExpenseClaim $claim)
    {
        abort_unless($this->canSee(), 403);
        $claim->load(['creator', 'approver', 'approvalRecorder', 'payer', 'canceller', 'paidBankAccount', 'proofs']);
        $expenses = $claim->status === 'cancelled'
            ? EmployeeExpense::withTrashed()->with(['lines', 'files', 'paymentChannel', 'employee', 'employer'])->whereIn('id', collect($claim->snapshot['expense_ids'] ?? []))->get()
            : $claim->expenses()->with(['lines', 'files', 'paymentChannel', 'employee', 'employer'])->get();
        $groups = $this->byChannel($expenses);
        $banks = BankAccount::where('is_active', true)->orderBy('bank_name')->get();
        // who may sign an approval on paper: the authorised approvers (2026-11-28)
        $approvers = $claim->status === 'pending' && $this->can('manage-expense-claims')
            ? \App\Models\User::orderBy('name')->get()->filter(fn ($u) => $u->can('approve-expense-claims'))->values()
            : collect();
        $missingSlips = collect($groups)->filter(fn ($g) => $claim->proofs->where('payment_channel_id', $g['channel']?->id)->where('kind', 'slip')->isEmpty())->count();

        return view('expense_claims.show', compact('claim', 'expenses', 'groups', 'banks', 'approvers', 'missingSlips'));
    }

    /** Popup from a selection bar: the selected employees' open expenses, to tick. */
    public function prepare(Request $request)
    {
        abort_unless($this->can('manage-expense-claims'), 403);
        $ids = collect($request->input('employee_ids', []))->map(fn ($v) => (int) $v)->filter()->unique()->take(500);
        $expenses = EmployeeExpense::open()->with(['lines', 'files', 'paymentChannel', 'employee', 'employer'])
            ->whereIn('employee_id', $ids)->orderBy('employee_id')->orderBy('id')->get();
        $without = Employee::withTrashed()->whereIn('id', $ids->diff($expenses->pluck('employee_id')))->get();

        return view('expense_claims.prepare', compact('expenses', 'without'));
    }

    public function store(Request $request)
    {
        abort_unless($this->can('manage-expense-claims'), 403);
        // title is required by the "waiting" tab's own create form (so every claim
        // made there is browsable at a glance) but left optional here — other
        // callers of this endpoint aren't forced to supply one (2026-12-02).
        $data = $request->validate([
            'title' => 'nullable|string|max:255',
            'expense_ids' => 'required|array|min:1|max:2000',
            'expense_ids.*' => 'integer',
            'note' => 'nullable|string|max:2000',
        ], [], ['title' => __('Title')]);

        $claim = DB::transaction(function () use ($data) {
            $expenses = EmployeeExpense::whereIn('id', $data['expense_ids'])->lockForUpdate()->get();
            if ($expenses->count() !== count(array_unique($data['expense_ids']))) {
                throw ValidationException::withMessages(['expense_ids' => __('Some expenses were deleted meanwhile — open the list again.')]);
            }
            if ($expenses->contains(fn ($e) => $e->expense_claim_id !== null)) {
                throw ValidationException::withMessages(['expense_ids' => __('Some expenses are already on another claim — open the list again.')]);
            }
            $claim = ExpenseClaim::create([
                'claim_no' => ExpenseClaim::nextNumber(),
                'title' => isset($data['title']) ? trim($data['title']) : null,
                'status' => 'pending',
                'total' => round((float) $expenses->sum('total'), 2),
                'note' => $data['note'] ?? null,
                'snapshot' => ['expense_ids' => $expenses->pluck('id')->all(), 'totals' => $expenses->pluck('total', 'id')->all()],
                'created_by' => auth()->id(),
            ]);
            EmployeeExpense::whereIn('id', $expenses->pluck('id'))->update(['expense_claim_id' => $claim->id]);

            return $claim;
        });
        ActivityLogHelper::logAction('create', "สร้างใบเบิก {$claim->claim_no} ({$claim->total} บาท)", ExpenseClaim::class, $claim->id, ['total' => (float) $claim->total]);

        return response()->json([
            'success' => true,
            'message' => __('Expense claim :no created — :amount baht.', ['no' => $claim->claim_no, 'amount' => number_format((float) $claim->total, 2)]),
            'url' => route('expense-claims.show', $claim),
        ]);
    }

    /**
     * Approve in the system — an authorised approver only, and never the person
     * who made the claim (maker ≠ checker) (2026-11-28).
     */
    public function approve(ExpenseClaim $claim)
    {
        abort_unless($this->can('approve-expense-claims'), 403);
        $this->expectStatus($claim, ['pending']);
        if ((int) $claim->created_by === (int) auth()->id()) {
            return back()->with('error', __('You made this claim, so you cannot approve it yourself — another authorised approver must, or record an approval signed on paper.'));
        }
        $claim->update([
            'status' => 'approved', 'approved_by' => auth()->id(), 'approved_at' => now(),
            'approval_method' => 'direct', 'approval_signer_name' => null, 'approval_signed_at' => null,
            'approval_doc_path' => null, 'approval_recorded_by' => auth()->id(),
        ]);
        ActivityLogHelper::logAction('approve', "อนุมัติใบเบิก {$claim->claim_no} (อนุมัติในระบบ)", ExpenseClaim::class, $claim->id, ['method' => 'direct']);

        return back()->with('success', __('Expense claim approved.'));
    }

    /**
     * Record an approval signed on paper — a finance officer, with the name of
     * the authorised person who signed, the date and the scanned signed
     * document (required), so it can be checked later (2026-11-28).
     */
    public function approvePaper(Request $request, ExpenseClaim $claim)
    {
        abort_unless($this->can('manage-expense-claims'), 403);
        $this->expectStatus($claim, ['pending']);
        $data = $request->validate([
            'signer_user_id' => 'nullable|integer|exists:users,id',
            'signer_name' => 'nullable|required_without:signer_user_id|string|max:255',
            'signed_at' => 'required|date|before_or_equal:today',
            'document' => 'required|' . UploadLimit::rule('jpg,jpeg,png,webp,pdf'),
        ], [], [
            'signer_name' => __('Signed by'), 'signed_at' => __('Date signed'), 'document' => __('Signed approval document'),
        ]);
        $signer = ! empty($data['signer_user_id']) ? \App\Models\User::find($data['signer_user_id']) : null;
        if ($signer && ! $signer->can('approve-expense-claims')) {
            return back()->with('error', __('That person is not an authorised approver of expense claims.'));
        }
        $path = $request->file('document')->store('expense_claims/' . $claim->id . '/approval', 'local');
        $claim->update([
            'status' => 'approved', 'approved_by' => $signer?->id, 'approved_at' => now(),
            'approval_method' => 'paper',
            'approval_signer_name' => $signer ? \App\Support\Signatory::forUser($signer)->name : trim($data['signer_name']),
            'approval_signed_at' => $data['signed_at'], 'approval_doc_path' => $path,
            'approval_recorded_by' => auth()->id(),
        ]);
        ActivityLogHelper::logAction('approve', "บันทึกการอนุมัติใบเบิก {$claim->claim_no} จากเอกสารที่ลงนามโดย {$claim->approval_signer_name}", ExpenseClaim::class, $claim->id, ['method' => 'paper']);

        return back()->with('success', __('Approval recorded with the signed document.'));
    }

    public function approvalDoc(ExpenseClaim $claim)
    {
        abort_unless($this->canSee(), 403);
        abort_unless($claim->approval_doc_path && Storage::disk('local')->exists($claim->approval_doc_path), 404);

        return Storage::disk('local')->response($claim->approval_doc_path);
    }

    /** Back to "awaiting approval" — the approval no longer covers what is on the claim. */
    private function resetApproval(ExpenseClaim $claim, string $why): void
    {
        if ($claim->approval_doc_path) {
            Storage::disk('local')->delete($claim->approval_doc_path);
        }
        $claim->update([
            'status' => 'pending', 'approved_by' => null, 'approved_at' => null, 'approval_method' => null,
            'approval_signer_name' => null, 'approval_signed_at' => null, 'approval_doc_path' => null, 'approval_recorded_by' => null,
        ]);
        ActivityLogHelper::logAction('unapprove', "ใบเบิก {$claim->claim_no} กลับไปรออนุมัติ: {$why}", ExpenseClaim::class, $claim->id, []);
    }

    public function pay(Request $request, ExpenseClaim $claim)
    {
        abort_unless($this->can('manage-expense-claims'), 403);
        $this->expectStatus($claim, ['approved']);
        $data = $request->validate([
            'paid_at' => 'required|date|before_or_equal:today',
            'bank_account_id' => 'nullable|exists:bank_accounts,id',
            'slip' => 'nullable|' . UploadLimit::rule('jpg,jpeg,png,webp,pdf'),
            'paid_note' => 'nullable|string|max:1000',
        ]);

        // paid = the money went to every payee: a slip for each payment channel first (2026-11-28)
        $missing = $claim->expenses()->with('paymentChannel')->get()->groupBy(fn ($e) => $e->payment_channel_id ?: 0)
            ->filter(fn ($g, $ch) => ! $claim->proofs()->where('kind', 'slip')->where('payment_channel_id', $ch ?: null)->exists());
        if ($missing->isNotEmpty()) {
            $names = $missing->map(fn ($g, $ch) => $ch ? $g->first()->paymentChannel?->summary() : __('Payment channel not specified yet'))->implode(' · ');
            return back()->with('error', __('Attach the transfer slip of every payment channel first: :list', ['list' => $names]));
        }

        $slip = $request->hasFile('slip') ? $request->file('slip')->store('expense_claims/' . $claim->id, 'local') : null;
        try {
            DB::transaction(function () use ($claim, $data, $slip) {
                $claim->update([
                    'status' => 'paid', 'paid_at' => $data['paid_at'], 'paid_bank_account_id' => $data['bank_account_id'] ?? null,
                    'paid_slip_path' => $slip, 'paid_note' => $data['paid_note'] ?? null, 'paid_by' => auth()->id(),
                ]);
                // money out of the company account → the books (same 05:00 lock as every entry)
                if (! empty($data['bank_account_id'])) {
                    app(LedgerService::class)->createEntry([
                        'entry_date' => $data['paid_at'],
                        'type' => 'expense',
                        'bank_account_id' => $data['bank_account_id'],
                        'category_id' => ExpenseCategory::firstOrCreate(['code' => 'EMPLOYEE_WORK_EXPENSE'], ['name' => __('Employee work expenses (claims)'), 'is_active' => true])->id,
                        'category_type' => 'expense',
                        'gross_amount' => (float) $claim->total,
                        'description' => __('Expense claim :no', ['no' => $claim->claim_no]),
                        'source_type' => ExpenseClaim::class,
                        'source_id' => $claim->id,
                    ]);
                }
            });
        } catch (\Throwable $e) {
            if ($slip) {
                Storage::disk('local')->delete($slip);
            }
            throw $e;
        }
        ActivityLogHelper::logAction('pay', "จ่ายใบเบิก {$claim->claim_no} ({$claim->total} บาท)", ExpenseClaim::class, $claim->id, []);

        return back()->with('success', __('Payment recorded.'));
    }

    /** Back to "approved": the book entry is reversed (refused for a closed day). */
    public function unpay(ExpenseClaim $claim)
    {
        abort_unless($this->can('manage-expense-claims'), 403);
        $this->expectStatus($claim, ['paid']);
        DB::transaction(function () use ($claim) {
            if ($entry = $claim->ledgerEntry()->first()) {
                app(LedgerService::class)->deleteEntry($entry);
            }
            if ($claim->paid_slip_path) {
                Storage::disk('local')->delete($claim->paid_slip_path);
            }
            $claim->update(['status' => 'approved', 'paid_at' => null, 'paid_bank_account_id' => null, 'paid_slip_path' => null, 'paid_note' => null, 'paid_by' => null]);
        });
        ActivityLogHelper::logAction('unpay', "ยกเลิกการจ่ายใบเบิก {$claim->claim_no}", ExpenseClaim::class, $claim->id, []);

        return back()->with('success', __('Payment undone — the claim is approved and unpaid again.'));
    }

    /** Not paid yet → cancelled; its expenses are open again (can go on another claim). */
    public function cancel(Request $request, ExpenseClaim $claim)
    {
        abort_unless($this->can('manage-expense-claims'), 403);
        $this->expectStatus($claim, ['pending', 'approved']);
        $data = $request->validate(['cancel_reason' => 'nullable|string|max:1000']);
        DB::transaction(function () use ($claim, $data) {
            EmployeeExpense::where('expense_claim_id', $claim->id)->update(['expense_claim_id' => null]);
            $claim->update(['status' => 'cancelled', 'cancelled_by' => auth()->id(), 'cancelled_at' => now(), 'cancel_reason' => $data['cancel_reason'] ?? null]);
        });
        ActivityLogHelper::logAction('cancel', "ยกเลิกใบเบิก {$claim->claim_no}", ExpenseClaim::class, $claim->id, []);

        return back()->with('success', __('Expense claim cancelled — its expenses can be claimed again.'));
    }

    public function slip(ExpenseClaim $claim)
    {
        abort_unless($this->canSee(), 403);
        abort_unless($claim->paid_slip_path && Storage::disk('local')->exists($claim->paid_slip_path), 404);

        return Storage::disk('local')->response($claim->paid_slip_path);
    }

    /**
     * Fill in (or change) the payment channel of a part of the claim — the part
     * with no channel (channel = 0: one channel for all of them) or a channel
     * still "not specified" / to correct. Until the claim is paid (2026-11-28).
     * A group's channel is the group's: its other members get it too.
     */
    public function channelUpdate(Request $request, ExpenseClaim $claim)
    {
        abort_unless($this->can('manage-expense-claims'), 403);
        $this->expectStatus($claim, ['pending', 'approved']);
        $data = $request->validate([
            'channel' => 'required|integer|min:0',
            'channel_kind' => 'required|in:qr,bank,other',
            'payee_name' => 'nullable|string|max:255',
            'bank_name' => 'nullable|string|max:255',
            'account_number' => 'nullable|string|max:60',
            'channel_note' => 'nullable|string|max:1000',
            'files' => 'nullable|array|max:50',
            'files.*' => UploadLimit::rule(),
            'remove_files' => 'nullable|array',
        ]);
        $chId = (int) $data['channel'] ?: null;
        $expenses = $claim->expenses()->where('payment_channel_id', $chId)->get();
        if ($expenses->isEmpty()) {
            return back()->with('error', __('This payment channel is not on this claim.'));
        }
        $keepFiles = $chId ? count(\App\Models\PaymentChannel::find($chId)?->files ?? []) - count((array) ($data['remove_files'] ?? [])) : 0;
        if (! $request->hasFile('files') && $keepFiles <= 0 && blank($data['account_number'] ?? null)) {
            return back()->with('error', __('Attach the QR code or type the account number.'));
        }

        DB::transaction(function () use ($request, $data, $chId, $expenses, $claim) {
            $channel = $chId
                ? \App\Models\PaymentChannel::findOrFail($chId)
                : \App\Models\PaymentChannel::create(['kind' => $data['channel_kind'], 'is_shared' => $expenses->pluck('employee_id')->unique()->count() > 1, 'created_by' => auth()->id()]);
            $remove = array_map('intval', (array) ($data['remove_files'] ?? []));
            $files = [];
            foreach ($channel->files ?? [] as $i => $f) {
                if (in_array($i, $remove, true)) {
                    Storage::disk('local')->delete($f['path']);
                } else {
                    $files[] = $f;
                }
            }
            foreach ((array) $request->file('files', []) as $f) {
                $files[] = ['path' => $f->store('payment_channels/' . $channel->id, 'local'), 'name' => $f->getClientOriginalName(), 'mime' => $f->getMimeType(), 'size' => $f->getSize()];
            }
            $channel->fill([
                'kind' => $data['channel_kind'], 'payee_name' => $data['payee_name'] ?? null, 'bank_name' => $data['bank_name'] ?? null,
                'account_number' => $data['account_number'] ?? null, 'note' => $data['channel_note'] ?? null, 'files' => $files ?: null,
            ])->save();
            if (! $chId) {
                EmployeeExpense::whereIn('id', $expenses->pluck('id'))->update(['payment_channel_id' => $channel->id]);
                // proofs already attached to the "no channel" part follow it
                $claim->proofs()->whereNull('payment_channel_id')->update(['payment_channel_id' => $channel->id]);
            }
        });
        ActivityLogHelper::logAction('channel', "ระบุช่องทางชำระเงินในใบเบิก {$claim->claim_no}", ExpenseClaim::class, $claim->id, []);
        // who gets the money changed after approval: the approval must be given again
        if ($claim->status === 'approved') {
            $this->resetApproval($claim, 'เปลี่ยนช่องทางชำระเงินหลังอนุมัติ');

            return back()->with('success', __('Payment channel saved. It changed after approval, so the claim is back to awaiting approval.'));
        }

        return back()->with('success', __('Payment channel saved.'));
    }

    /**
     * Proof of payment for one payment channel of the claim (0 = expenses with
     * no channel): kind slip (transfer slip) or receipt (from the payee's
     * system). Once the claim is approved or paid (2026-11-28).
     */
    public function proofStore(Request $request, ExpenseClaim $claim)
    {
        abort_unless($this->can('manage-expense-claims'), 403);
        $this->expectStatus($claim, ['approved', 'paid']);
        $data = $request->validate([
            'channel' => 'required|integer|min:0',
            'kind' => 'required|in:slip,receipt',
            'files' => 'required|array|min:1|max:100',
            'files.*' => UploadLimit::rule(),
        ]);
        $channel = (int) $data['channel'] ?: null;
        if (! $claim->expenses()->where('payment_channel_id', $channel)->exists()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => __('This payment channel is not on this claim.')], 422);
            }

            return back()->with('error', __('This payment channel is not on this claim.'));
        }
        $made = [];
        foreach ($request->file('files') as $f) {
            $made[] = $claim->proofs()->create([
                'payment_channel_id' => $channel,
                'kind' => $data['kind'],
                'path' => $f->store('expense_claims/' . $claim->id . '/proofs', 'local'),
                'original_name' => $f->getClientOriginalName(),
                'mime' => $f->getMimeType(),
                'size' => $f->getSize(),
                'created_by' => auth()->id(),
            ]);
        }
        ActivityLogHelper::logAction('proof', "แนบหลักฐานการชำระใบเบิก {$claim->claim_no} ({$data['kind']})", ExpenseClaim::class, $claim->id, []);

        // the attach box sends one file per request and adds it in place (2026-11-28)
        if ($request->expectsJson()) {
            return response()->json(['files' => collect($made)->map(fn ($p) => self::proofJson($p))->all()]);
        }

        return back()->with('success', __('Proof of payment attached.'));
    }

    /** What the attach box needs to show a file. */
    public static function proofJson(\App\Models\ExpenseClaimProof $p): array
    {
        return [
            'id' => $p->id,
            'name' => $p->original_name ?: basename($p->path),
            'url' => route('expense-claims.proofs.file', $p),
            'delete_url' => route('expense-claims.proofs.destroy', $p),
            'is_image' => $p->isImage(),
            'size' => (int) $p->size,
        ];
    }

    public function proofDestroy(Request $request, \App\Models\ExpenseClaimProof $proof)
    {
        abort_unless($this->can('manage-expense-claims'), 403);
        $claim = $proof->claim;
        Storage::disk('local')->delete($proof->path);
        $proof->delete();
        if ($claim) {
            ActivityLogHelper::logAction('proof', "ลบหลักฐานการชำระใบเบิก {$claim->claim_no} ({$proof->kind}: {$proof->original_name})", ExpenseClaim::class, $claim->id, []);
        }
        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', __('File removed.'));
    }

    public function proofFile(\App\Models\ExpenseClaimProof $proof)
    {
        abort_unless($this->canSee(), 403);
        abort_unless(Storage::disk('local')->exists($proof->path), 404);

        return Storage::disk('local')->response($proof->path, $proof->original_name ?: basename($proof->path));
    }

    /** One PDF (everything) or a ZIP with one PDF per person. */
    /**
     * PDF / ZIP of a claim — made in the background and handed out by the
     * Download Center, like the employee downloads (2026-11-28): a claim with
     * many slips and photos can't time out or run the request out of memory.
     */
    public function pdf(Request $request, ExpenseClaim $claim)
    {
        abort_unless($this->canSee(), 403);
        $mode = $request->input('mode') === 'per_person' ? 'per_person' : 'single';
        // what to put in (2026-11-30): sent with the ticks of the "documents in the PDF"
        // window (parts_set marks it was used — nothing ticked = the summary only);
        // without it, everything as before
        $parts = $request->boolean('parts_set')
            ? array_values(array_intersect((array) $request->input('parts', []), array_keys(ExpenseClaimPdfService::PARTS)))
            : null;
        $task = DownloadTask::create([
            'user_id' => auth()->id(),
            'type' => $mode === 'per_person' ? 'expense_claim_zip' : 'expense_claim_pdf',
            'status' => 'pending',
        ]);
        ProcessExpenseClaimPdf::dispatchAfterResponse($task->id, $claim->id, $mode, $parts);
        ActivityLogHelper::logAction('download', "สร้างเอกสารใบเบิก {$claim->claim_no} ({$mode})", ExpenseClaim::class, $claim->id, ['task' => $task->id, 'parts' => $parts ?? 'all']);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'task_id' => $task->id, 'message' => __('Preparing the document — it downloads by itself when ready (Download Center).')]);
        }

        return back()->with('success', __('Preparing the document — it downloads by itself when ready (Download Center).'));
    }

    /**
     * Expenses grouped by who gets the money: [channel|null, expenses, total]
     * — a shared QR / account appears once with everyone paid through it.
     */
    private function byChannel($expenses): array
    {
        return ExpenseClaimPdfService::groupByChannel($expenses);
    }

    private function expectStatus(ExpenseClaim $claim, array $allowed): void
    {
        if (! in_array($claim->status, $allowed, true)) {
            abort(back()->with('error', __('This claim is :status — that is not possible now.', ['status' => $claim->statusLabel()])));
        }
    }

    // ── export (2026-12-02): PDF / Excel of the claims list, same filters as the "claims" tab ──

    /** [from, to] as Carbon — defaults to the current month so the export always has a bound. */
    private function claimDateRange(Request $request): array
    {
        try {
            $from = $request->filled('from') ? Carbon::parse($request->input('from'))->startOfDay() : now()->startOfMonth();
        } catch (\Throwable $e) {
            $from = now()->startOfMonth();
        }
        try {
            $to = $request->filled('to') ? Carbon::parse($request->input('to'))->endOfDay() : now()->endOfDay();
        } catch (\Throwable $e) {
            $to = now()->endOfDay();
        }
        if ($to->lt($from)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [$from, $to];
    }

    /** Same status / search / date-range filters the "claims" tab and its exports share. */
    private function filteredClaims(Request $request)
    {
        $status = $request->input('status');
        $q = trim((string) $request->input('q'));
        [$from, $to] = $this->claimDateRange($request);

        return ExpenseClaim::query()
            ->when(in_array($status, ExpenseClaim::STATUSES, true), fn ($qr) => $qr->where('status', $status))
            ->when($q !== '', fn ($qr) => $qr->where(fn ($qr) => $qr->where('claim_no', 'like', "%{$q}%")->orWhere('title', 'like', "%{$q}%")))
            ->when($request->filled('from') || $request->filled('to'), fn ($qr) => $qr->whereBetween('created_at', [$from, $to]));
    }

    /** label => ['n' => ..., 'total' => ...], oldest first — day / week / month subtotals of a claim list. */
    private function groupClaimTotals($claims, string $by): array
    {
        $keyFor = match ($by) {
            'week' => fn (Carbon $d) => $d->copy()->startOfWeek(Carbon::MONDAY)->toDateString(),
            'month' => fn (Carbon $d) => $d->format('Y-m'),
            default => fn (Carbon $d) => $d->toDateString(),
        };
        $labelFor = match ($by) {
            'week' => fn (string $k) => Carbon::parse($k)->format('d/m/Y') . ' – ' . Carbon::parse($k)->endOfWeek(Carbon::SUNDAY)->format('d/m/Y'),
            'month' => fn (string $k) => Carbon::parse($k . '-01')->translatedFormat('F Y'),
            default => fn (string $k) => Carbon::parse($k)->format('d/m/Y'),
        };

        return $claims->groupBy(fn (ExpenseClaim $c) => $keyFor($c->created_at))
            ->sortKeys()->map(fn ($g, $k) => ['label' => $labelFor($k), 'n' => $g->count(), 'total' => round((float) $g->sum('total'), 2)])
            ->values()->all();
    }

    public function exportPdf(Request $request, ExpenseClaimListPdfService $pdfService)
    {
        abort_unless($this->canSee(), 403);
        [$from, $to] = $this->claimDateRange($request);
        $claims = $this->filteredClaims($request)->orderBy('created_at')->get();
        $binary = $pdfService->generate($from, $to, $request->input('status'), $claims, [
            'day' => $this->groupClaimTotals($claims, 'day'),
            'week' => $this->groupClaimTotals($claims, 'week'),
            'month' => $this->groupClaimTotals($claims, 'month'),
        ]);
        ActivityLogHelper::logAction('download', 'ส่งออกรายการใบเบิกเป็น PDF', ExpenseClaim::class, null, ['from' => $from->toDateString(), 'to' => $to->toDateString()]);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="expense-claims_' . $from->format('Ymd') . '_' . $to->format('Ymd') . '.pdf"',
        ]);
    }

    public function exportExcel(Request $request)
    {
        abort_unless($this->canSee(), 403);
        [$from, $to] = $this->claimDateRange($request);
        $claims = $this->filteredClaims($request)->orderBy('created_at')->get();

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('รายการใบเบิก');
        $amber = 'D97706';

        $sheet->setCellValue('A1', 'รายการใบเบิกค่าใช้จ่าย');
        $sheet->mergeCells('A1:G1')->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValue('A2', 'ช่วงวันที่: ' . $from->format('d/m/Y') . ' – ' . $to->format('d/m/Y')
            . ($request->filled('status') && in_array($request->input('status'), ExpenseClaim::STATUSES, true) ? ' · สถานะ: ' . (new ExpenseClaim(['status' => $request->input('status')]))->statusLabel() : ''));
        $sheet->mergeCells('A2:G2');
        $row = 4;

        $headers = ['เลขที่', 'ชื่อเรื่อง', 'วันที่สร้าง', 'สถานะ', 'วันที่อนุมัติ', 'วันที่จ่าย', 'ยอดเงิน'];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G'];
        foreach ($headers as $i => $h) {
            $sheet->setCellValue($cols[$i] . $row, $h);
        }
        $sheet->getStyle('A' . $row . ':G' . $row)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle('A' . $row . ':G' . $row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($amber);
        $row++;
        $firstDataRow = $row;
        foreach ($claims as $c) {
            $sheet->setCellValue('A' . $row, $c->claim_no);
            $sheet->setCellValue('B' . $row, $c->title ?: '-');
            $sheet->setCellValue('C' . $row, $c->created_at->format('d/m/Y'));
            $sheet->setCellValue('D' . $row, $c->statusLabel());
            $sheet->setCellValue('E' . $row, $c->approved_at?->format('d/m/Y') ?: '-');
            $sheet->setCellValue('F' . $row, $c->paid_at?->format('d/m/Y') ?: '-');
            $sheet->setCellValue('G' . $row, (float) $c->total);
            $row++;
        }
        if ($row > $firstDataRow) {
            $sheet->getStyle('G' . $firstDataRow . ':G' . ($row - 1))->getNumberFormat()->setFormatCode('#,##0.00');
        }
        $sheet->setCellValue('A' . $row, 'รวม ' . $claims->count() . ' รายการ');
        $sheet->mergeCells('A' . $row . ':F' . $row);
        $sheet->setCellValue('G' . $row, (float) $claims->sum('total'));
        $sheet->getStyle('A' . $row . ':G' . $row)->getFont()->setBold(true);
        $sheet->getStyle('G' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
        $row += 2;

        foreach (['day' => 'สรุปรายวัน', 'week' => 'สรุปรายสัปดาห์', 'month' => 'สรุปรายเดือน'] as $by => $title) {
            $groups = $this->groupClaimTotals($claims, $by);
            $sheet->setCellValue('A' . $row, $title);
            $sheet->getStyle('A' . $row)->getFont()->setBold(true)->setSize(12);
            $row++;
            $sheet->setCellValue('A' . $row, 'ช่วง');
            $sheet->setCellValue('B' . $row, 'จำนวนใบเบิก');
            $sheet->setCellValue('C' . $row, 'ยอดรวม');
            $sheet->getStyle('A' . $row . ':C' . $row)->getFont()->setBold(true);
            $row++;
            foreach ($groups as $g) {
                $sheet->setCellValue('A' . $row, $g['label']);
                $sheet->setCellValue('B' . $row, $g['n']);
                $sheet->setCellValue('C' . $row, $g['total']);
                $sheet->getStyle('C' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
                $row++;
            }
            if (! $groups) {
                $sheet->setCellValue('A' . $row, '— ไม่มีข้อมูลในช่วงนี้ —');
                $row++;
            }
            $row++;
        }

        foreach ($cols as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        ActivityLogHelper::logAction('download', 'ส่งออกรายการใบเบิกเป็น Excel', ExpenseClaim::class, null, ['from' => $from->toDateString(), 'to' => $to->toDateString()]);
        $filename = 'expense-claims_' . $from->format('Ymd') . '_' . $to->format('Ymd') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
