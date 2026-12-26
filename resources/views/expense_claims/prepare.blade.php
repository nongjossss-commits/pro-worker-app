{{-- Selection bar → Create expense claim: tick the open expenses (ExpenseClaimController::prepare) — 2026-11-27 --}}
@php
    $items = $expenses->map(fn ($e) => ['id' => $e->id, 'total' => (float) $e->total])->values();
    $byPerson = $expenses->groupBy('employee_id');
@endphp
<div x-data="expenseClaim({{ json_encode(['items' => $items]) }})">
    <template x-if="done">
        <div class="text-center py-4">
            <i class="bi bi-check-circle-fill text-success" style="font-size: 3rem;"></i>
            <div class="fs-5 my-2" x-text="done.message"></div>
            <a :href="done.url" class="btn btn-primary"><i class="bi bi-box-arrow-up-right me-1"></i>{{ __('Open the expense claim') }}</a>
        </div>
    </template>
    <div x-show="!done">
        @if($expenses->isEmpty())
            <div class="alert alert-secondary">{{ __('The selected employees have no expenses waiting to be claimed.') }}</div>
        @else
            <div class="d-flex align-items-center gap-2 mb-2">
                <label class="small"><input type="checkbox" class="form-check-input me-1" checked @change="toggleAll($event.target.checked)">{{ __('All') }}</label>
                <span class="ms-auto">{{ __('Claim total') }}: <strong class="fs-5 text-warning">฿<span x-text="money(total)"></span></strong> (<span x-text="picked.length"></span> {{ __('items') }})</span>
            </div>
            <div class="border rounded" style="max-height: 55vh; overflow-y: auto;">
                @foreach($byPerson as $list)
                    <div class="p-2 border-bottom">
                        @include('expense_claims._person', ['emp' => $list->first()->employee, 'fallbackId' => $list->first()->employee_id, 'employer' => $list->first()->employer?->display_name ?? '-', 'employerId' => $list->first()->employer?->trashed() ? null : $list->first()->employer?->id])
                        @foreach($list as $e)
                            <label class="d-flex align-items-start gap-2 ps-2 py-1 small">
                                <input type="checkbox" class="form-check-input mt-1" value="{{ $e->id }}" x-model.number="picked">
                                <span class="flex-grow-1">
                                    {{ $e->lines->map(fn ($l) => $l->description . ' ' . number_format((float) $l->amount, 2))->implode(' · ') }}
                                    <span class="text-muted">— {{ $e->context_label }} · {{ $e->created_at->format('d/m/Y') }}</span>
                                    <br><span class="text-muted"><i class="bi bi-qr-code me-1"></i>{{ $e->paymentChannel ? $e->paymentChannel->summary() . ($e->paymentChannel->is_shared ? ' (' . __('Shared') . ')' : '') : __('Payment channel not specified yet') }} · <i class="bi bi-images me-1"></i>{{ $e->files->count() }}</span>
                                </span>
                                <span class="fw-bold">{{ number_format((float) $e->total, 2) }}</span>
                            </label>
                        @endforeach
                    </div>
                @endforeach
            </div>
            <input class="form-control form-control-sm mt-3" x-model="note" placeholder="{{ __('Note on the claim (optional)') }}" maxlength="2000">
        @endif
        @if($without->isNotEmpty())
            <div class="small text-muted mt-2"><i class="bi bi-info-circle me-1"></i>{{ __('No expenses waiting:') }} {{ $without->map(fn ($e) => $e->getRawOriginal('employeeNameEn') ?: $e->employeeNameTh)->implode(', ') }}</div>
        @endif
        <div class="d-flex gap-2 justify-content-end mt-3">
            <button type="button" class="btn btn-light border" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
            @if($expenses->isNotEmpty())
                <button type="button" class="btn btn-primary" :disabled="saving || !picked.length" @click="save()">
                    <span x-show="saving" class="spinner-border spinner-border-sm me-1"></span><i class="bi bi-file-earmark-plus me-1"></i>{{ __('Create expense claim') }}
                </button>
            @endif
        </div>
    </div>
</div>
