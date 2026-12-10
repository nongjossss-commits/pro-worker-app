@extends('layouts.app')

@section('title', __('Update existing employees (AI)'))

@section('content')
<div class="content-section">
    <h2 class="mb-1"><i class="bi bi-arrow-repeat"></i> {{ __('Update existing employees (AI)') }}</h2>
    <p class="text-muted mb-3">{{ __('The AI only proposes. It never erases data, only fills empty fields for people it is sure about, and never overwrites a different value unless you tick it yourself. Nothing is saved until you confirm.') }}</p>

    @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="row g-3 mb-4">
        {{-- 2026-12-10: เอกสารที่มาเพิ่มทีหลังของลูกจ้างที่มีอยู่แล้ว — ไม่ต้องเลือกเมนู / ประเภทงาน --}}
        <div class="col-12">
            <form method="POST" action="{{ route('ai-updates.people') }}" enctype="multipart/form-data" class="card card-body border-primary">
                @csrf
                <h5><i class="bi bi-person-lines-fill text-primary"></i> {{ __('More documents for employees already in the system') }}</h5>
                <p class="small text-muted mb-2">{{ __('Passport, visa, pink card, work permit, receipts — any mix, one or many people. The AI finds each person (passport / work permit / ID no., or name + date of birth), fills empty fields, puts files into empty slots, and when a document is a newer one (expires later) it proposes replacing the old value and file. People not found can be sent on to "create new employees" with one click. Nothing is saved until you approve.') }}</p>
                <div class="d-flex flex-wrap gap-2 align-items-end">
                    <div><label class="form-label small mb-0">{{ __('Employer (optional — helps find the person)') }}</label>
                        <select name="employer_id" class="form-select form-select-sm" style="min-width: 16rem">
                            <option value="">{{ __('All employers') }}</option>
                            @foreach ($employers as $e)<option value="{{ $e->id }}">{{ $e->employerNameTh ?: $e->employerNameEn }}</option>@endforeach
                        </select></div>
                    <input type="file" name="files[]" class="form-control form-control-sm" style="max-width: 30rem" multiple required accept=".pdf,.jpg,.jpeg,.png">
                    <button class="btn btn-primary btn-sm"><i class="bi bi-upload"></i> {{ __('Send to AI') }}</button>
                </div>
            </form>
        </div>
        <div class="col-lg-6">
            <form method="POST" action="{{ route('ai-updates.excel') }}" enctype="multipart/form-data" class="card card-body h-100">
                @csrf
                <h5><i class="bi bi-file-earmark-excel text-success"></i> {{ __('From the customer\'s Excel file') }}</h5>
                <p class="small text-muted">{{ __('Any column order or language (Thai / English / Chinese). People are matched by passport, work permit, ID no., pink card and similar numbers.') }}</p>
                <label class="form-label">{{ __('Employer') }}</label>
                <select name="employer_id" class="form-select mb-2" required>
                    <option value="">{{ __('-- Select --') }}</option>
                    @foreach ($employers as $e)<option value="{{ $e->id }}">{{ $e->employerNameTh ?: $e->employerNameEn }}</option>@endforeach
                </select>
                <input type="file" name="file" class="form-control mb-3" required accept=".xlsx,.xls,.csv">
                <button class="btn btn-success mt-auto"><i class="bi bi-upload"></i> {{ __('Read the file') }}</button>
            </form>
        </div>
        <div class="col-lg-6">
            <form method="POST" action="{{ route('ai-updates.docs') }}" enctype="multipart/form-data" class="card card-body h-100" id="aiUpdDocs">
                @csrf
                <h5><i class="bi bi-receipt text-primary"></i> {{ __('Receipts / request forms → job cards') }}</h5>
                <p class="small text-muted">{{ __('The AI reads the request number, RA / ID no. and employer from each receipt, finds the open job card, fills in the request number and attaches the file.') }}</p>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label">{{ __('Menu') }}</label>
                        <select name="menu" class="form-select" id="aiUpdMenu" required>
                            <option value="workflow">Workflow</option>
                            <option value="pre_production">Pre-Production</option>
                            <option value="registration">{{ __('Registration Resolution') }}</option>
                            <option value="renewal">{{ __('Renewal Resolution') }}</option>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label">{{ __('Employer') }}</label>
                        <select name="employer_id" class="form-select" required>
                            <option value="">{{ __('-- Select --') }}</option>
                            @foreach ($employers as $e)<option value="{{ $e->id }}">{{ $e->employerNameTh ?: $e->employerNameEn }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-6" data-for="workflow pre_production">
                        <label class="form-label">{{ __('Work type') }}</label>
                        <select name="work_type_id" class="form-select">
                            <option value="">{{ __('All') }}</option>
                            @foreach ($workTypes as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-6 d-none" data-for="registration renewal">
                        <label class="form-label">{{ __('Resolution tab') }}</label>
                        <select name="tab_id" class="form-select">
                            <option value="">{{ __('All') }}</option>
                            @foreach ($tabs as $t)<option value="{{ $t->id }}" data-type="{{ $t->type }}">{{ $t->name }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-12">
                        <input type="file" name="files[]" class="form-control" multiple required accept=".pdf,.jpg,.jpeg,.png">
                    </div>
                </div>
                <button class="btn btn-primary mt-3"><i class="bi bi-upload"></i> {{ __('Send to AI') }}</button>
            </form>
        </div>
        <div class="col-12">
            <form method="POST" action="{{ route('ai-updates.slips') }}" enctype="multipart/form-data" class="card card-body">
                @csrf
                <h5><i class="bi bi-cash-coin text-warning"></i> {{ __('Check payment slips against DOE receipts') }}</h5>
                <p class="small text-muted mb-2">{{ __('Send the slips and the receipts together (mixed files are fine). The AI pairs them by request number, or by amount and date — a slip 10 baht higher than its receipt is the payment fee, not an error. Report only: nothing in the program is changed.') }}</p>
                <div class="d-flex gap-2 flex-wrap">
                    <input type="file" name="files[]" class="form-control" style="max-width: 32rem" multiple required accept=".pdf,.jpg,.jpeg,.png">
                    <button class="btn btn-warning"><i class="bi bi-search"></i> {{ __('Check') }}</button>
                </div>
            </form>
        </div>
    </div>

    <h5>{{ __('My update jobs') }}</h5>
    <div class="list-group">
        @forelse ($jobs as $j)
            <a href="{{ route('ai-updates.show', $j) }}" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
                <span>#{{ $j->id }} · {{ $j->created_at->format('d/m/Y H:i') }} · <i class="bi {{ $j->kind === 'excel' ? 'bi-file-earmark-excel' : 'bi-receipt' }}"></i> {{ $j->file_name }}
                    · {{ optional($j->employer)->employerNameTh }}</span>
                <span class="badge {{ ['done' => 'bg-success', 'failed' => 'bg-danger', 'planned' => 'bg-warning text-dark'][$j->status] ?? 'bg-secondary' }}">
                    {{ ['mapping' => __('Check columns'), 'queued' => __('AI is reading'), 'planned' => __('Waiting for your decision'), 'done' => __('Saved'), 'failed' => __('Failed')][$j->status] ?? $j->status }}
                </span>
            </a>
        @empty
            <div class="text-muted small">{{ __('No update jobs yet.') }}</div>
        @endforelse
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const menu = document.getElementById('aiUpdMenu');
    const sync = () => document.querySelectorAll('#aiUpdDocs [data-for]').forEach(el => {
        el.classList.toggle('d-none', !el.dataset.for.split(' ').includes(menu.value));
        el.querySelectorAll('option[data-type]').forEach(o => o.hidden = o.dataset.type !== menu.value);
    });
    menu.addEventListener('change', sync); sync();
})();
</script>
@endpush
