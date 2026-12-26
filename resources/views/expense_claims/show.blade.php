@extends('layouts.app')

@section('title', $claim->claim_no)

@section('content')
@php
    $fileUrl = fn ($f) => route('employee-expenses.file', $f);
    $u = auth()->user();
    // edit the people of this claim right here — their data and attachments (receipts, documents…) (2026-11-28)
    $canEditEmp = $u->can('edit-employees') && \App\Facades\SuperAdmin::isVisible('employees');
    // back to the list as it was (its filters / page), else the plain list — the list
    // remembers its own URL (ExpenseClaimController::index). The previous URL was used
    // before, but after recording a payment that is this claim itself (its URL also
    // starts with the list's), so "Back" stayed on this page (bug fixed 2026-12-04)
    $listUrl = (string) session('expense_claims.list_url', '');
    $indexUrl = route('expense-claims.index');
    $backUrl = ($listUrl === $indexUrl || str_starts_with($listUrl, $indexUrl . '?')) ? $listUrl : $indexUrl;
@endphp
<div class="container-fluid">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h1 class="h3 mb-1"><i class="bi bi-receipt-cutoff me-2 text-warning"></i>{{ __('Expense claim') }} {{ $claim->claim_no }}
                <span class="badge bg-{{ $claim->statusColor() }} fs-6 align-middle">{{ $claim->statusLabel() }}</span></h1>
            <div class="d-flex align-items-center gap-2 mt-1" data-claim-title-box>
                <div class="fw-bold" data-claim-title-view @if(! $claim->title) style="display:none" @endif>{{ $claim->title }}</div>
                @if($u->can('manage-expense-claims'))
                    <button type="button" class="btn btn-link btn-sm p-0" data-claim-title-edit-btn title="{{ __('Edit title') }}"><i class="bi bi-pencil-square"></i> @unless($claim->title) {{ __('Add a title') }} @endunless</button>
                    <form method="POST" action="{{ route('expense-claims.title.update', $claim) }}" class="d-none align-items-center gap-2" data-claim-title-form>
                        @csrf
                        <input type="text" name="title" class="form-control form-control-sm" style="max-width:320px" maxlength="255" value="{{ $claim->title }}" placeholder="{{ __('Title') }}">
                        <button type="submit" class="btn btn-primary btn-sm">{{ __('Save') }}</button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-claim-title-cancel>{{ __('Cancel') }}</button>
                    </form>
                @endif
            </div>
            <div class="small text-muted">
                {{ __('Created') }} {{ $claim->created_at->format('d/m/Y H:i') }} · {{ $claim->creator->name ?? '-' }}
                @if($claim->approved_at) · {{ __('Approved') }} {{ $claim->approved_at->format('d/m/Y H:i') }} · {{ $claim->approval_method === 'paper' ? ($claim->approval_signer_name . ' (' . __('signed on paper') . ')') : ($claim->approver->name ?? '-') }}@endif
                @if($claim->paid_at) · {{ __('Paid') }} {{ $claim->paid_at->format('d/m/Y') }} · {{ $claim->payer->name ?? '-' }}@endif
                @if($claim->cancelled_at) · {{ __('Cancelled') }} {{ $claim->cancelled_at->format('d/m/Y H:i') }} · {{ $claim->canceller->name ?? '-' }}@endif
            </div>
            {{-- ตีกลับรอแก้ไข (2026-12-23) --}}
            @if($claim->isReturned())
                <div class="alert alert-danger py-2 px-3 small mt-2 mb-0 d-flex flex-wrap align-items-center gap-2">
                    <div><i class="bi bi-arrow-return-left me-1"></i><strong>{{ __('Returned for fixing') }}</strong>
                        — {{ __('Sent back by :user at :at', ['user' => $claim->returnedBy->name ?? '-', 'at' => $claim->review_returned_at->format('d/m/Y H:i')]) }}
                        · {{ __(':n employee(s) to fix', ['n' => $claim->expenses->where('review_status', 'failed')->count()]) }}</div>
                    @if(\App\Services\Approvals\ClaimReview::canFix(auth()->user(), $claim))
                        <form method="POST" action="{{ route('approvals.resubmit', $claim) }}" class="ms-auto"
                              data-confirm="{{ __('Fixed everything in :no? It goes back to the approvers to check the employees again.', ['no' => $claim->claim_no]) }}">
                            @csrf<button class="btn btn-sm btn-success"><i class="bi bi-send-check me-1"></i>{{ __('Send back for checking') }}</button>
                        </form>
                    @endif
                </div>
            @elseif($claim->status === 'pending' && $claim->resubmitted_at)
                <div class="small mt-1 text-warning-emphasis"><i class="bi bi-arrow-repeat me-1"></i>{{ __('Fixed and sent back for checking') }} — {{ $claim->resubmittedBy->name ?? '-' }} · {{ $claim->resubmitted_at->format('d/m/Y H:i') }}</div>
            @endif
            {{-- กล่องฝ่ายบัญชี (2026-12-23): อนุมัติ/จ่ายออนไลน์ → บัญชีตรวจแล้วกดเสร็จสิ้น --}}
            @if($claim->finance_notice_at && in_array($claim->status, ['approved', 'paid'], true))
                <div class="small mt-1">
                    @if($claim->finance_done_at)
                        <span class="text-success"><i class="bi bi-check2-all me-1"></i>{{ __('Checked by accounting: :user at :at', ['user' => $claim->financeDoneBy->name ?? '-', 'at' => $claim->finance_done_at->format('d/m/Y H:i')]) }}</span>
                    @else
                        <span class="text-warning-emphasis"><i class="bi bi-hourglass-split me-1"></i>{{ __('Waiting for accounting to check') }}</span>
                        @if(\App\Services\Approvals\FinanceFollowUp::canReceive(auth()->user()))
                            <form method="POST" action="{{ route('approvals.finance-done', $claim) }}" class="d-inline ms-1"
                                  data-confirm="{{ __('Checked :no? Press Done to remove it from the accounting box for everyone.', ['no' => $claim->claim_no]) }}">
                                @csrf<button class="btn btn-sm btn-success py-0"><i class="bi bi-check2-all me-1"></i>{{ __('Done') }}</button>
                            </form>
                        @endif
                    @endif
                </div>
            @endif
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ $backUrl }}" class="btn btn-secondary btn-sm fw-semibold px-3" data-claim-back><i class="bi bi-arrow-left-circle-fill me-1"></i>{{ __('Back to expense claims') }}</a>
            {{-- made in the background; the Download Center downloads it when ready (2026-11-28) --}}
            {{-- view it right here, nothing downloaded — e.g. the approver checks it, then approves below (2026-11-30) --}}
            <form method="POST" action="{{ route('expense-claims.pdf', $claim) }}" data-pdf-parts data-bg-view="{{ $claim->claim_no }}" class="d-inline">@csrf
                <button class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-richtext me-1"></i>{{ __('View PDF') }}</button></form>
            <form method="POST" action="{{ route('expense-claims.pdf', $claim) }}" data-pdf-parts data-bg-download class="d-inline">@csrf
                <button class="btn btn-danger btn-sm"><i class="bi bi-file-earmark-pdf me-1"></i>{{ __('PDF — everything in one file') }}</button></form>
            <form method="POST" action="{{ route('expense-claims.pdf', $claim) }}" data-pdf-parts data-bg-download class="d-inline">@csrf<input type="hidden" name="mode" value="per_person">
                <button class="btn btn-outline-danger btn-sm"><i class="bi bi-file-zip me-1"></i>{{ __('ZIP — one PDF per person') }}</button></form>
        </div>
    </div>

    {{-- success / error flash: shown by the layout --}}
    @if($errors->any())<div class="alert alert-danger py-2">{{ implode(' ', $errors->all()) }}</div>@endif

    {{-- progress: who made, approved and paid it — with the signature that goes on the PDF (2026-11-28) --}}
    @php
        $sigOf = fn ($user) => $user ? \App\Support\Signatory::forUser($user) : null;
        $steps = [
            ['bi-pencil-square', __('Requested by'), $sigOf($claim->creator), $claim->created_at, true, []],
        ];
        if ($claim->approval_method === 'paper') {
            $extra = [__('Approved on paper — signed :date', ['date' => optional($claim->approval_signed_at)->format('d/m/Y')]),
                      __('Recorded by :name on :date', ['name' => $claim->approvalRecorder->name ?? '-', 'date' => $claim->approved_at->format('d/m/Y H:i')])];
            $steps[] = ['bi-check2-circle', __('Approved by'), new \App\Support\Signatory($claim->approval_signer_name ?: '-', null, false), $claim->approval_signed_at, true, $extra, (bool) $claim->approval_doc_path];
        } else {
            $steps[] = ['bi-check2-circle', __('Approved by'), $sigOf($claim->approver), $claim->approved_at, (bool) $claim->approved_at,
                $claim->approved_at ? [__('Approved in the system')] : []];
        }
        $steps[] = ['bi-cash-coin', __('Paid by'), $sigOf($claim->payer), $claim->paid_at, (bool) $claim->paid_at,
            $claim->paid_at ? [($claim->paidBankAccount ? $claim->paidBankAccount->bank_name . ' ' . $claim->paidBankAccount->account_number : __('No account (not posted to the books)')),
                __('Proof of payment') . ': ' . $claim->proofs->count() . ' ' . __('files')] : []];
        $sigUrl = fn ($user) => $user ? \App\Support\Signatory::urlForUser($user) : null;
        $sigUsers = [$claim->creator, $claim->approval_method === 'paper' ? null : $claim->approver, $claim->payer];
    @endphp
    <div class="card shadow-sm mb-3"><div class="card-body py-2">
        <div class="row g-2 text-center">
            @foreach($steps as $si => $st)
                @php [$icon, $label, $who, $when, $done] = $st; $lines = $st[5] ?? []; @endphp
                <div class="col-md-4">
                    <div class="border rounded p-2 h-100 {{ $done ? 'border-success' : ($claim->status === 'cancelled' ? '' : 'border-warning-subtle bg-body-tertiary') }}">
                        <div class="small fw-bold {{ $done ? 'text-success' : 'text-muted' }}"><i class="bi {{ $done ? 'bi-check-circle-fill' : $icon }} me-1"></i>{{ $label }}</div>
                        @if($done && $who)
                            @php $su = $sigUrl($sigUsers[$si] ?? null); @endphp
                            <div style="height:40px" class="d-flex align-items-center justify-content-center">
                                @if($su)<img src="{{ $su }}" alt="" style="max-height:40px;max-width:160px">@elseif(! empty($st[6]))<a href="{{ route('expense-claims.approval-doc', $claim) }}" target="_blank" class="small"><i class="bi bi-file-earmark-text me-1"></i>{{ __('Signed approval document') }}</a>@else<span class="small text-muted fst-italic">{{ __('no signature saved') }}</span>@endif
                            </div>
                            <div class="fw-semibold">{{ $who->name }}</div>
                            <div class="small text-muted">{{ $when ? $when->format('d/m/Y' . ($si === 0 ? ' H:i' : '')) : '' }}</div>
                            @foreach($lines as $ln)<div class="small text-muted">{{ $ln }}</div>@endforeach
                        @else
                            <div class="small text-muted py-3">{{ $claim->status === 'cancelled' ? '—' : __('Not reached yet') }}</div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    </div></div>

    <div class="row g-3 mb-3">
        <div class="col-lg-4">
            <div class="card h-100 border-warning"><div class="card-body">
                <div class="small text-muted">{{ __('Claim total') }}</div>
                <div class="display-6 fw-bold text-warning">฿{{ number_format((float) $claim->total, 2) }}</div>
                <div class="small text-muted">{{ $expenses->count() }} {{ __('items') }} · {{ $expenses->pluck('employee_id')->unique()->count() }} {{ __('people') }} · {{ collect($groups)->filter(fn ($g) => $g['channel'])->count() }} {{ __('payment channels') }}</div>
                @if(in_array($claim->status, ['approved', 'paid'], true))
                    @php
                        $keys = collect($groups)->map(fn ($g) => $g['channel']?->id);
                        $done = $keys->filter(fn ($k) => $claim->channelProofs($k)->pluck('kind')->unique()->count() === 2)->count();
                        $cmb = $claim->combinedProofs();
                    @endphp
                    <div data-proof-summary>
                    @if($cmb->isNotEmpty())
                        {{-- attached together for the whole claim (2026-12-23) --}}
                        <div class="mt-2 small {{ $cmb->where('kind', 'slip')->isNotEmpty() && $cmb->where('kind', 'receipt')->isNotEmpty() ? 'text-success' : 'text-warning' }}"><i class="bi bi-paperclip me-1"></i>{{ __('Proof of payment of the whole claim') }}: {{ __('slips') }} {{ $cmb->where('kind', 'slip')->count() }} · {{ __('receipts') }} {{ $cmb->where('kind', 'receipt')->count() }}</div>
                    @else
                        <div class="mt-2 small {{ $done === $keys->count() ? 'text-success' : 'text-warning' }}"><i class="bi bi-paperclip me-1"></i>{{ __('Proof of payment (slip + receipt)') }}: {{ $done }}/{{ $keys->count() }} {{ __('payment channels') }}</div>
                    @endif
                    </div>
                @endif
                @if($claim->note)<div class="mt-2 small"><i class="bi bi-chat-left-text me-1"></i>{{ $claim->note }}</div>@endif
                @if($claim->cancel_reason)<div class="mt-2 small text-danger">{{ __('Reason') }}: {{ $claim->cancel_reason }}</div>@endif
                @if($claim->status === 'paid')
                    <div class="mt-2 small">
                        <i class="bi bi-bank me-1"></i>{{ $claim->paidBankAccount ? $claim->paidBankAccount->bank_name . ' ' . $claim->paidBankAccount->account_number : __('No account (not posted to the books)') }}
                        @if($claim->paid_slip_path) · <a href="{{ route('expense-claims.slip', $claim) }}" target="_blank">{{ __('Slip') }}</a>@endif
                        @if($claim->paid_note)<div>{{ $claim->paid_note }}</div>@endif
                    </div>
                @endif
            </div></div>
        </div>
        <div class="col-lg-8">
            <div class="card h-100"><div class="card-body">
                <div class="fw-bold mb-2">{{ __('Next step') }}</div>
                @if($claim->status === 'pending')
                    {{-- two ways to approve (2026-11-28): an authorised approver in the system
                         (never the person who made the claim), or a finance officer recording
                         an approval signed on paper — with the scanned signed document --}}
                    @php
                        $canDirect = $u->can('approve-expense-claims');
                        $isMaker = (int) $claim->created_by === (int) $u->id;
                        $canPaper = $u->can('manage-expense-claims');
                        // more than one approver needed? (Super Admin setting, 2026-12-21)
                        $needApprovals = \App\Services\Approvals\ApprovalInbox::required('expense_claim');
                        $approvalVotes = \App\Services\Approvals\ApprovalInbox::votes('expense_claim', $claim->id);
                    @endphp
                    @if($needApprovals > 1)
                        <div class="alert alert-info py-2 small mb-2" data-approval-progress>
                            <i class="bi bi-people me-1"></i>{{ __('Needs :n approvers — approved so far: :have', ['n' => $needApprovals, 'have' => $approvalVotes->count()]) }}
                            @if($approvalVotes->isNotEmpty())
                                ({{ $approvalVotes->map(fn ($v) => $v->signer_name ?: ($v->user->name ?? '-'))->implode(', ') }})
                            @endif
                        </div>
                    @endif
                    @if($canDirect && ! $isMaker && $approvalVotes->contains('user_id', $u->id))
                        <div class="small text-muted mb-2"><i class="bi bi-hourglass-split me-1"></i>{{ __('You have already approved this item — it is waiting for another approver.') }}</div>
                    @elseif($canDirect && ! $isMaker)
                        <form method="POST" action="{{ route('expense-claims.approve', $claim) }}" class="d-inline" data-confirm="{{ __('Approve this expense claim of :amount baht?', ['amount' => number_format((float) $claim->total, 2)]) }}">
                            @csrf<button class="btn btn-success"><i class="bi bi-check2-circle me-1"></i>{{ __('Approve') }}</button>
                        </form>
                        <span class="small text-muted ms-2">{{ __('Your approval is recorded with your name and signature.') }}</span>
                    @elseif($canDirect && $isMaker)
                        <div class="small text-muted mb-2"><i class="bi bi-person-lock me-1"></i>{{ __('You made this claim, so another authorised approver must approve it.') }}</div>
                    @endif
                    @if($canPaper)
                        <details class="mt-2 border rounded p-2" @if(! $canDirect || $isMaker) open @endif>
                            <summary class="small fw-bold text-primary" style="cursor:pointer"><i class="bi bi-file-earmark-check me-1"></i>{{ __('Record an approval signed on paper') }}</summary>
                            <form method="POST" action="{{ route('expense-claims.approve-paper', $claim) }}" enctype="multipart/form-data" class="row g-2 mt-1" x-data="{ who: '{{ $approvers->first()?->id }}' }"
                                  data-confirm="{{ __('Record that this claim was approved on paper? The signed document is kept with the claim.') }}">
                                @csrf
                                <div class="col-md-5"><label class="form-label small mb-0">{{ __('Signed by') }}</label>
                                    <select name="signer_user_id" class="form-select form-select-sm" x-model="who">
                                        @foreach($approvers as $ap)<option value="{{ $ap->id }}">{{ \App\Support\Signatory::forUser($ap)->name }}</option>@endforeach
                                        <option value="">{{ __('Someone else (type the name)') }}</option>
                                    </select>
                                    <input name="signer_name" class="form-control form-control-sm mt-1" x-show="who === ''" :required="who === ''" placeholder="{{ __('Name and position of the person who signed') }}">
                                </div>
                                <div class="col-md-3"><label class="form-label small mb-0">{{ __('Date signed') }}</label>
                                    <input type="date" name="signed_at" class="form-control form-control-sm" max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}" required></div>
                                <div class="col-md-4"><label class="form-label small mb-0">{{ __('Signed approval document') }}</label>
                                    <input type="file" name="document" class="form-control form-control-sm" accept="image/*,application/pdf"></div>
                                <div class="col-12 d-flex align-items-center gap-2">
                                    <button class="btn btn-sm btn-outline-success"><i class="bi bi-check2-square me-1"></i>{{ __('Record the approval') }}</button>
                                    <span class="small text-muted">{{ __('Optional: a scan or photo of the document with the signature — kept as evidence of who approved, if attached.') }}</span>
                                </div>
                            </form>
                        </details>
                    @endif
                    @if(! $canDirect && ! $canPaper)
                        <div class="text-muted small">{{ __('Waiting for someone allowed to approve expense claims.') }}</div>
                    @endif
                @elseif($claim->status === 'approved')
                    <div class="alert alert-warning py-1 px-2 small mb-2" data-missing-slips data-text="{{ __('Attach the transfer slips in "Proof of payment of the whole claim" below (or per payment channel) before recording the payment.') }}" @if($missingSlips === 0) hidden @endif><i class="bi bi-exclamation-triangle me-1"></i><span>{{ __('Attach the transfer slips in "Proof of payment of the whole claim" below (or per payment channel) before recording the payment.') }}</span></div>
                    @can('manage-expense-claims')
                        <form method="POST" action="{{ route('expense-claims.pay', $claim) }}" enctype="multipart/form-data" class="row g-2 align-items-end" data-confirm="{{ __('Record the payment of :amount baht?', ['amount' => number_format((float) $claim->total, 2)]) }}">
                            @csrf
                            <div class="col-md-3"><label class="form-label small mb-0">{{ __('Paid on') }}</label><input type="date" name="paid_at" class="form-control form-control-sm" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required></div>
                            <div class="col-md-4"><label class="form-label small mb-0">{{ __('From account') }}</label>
                                <select name="bank_account_id" class="form-select form-select-sm">
                                    <option value="">{{ __('— No account (not posted to the books) —') }}</option>
                                    @foreach($banks as $b)<option value="{{ $b->id }}">{{ $b->bank_name }} {{ $b->account_number }}</option>@endforeach
                                </select></div>
                            <div class="col-md-5"><label class="form-label small mb-0">{{ __('Slip') }}</label><input type="file" name="slip" class="form-control form-control-sm" accept="image/*,application/pdf"></div>
                            <div class="col-md-9"><input name="paid_note" class="form-control form-control-sm" placeholder="{{ __('Note (optional)') }}"></div>
                            <div class="col-md-3"><button class="btn btn-primary btn-sm w-100" data-pay-btn @disabled($missingSlips > 0)><i class="bi bi-cash-coin me-1"></i>{{ __('Record payment') }}</button></div>
                        </form>
                        <div class="small text-muted mt-1">{{ __('With an account picked, the payment is posted to the books as an expense.') }}</div>
                    @endcan
                @elseif($claim->status === 'paid')
                    <div class="text-success"><i class="bi bi-check-circle-fill me-1"></i>{{ __('Paid — complete.') }}</div>
                    @can('manage-expense-claims')
                        <form method="POST" action="{{ route('expense-claims.unpay', $claim) }}" class="d-inline" data-confirm="{{ __('Undo this payment? The entry in the books is reversed and the claim is approved and unpaid again.') }}" data-confirm-danger>
                            @csrf<button class="btn btn-sm btn-outline-danger mt-2"><i class="bi bi-arrow-counterclockwise me-1"></i>{{ __('Undo payment') }}</button>
                        </form>
                    @endcan
                @else
                    <div class="text-muted"><i class="bi bi-x-circle me-1"></i>{{ __('Cancelled — its expenses could be claimed again.') }}</div>
                @endif

                @if(in_array($claim->status, ['pending', 'approved'], true))
                    @can('manage-expense-claims')
                        <hr>
                        <form method="POST" action="{{ route('expense-claims.cancel', $claim) }}" class="d-flex gap-2" data-confirm="{{ __('Cancel this expense claim? Its expenses are freed and can go on another claim.') }}" data-confirm-danger>
                            @csrf
                            <input name="cancel_reason" class="form-control form-control-sm" placeholder="{{ __('Reason (optional)') }}">
                            <button class="btn btn-sm btn-outline-danger text-nowrap"><i class="bi bi-x-circle me-1"></i>{{ __('Cancel claim') }}</button>
                        </form>
                    @endcan
                @endif
            </div></div>
        </div>
    </div>

    {{-- slips / receipts of the whole claim in ONE place, however many people and QR codes (2026-12-23 owner):
         10 people paid by 10 scans → 10 slips in one box; receipts attached to the people from this page
         (approved, until the payment is recorded) are collected here too, person after person --}}
    @php
        $canProof = in_array($claim->status, ['approved', 'paid'], true) && $u->can('manage-expense-claims');
        $cmb = $claim->combinedProofs();
    @endphp
    @if(in_array($claim->status, ['approved', 'paid'], true) || $cmb->isNotEmpty())
        <div class="card shadow-sm mb-3 border-primary" data-combined-proofs>
            <div class="card-header bg-primary-subtle fw-bold"><i class="bi bi-collection me-1"></i>{{ __('Proof of payment of the whole claim') }}
                <span class="small fw-normal text-muted ms-1">— {{ __('attach every slip and receipt here, in one place (QR codes stay per person below)') }}</span></div>
            <div class="card-body">
                <div class="row g-2">
                    @foreach(['slip' => [__('Transfer slip / proof of payment'), 'bi-receipt', __('Add slips (several at once)')], 'receipt' => [__("Receipt from the payee's system"), 'bi-file-earmark-check', __('Add receipts')]] as $kind => [$label, $icon, $add])
                        @php $list = $cmb->where('kind', $kind); @endphp
                        <div class="col-md-6" data-attach-wrap @if($kind === 'slip') data-combined-slip @endif>
                            <div class="small fw-bold mb-1"><i class="bi {{ $icon }} me-1"></i>{{ $label }}
                                <span class="badge ms-1 {{ $list->isEmpty() ? 'bg-warning text-dark' : 'bg-success' }}" data-attach-count data-empty-text="{{ __('Not attached yet') }}">{{ $list->isEmpty() ? __('Not attached yet') : $list->count() }}</span>
                            </div>
                            <x-attach-box
                                :files="$list->map(fn ($pf) => \App\Http\Controllers\ExpenseClaimController::proofJson($pf))->values()->all()"
                                :upload-url="$canProof ? route('expense-claims.proofs.store', $claim) : null"
                                :extra="['combined' => 1, 'kind' => $kind]"
                                :can-delete="$canProof"
                                :add-label="$add" />
                            @if($kind === 'receipt' && $claim->status === 'approved')
                                <div class="small text-muted mt-1"><i class="bi bi-link-45deg me-1"></i>{{ __('Receipts attached to an employee below ("Edit employee / attach documents") are added here by themselves, person after person.') }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    @foreach($groups as $gi => $g)
        <div class="card shadow-sm mb-3">
            <div class="card-header d-flex flex-wrap align-items-center gap-2">
                <i class="bi bi-qr-code text-warning"></i>
                @if($g['channel'])
                    <strong>{{ __('Payment channel') }} #{{ $gi + 1 }}</strong> — {{ $g['channel']->summary() }}
                    @if($g['channel']->is_shared)<span class="badge bg-info-subtle text-info-emphasis border"><i class="bi bi-people-fill me-1"></i>{{ __('Shared') }}</span>@endif
                @else
                    <strong class="text-danger">{{ __('Payment channel not specified yet') }}</strong>
                @endif
                <span class="ms-auto">{{ __('Pay through this channel') }}: <strong class="fs-5">฿{{ number_format($g['total'], 2) }}</strong></span>
            </div>
            <div class="card-body">
                @if($g['channel'] && $g['channel']->files)
                    <div class="xp-thumbs mb-3">
                        @foreach($g['channel']->files as $i => $f)
                            @php $u2 = route('payment-channels.file', [$g['channel']->id, $i]); @endphp
                            <a class="xp-thumb" style="width:120px;height:120px" href="{{ $u2 }}" target="_blank" title="{{ $f['name'] ?? '' }}" data-att-view="{{ $u2 }}" data-att-name="{{ $f['name'] ?? '' }}" data-att-image="{{ str_starts_with($f['mime'] ?? '', 'image/') ? 1 : 0 }}" @unless(str_starts_with($f['mime'] ?? '', 'image/')) data-pdf-thumb="{{ $u2 }}" @endunless>
                                @if(str_starts_with($f['mime'] ?? '', 'image/'))<img src="{{ $u2 }}" alt="">@else<i class="bi bi-file-earmark-pdf fs-2 text-danger"></i>@endif
                            </a>
                        @endforeach
                    </div>
                    @if($g['channel']->note)<div class="small text-muted mb-2">{{ $g['channel']->note }}</div>@endif
                @endif
                {{-- fill in / change the payment channel right here, until the claim is paid (2026-11-28) --}}
                @php
                    $chMissing = ! $g['channel'] || ! $g['channel']->isSpecified();
                    $canChannel = in_array($claim->status, ['pending', 'approved'], true) && $u->can('manage-expense-claims');
                @endphp
                @if($canChannel)
                    <details class="mb-3 border rounded p-2 {{ $chMissing ? 'border-danger bg-danger-subtle bg-opacity-25' : '' }}" @if($chMissing) open @endif>
                        <summary class="small fw-bold {{ $chMissing ? 'text-danger' : 'text-primary' }}" style="cursor:pointer">
                            <i class="bi bi-qr-code me-1"></i>{{ $chMissing ? __('Specify the payment channel now (or leave it for later)') : __('Change the payment channel') }}
                            @if($g['channel'] && $g['channel']->is_shared)<span class="text-muted fw-normal">— {{ __('a group channel: everyone in the group gets it') }}</span>@endif
                        </summary>
                        <form method="POST" action="{{ route('expense-claims.channel', $claim) }}" enctype="multipart/form-data" class="row g-2 mt-1">
                            @csrf
                            <input type="hidden" name="channel" value="{{ $g['channel']?->id ?? 0 }}">
                            @php $cv = $g['channel'] && $g['channel']->isSpecified() ? $g['channel'] : null; @endphp
                            <div class="col-md-3">
                                <select name="channel_kind" class="form-select form-select-sm">
                                    <option value="qr" @selected(($cv->kind ?? 'qr') === 'qr')>QR Code</option>
                                    <option value="bank" @selected(($cv->kind ?? '') === 'bank')>{{ __('Bank account') }}</option>
                                    <option value="other" @selected(($cv->kind ?? '') === 'other')>{{ __('Other') }}</option>
                                </select>
                            </div>
                            <div class="col-md-3"><input name="payee_name" class="form-control form-control-sm" value="{{ $cv->payee_name ?? '' }}" placeholder="{{ __('Payee name') }}"></div>
                            <div class="col-md-3"><input name="bank_name" class="form-control form-control-sm" value="{{ $cv->bank_name ?? '' }}" placeholder="{{ __('Bank') }}"></div>
                            <div class="col-md-3"><input name="account_number" class="form-control form-control-sm" value="{{ $cv->account_number ?? '' }}" placeholder="{{ __('Account number') }}"></div>
                            <div class="col-md-6"><input name="channel_note" class="form-control form-control-sm" value="{{ $cv->note ?? '' }}" placeholder="{{ __('Note (e.g. reference no.)') }}"></div>
                            <div class="col-md-4"><input type="file" name="files[]" class="form-control form-control-sm" accept="image/*,application/pdf" multiple title="{{ __('QR code / payment file') }}"></div>
                            <div class="col-md-2"><button class="btn btn-sm btn-primary w-100"><i class="bi bi-save me-1"></i>{{ __('Save') }}</button></div>
                            @if($cv && $cv->files)
                                <div class="col-12 small">
                                    @foreach($cv->files as $i => $f)
                                        <label class="me-3"><input type="checkbox" name="remove_files[]" value="{{ $i }}" class="form-check-input me-1">{{ __('Remove') }} {{ $f['name'] ?? ('#' . ($i + 1)) }}</label>
                                    @endforeach
                                </div>
                            @endif
                        </form>
                    </details>
                @endif
                {{-- proof of payment for this channel: the slip + the payee's receipt, kept as a pair (2026-11-28) --}}
                @php
                    $chKey = $g['channel']?->id;
                    $chProofs = $claim->channelProofs($chKey);
                @endphp
                {{-- per channel: still possible, folded away unless it already has files (2026-12-23) --}}
                @if(in_array($claim->status, ['approved', 'paid'], true) || $chProofs->isNotEmpty())
                    <details class="mb-3" @if($chProofs->isNotEmpty()) open @endif>
                    <summary class="small text-muted mb-2">{{ __('Slip / receipt for this payment channel only (optional — usually attach in "Proof of payment of the whole claim" above)') }}</summary>
                    <div class="row g-2">
                        @foreach(['slip' => [__('Transfer slip / proof of payment'), 'bi-receipt'], 'receipt' => [__("Receipt from the payee's system"), 'bi-file-earmark-check']] as $kind => [$label, $icon])
                            @php $list = $chProofs->where('kind', $kind); @endphp
                            {{-- attach box: previews, Ctrl+V / drop, one file per upload, quiet remove (2026-11-28) --}}
                            <div class="col-md-6" data-attach-wrap @if($kind === 'slip') data-slip-channel="{{ $chKey ?? 0 }}" @endif>
                                <div class="small fw-bold mb-1"><i class="bi {{ $icon }} me-1"></i>{{ $label }}
                                    <span class="badge ms-1 {{ $list->isEmpty() ? 'bg-warning text-dark' : 'bg-success' }}" data-attach-count data-empty-text="{{ __('Not attached yet') }}">{{ $list->isEmpty() ? __('Not attached yet') : $list->count() }}</span>
                                </div>
                                <x-attach-box
                                    :files="$list->map(fn ($pf) => \App\Http\Controllers\ExpenseClaimController::proofJson($pf))->values()->all()"
                                    :upload-url="$canProof ? route('expense-claims.proofs.store', $claim) : null"
                                    :extra="['channel' => $chKey ?? 0, 'kind' => $kind]"
                                    :can-delete="$canProof"
                                    :add-label="$kind === 'slip' ? __('Add slip') : __('Add receipt')" />
                            </div>
                        @endforeach
                    </div>
                    </details>
                @endif
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light"><tr><th class="text-nowrap"><input class="form-check-input me-1" type="checkbox" data-claim-pick-all title="{{ __('Select all employees of this claim') }}" aria-label="{{ __('Select all employees of this claim') }}">{{ __('Employee') }}</th><th>{{ __('Job card') }}</th><th>{{ __('Expense items') }}</th><th>{{ __('Proof of work') }}</th><th class="text-end">{{ __('Amount') }}</th></tr></thead>
                        <tbody>
                            @foreach($g['expenses'] as $e)
                                <tr>
                                    <td><div class="d-flex gap-2 align-items-start">@include('expense_claims._pick', ['e' => $e])<div class="flex-grow-1">
                                        @include('expense_claims._person', ['emp' => $e->employee, 'fallbackId' => $e->employee_id, 'employer' => $e->employer?->display_name ?? '-', 'employerId' => $e->employer?->trashed() ? null : $e->employer?->id])
                                        @if($canEditEmp && $e->employee && ! $e->employee->trashed())
                                            <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 mt-1 small" data-claim-edit-emp="{{ $e->employee_id }}" title="{{ __('Edit the data and attachments of this employee (receipts, documents…) without leaving the claim') }}">
                                                <i class="bi bi-pencil-square me-1"></i>{{ __('Edit employee / attach documents') }}
                                            </button>
                                            @if($claim->status === 'approved' && $u->can('manage-expense-claims'))
                                                <div class="small text-success mt-1"><i class="bi bi-link-45deg me-1"></i>{{ __('Files attached here now are also added to this claim\'s receipts (until the payment is recorded).') }}</div>
                                            @endif
                                        @elseif($e->employee && $e->employee->trashed())
                                            <div class="small text-danger mt-1"><i class="bi bi-trash3 me-1"></i>{{ __('Employee deleted') }}</div>
                                        @endif
                                        {{-- the job card right here: numbers to copy, steps to tick — the same as in its menu (2026-12-23) --}}
                                        @if($wc = $workCards[$e->id] ?? null)
                                            <div class="claim-wc small mt-2 p-2 rounded border bg-body-tertiary" data-wc="{{ $e->id }}" data-wc-url="{{ $wc['toggle_url'] }}">
                                                <div class="d-flex flex-wrap gap-3 mb-1">
                                                    <span>{{ __('Request no.') }}: @if($wc['request_no'])<code class="fs-6">{{ $wc['request_no'] }}</code> <button type="button" class="pv-copy" data-copy="{{ $wc['request_no'] }}" title="{{ __('Copy') }}"><i class="bi bi-copy"></i></button>@else<span class="text-muted">-</span>@endif</span>
                                                    <span>{{ __('RA no.') }}: @if($wc['ra_no'])<code class="fs-6">{{ $wc['ra_no'] }}</code> <button type="button" class="pv-copy" data-copy="{{ $wc['ra_no'] }}" title="{{ __('Copy') }}"><i class="bi bi-copy"></i></button>@else<span class="text-muted">-</span>@endif</span>
                                                </div>
                                                @if($wc['steps'])
                                                    <div class="fw-bold text-muted mb-1"><i class="bi bi-list-check me-1"></i>{{ __('Steps of this job card') }} <span class="fw-normal">({{ __('ticking here ticks it in the menu too') }})</span></div>
                                                    <div class="d-flex flex-wrap gap-1">
                                                        @foreach($wc['steps'] as $st)
                                                            <label class="btn btn-sm py-0 px-2 claim-wc-step {{ $st['done'] ? 'btn-success' : 'btn-outline-secondary' }}">
                                                                <input type="checkbox" class="form-check-input me-1 align-middle" data-wc-step="{{ $st['id'] }}" @checked($st['done']) @disabled(! $canTick || ! $wc['toggle_url'])>{{ $st['name'] }}
                                                            </label>
                                                        @endforeach
                                                    </div>
                                                    @if($wc['note'])<div class="text-muted mt-1">{{ $wc['note'] }}</div>@endif
                                                @endif
                                            </div>
                                        @endif
                                    </div></div></td>
                                    {{-- back to the job card in its menu (2026-12-04) --}}
                                    <td class="small">@php $cardUrl = $e->cardUrl(); @endphp
                                        @if($cardUrl)<a href="{{ $cardUrl }}" class="text-decoration-none" title="{{ __('Open this job card in its menu') }}">{{ $e->context_label }} <i class="bi bi-box-arrow-up-right"></i></a>@else{{ $e->context_label }}@endif
                                        @if($e->in_group)<div><span class="badge bg-info-subtle text-info-emphasis border">{{ __('Group') }} #{{ $e->payment_channel_id }}</span></div>@endif
                                        <div class="text-muted">{{ $e->created_at->format('d/m/Y') }}</div></td>
                                    <td class="small">@foreach($e->lines as $l)<div>{{ $l->description }} <span class="text-muted">{{ number_format((float) $l->amount, 2) }}</span></div>@endforeach
                                        {{-- ผลตรวจรายคน + แก้ได้ระหว่างรออนุมัติ (2026-12-23) --}}
                                        @if($claim->status === 'pending')
                                            @if($e->review_status === 'failed')
                                                <div class="text-danger mt-1"><i class="bi bi-x-circle-fill me-1"></i>{{ __('Not pass') }}: {{ $e->review_note ?: __('No reason given') }}</div>
                                            @elseif($e->review_status === 'passed')
                                                <div class="text-success mt-1"><i class="bi bi-check-circle-fill me-1"></i>{{ __('Passed') }}</div>
                                            @elseif($e->review_status === 'fixed')
                                                <div class="text-warning-emphasis mt-1"><i class="bi bi-arrow-repeat me-1"></i>{{ __('Fixed — check again') }}</div>
                                            @endif
                                            @if($u->can('create-employee-expenses'))
                                                <button type="button" class="btn btn-sm {{ $e->review_status === 'failed' ? 'btn-warning' : 'btn-outline-secondary' }} py-0 px-2 mt-1 js-expense-btn"
                                                        data-employee-id="{{ $e->employee_id }}" data-context-type="{{ $e->context_type }}" data-context-id="{{ $e->context_id }}">
                                                    <i class="bi bi-pencil-square me-1"></i>{{ $e->review_status === 'failed' ? __('Fix') : __('Edit expense / QR / proof') }}</button>
                                            @endif
                                        @endif
                                    </td>
                                    <td><div class="xp-thumbs" data-att-gallery>
                                        @forelse($e->files as $f)
                                            <a class="xp-thumb" style="width:56px;height:56px" href="{{ $fileUrl($f) }}" target="_blank" title="{{ $f->original_name }}" data-att-view="{{ $fileUrl($f) }}" data-att-name="{{ $f->original_name }}" data-att-image="{{ $f->isImage() ? 1 : 0 }}" @unless($f->isImage()) data-pdf-thumb="{{ $fileUrl($f) }}" @endunless>
                                                @if($f->isImage())<img src="{{ $fileUrl($f) }}" alt="">@else<i class="bi bi-file-earmark-pdf text-danger"></i>@endif
                                            </a>
                                        @empty<span class="text-muted small">-</span>@endforelse
                                    </div></td>
                                    <td class="text-end fw-bold">
                                        {{ number_format((float) $e->total, 2) }}
                                        @if($expenses->count() > 1 && in_array($claim->status, ['pending', 'approved'], true) && $u->can('manage-expense-claims'))
                                            <form method="POST" action="{{ route('expense-claims.expenses.remove', [$claim, $e]) }}" class="mt-1" data-confirm="{{ __('Remove this person from the combined claim? The claim total is recalculated and this expense can be claimed again.') }}" data-confirm-danger>
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2 fw-normal"><i class="bi bi-x-circle me-1"></i>{{ __('Remove from this claim') }}</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endforeach

    {{-- the way out, at the end of the page too (2026-11-28) --}}
    {{-- on the left: the floating buttons (top / chat) sit at the bottom right --}}
    <div class="d-flex flex-wrap align-items-center gap-2 border-top pt-3 mt-2 mb-5 pb-4">
        <a href="{{ $backUrl }}" class="btn btn-success px-4 fw-semibold" data-claim-done><i class="bi bi-check2-circle me-1"></i>{{ __('Done') }}</a>
        <a href="{{ $backUrl }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>{{ __('Back to expense claims') }}</a>
    </div>
</div>
@if($canEditEmp)
    <x-edit-employee-modal />
    <x-cropper-modal />
    @include('employees.partials._edit_scripts')
@endif
@include('expense_claims._people_bar')
@push('scripts')
<script>
// an expense fixed in the popup (claim waiting for approval) → new amounts and status on this page (2026-12-23)
document.addEventListener('DOMContentLoaded', function () {
    const m = document.getElementById('expenseModal');
    if (m) m.addEventListener('hidden.bs.modal', function () { if (window.__expensesChanged) location.reload(); });
});
// "Edit employee" on a row: the same edit pop-up as the menus; the claim page stays (2026-11-28)
document.addEventListener('click', function (e) {
    const b = e.target.closest('[data-claim-edit-emp]');
    if (!b || typeof window.openEditEmployeeModal !== 'function') return;
    window.editEmployeeLockedNewTab = true; // Employees menu locked by its password: unlock in a new tab, keep this one
    // files attached now (claim approved, not paid yet) are also this claim's receipts (2026-12-23)
    window.__employeeEditExtra = { employee_id: b.dataset.claimEditEmp, expense_claim_id: {{ $claim->id }} };
    window.openEditEmployeeModal(parseInt(b.dataset.claimEditEmp, 10));
});
// saved → the names / numbers / photos on this page follow, without reloading
window.addEventListener('employee-saved', function (e) {
    const id = e.detail && e.detail.id;
    if (!id) return;
    // receipts copied to / taken off this claim (2026-12-23): no reload — the page stays where it is
    // (on this person, ready for the next one); only the parts that changed are swapped in
    const rc = e.detail.data && e.detail.data.claim_receipts;
    const receipts = rc && (rc.added || rc.removed);
    if (receipts && window.appToast) {
        const msg = @js(__('Receipts of this claim: :added added, :removed removed (from the employee\'s attachments).'));
        appToast(msg.replace(':added', rc.added).replace(':removed', rc.removed));
    }
    fetch(location.href, { credentials: 'same-origin', headers: { 'Accept': 'text/html' } })
        .then(r => (r.ok ? r.text() : Promise.reject()))
        .then(html => {
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const swap = sel => {
                const fresh = doc.querySelector(sel);
                if (fresh) document.querySelectorAll(sel).forEach(el => { el.replaceWith(fresh.cloneNode(true)); });
            };
            swap('[data-emp-person="' + id + '"]');
            if (receipts) {
                swap('[data-combined-proofs]');   // the receipt box (attach-ui picks the new box up by itself)
                swap('[data-proof-summary]');
            }
        })
        .catch(() => { if (receipts) window.appReloadKeepPlace ? appReloadKeepPlace() : location.reload(); });
});
// a step ticked on the claim = the same tick as in the job card's menu (same endpoint) — 2026-12-23
document.addEventListener('change', function (e) {
    const cb = e.target.closest('[data-wc-step]');
    if (!cb) return;
    const box = cb.closest('[data-wc]');
    const lab = cb.closest('label');
    const on = cb.checked;
    cb.disabled = true;
    fetch(box.dataset.wcUrl, {
        method: 'POST', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest',
                   'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
        body: JSON.stringify({ step_id: +cb.dataset.wcStep, completed: on }),
    }).then(r => r.json().catch(() => ({})).then(d => {
        if (!r.ok || d.success === false) throw new Error(d.message || (r.status === 403 ? @js(__('You may not tick steps of this menu.')) : @js(__('Could not save. Please try again.'))));
        lab.classList.toggle('btn-success', on);
        lab.classList.toggle('btn-outline-secondary', !on);
        if (window.appToast) appToast(on ? @js(__('Step ticked — updated in its menu too.')) : @js(__('Step unticked — updated in its menu too.')));
    })).catch(err => {
        cb.checked = !on;
        if (window.appAlert) appAlert(err.message, { icon: 'error' });
    }).finally(() => { cb.disabled = false; });
});
// editable title: show the form, hide it back on cancel (2026-12-04)
document.addEventListener('click', function (e) {
    const box = e.target.closest('[data-claim-title-box]');
    if (!box) return;
    if (e.target.closest('[data-claim-title-edit-btn]')) {
        box.querySelector('[data-claim-title-view]').style.display = 'none';
        box.querySelector('[data-claim-title-edit-btn]').style.display = 'none';
        const form = box.querySelector('[data-claim-title-form]');
        form.classList.remove('d-none');
        form.classList.add('d-flex');
        form.querySelector('input[name=title]').focus();
    } else if (e.target.closest('[data-claim-title-cancel]')) {
        box.querySelector('[data-claim-title-view]').style.display = '';
        box.querySelector('[data-claim-title-edit-btn]').style.display = '';
        const form = box.querySelector('[data-claim-title-form]');
        form.classList.add('d-none');
        form.classList.remove('d-flex');
    }
});
// a slip added / removed in an attach box: the pay button and the warning follow, without reloading (2026-11-28)
document.addEventListener('attach-box:changed', function () {
    // a slip in "the whole claim" box is enough; otherwise one per channel (2026-12-23)
    const comb = document.querySelector('[data-combined-slip]');
    const missing = comb && comb.querySelector('.atb-tile[data-file-id]') ? 0
        : Array.from(document.querySelectorAll('[data-slip-channel]')).filter(w => !w.querySelector('.atb-tile[data-file-id]')).length;
    const btn = document.querySelector('[data-pay-btn]');
    if (btn) btn.disabled = missing > 0;
    const al = document.querySelector('[data-missing-slips]');
    if (al) { al.hidden = missing === 0; al.querySelector('span').textContent = al.dataset.text.replace(':n', missing); }
});
</script>
@endpush
{{-- what goes in the PDF: ticked when pressing View PDF / PDF / ZIP (2026-11-30) --}}
@include('expense_claims._pdf_parts')
@endsection
