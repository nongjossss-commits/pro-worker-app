<?php

namespace App\Http\Controllers;

use App\Helpers\ActivityLogHelper;
use App\Models\Employee;
use App\Models\EmployeeExpense;
use App\Models\EmployeeExpenseFile;
use App\Models\PaymentChannel;
use App\Services\Expenses\ExpenseCardContext;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Work expenses on employee job cards (2026-11-27) — Pre-Production,
 * Workflow, Registration and Renewal cards share these endpoints:
 *  - panel():   the card's popup (its expenses + the form to add one)
 *  - store() / update() / destroy(): one expense — lines, proof files, payment channel
 *  - bulk():    several selected employees at once with ONE shared payment
 *               channel (QR / account); proof files stay per person
 *  - counts():  the number shown on each card's button
 * Files live on the private disk and are served by file() / channelFile().
 * An expense on an expense claim is locked (ExpenseClaimController).
 */
class EmployeeExpenseController extends Controller
{
    private const DISK = 'local';
    private const FILE_RULE = 'file|mimes:jpg,jpeg,png,webp,gif,pdf|max:' . \App\Support\UploadLimit::KB; // same as employee documents (2026-11-28)

    private function canRecord(): bool
    {
        return (bool) auth()->user()?->can('create-employee-expenses');
    }

    private function canSeeClaims(): bool
    {
        $u = auth()->user();

        return $u && ($u->can('view-finance') || $u->can('manage-expense-claims') || $u->can('approve-expense-claims'));
    }

    private function canView(): bool
    {
        $u = auth()->user();

        return $u && ($u->can('create-employee-expenses') || $u->can('manage-expense-claims') || $u->can('approve-expense-claims') || $u->can('view-finance'));
    }

    /** The popup of one card: its expenses and (card open + allowed) the add form. */
    public function panel(Request $request)
    {
        abort_unless($this->canView(), 403);
        $data = $request->validate([
            'employee_id' => 'required|integer',
            'context_type' => 'required|in:production_item,registration,renewal',
            'context_id' => 'required|integer',
        ]);
        $ctx = ExpenseCardContext::resolve((int) $data['employee_id'], $data['context_type'], (int) $data['context_id']);

        $expenses = EmployeeExpense::with(['lines', 'files', 'paymentChannel', 'reviewer:id,name', 'claim.proofs', 'claim.payer', 'claim.approver', 'claim.paidBankAccount', 'creator'])
            ->where('employee_id', $ctx->employee->id)
            ->where('context_type', $ctx->type)->where('context_id', $ctx->id)
            ->orderByDesc('id')->get();
        $elsewhere = EmployeeExpense::where('employee_id', $ctx->employee->id)
            ->where(fn ($q) => $q->where('context_type', '!=', $ctx->type)->orWhere('context_id', '!=', $ctx->id))
            ->count();

        return view('employee_expenses.panel', [
            'ctx' => $ctx,
            'expenses' => $expenses,
            'elsewhere' => $elsewhere,
            'channels' => $this->channelsFor($ctx->employee->id),
            'canRecord' => $this->canRecord(),
            'suggestions' => $this->lineSuggestions(),
            // the claim (Finance) can be opened from here; its proof-of-payment files
            // show here only while the Finance menu is unlocked — its password still
            // guards them (2026-11-28)
            'canSeeClaims' => $this->canSeeClaims(),
            'financeOpen' => $this->canSeeClaims() && app(\App\Services\SuperAdminService::class)->isUnlocked('finance'),
            'canDelete' => $this->canDelete(),
            'cardUrl' => ExpenseCardContext::cardUrl($ctx->type, $ctx->id, $ctx->employee->id, $ctx->employerId),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($this->canRecord(), 403);
        $data = $this->validateExpense($request, true);
        $ctx = ExpenseCardContext::resolve((int) $data['employee_id'], $data['context_type'], (int) $data['context_id']);
        if (! $ctx->open) {
            throw ValidationException::withMessages(['context_id' => __('This job card is finished or cancelled — no new expenses.')]);
        }

        $expense = DB::transaction(function () use ($request, $data, $ctx) {
            $expense = EmployeeExpense::create([
                'employee_id' => $ctx->employee->id,
                'employer_id' => $ctx->employerId,
                'menu' => $ctx->menu,
                'context_type' => $ctx->type,
                'context_id' => $ctx->id,
                'context_label' => $ctx->label,
                'note' => $data['note'] ?? null,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);
            $this->saveLines($expense, $data['lines']);
            $expense->payment_channel_id = $this->resolveChannel($request, $data, $ctx->employee->id, null);
            $expense->save();
            $this->storeEvidence($expense, $request->file('evidence', []));

            return $expense;
        });

        ActivityLogHelper::logAction('create', "บันทึกรายจ่ายลูกจ้าง #{$expense->employee_id} ({$expense->total} บาท)", EmployeeExpense::class, $expense->id, ['total' => (float) $expense->total]);

        return response()->json(['success' => true, 'message' => __('Expense saved'), 'id' => $expense->id]);
    }

    public function update(Request $request, EmployeeExpense $expense)
    {
        abort_unless($this->canRecord(), 403);
        $this->refuseLocked($expense);
        $this->refuseGroup($expense);
        $data = $this->validateExpense($request, false);

        DB::transaction(function () use ($request, $data, $expense) {
            $expense->lines()->delete();
            $this->saveLines($expense, $data['lines']);
            $expense->note = $data['note'] ?? null;
            $expense->payment_channel_id = $this->resolveChannel($request, $data, $expense->employee_id, $expense->payment_channel_id);
            $expense->updated_by = auth()->id();
            $expense->save();
            // proof files: ticked ones removed, new ones added
            foreach ($expense->files()->whereIn('id', (array) $request->input('remove_files', []))->get() as $f) {
                Storage::disk(self::DISK)->delete($f->path);
                $f->delete();
            }
            $this->storeEvidence($expense, $request->file('evidence', []));
        });
        // on a claim waiting for approval: its total follows, approvals start again (2026-12-23)
        \App\Services\Approvals\ClaimReview::expenseEdited($expense);

        return response()->json(['success' => true, 'message' => __('Expense updated')]);
    }

    public function destroy(EmployeeExpense $expense)
    {
        abort_unless($this->canRecord(), 403);
        $this->refuseLocked($expense);
        $this->refuseOnClaim($expense);
        $this->refuseGroup($expense);
        DB::transaction(function () use ($expense) {
            foreach ($expense->files as $f) {
                Storage::disk(self::DISK)->delete($f->path);
            }
            $expense->files()->delete();
            $channel = $expense->paymentChannel;
            $expense->delete();
            // an own channel nobody uses any more goes too
            if ($channel && ! $channel->is_shared && ! $channel->expenses()->exists()) {
                $channel->delete();
            }
        });
        ActivityLogHelper::logAction('delete', "ลบรายจ่ายลูกจ้าง #{$expense->employee_id} ({$expense->total} บาท)", EmployeeExpense::class, $expense->id, []);

        return response()->json(['success' => true, 'message' => __('Expense deleted')]);
    }

    /** Who may take expenses off: whoever records them, and accounting (Expense Claims page) — 2026-12-04. */
    private function canDelete(): bool
    {
        $u = auth()->user();

        return $u && ($u->can('create-employee-expenses') || $u->can('manage-expense-claims'));
    }

    /**
     * Delete the ticked expenses — single or group members alike (2026-12-04):
     * an expense not on a claim yet is deleted (soft) — a group member simply
     * leaves the group; the group / an own payment channel nobody uses any more
     * goes too. Expenses already on a claim are never touched (reported back).
     */
    public function destroyMany(Request $request)
    {
        abort_unless($this->canDelete(), 403);
        $data = $request->validate([
            'expense_ids' => 'required|array|min:1|max:2000',
            'expense_ids.*' => 'integer',
        ]);
        $expenses = EmployeeExpense::with(['files', 'paymentChannel', 'claim'])->whereIn('id', array_unique(array_map('intval', $data['expense_ids'])))->get();

        return response()->json($this->deleteOpen($expenses, 'ลบรายจ่ายลูกจ้าง (เลือกหลายรายการ)'));
    }

    /** Delete a whole group: every member not on a claim yet (2026-12-04). */
    public function destroyGroup(PaymentChannel $channel)
    {
        abort_unless($this->canDelete(), 403);
        abort_unless($channel->is_shared, 404);
        $expenses = $channel->expenses()->where('in_group', true)->with(['files', 'paymentChannel', 'claim'])->get();

        return response()->json($this->deleteOpen($expenses, "ลบกลุ่มรายจ่าย #{$channel->id}"));
    }

    /** @return array{success: bool, message: string, deleted: int, locked: array} */
    private function deleteOpen($expenses, string $what): array
    {
        $locked = $expenses->filter(fn ($e) => $e->isOnClaim());
        $open = $expenses->reject(fn ($e) => $e->isOnClaim());
        DB::transaction(function () use ($open) {
            $channels = [];
            foreach ($open as $e) {
                if ($e->paymentChannel) {
                    $channels[$e->paymentChannel->id] = $e->paymentChannel;
                }
                $this->deleteExpense($e);
            }
            // a group / own channel left with no expense at all goes too
            foreach ($channels as $ch) {
                if (! $ch->expenses()->exists()) {
                    $this->deleteChannelFiles($ch);
                    $ch->delete();
                }
            }
        });
        if ($open->isNotEmpty()) {
            ActivityLogHelper::logAction('delete', $what . ': ' . $open->count() . ' รายการ (' . number_format((float) $open->sum('total'), 2) . ' บาท)', EmployeeExpense::class, $open->count() === 1 ? $open->first()->id : null, [
                'expense_ids' => $open->pluck('id')->values()->all(),
                'employee_ids' => $open->pluck('employee_id')->unique()->values()->all(),
                'total' => (float) $open->sum('total'),
            ]);
        }
        $msg = __(':n expense(s) deleted.', ['n' => $open->count()]);
        if ($locked->isNotEmpty()) {
            $msg .= ' ' . __(':n are on an expense claim and were not deleted — remove them from the claim first (:list).', [
                'n' => $locked->count(),
                'list' => $locked->map(fn ($e) => $e->claim?->claim_no)->filter()->unique()->implode(', '),
            ]);
        }

        return ['success' => true, 'message' => $msg, 'deleted' => $open->count(), 'locked' => $locked->pluck('id')->values()->all()];
    }

    /**
     * Selection-bar popup (2026-11-28 — groups). Without group_id: a new group
     * for the selected employees, plus the existing groups any of them is in
     * (to carry on with one). With group_id: that group — its members, their
     * items (ticked per person), proof files, the shared channel — plus the
     * selected employees who are not in it yet (can be added).
     */
    public function bulkForm(Request $request)
    {
        abort_unless($this->canRecord(), 403);
        $data = $request->validate([
            'menu' => 'required|in:pre_production,workflow,registration,renewal',
            'tab' => 'required|string|max:100',
            'employee_ids' => 'nullable|array|max:300',
            'employee_ids.*' => 'integer',
            'group_id' => 'nullable|integer',
        ]);
        $selected = array_values(array_unique(array_map('intval', $data['employee_ids'] ?? [])));
        $group = ! empty($data['group_id']) ? PaymentChannel::where('is_shared', true)->findOrFail($data['group_id']) : null;

        $people = [];
        $lines = [];
        if ($group) {
            $members = $group->expenses()->where('in_group', true)->with(['lines', 'files', 'employee', 'claim'])->orderBy('id')->get();
            foreach ($members as $e) {
                foreach ($e->lines as $l) {
                    $lines[$l->description] ??= (float) $l->amount; // first amount seen = the item's default
                }
            }
            foreach ($members as $e) {
                $people[$e->employee_id] = $this->personRow($e->employee, $e->context_label, true, true, $e);
            }
        }
        foreach ($selected as $id) {
            if (isset($people[$id])) {
                continue;
            }
            $ctx = ExpenseCardContext::forSelection($id, $data['menu'], $data['tab']);
            $emp = $ctx?->employee ?? Employee::withTrashed()->find($id);
            if ($emp) {
                $people[$id] = $this->personRow($emp, $ctx?->label, (bool) ($ctx && $ctx->open), ! $group, null);
            }
        }

        // groups the selected people are in — offered to carry on with
        $groups = $group ? collect() : PaymentChannel::where('is_shared', true)
            ->whereHas('expenses', fn ($q) => $q->where('in_group', true)->whereIn('employee_id', $selected))
            ->withCount(['expenses as members_count' => fn ($q) => $q->where('in_group', true)])
            ->withSum(['expenses as members_total' => fn ($q) => $q->where('in_group', true)], 'total')
            ->orderByDesc('id')->get();

        return view('employee_expenses.bulk', [
            'menu' => $data['menu'],
            'tab' => $data['tab'],
            'selected' => $selected,
            'group' => $group,
            'groupLocked' => $group ? $group->isLocked() : false,
            'groups' => $groups,
            'people' => array_values($people),
            'lines' => collect($lines)->map(fn ($amount, $desc) => ['description' => $desc, 'amount' => $amount])->values()->all(),
            'channelFiles' => $group ? collect($group->files ?? [])->map(fn ($f, $i) => [
                'index' => $i, 'name' => $f['name'] ?? '', 'url' => route('payment-channels.file', [$group->id, $i]), 'image' => str_starts_with($f['mime'] ?? '', 'image/'),
            ])->values()->all() : [],
            'suggestions' => $this->lineSuggestions(),
        ]);
    }

    private function personRow($emp, ?string $card, bool $ok, bool $in, ?EmployeeExpense $e): array
    {
        $en = trim(($emp->employeeTitleEn ?? '') . ' ' . ($emp->getRawOriginal('employeeNameEn') ?? ''));

        return [
            'id' => $emp->id,
            'name' => $en ?: trim(($emp->employeeTitleTh ?? '') . ' ' . ($emp->employeeNameTh ?? '')),
            'employer' => $emp->employer->employerNameTh ?? '-',
            // to tell people apart at a glance (2026-11-28)
            'photo' => $emp->photo_url,
            'passport' => $emp->employeePassport,
            'wp' => $emp->employeeWorkPermit,
            'wp_type' => $emp->workPermitTypeLabel(), // ประเภทใบอนุญาตทำงาน (2026-11-30)
            'card' => $card,
            'ok' => $ok && ! ($e && $e->isLocked()),
            'locked' => $e ? ($e->isLocked() ? ($e->claim?->claim_no ?? '-') : null) : null,
            'member' => (bool) $e,
            'in' => $in || (bool) $e,
            'items' => $e ? $e->lines->mapWithKeys(fn ($l) => [$l->description => (float) $l->amount])->all() : [],
            'files' => $e ? $e->files->map(fn ($f) => ['id' => $f->id, 'name' => $f->original_name, 'url' => route('employee-expenses.file', $f), 'image' => $f->isImage()])->values()->all() : [],
        ];
    }

    /**
     * Save a group (new, or group_id): items ticked per person (each person's
     * amount may differ), ONE shared payment channel — or "later" — and proof
     * files per person. One expense per member (in_group); a member taken out
     * (or left with no item) loses their group expense; members already on a
     * claim are not touched.
     */
    public function bulk(Request $request)
    {
        abort_unless($this->canRecord(), 403);
        $data = $request->validate([
            'menu' => 'required|in:pre_production,workflow,registration,renewal',
            'tab' => 'required|string|max:100',
            'group_id' => 'nullable|integer',
            'lines' => 'required|array|min:1|max:30',
            'lines.*.description' => 'required|string|max:255',
            'lines.*.amount' => 'nullable|numeric|min:0|max:99999999',
            'people' => 'required|array|min:1|max:300',
            'people.*.id' => 'required|integer',
            'people.*.in' => 'required|boolean',
            'people.*.cells' => 'nullable|array',
            'people.*.cells.*' => 'nullable|numeric|min:0|max:99999999',
            'note' => 'nullable|string|max:2000',
            'channel_mode' => 'required|in:later,set,keep',
            'channel_kind' => 'nullable|required_if:channel_mode,set|in:qr,bank,other',
            'payee_name' => 'nullable|string|max:255',
            'bank_name' => 'nullable|string|max:255',
            'account_number' => 'nullable|string|max:60',
            'channel_note' => 'nullable|string|max:1000',
            'channel_files' => 'nullable|array|max:50',
            'channel_files.*' => [...explode('|', self::FILE_RULE), \App\Support\UploadLimit::readable()],
            'remove_channel_files' => 'nullable|array',
            'evidence' => 'nullable|array',
            'evidence.*' => 'array|max:100',
            'evidence.*.*' => [...explode('|', self::FILE_RULE), \App\Support\UploadLimit::readable()],
            'remove_files' => 'nullable|array',
        ], [], ['lines.*.description' => __('Item'), 'people.*.cells.*' => __('Amount')]);

        $group = ! empty($data['group_id']) ? PaymentChannel::where('is_shared', true)->findOrFail($data['group_id']) : null;
        $locked = $group ? $group->isLocked() : false;
        if ($locked && $data['channel_mode'] !== 'keep') {
            throw ValidationException::withMessages(['channel_mode' => __('Part of this group is on an expense claim — its payment channel can no longer be changed.')]);
        }
        if (! $group && $data['channel_mode'] === 'keep') {
            $data['channel_mode'] = 'later';
        }
        if ($data['channel_mode'] === 'set') {
            $keepsFiles = $group && count($group->files ?? []) > count((array) ($data['remove_channel_files'] ?? []));
            if (! $request->hasFile('channel_files') && ! $keepsFiles && blank($data['account_number'] ?? null)) {
                throw ValidationException::withMessages(['channel_files' => __('Attach the QR code or type the account number of the shared payment channel.')]);
            }
        }

        // what each person gets: [description => amount] from their ticked cells
        $lines = array_values($data['lines']);
        $want = [];
        foreach ($data['people'] as $p) {
            $items = [];
            if ($p['in']) {
                foreach ($lines as $i => $l) {
                    $amt = $p['cells'][$i] ?? null;
                    if ($amt !== null && $amt !== '' && (float) $amt > 0) {
                        $items[trim($l['description'])] = round((float) $amt, 2);
                    }
                }
            }
            $want[(int) $p['id']] = $items;
        }
        if (! collect($want)->contains(fn ($items) => $items !== [])) {
            throw ValidationException::withMessages(['people' => __('Tick at least one item for at least one person.')]);
        }

        $report = ['saved' => 0, 'removed' => 0, 'skipped' => []];
        $onClaim = [];
        $channel = DB::transaction(function () use ($request, $data, $group, $locked, $want, &$report, &$onClaim) {
            $channel = $group ?? PaymentChannel::create(['kind' => 'none', 'is_shared' => true, 'created_by' => auth()->id()]);
            if (! $locked) {
                $this->applyGroupChannel($request, $channel, $data);
            }
            $removeFiles = array_map('intval', (array) $request->input('remove_files', []));

            foreach ($want as $empId => $items) {
                $existing = $channel->expenses()->where('in_group', true)->where('employee_id', $empId)->first();
                if ($existing && $existing->isLocked()) {
                    continue; // on a claim — not touched
                }
                if ($items === []) {
                    if ($existing && $existing->isOnClaim()) {
                        continue; // on a claim waiting for approval: take them off the claim instead (2026-12-23)
                    }
                    if ($existing) {
                        $this->deleteExpense($existing);
                        $report['removed']++;
                    }
                    continue;
                }
                if (! $existing) {
                    $ctx = ExpenseCardContext::forSelection($empId, $data['menu'], $data['tab']);
                    if (! $ctx || ! $ctx->open) {
                        $report['skipped'][] = Employee::withTrashed()->find($empId)?->getRawOriginal('employeeNameEn') ?: ('#' . $empId);
                        continue;
                    }
                    $existing = EmployeeExpense::create([
                        'employee_id' => $ctx->employee->id, 'employer_id' => $ctx->employerId, 'menu' => $ctx->menu,
                        'context_type' => $ctx->type, 'context_id' => $ctx->id, 'context_label' => $ctx->label,
                        'payment_channel_id' => $channel->id, 'in_group' => true,
                        'created_by' => auth()->id(),
                    ]);
                }
                $existing->lines()->delete();
                $this->saveLines($existing, collect($items)->map(fn ($a, $d) => ['description' => $d, 'amount' => $a])->values()->all());
                $existing->note = $data['note'] ?? null;
                $existing->updated_by = auth()->id();
                $existing->save();
                foreach ($existing->files()->whereIn('id', $removeFiles)->get() as $f) {
                    Storage::disk(self::DISK)->delete($f->path);
                    $f->delete();
                }
                $this->storeEvidence($existing, $request->file('evidence.' . $empId, []));
                if ($existing->isOnClaim()) {
                    $onClaim[] = $existing;
                }
                $report['saved']++;
            }

            if (! $channel->expenses()->exists()) {
                $this->deleteChannelFiles($channel);
                $channel->delete();

                return null;
            }

            return $channel;
        });

        foreach ($onClaim as $e) {
            \App\Services\Approvals\ClaimReview::expenseEdited($e);   // their claim's total follows (2026-12-23)
        }
        if ($channel && $group && ! $locked && $channel->expenses()->whereNotNull('expense_claim_id')->exists()) {
            // the QR / account of people on a claim waiting for approval may have changed
            foreach ($channel->expenses()->whereNotNull('expense_claim_id')->get()->unique('expense_claim_id') as $e) {
                \App\Services\Approvals\ClaimReview::expenseEdited($e);
            }
        }
        if (! $channel && ! $report['removed']) {
            throw ValidationException::withMessages(['people' => __('None of the selected employees has an open job card here.')]);
        }

        return response()->json([
            'success' => true,
            'message' => __('Group saved — :n people.', ['n' => $report['saved']]) . ($report['removed'] ? ' ' . __(':n taken out of the group.', ['n' => $report['removed']]) : ''),
            'skipped' => $report['skipped'],
            'group_id' => $channel?->id,
        ]);
    }

    /** later = not specified yet (kind none, files dropped) · set = these details (+/- files) · keep = unchanged. */
    private function applyGroupChannel(Request $request, PaymentChannel $channel, array $data): void
    {
        if ($data['channel_mode'] === 'keep') {
            return;
        }
        if ($data['channel_mode'] === 'later') {
            $this->deleteChannelFiles($channel);
            $channel->fill(['kind' => 'none', 'payee_name' => null, 'bank_name' => null, 'account_number' => null, 'note' => null, 'files' => null])->save();

            return;
        }
        $remove = array_map('intval', (array) ($data['remove_channel_files'] ?? []));
        $files = [];
        foreach ($channel->files ?? [] as $i => $f) {
            if (in_array($i, $remove, true)) {
                Storage::disk(self::DISK)->delete($f['path']);
            } else {
                $files[] = $f;
            }
        }
        foreach ((array) $request->file('channel_files', []) as $f) {
            if ($f instanceof UploadedFile && $f->isValid()) {
                $files[] = ['path' => $f->store('payment_channels/' . $channel->id, self::DISK), 'name' => $f->getClientOriginalName(), 'mime' => $f->getMimeType(), 'size' => $f->getSize()];
            }
        }
        $channel->fill([
            'kind' => $data['channel_kind'], 'payee_name' => $data['payee_name'] ?? null, 'bank_name' => $data['bank_name'] ?? null,
            'account_number' => $data['account_number'] ?? null, 'note' => $data['channel_note'] ?? null, 'files' => $files ?: null,
        ])->save();
    }

    private function deleteChannelFiles(PaymentChannel $channel): void
    {
        foreach ($channel->files ?? [] as $f) {
            Storage::disk(self::DISK)->delete($f['path']);
        }
    }

    private function deleteExpense(EmployeeExpense $expense): void
    {
        foreach ($expense->files as $f) {
            Storage::disk(self::DISK)->delete($f->path);
        }
        $expense->files()->delete();
        $expense->delete();
    }

    /** Badge numbers: {"production_item:12:34": {"count": 2, "open": 1, "total": 990}} */
    public function counts(Request $request)
    {
        abort_unless($this->canView(), 403);
        $cards = collect($request->input('cards', []))->take(500)
            ->filter(fn ($c) => isset($c['employee_id'], $c['context_type'], $c['context_id']));
        $out = [];
        if ($cards->isEmpty()) {
            return response()->json($out);
        }
        // per card: how many expenses are not claimed / on a claim (awaiting approval or
        // payment) / paid, with amounts — the button and the filter show each (2026-11-28)
        $rows = EmployeeExpense::query()
            ->leftJoin('expense_claims as c', function ($j) {
                $j->on('c.id', '=', 'employee_expenses.expense_claim_id')->where('c.status', '!=', 'cancelled');
            })
            ->whereIn('employee_expenses.employee_id', $cards->pluck('employee_id')->map(fn ($v) => (int) $v)->unique())
            ->selectRaw("employee_expenses.employee_id, employee_expenses.context_type, employee_expenses.context_id, count(*) as n, sum(employee_expenses.total) as total,
                sum(case when c.id is null then 1 else 0 end) as open_n, sum(case when c.id is null then employee_expenses.total else 0 end) as open_t,
                sum(case when c.status in ('pending','approved') then 1 else 0 end) as wait_n, sum(case when c.status in ('pending','approved') then employee_expenses.total else 0 end) as wait_t,
                sum(case when c.status = 'paid' then 1 else 0 end) as paid_n, sum(case when c.status = 'paid' then employee_expenses.total else 0 end) as paid_t")
            ->groupBy('employee_expenses.employee_id', 'employee_expenses.context_type', 'employee_expenses.context_id')->get();
        foreach ($rows as $r) {
            $out[$r->context_type . ':' . $r->context_id . ':' . $r->employee_id] = [
                'count' => (int) $r->n, 'total' => round((float) $r->total, 2),
                'open' => (int) $r->open_n, 'open_total' => round((float) $r->open_t, 2),
                'wait' => (int) $r->wait_n, 'wait_total' => round((float) $r->wait_t, 2),
                'paid' => (int) $r->paid_n, 'paid_total' => round((float) $r->paid_t, 2),
            ];
        }

        return response()->json($out);
    }

    public function file(EmployeeExpenseFile $file)
    {
        abort_unless($this->canView(), 403);
        abort_unless(Storage::disk(self::DISK)->exists($file->path), 404);

        return Storage::disk(self::DISK)->response($file->path, $file->original_name ?: basename($file->path));
    }

    public function channelFile(PaymentChannel $channel, int $index)
    {
        abort_unless($this->canView(), 403);
        $f = ($channel->files ?? [])[$index] ?? null;
        abort_unless($f && Storage::disk(self::DISK)->exists($f['path']), 404);

        return Storage::disk(self::DISK)->response($f['path'], $f['name'] ?? basename($f['path']));
    }

    // ── helpers ─────────────────────────────────────────────────────────

    private function validateExpense(Request $request, bool $creating): array
    {
        return $request->validate(array_merge($creating ? [
            'employee_id' => 'required|integer',
            'context_type' => 'required|in:production_item,registration,renewal',
            'context_id' => 'required|integer',
        ] : [], [
            'lines' => 'required|array|min:1|max:30',
            'lines.*.description' => 'required|string|max:255',
            'lines.*.amount' => 'required|numeric|min:0.01|max:99999999',
            'note' => 'nullable|string|max:2000',
            'channel_mode' => 'required|in:none,keep,existing,new',
            'channel_id' => 'nullable|integer|required_if:channel_mode,existing',
            'channel_kind' => 'nullable|required_if:channel_mode,new|in:qr,bank,other',
            'payee_name' => 'nullable|string|max:255',
            'bank_name' => 'nullable|string|max:255',
            'account_number' => 'nullable|string|max:60',
            'channel_note' => 'nullable|string|max:1000',
            'channel_files' => 'nullable|array|max:50',
            'channel_files.*' => [...explode('|', self::FILE_RULE), \App\Support\UploadLimit::readable()],
            'evidence' => 'nullable|array|max:100',
            'evidence.*' => [...explode('|', self::FILE_RULE), \App\Support\UploadLimit::readable()],
            'remove_files' => 'nullable|array',
        ]), [], [
            'lines.*.description' => __('Item'),
            'lines.*.amount' => __('Amount'),
        ]);
    }

    private function saveLines(EmployeeExpense $expense, array $lines): void
    {
        foreach (array_values($lines) as $i => $l) {
            $expense->lines()->create(['description' => trim($l['description']), 'amount' => round((float) $l['amount'], 2), 'sort' => $i]);
        }
        $expense->recalcTotal();
    }

    /** The payment channel id to use: none / keep the current one / an existing one of this employee / a new own one. */
    private function resolveChannel(Request $request, array $data, int $employeeId, ?int $current): ?int
    {
        switch ($data['channel_mode']) {
            case 'none':
                return null;
            case 'keep':
                return $current;
            case 'existing':
                $ok = $this->channelsFor($employeeId)->contains('id', (int) $data['channel_id']);
                if (! $ok) {
                    throw ValidationException::withMessages(['channel_id' => __('This payment channel is not one of this employee\'s.')]);
                }

                return (int) $data['channel_id'];
            default: // new
                if (! $request->hasFile('channel_files') && blank($data['account_number'] ?? null)) {
                    throw ValidationException::withMessages(['channel_files' => __('Attach the QR code or type the account number.')]);
                }

                return $this->createChannel($request, [
                    'kind' => $data['channel_kind'], 'payee_name' => $data['payee_name'] ?? null, 'bank_name' => $data['bank_name'] ?? null,
                    'account_number' => $data['account_number'] ?? null, 'note' => $data['channel_note'] ?? null,
                ], 'channel_files', false)->id;
        }
    }

    private function createChannel(Request $request, array $fields, string $filesKey, bool $shared): PaymentChannel
    {
        $channel = PaymentChannel::create($fields + ['is_shared' => $shared, 'created_by' => auth()->id()]);
        $files = [];
        foreach ((array) $request->file($filesKey, []) as $f) {
            if ($f instanceof UploadedFile && $f->isValid()) {
                $files[] = [
                    'path' => $f->store('payment_channels/' . $channel->id, self::DISK),
                    'name' => $f->getClientOriginalName(), 'mime' => $f->getMimeType(), 'size' => $f->getSize(),
                ];
            }
        }
        $channel->files = $files ?: null;
        $channel->save();

        return $channel;
    }

    private function storeEvidence(EmployeeExpense $expense, $files): void
    {
        foreach ((array) $files as $f) {
            if ($f instanceof UploadedFile && $f->isValid()) {
                $expense->files()->create([
                    'path' => $f->store('employee_expenses/' . $expense->id, self::DISK),
                    'original_name' => $f->getClientOriginalName(),
                    'mime' => $f->getMimeType(),
                    'size' => $f->getSize(),
                    'created_by' => auth()->id(),
                ]);
            }
        }
    }

    /** Channels this employee's expenses already use (own or shared) — offered again. */
    private function channelsFor(int $employeeId)
    {
        return PaymentChannel::whereIn('id', EmployeeExpense::where('employee_id', $employeeId)->whereNotNull('payment_channel_id')->pluck('payment_channel_id'))
            ->where('kind', '!=', 'none') // a group's channel still to be filled in has nothing to reuse
            ->withCount('expenses')->orderByDesc('id')->get();
    }

    /** Line descriptions used most — offered while typing. */
    private function lineSuggestions(): array
    {
        return \App\Models\EmployeeExpenseLine::select('description')->selectRaw('count(*) as n')
            ->groupBy('description')->orderByDesc('n')->limit(30)->pluck('description')->all();
    }

    private function refuseGroup(EmployeeExpense $expense): void
    {
        if ($expense->in_group) {
            abort(response()->json(['success' => false, 'message' => __('This expense belongs to a group — change it in the group (button "Open group").')], 422));
        }
    }

    private function refuseOnClaim(EmployeeExpense $expense): void
    {
        if ($expense->isOnClaim()) {
            abort(response()->json(['success' => false, 'message' => __('This expense is on expense claim :no — take it off the claim first (on the claim page).', ['no' => $expense->claim?->claim_no])], 422));
        }
    }

    private function refuseLocked(EmployeeExpense $expense): void
    {
        if ($expense->isLocked()) {
            abort(response()->json(['success' => false, 'message' => __('This expense is on expense claim :no — it can no longer be changed.', ['no' => $expense->claim?->claim_no])], 422));
        }
    }
}
