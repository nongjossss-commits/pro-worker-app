{{-- One job card's work expenses (EmployeeExpenseController::panel) — 2026-11-27 --}}
@php
    $emp = $ctx->employee;
    $nameEn = trim(($emp->employeeTitleEn ?? '') . ' ' . ($emp->getRawOriginal('employeeNameEn') ?? ''));
    $nameTh = trim(($emp->employeeTitleTh ?? '') . ' ' . ($emp->employeeNameTh ?? ''));
    $channelJson = $channels->map(fn ($c) => [
        'id' => $c->id,
        'label' => $c->summary() . ($c->is_shared ? ' · ' . __('shared by :n expenses', ['n' => $c->expenses_count]) : ''),
    ])->values();
    $fileUrl = fn ($f) => route('employee-expenses.file', $f);
    $chanFiles = fn ($c) => collect($c->files ?? [])->map(fn ($f, $i) => ['url' => route('payment-channels.file', [$c->id, $i]), 'name' => $f['name'] ?? '', 'image' => str_starts_with($f['mime'] ?? '', 'image/')]);
    // where the money of this card's expenses is: not claimed / on a claim / paid (2026-11-28)
    $byStage = $expenses->groupBy(fn ($e) => $e->stage());
    $stageSum = fn ($st) => (float) ($byStage[$st] ?? collect())->sum('total');
    $waiting = ($byStage['pending'] ?? collect())->count() + ($byStage['approved'] ?? collect())->count();
    $paidN = ($byStage['paid'] ?? collect())->count();
    $openN = ($byStage['open'] ?? collect())->count();
    $proofUrl = fn ($pf) => route('expense-claims.proofs.file', $pf);
@endphp
<div x-data="expenseForm({{ json_encode([
        'ctx' => ['employee_id' => $emp->id, 'type' => $ctx->type, 'id' => $ctx->id],
        'channels' => $channelJson,
        'canRecord' => $canRecord && $ctx->open,
        'hasExpenses' => $expenses->isNotEmpty(),
    ], JSON_UNESCAPED_UNICODE) }})">

    {{-- who / which card --}}
    <div class="d-flex flex-wrap align-items-center gap-3 mb-3 p-2 rounded border bg-body-tertiary">
        <img src="{{ $emp->photo_url }}" class="rounded-circle" style="width:48px;height:48px;object-fit:cover" alt="">
        <div class="flex-grow-1">
            <div class="fw-bold">{{ $nameEn ?: $nameTh }}</div>
            @if($nameEn && $nameTh)<div class="small text-muted">{{ $nameTh }}</div>@endif
            <div class="small"><i class="bi bi-building me-1"></i>{{ $emp->employer?->display_name ?? '-' }} · <i class="bi bi-kanban me-1"></i>{{ $ctx->label }}
                {{-- back to the job card itself — e.g. opened from the Expense Claims page (2026-12-04) --}}
                @if($cardUrl)<a href="{{ $cardUrl }}" class="ms-1 text-decoration-none" title="{{ __('Open this job card in its menu') }}"><i class="bi bi-box-arrow-up-right me-1"></i>{{ __('Go to the job card') }}</a>@endif
            </div>
        </div>
        <div class="d-flex flex-wrap gap-3 text-end">
            <div>
                <div class="small text-muted">{{ __('Not claimed yet') }} ({{ $openN }})</div>
                <div class="fs-6 fw-bold {{ $openN ? 'text-warning' : 'text-muted' }}">฿{{ number_format($stageSum('open'), 2) }}</div>
            </div>
            <div>
                <div class="small text-muted">{{ __('On a claim, not paid yet') }} ({{ $waiting }})</div>
                <div class="fs-6 fw-bold {{ $waiting ? 'text-info' : 'text-muted' }}">฿{{ number_format($stageSum('pending') + $stageSum('approved'), 2) }}</div>
            </div>
            <div>
                <div class="small text-muted">{{ __('Paid') }} ({{ $paidN }})</div>
                <div class="fs-6 fw-bold {{ $paidN ? 'text-success' : 'text-muted' }}">฿{{ number_format($stageSum('paid'), 2) }}</div>
            </div>
        </div>
    </div>
    @if($expenses->isNotEmpty())
        {{-- one line that says it all: everything paid, or what is still open --}}
        @if($paidN === $expenses->count())
            <div class="alert alert-success py-2 small mb-3"><i class="bi bi-check-circle-fill me-1"></i>{{ __('All expenses on this card are paid.') }}</div>
        @elseif($paidN > 0)
            <div class="alert alert-warning py-2 small mb-3"><i class="bi bi-exclamation-circle-fill me-1"></i>{{ __('Partly paid: :paid of :all expenses paid — :rest still to be paid.', ['paid' => $paidN, 'all' => $expenses->count(), 'rest' => $expenses->count() - $paidN]) }}</div>
        @endif
    @endif
    @unless($ctx->open)
        <div class="alert alert-secondary py-2 small"><i class="bi bi-lock me-1"></i>{{ __('This job card is finished or cancelled — expenses can be viewed but no new ones added.') }}</div>
    @endunless

    {{-- this card's expenses --}}
    @forelse($expenses as $e)
        @php
            $json = [
                'id' => $e->id,
                'lines' => $e->lines->map(fn ($l) => ['description' => $l->description, 'amount' => (float) $l->amount])->values(),
                'note' => $e->note,
                'payment_channel_id' => $e->payment_channel_id,
                'files' => $e->files->map(fn ($f) => ['id' => $f->id, 'name' => $f->original_name, 'url' => $fileUrl($f), 'image' => $f->isImage()])->values(),
            ];
        @endphp
        <div class="xp-card {{ $e->isLocked() ? 'is-locked' : '' }}">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <span class="fw-bold">฿{{ number_format((float) $e->total, 2) }}</span>
                <span class="small text-muted">{{ $e->created_at->format('d/m/Y H:i') }} · {{ $e->creator->name ?? '-' }}</span>
                @php $stage = $e->stage(); @endphp
                <span class="badge bg-{{ \App\Models\EmployeeExpense::STAGE_COLORS[$stage] }} {{ $stage === 'open' ? 'text-dark' : '' }}">
                    <i class="bi {{ $stage === 'paid' ? 'bi-check-circle-fill' : ($stage === 'open' ? 'bi-hourglass' : ($e->isLocked() ? 'bi-lock-fill' : 'bi-unlock')) }} me-1"></i>{{ \App\Models\EmployeeExpense::stageLabel($stage) }}@if($stage === 'paid' && $e->claim?->paid_at) · {{ $e->claim->paid_at->format('d/m/Y') }}@endif
                </span>
                @if($e->claim && $stage !== 'open')
                    {{-- the whole claim (it may hold other people's expenses too) in Finance --}}
                    @if($canSeeClaims)
                        <a href="{{ route('expense-claims.show', $e->claim) }}" target="_blank" rel="noopener" class="badge bg-light text-dark border text-decoration-none" title="{{ __('Open this claim in Finance') }}">
                            <i class="bi bi-receipt me-1"></i>{{ $e->claim->claim_no }} <i class="bi bi-box-arrow-up-right ms-1"></i>
                        </a>
                    @else
                        <span class="badge bg-light text-dark border"><i class="bi bi-receipt me-1"></i>{{ $e->claim->claim_no }}</span>
                    @endif
                @endif
                @if($e->in_group)
                    <span class="badge bg-info-subtle text-info-emphasis border"><i class="bi bi-collection-fill me-1"></i>{{ __('Group') }} #{{ $e->payment_channel_id }}</span>
                @endif
                <span class="ms-auto d-flex flex-wrap gap-1">
                    {{-- shortcut to the Expense Claims page, this expense (or its whole group) ticked (2026-12-04) --}}
                    @if($canSeeClaims && ! $e->isOnClaim())
                        <a href="{{ route('expense-claims.index', $e->in_group ? ['view' => 'waiting', 'wgroup' => $e->payment_channel_id] : ['view' => 'waiting', 'wexp' => [$e->id]]) }}" class="btn btn-sm btn-outline-secondary py-0" title="{{ __('Open on the Expense Claims page, ticked and ready to claim') }}">
                            <i class="bi bi-receipt me-1"></i>{{ $e->in_group ? __('Group on Expense Claims') : __('Go to Expense Claims') }}
                        </a>
                    @endif
                    @if($canRecord && $e->in_group)
                        {{-- a group's expense is changed in the group (2026-11-28) --}}
                        <button type="button" class="btn btn-sm btn-outline-info py-0" @click="window.expenseOpenGroup({{ $e->payment_channel_id }}, @js($ctx->menu), @js($ctx->tab), [])"><i class="bi bi-folder2-open me-1"></i>{{ __('Open group') }}</button>
                    @elseif($canRecord && ! $e->isLocked())
                        <button type="button" class="btn btn-sm btn-outline-primary py-0" @click="startEdit(@js($json))"><i class="bi bi-pencil"></i> {{ __('Edit') }}</button>
                        @unless($e->isOnClaim())
                            <button type="button" class="btn btn-sm btn-outline-danger py-0" @click="remove(@js(['id' => $e->id]))"><i class="bi bi-trash"></i></button>
                        @endunless
                    @endif
                    @if($canDelete && $e->in_group && ! $e->isOnClaim())
                        {{-- take just this person out of the group: their expense is deleted, nothing left waiting (2026-12-04) --}}
                        <button type="button" class="btn btn-sm btn-outline-danger py-0" @click="window.expenseDeleteMany([{{ $e->id }}], @js(__('Take this person out of group #:id? Their expense in the group is deleted — nothing stays waiting to be claimed.', ['id' => $e->payment_channel_id])))"><i class="bi bi-person-dash me-1"></i>{{ __('Remove from group') }}</button>
                    @elseif($canDelete && ! $canRecord && ! $e->isOnClaim())
                        <button type="button" class="btn btn-sm btn-outline-danger py-0" @click="window.expenseDeleteMany([{{ $e->id }}])"><i class="bi bi-trash"></i></button>
                    @endif
                </span>
            </div>
            {{-- ตรวจรายคน / ตีกลับ (2026-12-23) --}}
            @if($e->isOnClaim() && ! $e->isLocked())
                @if($e->review_status === 'failed')
                    <div class="alert alert-danger py-1 px-2 small mb-2"><i class="bi bi-arrow-return-left me-1"></i><strong>{{ __('Returned for fixing') }}</strong>
                        — {{ $e->review_note ?: __('No reason given') }} <span class="text-muted">({{ $e->reviewer->name ?? '-' }} · {{ $e->reviewed_at?->format('d/m/Y H:i') }})</span>
                        <div>{{ __('Fix it here, then press "Send back for checking" in "Returned for fixing" (top bar) or on the claim page.') }}</div></div>
                @else
                    <div class="small text-muted mb-2"><i class="bi bi-unlock me-1"></i>{{ __('On claim :no, waiting for approval — it can still be changed; the claim total follows.', ['no' => $e->claim?->claim_no]) }}
                        @if($e->review_status === 'passed')<span class="text-success ms-1"><i class="bi bi-check-circle-fill"></i> {{ __('Passed') }}</span>@elseif($e->review_status === 'fixed')<span class="text-warning-emphasis ms-1"><i class="bi bi-arrow-repeat"></i> {{ __('Fixed — check again') }}</span>@endif
                    </div>
                @endif
            @endif
            <table class="table table-sm mb-2 small">
                @foreach($e->lines as $l)
                    <tr><td>{{ $l->description }}</td><td class="text-end" style="width:130px">{{ number_format((float) $l->amount, 2) }}</td></tr>
                @endforeach
            </table>
            @if($e->note)<div class="small fst-italic text-muted mb-2">{{ $e->note }}</div>@endif
            <div class="row g-2 small">
                <div class="col-md-6">
                    <div class="fw-bold mb-1"><i class="bi bi-qr-code me-1"></i>{{ __('Payment channel') }}</div>
                    @if($e->paymentChannel)
                        <div>{{ $e->paymentChannel->summary() }}
                            @if($e->paymentChannel->is_shared)<span class="badge bg-info-subtle text-info-emphasis border ms-1"><i class="bi bi-people-fill me-1"></i>{{ __('Shared') }}</span>@endif
                        </div>
                        <div class="xp-thumbs mt-1" data-att-gallery>
                            @foreach($chanFiles($e->paymentChannel) as $f)
                                <a class="xp-thumb" href="{{ $f['url'] }}" target="_blank" rel="noopener" title="{{ $f['name'] }}" data-att-view="{{ $f['url'] }}" data-att-name="{{ $f['name'] }}" data-att-image="{{ $f['image'] ? 1 : 0 }}" @unless($f['image']) data-pdf-thumb="{{ $f['url'] }}" @endunless>
                                    @if($f['image'])<img src="{{ $f['url'] }}" alt="">@else<i class="bi bi-file-earmark-pdf fs-3 text-danger"></i>@endif
                                </a>
                            @endforeach
                        </div>
                    @else
                        <span class="text-muted">{{ __('Not specified yet') }}</span>
                        @if($e->claim && in_array($stage, ['approved', 'paid'], true))<div class="text-muted">{{ __('(paid as set on the claim)') }}</div>@endif
                    @endif
                </div>
                <div class="col-md-6">
                    <div class="fw-bold mb-1"><i class="bi bi-images me-1"></i>{{ __('Proof of work') }} ({{ $e->files->count() }})</div>
                    <div class="xp-thumbs" data-att-gallery>
                        @forelse($e->files as $f)
                            <a class="xp-thumb" href="{{ $fileUrl($f) }}" target="_blank" rel="noopener" title="{{ $f->original_name }}" data-att-view="{{ $fileUrl($f) }}" data-att-name="{{ $f->original_name }}" data-att-image="{{ $f->isImage() ? 1 : 0 }}" @unless($f->isImage()) data-pdf-thumb="{{ $fileUrl($f) }}" @endunless>
                                @if($f->isImage())<img src="{{ $fileUrl($f) }}" alt="">@else<i class="bi bi-file-earmark-pdf fs-3 text-danger"></i>@endif
                            </a>
                        @empty
                            <span class="text-muted">-</span>
                        @endforelse
                    </div>
                </div>
            </div>
            @if($e->claim && in_array($stage, ['approved', 'paid'], true))
                {{-- how it was approved and paid, with the proof of payment of its payment channel --}}
                @php
                    $c = $e->claim;
                    // its channel's proofs + the ones attached together for the whole claim (2026-12-23)
                    $proofs = $c->channelProofs($e->payment_channel_id)->concat($c->combinedProofs());
                @endphp
                <div class="xp-paybox mt-2 p-2 rounded border {{ $stage === 'paid' ? 'border-success bg-success-subtle' : 'border-info bg-info-subtle' }} bg-opacity-25 small">
                    <div class="d-flex flex-wrap gap-3">
                        <span><i class="bi bi-check2-circle me-1"></i>{{ __('Approved') }} {{ optional($c->approved_at)->format('d/m/Y') }} · {{ $c->approval_method === 'paper' ? $c->approval_signer_name . ' (' . __('signed on paper') . ')' : ($c->approver->name ?? '-') }}</span>
                        @if($stage === 'paid')
                            <span><i class="bi bi-cash-coin me-1"></i>{{ __('Paid') }} {{ $c->paid_at->format('d/m/Y') }} · {{ $c->payer->name ?? '-' }}</span>
                            <span><i class="bi bi-bank me-1"></i>{{ $c->paidBankAccount ? $c->paidBankAccount->bank_name . ' ' . $c->paidBankAccount->account_number : __('No account (not posted to the books)') }}</span>
                        @else
                            <span class="text-info-emphasis"><i class="bi bi-hourglass-split me-1"></i>{{ __('Waiting for Finance to pay') }}</span>
                        @endif
                    </div>
                    <div class="mt-1">
                        <span class="fw-bold"><i class="bi bi-receipt me-1"></i>{{ __('Proof of payment') }} ({{ $proofs->count() }})</span>
                        @if($proofs->isEmpty())
                            <span class="text-muted">— {{ __('not attached yet') }}</span>
                        @elseif($financeOpen)
                            <div class="xp-thumbs mt-1" data-att-gallery>
                                @foreach($proofs as $pf)
                                    <a class="xp-thumb" href="{{ $proofUrl($pf) }}" target="_blank" rel="noopener" title="{{ ($pf->kind === 'slip' ? __('Transfer slip') : __('Receipt')) . ' · ' . $pf->original_name }}"
                                       data-att-view="{{ $proofUrl($pf) }}" data-att-name="{{ ($pf->kind === 'slip' ? __('Transfer slip') : __('Receipt')) . ' · ' . $pf->original_name }}" data-att-image="{{ $pf->isImage() ? 1 : 0 }}" @unless($pf->isImage()) data-pdf-thumb="{{ $proofUrl($pf) }}" @endunless>
                                        @if($pf->isImage())<img src="{{ $proofUrl($pf) }}" alt="">@else<i class="bi bi-file-earmark-pdf fs-3 text-danger"></i>@endif
                                        <span class="xp-kind">{{ $pf->kind === 'slip' ? __('Slip') : __('Receipt') }}</span>
                                    </a>
                                @endforeach
                            </div>
                        @elseif($canSeeClaims)
                            <a href="{{ route('expense-claims.show', $c) }}" target="_blank" rel="noopener" class="ms-1">{{ __('View them on the claim (Finance password)') }} <i class="bi bi-box-arrow-up-right"></i></a>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    @empty
        <div class="text-center text-muted py-3">{{ __('No expenses on this job card yet.') }}</div>
    @endforelse
    @if($elsewhere)
        <div class="small text-muted mb-2"><i class="bi bi-info-circle me-1"></i>{{ __('This employee has :n more expense(s) on other job cards.', ['n' => $elsewhere]) }}</div>
    @endif

    {{-- add / edit --}}
    <template x-if="canRecord">
        <div>
            <button type="button" class="btn btn-warning" x-show="!showForm || editingId" @click="startNew()"><i class="bi bi-plus-lg me-1"></i>{{ __('Add expense') }}</button>
            <div x-show="showForm" x-ref="form" class="border border-warning rounded-3 p-3 mt-3 bg-warning-subtle bg-opacity-10">
                <div class="fw-bold mb-2" x-text="editingId ? @js(__('Edit expense')) : @js(__('New expense'))"></div>

                <label class="form-label small fw-bold mb-1">{{ __('Items to claim') }}</label>
                <datalist id="xpSuggest">@foreach($suggestions as $s)<option value="{{ $s }}">@endforeach</datalist>
                <template x-for="(l, i) in lines" :key="i">
                    <div class="d-flex gap-2 mb-2 xp-line-row">
                        <input type="text" class="form-control form-control-sm" list="xpSuggest" x-model="l.description" placeholder="{{ __('e.g. change of employer fee, insurance') }}" maxlength="255">
                        <input type="number" class="form-control form-control-sm text-end" x-model="l.amount" step="0.01" min="0" placeholder="0.00">
                        <button type="button" class="btn btn-sm btn-outline-danger" @click="removeLine(i)" title="{{ __('Remove') }}"><i class="bi bi-x-lg"></i></button>
                    </div>
                </template>
                <div class="d-flex align-items-center mb-3">
                    <button type="button" class="btn btn-sm btn-outline-warning" @click="addLine()"><i class="bi bi-plus-lg me-1"></i>{{ __('Add item') }}</button>
                    <span class="ms-auto fw-bold">{{ __('Total') }} ฿<span x-text="money(total)"></span></span>
                </div>

                <label class="form-label small fw-bold mb-1"><i class="bi bi-qr-code me-1"></i>{{ __('Payment channel') }}</label>
                <div class="d-flex flex-wrap gap-3 mb-2 small">
                    <label x-show="editingId"><input type="radio" class="form-check-input me-1" value="keep" x-model="channelMode">{{ __('Keep as it is') }}</label>
                    <label x-show="channels.length"><input type="radio" class="form-check-input me-1" value="existing" x-model="channelMode">{{ __('Use one already recorded') }}</label>
                    <label><input type="radio" class="form-check-input me-1" value="new" x-model="channelMode">{{ __('New (QR / bank account)') }}</label>
                    <label><input type="radio" class="form-check-input me-1" value="none" x-model="channelMode">{{ __('Not yet') }}</label>
                </div>
                <select class="form-select form-select-sm mb-3" x-show="channelMode === 'existing'" x-model="channelId">
                    <template x-for="c in channels" :key="c.id"><option :value="String(c.id)" x-text="c.label"></option></template>
                </select>
                <div class="row g-2 mb-3" x-show="channelMode === 'new'">
                    <div class="col-md-3">
                        <select class="form-select form-select-sm" x-model="channel.kind">
                            <option value="qr">QR Code</option>
                            <option value="bank">{{ __('Bank account') }}</option>
                            <option value="other">{{ __('Other') }}</option>
                        </select>
                    </div>
                    <div class="col-md-3"><input class="form-control form-control-sm" x-model="channel.payee_name" placeholder="{{ __('Payee name') }}"></div>
                    <div class="col-md-3"><input class="form-control form-control-sm" x-model="channel.bank_name" placeholder="{{ __('Bank') }}"></div>
                    <div class="col-md-3"><input class="form-control form-control-sm" x-model="channel.account_number" placeholder="{{ __('Account number') }}"></div>
                    <div class="col-12"><input class="form-control form-control-sm" x-model="channel.note" placeholder="{{ __('Note (e.g. reference no.)') }}"></div>
                    <div class="col-12">
                        <div class="xp-drop" tabindex="0" @paste="pasteFiles('channelFiles', $event)" @dragover.prevent @drop.prevent="dropFiles('channelFiles', $event)">
                            <div class="small text-muted mb-1">{{ __('QR code / payment file — choose, drop here, or click here and press Ctrl+V') }}</div>
                            <input type="file" class="form-control form-control-sm mb-2" accept="image/*,application/pdf" multiple @change="addFiles('channelFiles', $event.target.files); $event.target.value = ''">
                            <div class="xp-thumbs">
                                <template x-for="(f, i) in channelFiles" :key="i">
                                    <div class="xp-thumb"><template x-if="f.url"><img :src="f.url" alt=""></template><span x-show="!f.url" x-text="f.name"></span><button type="button" class="xp-x" @click="dropFile('channelFiles', i)">×</button></div>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                <label class="form-label small fw-bold mb-1"><i class="bi bi-images me-1"></i>{{ __('Proof of work (e.g. screenshot of the filing) — as many as needed') }}</label>
                <div class="xp-drop mb-3" tabindex="0" @paste="pasteFiles('evidence', $event)" @dragover.prevent @drop.prevent="dropFiles('evidence', $event)">
                    <input type="file" class="form-control form-control-sm mb-2" accept="image/*,application/pdf" multiple @change="addFiles('evidence', $event.target.files); $event.target.value = ''">
                    <div class="small text-muted mb-1">{{ __('Choose files, drop them here, or click here and press Ctrl+V to paste a screenshot.') }}</div>
                    <div class="xp-thumbs">
                        <template x-for="f in existingFiles" :key="'o' + f.id">
                            <div class="xp-thumb" :class="removeFiles.includes(f.id) ? 'is-removed' : ''">
                                <template x-if="f.image"><img :src="f.url" alt=""></template><span x-show="!f.image" x-text="f.name"></span>
                                <button type="button" class="xp-x" @click="toggleRemove(f.id)" :title="removeFiles.includes(f.id) ? @js(__('Keep')) : @js(__('Remove'))" x-text="removeFiles.includes(f.id) ? '↺' : '×'"></button>
                            </div>
                        </template>
                        <template x-for="(f, i) in evidence" :key="'n' + i">
                            <div class="xp-thumb"><template x-if="f.url"><img :src="f.url" alt=""></template><span x-show="!f.url" x-text="f.name"></span><button type="button" class="xp-x" @click="dropFile('evidence', i)">×</button></div>
                        </template>
                    </div>
                </div>

                <input class="form-control form-control-sm mb-3" x-model="note" placeholder="{{ __('Note (optional)') }}" maxlength="2000">
                <div class="d-flex gap-2 justify-content-end">
                    <button type="button" class="btn btn-light border" @click="showForm = false; editingId = null">{{ __('Cancel') }}</button>
                    <button type="button" class="btn btn-warning" :disabled="saving" @click="save()">
                        <span x-show="saving" class="spinner-border spinner-border-sm me-1"></span><i class="bi bi-save me-1" x-show="!saving"></i>{{ __('Save expense') }}
                    </button>
                </div>
                <div class="small text-muted mt-2"><i class="bi bi-info-circle me-1"></i>{{ __('Saving only records the expense here. Accounting puts it on an expense claim later (select employees → Manage selected → Create expense claim).') }}</div>
            </div>
        </div>
    </template>
</div>
