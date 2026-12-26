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
use PhpOffice\PhpSpreadsheet\Style\Border;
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

        // "Back to expense claims" on a claim returns to this list as it was — kept here,
        // not taken from the previous URL: after recording a payment the previous URL is
        // the claim itself, so the button went nowhere (2026-12-04)
        session(['expense_claims.list_url' => $request->fullUrl()]);

        // expenses recorded on job cards, not on a claim yet — claim them from here (2026-11-28)
        $wq = trim((string) $request->input('wq'));
        $wmenu = $request->input('wmenu');
        // shortcuts from a job card / a menu's selection (2026-12-04): only these
        // employees / this group / these expenses — shown ticked, ready to claim
        $wemp = array_values(array_filter(array_map('intval', (array) $request->input('wemp', []))));
        $wgroup = (int) $request->input('wgroup');
        $wexp = array_values(array_filter(array_map('intval', (array) $request->input('wexp', []))));
        $shortcut = $wemp || $wgroup || $wexp;
        $waiting = EmployeeExpense::open()->with(['lines', 'files', 'paymentChannel', 'employee', 'employer', 'creator'])
            ->when($wemp, fn ($q) => $q->whereIn('employee_id', $wemp))
            ->when($wgroup, fn ($q) => $q->where('payment_channel_id', $wgroup)->where('in_group', true))
            ->when($wexp, fn ($q) => $q->whereIn('id', $wexp))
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

        // what the shortcut points at, said in words on the page — incl. people with nothing waiting
        $shortcutInfo = null;
        if ($shortcut) {
            $shortcutInfo = [
                'group' => $wgroup ?: null,
                'without' => $wemp ? Employee::withTrashed()->whereIn('id', array_diff($wemp, $waiting->pluck('employee_id')->all()))->get() : collect(),
            ];
        }

        return view('expense_claims.index', compact('claims', 'totals', 'status', 'from', 'to', 'openTotal', 'openCount', 'report', 'unpaid', 'bank', 'waiting', 'wq', 'wmenu', 'shortcut', 'shortcutInfo'));
    }

    public function show(ExpenseClaim $claim)
    {
        abort_unless($this->canSee(), 403);
        $claim->load(['creator', 'approver', 'approvalRecorder', 'payer', 'canceller', 'financeDoneBy', 'returnedBy', 'resubmittedBy', 'paidBankAccount', 'proofs']);
        $expenses = $claim->status === 'cancelled'
            ? EmployeeExpense::withTrashed()->with(['lines', 'files', 'paymentChannel', 'employee', 'employer'])->whereIn('id', collect($claim->snapshot['expense_ids'] ?? []))->get()
            : $claim->expenses()->with(['lines', 'files', 'paymentChannel', 'employee', 'employer'])->get();
        $groups = $this->byChannel($expenses);
        $banks = BankAccount::where('is_active', true)->orderBy('bank_name')->get();
        // who may sign an approval on paper: the authorised approvers (2026-11-28)
        $approvers = $claim->status === 'pending' && $this->can('manage-expense-claims')
            ? \App\Models\User::orderBy('name')->get()->filter(fn ($u) => $u->can('approve-expense-claims'))->values()
            : collect();
        // one combined slip for the whole claim is enough; otherwise one per payment channel (2026-12-23)
        $missingSlips = $claim->combinedProofs()->where('kind', 'slip')->isNotEmpty() ? 0
            : collect($groups)->filter(fn ($g) => $claim->channelProofs($g['channel']?->id)->where('kind', 'slip')->isEmpty())->count();

        // each person's job card: request / RA number to copy, the card's steps to tick here (2026-12-23)
        $workCards = $claim->status === 'cancelled' ? [] : $expenses->mapWithKeys(fn ($e) => [$e->id => \App\Services\Expenses\ClaimWorkCard::for($e)])->all();
        $canTick = (bool) auth()->user()?->can('update-progress-steps');

        return view('expense_claims.show', compact('claim', 'expenses', 'groups', 'banks', 'approvers', 'missingSlips', 'workCards', 'canTick'));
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
        // through the approval rules (how many approvers — set by Super Admin, default 1) (2026-12-21)
        try {
            $msg = \App\Services\Approvals\ClaimReview::approveAll($claim, auth()->user());   // = everybody passes (2026-12-23)
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', $msg);
    }

    /**
     * Record an approval signed on paper — a finance officer, with the name of
     * the authorised person who signed, the date and, optionally, the scanned
     * signed document as evidence (made optional 2026-12-04; was required
     * 2026-11-28).
     */
    public function approvePaper(Request $request, ExpenseClaim $claim)
    {
        abort_unless($this->can('manage-expense-claims'), 403);
        $this->expectStatus($claim, ['pending']);
        $data = $request->validate([
            'signer_user_id' => 'nullable|integer|exists:users,id',
            'signer_name' => 'nullable|required_without:signer_user_id|string|max:255',
            'signed_at' => 'required|date|before_or_equal:today',
            'document' => ['nullable', ...explode('|', UploadLimit::rule('jpg,jpeg,png,webp,pdf')), UploadLimit::readable()],
        ], [], [
            'signer_name' => __('Signed by'), 'signed_at' => __('Date signed'), 'document' => __('Signed approval document'),
        ]);
        $signer = ! empty($data['signer_user_id']) ? \App\Models\User::find($data['signer_user_id']) : null;
        if ($signer && ! $signer->can('approve-expense-claims')) {
            return back()->with('error', __('That person is not an authorised approver of expense claims.'));
        }
        $path = $request->hasFile('document')
            ? $request->file('document')->store('expense_claims/' . $claim->id . '/approval', 'local')
            : null;
        try {
            $msg = \App\Services\Approvals\ExpenseClaimApprovals::vote($claim, $signer, 'paper', [
                'signer_name' => $signer ? \App\Support\Signatory::forUser($signer)->name : trim($data['signer_name']),
                'signed_at' => $data['signed_at'], 'doc_path' => $path, 'recorded_by' => auth()->id(),
            ]);
        } catch (ValidationException $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }

            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        return back()->with('success', $msg);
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
            'finance_notice_at' => null, 'finance_notice_reason' => null, 'finance_done_at' => null, 'finance_done_by' => null,   // ออกจากกล่องบัญชีด้วย
        ]);
        \App\Services\Approvals\FinanceFollowUp::forget();
        \App\Services\Approvals\ApprovalInbox::clearVotes('expense_claim', $claim->id);
        \App\Services\Approvals\ApprovalInbox::forget();
        ActivityLogHelper::logAction('unapprove', "ใบเบิก {$claim->claim_no} กลับไปรออนุมัติ: {$why}", ExpenseClaim::class, $claim->id, []);
    }

    public function pay(Request $request, ExpenseClaim $claim)
    {
        abort_unless($this->can('manage-expense-claims'), 403);
        $this->expectStatus($claim, ['approved']);
        $data = $request->validate([
            'paid_at' => 'required|date|before_or_equal:today',
            'bank_account_id' => 'nullable|exists:bank_accounts,id',
            'slip' => ['nullable', ...explode('|', UploadLimit::rule('jpg,jpeg,png,webp,pdf')), UploadLimit::readable()],
            'paid_note' => 'nullable|string|max:1000',
        ]);

        // paid = the money went to every payee: a slip for each payment channel first (2026-11-28)
        // 2026-12-23: or the slips attached together for the whole claim (combined)
        $combinedSlip = $claim->proofs()->where('combined', true)->where('kind', 'slip')->exists();
        $missing = $combinedSlip ? collect() : $claim->expenses()->with('paymentChannel')->get()->groupBy(fn ($e) => $e->payment_channel_id ?: 0)
            ->filter(fn ($g, $ch) => ! $claim->proofs()->where('combined', false)->where('kind', 'slip')->where('payment_channel_id', $ch ?: null)->exists());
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
        // จ่ายเองโดยคนนอกฝ่ายบัญชี (เช่น ผู้มีอำนาจอนุมัติ) → แจ้งฝ่ายบัญชี (2026-12-23)
        \App\Services\Approvals\FinanceFollowUp::notify($claim->fresh(), auth()->user(), 'paid');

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
        $claim->update(['review_returned_at' => null, 'review_returned_by' => null]);
        DB::transaction(function () use ($claim, $data) {
            EmployeeExpense::where('expense_claim_id', $claim->id)->update(['expense_claim_id' => null, 'review_status' => null, 'review_note' => null, 'reviewed_by' => null, 'reviewed_at' => null]);
            $claim->update(['status' => 'cancelled', 'cancelled_by' => auth()->id(), 'cancelled_at' => now(), 'cancel_reason' => $data['cancel_reason'] ?? null]);
        });
        ActivityLogHelper::logAction('cancel', "ยกเลิกใบเบิก {$claim->claim_no}", ExpenseClaim::class, $claim->id, []);

        return back()->with('success', __('Expense claim cancelled — its expenses can be claimed again.'));
    }

    /**
     * One person off a multi-person claim: their expense goes open again, the
     * claim's total is recalculated. Last person left → same as cancel(). An
     * already-approved claim goes back to pending since the amount changed (2026-12-04).
     */
    public function removeExpense(Request $request, ExpenseClaim $claim, EmployeeExpense $expense)
    {
        abort_unless($this->can('manage-expense-claims'), 403);
        $this->expectStatus($claim, ['pending', 'approved']);
        if ((int) $expense->expense_claim_id !== (int) $claim->id) {
            abort(404);
        }
        $wasApproved = $claim->status === 'approved';
        $employeeName = $expense->employee ? ($expense->employee->employeeNameTh ?: $expense->employee->employeeNameEn) : ('#' . $expense->employee_id);
        DB::transaction(function () use ($claim, $expense) {
            $expense->update(['expense_claim_id' => null, 'review_status' => null, 'review_note' => null, 'reviewed_by' => null, 'reviewed_at' => null]);
            $remaining = $claim->expenses()->get();
            if ($remaining->isEmpty()) {
                $claim->update(['status' => 'cancelled', 'cancelled_by' => auth()->id(), 'cancelled_at' => now(), 'cancel_reason' => __('Last employee removed from the claim.')]);
                return;
            }
            $claim->update(['total' => round((float) $remaining->sum('total'), 2)]);
        });
        $claim->refresh();
        \App\Services\Approvals\ClaimReview::sync($claim);   // nobody left to fix → back to the reviewers (2026-12-23)
        if ($wasApproved && $claim->status === 'approved') {
            $this->resetApproval($claim, __('An employee was removed from the claim — the amount changed.'));
        }
        ActivityLogHelper::logAction('edit', "เอา {$employeeName} ออกจากใบเบิก {$claim->claim_no}", ExpenseClaim::class, $claim->id, ['expense_id' => $expense->id]);

        return back()->with('success', __('Removed from the claim — this expense can be claimed again.'));
    }

    /** The title can be set once at creation and edited any time after, right on this page (2026-12-04). */
    public function updateTitle(Request $request, ExpenseClaim $claim)
    {
        abort_unless($this->can('manage-expense-claims'), 403);
        $data = $request->validate(['title' => 'nullable|string|max:255']);
        $claim->update(['title' => $data['title'] !== null ? trim($data['title']) : null]);
        ActivityLogHelper::logAction('edit', "แก้ไขชื่อเรื่องใบเบิก {$claim->claim_no}", ExpenseClaim::class, $claim->id, []);

        return back()->with('success', __('Title updated.'));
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
            'files.*' => [...explode('|', UploadLimit::rule()), UploadLimit::readable()],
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
                $claim->proofs()->whereNull('payment_channel_id')->where('combined', false)->update(['payment_channel_id' => $channel->id]);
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
            'channel' => 'nullable|integer|min:0',
            'combined' => 'nullable|boolean',   // the whole claim, in one place (2026-12-23)
            'kind' => 'required|in:slip,receipt',
            'files' => 'required|array|min:1|max:100',
            'files.*' => [...explode('|', UploadLimit::rule()), UploadLimit::readable()],
        ], UploadLimit::messages('files.*'));
        $combined = (bool) ($data['combined'] ?? false);
        $channel = $combined ? null : ((int) ($data['channel'] ?? 0) ?: null);
        if (! $combined && ! $claim->expenses()->where('payment_channel_id', $channel)->exists()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => __('This payment channel is not on this claim.')], 422);
            }

            return back()->with('error', __('This payment channel is not on this claim.'));
        }
        $made = [];
        foreach ($request->file('files') as $f) {
            $made[] = $claim->proofs()->create([
                'payment_channel_id' => $channel,
                'combined' => $combined,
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
        // the Export popup's own tick-boxes (2026-12-04) — separate from the single-select
        // "status" dropdown above, which only drives what the on-screen table shows.
        $statuses = $this->selectedStatuses($request);
        $q = trim((string) $request->input('q'));
        [$from, $to] = $this->claimDateRange($request);

        return ExpenseClaim::query()
            ->when(in_array($status, ExpenseClaim::STATUSES, true), fn ($qr) => $qr->where('status', $status))
            ->when($statuses !== [], fn ($qr) => $qr->whereIn('status', $statuses))
            ->when($q !== '', fn ($qr) => $qr->where(fn ($qr) => $qr->where('claim_no', 'like', "%{$q}%")->orWhere('title', 'like', "%{$q}%")))
            ->when($request->filled('from') || $request->filled('to'), fn ($qr) => $qr->whereBetween('created_at', [$from, $to]));
    }

    /** The Export popup's ticked statuses, valid ones only — [] means "everything" (2026-12-04). */
    private function selectedStatuses(Request $request): array
    {
        return array_values(array_intersect((array) $request->input('statuses', []), ExpenseClaim::STATUSES));
    }

    /** What to print on the export's header: "All statuses" or the ticked ones, comma-joined. */
    private function exportStatusLabel(Request $request): string
    {
        $statuses = $this->selectedStatuses($request);
        if ($statuses === [] && in_array($request->input('status'), ExpenseClaim::STATUSES, true)) {
            $statuses = [$request->input('status')];
        }
        if ($statuses === [] || count($statuses) === count(ExpenseClaim::STATUSES)) {
            return __('All statuses');
        }

        return collect($statuses)->map(fn ($s) => (new ExpenseClaim(['status' => $s]))->statusLabel())->implode(', ');
    }

    /** Light fill + dark text matching the status badge colour used on screen (statusColor()). */
    private function statusFillRgb(string $bsColor): array
    {
        return match ($bsColor) {
            'warning' => ['fill' => 'FFF3CD', 'text' => '856404'],
            'info' => ['fill' => 'D1ECF1', 'text' => '0C5460'],
            'success' => ['fill' => 'D4EDDA', 'text' => '155724'],
            default => ['fill' => 'E2E3E5', 'text' => '383D41'],
        };
    }

    /**
     * label => ['n' => ..., 'total' => ...], oldest first — day / week / month / year
     * subtotals of a claim list, grouped by whichever date field is accurate for what's
     * being summarised (created_at for "made", approved_at for "approved", paid_at for
     * "paid" — see statusBreakdownGroups()) (2026-12-04).
     */
    private function groupClaimTotals($claims, string $by, string $dateField = 'created_at'): array
    {
        $keyFor = match ($by) {
            'week' => fn (Carbon $d) => $d->copy()->startOfWeek(Carbon::MONDAY)->toDateString(),
            'month' => fn (Carbon $d) => $d->format('Y-m'),
            'year' => fn (Carbon $d) => $d->format('Y'),
            default => fn (Carbon $d) => $d->toDateString(),
        };
        $labelFor = match ($by) {
            'week' => fn (string $k) => Carbon::parse($k)->format('d/m/Y') . ' – ' . Carbon::parse($k)->endOfWeek(Carbon::SUNDAY)->format('d/m/Y'),
            'month' => fn (string $k) => Carbon::parse($k . '-01')->translatedFormat('F Y'),
            'year' => fn (string $k) => $k,
            default => fn (string $k) => Carbon::parse($k)->format('d/m/Y'),
        };

        return $claims->filter(fn (ExpenseClaim $c) => $c->{$dateField} !== null)
            ->groupBy(fn (ExpenseClaim $c) => $keyFor($c->{$dateField}))
            ->sortKeys()->map(fn ($g, $k) => ['label' => $labelFor($k), 'n' => $g->count(), 'total' => round((float) $g->sum('total'), 2)])
            ->values()->all();
    }

    /**
     * The same claim list split 3 ways, each on the date that's actually meaningful for
     * it — mirrors ExpenseClaimReport::flows()'s made/approved/paid date attribution, so
     * the export's numbers match what the on-page period report already shows (2026-12-04).
     * Blending everything under created_at (the old behaviour) made a paid claim's amount
     * show up under the month it was first drafted, not the month it was actually paid.
     */
    private function statusBreakdownGroups($claims, string $by): array
    {
        return [
            'made' => $this->groupClaimTotals($claims->where('status', '!=', 'cancelled'), $by, 'created_at'),
            'approved' => $this->groupClaimTotals($claims->whereNotNull('approved_at')->where('status', '!=', 'cancelled'), $by, 'approved_at'),
            'paid' => $this->groupClaimTotals($claims->where('status', 'paid'), $by, 'paid_at'),
        ];
    }

    /** day|week|month|year — the export's chosen summary granularity, day if unset/invalid. */
    private function exportPeriod(Request $request): string
    {
        $period = (string) $request->input('period', 'day');

        return in_array($period, ['day', 'week', 'month', 'year'], true) ? $period : 'day';
    }

    public function exportPdf(Request $request, ExpenseClaimListPdfService $pdfService)
    {
        abort_unless($this->canSee(), 403);
        [$from, $to] = $this->claimDateRange($request);
        $claims = $this->filteredClaims($request)->orderBy('created_at')->get();
        $statusLabel = $this->exportStatusLabel($request);
        $binary = $pdfService->generate($from, $to, $statusLabel, $claims, [
            'day' => $this->groupClaimTotals($claims, 'day'),
            'week' => $this->groupClaimTotals($claims, 'week'),
            'month' => $this->groupClaimTotals($claims, 'month'),
        ]);
        ActivityLogHelper::logAction('download', 'ส่งออกรายการใบเบิกเป็น PDF', ExpenseClaim::class, null, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'status' => $statusLabel]);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="expense-claims ' . $from->format('Ymd') . ' ' . $to->format('Ymd') . '.pdf"',
        ]);
    }

    /**
     * One "label | count | total" table starting at $row on $sheet — shared by the
     * combined summary sheet and each status-breakdown sub-table (2026-12-04).
     * Returns the next free row.
     */
    private function writeSummaryTable($sheet, int $row, string $title, array $groups): int
    {
        $sheet->setCellValue('A' . $row, $title);
        $sheet->getStyle('A' . $row)->getFont()->setBold(true)->setSize(12)->getColor()->setRGB('92400E');
        $row++;
        $headerRow = $row;
        $sheet->setCellValue('A' . $row, 'ช่วง');
        $sheet->setCellValue('B' . $row, 'จำนวนใบเบิก');
        $sheet->setCellValue('C' . $row, 'ยอดรวม');
        $sheet->getStyle('A' . $row . ':C' . $row)->getFont()->setBold(true);
        $sheet->getStyle('A' . $row . ':C' . $row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FDE8CF');
        $row++;
        foreach ($groups as $i => $g) {
            $sheet->setCellValue('A' . $row, $g['label']);
            $sheet->setCellValue('B' . $row, $g['n']);
            $sheet->setCellValue('C' . $row, $g['total']);
            $sheet->getStyle('C' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
            if ($i % 2 === 1) {
                $sheet->getStyle('A' . $row . ':C' . $row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F8F9FA');
            }
            $row++;
        }
        if (! $groups) {
            $sheet->setCellValue('A' . $row, '— ไม่มีข้อมูลในช่วงนี้ —');
            $row++;
        }
        $sheet->getStyle('A' . $headerRow . ':C' . ($row - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('D0D0D0');

        return $row + 1;
    }

    public function exportExcel(Request $request)
    {
        abort_unless($this->canSee(), 403);
        [$from, $to] = $this->claimDateRange($request);
        $claims = $this->filteredClaims($request)->orderBy('created_at')->get();
        $period = $this->exportPeriod($request);
        $periodLabel = ['day' => 'รายวัน', 'week' => 'รายสัปดาห์', 'month' => 'รายเดือน', 'year' => 'รายปี'][$period];
        $statusNote = ' · ' . __('Status') . ': ' . $this->exportStatusLabel($request);
        $amber = 'D97706';

        $spreadsheet = new Spreadsheet();

        // ── Sheet 1: the flat list of every claim matching the filter (unchanged shape) ──
        $sheetList = $spreadsheet->getActiveSheet();
        $sheetList->setTitle('รายการใบเบิก');

        $sheetList->setCellValue('A1', 'รายการใบเบิกค่าใช้จ่าย');
        $sheetList->mergeCells('A1:G1')->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheetList->setCellValue('A2', 'ช่วงวันที่: ' . $from->format('d/m/Y') . ' – ' . $to->format('d/m/Y') . $statusNote);
        $sheetList->mergeCells('A2:G2');
        $row = 4;

        $headers = ['เลขที่', 'ชื่อเรื่อง', 'วันที่สร้าง', 'สถานะ', 'วันที่อนุมัติ', 'วันที่จ่าย', 'ยอดเงิน'];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G'];
        foreach ($headers as $i => $h) {
            $sheetList->setCellValue($cols[$i] . $row, $h);
        }
        $sheetList->getStyle('A' . $row . ':G' . $row)->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheetList->getStyle('A' . $row . ':G' . $row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($amber);
        $headerRow = $row;
        $row++;
        $firstDataRow = $row;
        foreach ($claims as $i => $c) {
            $sheetList->setCellValue('A' . $row, $c->claim_no);
            $sheetList->setCellValue('B' . $row, $c->title ?: '-');
            $sheetList->setCellValue('C' . $row, $c->created_at->format('d/m/Y'));
            $sheetList->setCellValue('D' . $row, $c->statusLabel());
            $sheetList->setCellValue('E' . $row, $c->approved_at?->format('d/m/Y') ?: '-');
            $sheetList->setCellValue('F' . $row, $c->paid_at?->format('d/m/Y') ?: '-');
            $sheetList->setCellValue('G' . $row, (float) $c->total);
            // zebra banding so a long list stays easy to scan, plus a status-coloured
            // cell matching the badge colour used on screen (statusColor()) (2026-12-04)
            if ($i % 2 === 1) {
                $sheetList->getStyle('A' . $row . ':G' . $row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F8F9FA');
            }
            $colors = $this->statusFillRgb($c->statusColor());
            $sheetList->getStyle('D' . $row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($colors['fill']);
            $sheetList->getStyle('D' . $row)->getFont()->setBold(true)->getColor()->setRGB($colors['text']);
            $row++;
        }
        if ($row > $firstDataRow) {
            $sheetList->getStyle('G' . $firstDataRow . ':G' . ($row - 1))->getNumberFormat()->setFormatCode('#,##0.00');
        }
        $lastDataRow = $row - 1;

        // One subtotal row per ticked status — only when 2+ are ticked (one
        // ticked status already equals the grand total below, so a breakdown
        // would just repeat it) (2026-12-04): so a user who exported, say,
        // "awaiting approval" + "approved" together can see each one's own
        // outstanding total, not just the two blended into one number.
        $tickedStatuses = $this->selectedStatuses($request);
        $showStatusBreakdown = count($tickedStatuses) > 1;
        if ($showStatusBreakdown) {
            foreach ($tickedStatuses as $st) {
                $subset = $claims->where('status', $st);
                $stRow = new ExpenseClaim(['status' => $st]);
                $sheetList->setCellValue('A' . $row, 'รวม ' . $stRow->statusLabel() . ': ' . $subset->count() . ' รายการ');
                $sheetList->mergeCells('A' . $row . ':F' . $row);
                $sheetList->setCellValue('G' . $row, (float) $subset->sum('total'));
                $colors = $this->statusFillRgb($stRow->statusColor());
                $sheetList->getStyle('A' . $row . ':G' . $row)->getFont()->setBold(true)->getColor()->setRGB($colors['text']);
                $sheetList->getStyle('A' . $row . ':G' . $row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($colors['fill']);
                $sheetList->getStyle('G' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
                $row++;
            }
        }

        $sheetList->setCellValue('A' . $row, ($showStatusBreakdown ? 'รวมทั้งหมด ' : 'รวม ') . $claims->count() . ' รายการ');
        $sheetList->mergeCells('A' . $row . ':F' . $row);
        $sheetList->setCellValue('G' . $row, (float) $claims->sum('total'));
        $sheetList->getStyle('A' . $row . ':G' . $row)->getFont()->setBold(true);
        $sheetList->getStyle('A' . $row . ':G' . $row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FDE8CF');
        $sheetList->getStyle('G' . $row)->getNumberFormat()->setFormatCode('#,##0.00');
        $sheetList->getStyle('A' . $headerRow . ':G' . $row)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('D0D0D0');
        $sheetList->setAutoFilter('A' . $headerRow . ':G' . $lastDataRow);
        $sheetList->freezePane('A' . $firstDataRow);
        foreach ($cols as $col) {
            $sheetList->getColumnDimension($col)->setAutoSize(true);
        }

        // ── Sheet 2: one combined total per period — every status blended together,
        // exactly what was filtered (the simple "overview" view) (2026-12-04) ──
        $sheetCombined = $spreadsheet->createSheet();
        $sheetCombined->setTitle('สรุปรวม');
        $sheetCombined->setCellValue('A1', 'สรุปยอดรวม (' . $periodLabel . ')');
        $sheetCombined->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheetCombined->setCellValue('A2', 'ช่วงวันที่: ' . $from->format('d/m/Y') . ' – ' . $to->format('d/m/Y') . $statusNote);
        $this->writeSummaryTable($sheetCombined, 4, 'ยอดรวมทุกสถานะที่กรองไว้', $this->groupClaimTotals($claims, $period));
        foreach (['A', 'B', 'C'] as $col) {
            $sheetCombined->getColumnDimension($col)->setAutoSize(true);
        }

        // ── Sheet 3: the same period, split by status on the date that's meaningful for
        // each — so "paid in December" doesn't land under the month it was first made
        // (the confusing blended total the old export always showed) (2026-12-04) ──
        $sheetByStatus = $spreadsheet->createSheet();
        $sheetByStatus->setTitle('สรุปแยกตามสถานะ');
        $sheetByStatus->setCellValue('A1', 'สรุปยอดแยกตามสถานะ (' . $periodLabel . ')');
        $sheetByStatus->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheetByStatus->setCellValue('A2', 'ช่วงวันที่: ' . $from->format('d/m/Y') . ' – ' . $to->format('d/m/Y') . $statusNote);
        $breakdown = $this->statusBreakdownGroups($claims, $period);
        $row = 4;
        $row = $this->writeSummaryTable($sheetByStatus, $row, 'ตั้งเบิกแล้ว (ตามวันที่สร้างใบเบิก — ไม่รวมที่ยกเลิก)', $breakdown['made']);
        $row = $this->writeSummaryTable($sheetByStatus, $row, 'อนุมัติแล้ว (ตามวันที่อนุมัติ)', $breakdown['approved']);
        $this->writeSummaryTable($sheetByStatus, $row, 'จ่ายแล้ว (ตามวันที่จ่ายจริง)', $breakdown['paid']);
        foreach (['A', 'B', 'C'] as $col) {
            $sheetByStatus->getColumnDimension($col)->setAutoSize(true);
        }

        $spreadsheet->setActiveSheetIndex(0);

        ActivityLogHelper::logAction('download', 'ส่งออกรายการใบเบิกเป็น Excel', ExpenseClaim::class, null, ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'period' => $period, 'status' => $this->exportStatusLabel($request)]);
        $filename = 'expense-claims ' . $from->format('Ymd') . ' ' . $to->format('Ymd') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
