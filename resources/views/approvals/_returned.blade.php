{{-- ตีกลับรอแก้ไข (2026-12-23): ใบเบิกที่ผู้ตรวจติ๊ก "ไม่ผ่าน" บางคน — ฝ่ายบัญชีที่ได้รับมอบหมาย / คนสร้างใบเบิก /
     คนที่บันทึกรายการของคนที่ไม่ผ่าน เห็นรายการเดียวกัน ใครแก้ก็ได้ แล้วกด "ส่งตรวจอีกครั้ง" --}}
<form method="GET" class="card mb-3"><div class="card-body py-2 row g-2 align-items-end">
    <input type="hidden" name="tab" value="returned">
    <div class="col-sm-6 col-lg-4">
        <label class="form-label small mb-1">{{ __('Search') }}</label>
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="{{ __('Claim no., title, note…') }}">
    </div>
    <div class="col-auto">
        <button class="btn btn-sm btn-primary"><i class="bi bi-search"></i></button>
        @if(array_filter($filters))
            <a href="{{ route('approvals.index', ['tab' => 'returned']) }}" class="btn btn-sm btn-outline-secondary">{{ __('Clear') }}</a>
        @endif
    </div>
</div></form>

@forelse($claims as $c)
    @php
        $failed = $c->expenses->where('review_status', 'failed');
        $others = $c->expenses->where('review_status', '!=', 'failed');
    @endphp
    <div class="card mb-2 border-danger-subtle" data-returned-claim="{{ $c->id }}">
        <div class="card-body py-2">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                <div>
                    <span class="badge bg-danger me-1"><i class="bi bi-arrow-return-left me-1"></i>{{ __('Returned for fixing') }}</span>
                    <a href="{{ route('expense-claims.show', $c) }}" class="fw-bold text-decoration-none">{{ $c->claim_no }}</a>
                    @if($c->title)<span class="fw-bold ms-1">· {{ $c->title }}</span>@endif
                    <div class="small text-muted mt-1">
                        <i class="bi bi-person-x me-1"></i>{{ __('Sent back by :user at :at', ['user' => $c->returnedBy->name ?? '-', 'at' => $c->review_returned_at?->format('d/m/Y H:i')]) }}
                        · <i class="bi bi-person me-1"></i>{{ __('Made by') }} {{ $c->creator->name ?? '-' }}
                    </div>
                    <div class="small mt-1 text-danger-emphasis fw-bold">{{ __(':n employee(s) to fix', ['n' => $failed->count()]) }}
                        @if($others->isNotEmpty())<span class="text-muted fw-normal">· {{ __('the other :n passed', ['n' => $others->count()]) }}</span>@endif
                    </div>
                </div>
                <div class="text-end">
                    <div class="fs-5 fw-bold">{{ number_format((float) $c->total, 2) }} <span class="small fw-normal">{{ __('baht') }}</span></div>
                    <div class="d-flex gap-1 justify-content-end mt-1">
                        <a href="{{ route('expense-claims.show', $c) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-box-arrow-up-right me-1"></i>{{ __('Open') }}</a>
                        @if(\App\Services\Approvals\ClaimReview::canFix(auth()->user(), $c))
                            <form method="POST" action="{{ route('approvals.resubmit', $c) }}" class="d-inline"
                                  data-confirm="{{ __('Fixed everything in :no? It goes back to the approvers to check the employees again.', ['no' => $c->claim_no]) }}">
                                @csrf<button class="btn btn-sm btn-success"><i class="bi bi-send-check me-1"></i>{{ __('Send back for checking') }}</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
            <div class="table-responsive mt-2" data-att-gallery>
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light"><tr><th class="text-nowrap"><input class="form-check-input me-1" type="checkbox" data-claim-pick-all title="{{ __('Select all employees of this claim') }}" aria-label="{{ __('Select all employees of this claim') }}">{{ __('Employee') }}</th><th>{{ __('Why not pass') }}</th><th>{{ __('Expense items') }}</th><th>{{ __('Files (QR / proof of work)') }}</th><th class="text-end">{{ __('Amount') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach($failed as $e)
                            <tr>
                                <td><div class="d-flex gap-2 align-items-start">@include('expense_claims._pick', ['e' => $e])<div class="flex-grow-1">@include('expense_claims._person', ['emp' => $e->employee, 'fallbackId' => $e->employee_id, 'employer' => $e->employer?->display_name ?? '-', 'employerId' => $e->employer?->trashed() ? null : $e->employer?->id])
                                    <div class="small text-muted">{{ $e->menuLabel() }}@if($e->context_label) · {{ $e->context_label }}@endif · {{ __('Recorded by') }} {{ $e->creator->name ?? '-' }}</div></div></div></td>
                                <td class="small">
                                    <div class="text-danger"><i class="bi bi-x-circle-fill me-1"></i>{{ $e->review_note ?: __('No reason given') }}</div>
                                    <div class="text-muted">{{ $e->reviewer->name ?? '-' }} · {{ $e->reviewed_at?->format('d/m/Y H:i') }}</div>
                                </td>
                                <td class="small">
                                    @foreach($e->lines as $l)
                                        <div>{{ $l->description }} <span class="text-muted">· {{ number_format((float) $l->amount, 2) }}</span></div>
                                    @endforeach
                                </td>
                                <td>@include('approvals._files', ['e' => $e])</td>
                                <td class="text-end fw-bold">{{ number_format((float) $e->total, 2) }}</td>
                                <td class="text-end">
                                    {{-- the same popup as on the job card: lines, QR / account, proof of work --}}
                                    <button type="button" class="btn btn-sm btn-warning js-expense-btn" data-employee-id="{{ $e->employee_id }}" data-context-type="{{ $e->context_type }}" data-context-id="{{ $e->context_id }}">
                                        <i class="bi bi-pencil-square me-1"></i>{{ __('Fix') }}</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@empty
    <div class="card"><div class="card-body text-center text-muted py-5">
        <i class="bi bi-check2-all fs-1 d-block mb-2 text-success"></i>{{ __('Nothing is waiting to be fixed.') }}
    </div></div>
@endforelse

{{-- after a fix in the popup: show the new amounts --}}
<script>
    document.addEventListener('DOMContentLoaded', () => {
        const m = document.getElementById('expenseModal');
        if (m) m.addEventListener('hidden.bs.modal', () => { if (window.__expensesChanged) location.reload(); });
    });
</script>
