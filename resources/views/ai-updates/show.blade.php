@extends('layouts.app')

@section('title', __('Update existing employees (AI)'))

@php
    $fieldLabel = fn ($f) => isset($fields[$f]) ? __($fields[$f]['label']) : $f;
    $levelBadge = [
        'certain' => ['bg-success', __('Certain')], 'probable' => ['bg-warning text-dark', __('Probably — please check')],
        'ambiguous' => ['bg-secondary', __('Unclear — several possible people')], 'none' => ['bg-light text-dark border', __('Not found in the system')],
        'other_employer' => ['bg-info text-dark', __('Belongs to another employer')], 'conflict' => ['bg-danger', __('Card already has a different request number')],
        'old_employer' => ['bg-dark', __('Document is under another (old) employer')],
        'other_request' => ['bg-success', __('Same person — card keeps its own request number')],
    ];
    $kindBadge = ['fill' => ['bg-primary', __('Fill empty field')], 'conflict' => ['bg-danger', __('Different value')], 'same' => ['bg-light text-dark border', __('Already correct')], 'fix' => ['bg-info text-dark', __('B.E. → C.E.')], 'renew' => ['bg-success', __('Newer document — replace')], 'older' => ['bg-secondary', __('Older than the one in the system')], 'none' => ['bg-secondary', __('This work type has no such step')]];
    $docKind = ['gov_receipt' => __('DOE receipt'), 'temp_permit' => __('Request form / temporary work permit (A4)'),
        'request_receipt' => __('Request acknowledgement'), 'bt52' => __('Form BT.52 (employer notification)'), 'bt55' => __('Form BT.55 (start-work notification)'),
        'bt_back' => __('Back of the form'), 'notice_receipt' => __('Form BT.56 (notification acknowledgement)'), 'appointment' => __('Appointment')];
@endphp

@section('content')
<div class="content-section">
    <a href="{{ route('ai-docs.index') }}" class="small"><i class="bi bi-arrow-left"></i> {{ __('AI document hub') }}</a>
    <h3 class="mt-2 mb-1">#{{ $job->id }} · {{ $job->file_name }}</h3>
    <div class="text-muted small mb-3">{{ optional($job->employer)->employerNameTh }} · {{ $job->created_at->format('d/m/Y H:i') }}
        · <i class="bi bi-upload"></i> {{ __('Imported by :name', ['name' => optional($job->user)->name ?? '—']) }}
        @if ($job->applied_at) · <i class="bi bi-person-check"></i> {{ __('Saved by :name on :d', ['name' => optional($job->applier)->name ?? '—', 'd' => $job->applied_at->format('d/m/Y H:i')]) }}@endif
    </div>

    @if (session('error'))<div class="alert alert-danger">{{ session('error') }}</div>@endif
    @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif

{{-- ───────── Excel: ยืนยันคอลัมน์ ───────── --}}
@if ($job->kind === 'excel' && $job->status === 'mapping')
    @if (count($sheets) > 1)
        <form method="POST" action="{{ route('ai-updates.sheet', $job) }}" class="mb-3 d-flex gap-2 align-items-center">
            @csrf
            <label class="small">{{ __('Sheet') }}</label>
            <select name="sheet" class="form-select form-select-sm w-auto" onchange="this.form.submit()">
                @foreach ($sheets as $i => $s)<option value="{{ $i }}" @selected(($job->options['sheet'] ?? 0) == $i)>{{ $s['name'] }} ({{ $s['rows'] }})</option>@endforeach
            </select>
        </form>
    @endif
    <div class="alert alert-info small">{{ __('Step 1 of 3 — check which column is which. Yellow rows are ones the AI is not sure about. Columns set to "Not used" are ignored.') }}</div>
    <form method="POST" action="{{ route('ai-updates.mapping', $job) }}">
        @csrf
        <div class="table-responsive">
        <table class="table table-sm align-middle">
            <thead><tr><th>{{ __('Column in Excel') }}</th><th>{{ __('Example values') }}</th><th style="min-width:220px">{{ __('Field in the system') }}</th></tr></thead>
            <tbody>
            @foreach ($job->mapping as $m)
                <tr class="{{ $m['field'] && $m['confidence'] !== 'high' ? 'table-warning' : '' }}">
                    <td class="fw-semibold">{{ $m['header'] ?: '—' }}</td>
                    <td class="small text-muted">{{ implode(' · ', array_map(fn ($v) => \Illuminate\Support\Str::limit((string) $v, 24), $m['samples'])) }}</td>
                    <td>
                        <select name="map[{{ $m['index'] }}]" class="form-select form-select-sm">
                            <option value="">— {{ __('Not used') }} —</option>
                            @foreach ($fields as $k => $f)<option value="{{ $k }}" @selected($m['field'] === $k)>{{ __($f['label']) }}</option>@endforeach
                        </select>
                        @if ($m['field'] && $m['confidence'] !== 'high')<div class="small text-warning-emphasis">{{ __('Not sure — please confirm') }}</div>@endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        <button class="btn btn-primary"><i class="bi bi-check2"></i> {{ __('Confirm columns and summarise') }}</button>
    </form>
@endif

{{-- ───────── Excel: สรุปแผน + เลือก ───────── --}}
@if ($job->kind === 'excel' && in_array($job->status, ['planned', 'done'], true))
    @php $S = $job->plan['summary']; $lines = collect($job->plan['lines']); @endphp
    <div class="card card-body mb-3">
        <div>{{ __('Found :rows rows', ['rows' => $S['rows']]) }} ·
            <span class="text-success">{{ __('certain :n', ['n' => $S['certain']]) }}</span> ·
            <span class="text-warning-emphasis">{{ __('probably :n (need your check)', ['n' => $S['probable']]) }}</span> ·
            {{ __('unclear :n', ['n' => $S['ambiguous']]) }} · {{ __('not in system :n', ['n' => $S['none']]) }} · {{ __('other employer :n', ['n' => $S['other_employer']]) }}</div>
        <div class="small text-muted mt-1">{{ __(':same values already correct · :c different values (not changed unless you tick them)', ['same' => $S['same'], 'c' => $S['conflicts']]) }}</div>
    </div>

    @if ($job->status === 'planned')
    <form method="POST" action="{{ route('ai-updates.apply-excel', $job) }}" id="aiExcelApply">
        @csrf
        <div class="card card-body mb-3">
            <div class="fw-semibold mb-2">{{ __('Step 2 of 3 — which empty fields do you want filled?') }}</div>
            @forelse ($S['fills'] as $f => $n)
                <label class="me-3"><input type="checkbox" class="form-check-input me-1 f-toggle" data-field="{{ $f }}" checked> {{ $fieldLabel($f) }} ({{ $n }})</label>
            @empty
                <span class="text-muted small">{{ __('No empty fields to fill.') }}</span>
            @endforelse
        </div>
        <div class="fw-semibold mb-2">{{ __('Step 3 of 3 — check before and after, then save') }}</div>
        <div class="table-responsive mb-3">
        <table class="table table-sm align-middle">
            <thead><tr><th></th><th>{{ __('Employee') }}</th><th>{{ __('Field') }}</th><th>{{ __('Now in system') }}</th><th>{{ __('From Excel') }}</th><th></th></tr></thead>
            <tbody>
            @foreach ($lines->where('match', 'certain') as $l)
                @foreach ($l['changes'] as $f => $c)
                    @continue($c['kind'] === 'same')
                    <tr class="{{ $c['kind'] === 'conflict' ? 'table-danger' : '' }}">
                        <td><input type="checkbox" class="form-check-input" name="pick[]" value="{{ $l['row'] }}:{{ $f }}" data-field="{{ $f }}" data-kind="{{ $c['kind'] }}" @checked($c['kind'] === 'fill')></td>
                        <td>{{ optional($people[$l['employee_id']] ?? null)->employeeNameEn }} <span class="text-muted small">({{ __('row :n', ['n' => $l['row'] + 1]) }})</span></td>
                        <td>{{ $fieldLabel($f) }}</td>
                        <td class="text-muted">{{ $c['old'] !== '' ? $c['old'] : '—' }}</td>
                        <td class="fw-semibold">{{ $c['new'] }}</td>
                        <td><span class="badge {{ $kindBadge[$c['kind']][0] }}">{{ $kindBadge[$c['kind']][1] }}</span></td>
                    </tr>
                @endforeach
            @endforeach
            </tbody>
        </table>
        </div>
        <button type="button" class="btn btn-success" id="aiExcelSave"><i class="bi bi-save"></i> {{ __('Save ticked items') }}</button>
    </form>
    @endif

    @foreach (['probable', 'ambiguous', 'none', 'other_employer'] as $lv)
        @php $g = $lines->where('match', $lv); @endphp
        @continue($g->isEmpty())
        <details class="mb-2"><summary><span class="badge {{ $levelBadge[$lv][0] }}">{{ $levelBadge[$lv][1] }}</span> {{ $g->count() }} — {{ __('not changed') }}</summary>
            <ul class="small mt-2">
            @foreach ($g as $l)
                <li>{{ __('row :n', ['n' => $l['row'] + 1]) }}: {{ $l['excel']['employeeNameEn'] ?? '' }} {{ $l['excel']['employeePassport'] ?? '' }}
                    @if ($l['employee_id']) → {{ optional($people[$l['employee_id']] ?? null)->employeeNameEn }} ({{ implode(', ', $l['evidence']) }})@endif
                    @if ($l['candidates']) → {{ collect($l['candidates'])->map(fn ($id) => optional($people[$id] ?? null)->employeeNameEn)->filter()->implode(' / ') }}@endif
                </li>
            @endforeach
            </ul>
        </details>
    @endforeach
@endif

{{-- ───────── เอกสาร: รอเครื่อง AI ───────── --}}
@if (in_array($job->kind, ['docs', 'people', 'finance'], true) && $job->status === 'queued')
    <div class="alert alert-secondary" id="aiUpdWait"><span class="spinner-border spinner-border-sm me-2"></span>{{ __('The AI computer is reading the documents. This page refreshes by itself.') }}
        <div class="small text-muted mt-1">{{ __('Started at :time — usually about 1–2 minutes per file', ['time' => $job->created_at->format('H:i')]) }}</div></div>
    @push('scripts')<script>
        // เช็คเงียบ ๆ ทุก 6 วินาที — รีเฟรชหน้าเฉพาะตอนอ่านเสร็จ (ไม่กระพริบ)
        (function poll() {
            setTimeout(() => fetch(location.href, {credentials: 'same-origin', cache: 'no-store'})
                .then(r => r.text())
                .then(t => t.includes('id="aiUpdWait"') ? poll() : location.reload())
                .catch(poll), 6000);
        })();
    </script>@endpush
@endif
@if ($job->status === 'failed')
    <div class="alert alert-danger">{{ __('Failed') }}: {{ $job->result['error'] ?? '' }}</div>
@endif

{{-- ───────── เอกสาร: แผนแนบเข้าการ์ด ───────── --}}
@if ($job->kind === 'docs' && in_array($job->status, ['planned', 'done'], true))
    @if (! empty($job->plan['unread_files']))
        <div class="alert alert-warning small">{{ __('No request number could be read from') }}: {{ implode(', ', $job->plan['unread_files']) }}</div>
    @endif
    <form method="POST" action="{{ route('ai-updates.apply-docs', $job) }}" id="aiDocsApply">
        @csrf
        @foreach ($job->plan['lines'] as $i => $l)
            @php $d = $l['doc']; $can = ! empty($l['actions']) && ! empty($l['card']) && $job->status === 'planned'; @endphp
            <div class="card mb-3 {{ $l['level'] === 'certain' ? 'border-success' : '' }}">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <div>
                            <div class="fw-semibold">{{ __('Request no.') }} {{ $l['request_no'] }}
                                <span class="badge {{ $levelBadge[$l['level']][0] }}">{{ $levelBadge[$l['level']][1] }}</span></div>
                            <div class="small text-muted">
                                {{ collect($d['kinds'] ?? [])->map(fn ($k) => $docKind[$k] ?? $k)->unique()->implode(' + ') }}
                                @if (! empty($d['total'])) · {{ number_format($d['total'], 2) }} {{ __('baht') }} @endif
                                @if (! empty($l['doc_kind'])) · <span class="badge bg-info text-dark">{{ [
                                    'change_employer' => __('Looks like: change of employer request (100 + 300)'),
                                    'notify_in' => __('Looks like: notify-in after changing employer (BT.52/55/56)'),
                                    'mou_renew' => __('Looks like: MOU renewal (1,800)'),
                                ][$l['doc_kind']['kind']] ?? '' }}</span>@endif
                                · {{ $d['name'] ?: '—' }} · {{ $d['foreign_ref'] ?: '' }}
                                · {{ __('Employer no. on document') }}: {{ implode(', ', $d['employer_tax_ids'] ?? []) ?: __('unreadable') }}
                            </div>
                            @if (! empty($d['appointment']['date']))
                                <div class="small"><i class="bi bi-calendar-event"></i> {{ __('Appointment') }}: {{ $d['appointment']['date'] }} {{ $d['appointment']['time'] }} · {{ $d['appointment']['location'] }}</div>
                            @endif
                            @if ($l['card'])
                                <div class="mt-1"><i class="bi bi-person-badge"></i> {{ $l['card']['name'] }} — {{ $l['card']['employer_name'] }}
                                    @if ($l['card']['request_no']) · {{ __('card request no.') }} {{ $l['card']['request_no'] }}@endif</div>
                            @endif
                            @foreach ($l['notes'] as $n)
                                <div class="small text-danger">{{ [
                                    'doc_employer_differs' => __('The document is under a different employer (usually the old employer before the move). Its request number will not be put on this card.'),
                                    'card_has_other_request_no' => __('This card already has a different request number. It is not overwritten.'),
                                    'doc_employer_unreadable' => __('The employer number on the document could not be read — please check it is the right card.'),
                                    'not_found' => __('No open card matches this person.'),
                                    'shared_form' => __('One form for several employees — the same pages are attached to each person.'),
                                    'kind_mismatch' => __('These documents look like a different type of work from the one you chose — please check the card is right.'),
                                ][$n] ?? $n }}</div>
                            @endforeach
                            @if ($l['candidates'])
                                <div class="small">{{ __('Possible people') }}: {{ collect($l['candidates'])->map(fn ($id) => optional($people[$id] ?? null)->employeeNameEn)->filter()->implode(' / ') }}</div>
                            @endif
                        </div>
                        <div class="d-flex gap-1">
                            @foreach (array_slice($d['images'] ?? [], 0, 4) as $img)
                                <a href="{{ route('ai-updates.file', [$job, $img]) }}" target="_blank"><img src="{{ route('ai-updates.file', [$job, str_replace('.jpg', '-t.jpg', $img)]) }}" style="height:90px" class="border rounded"></a>
                            @endforeach
                        </div>
                    </div>
                    @if ($can)
                        <div class="row g-2 align-items-center mt-2 ai-line" data-filled='@json($l['filled_slots'] ?? [])'>
                            <div class="col-auto"><label><input type="checkbox" class="form-check-input me-1" name="line[{{ $i }}][go]" value="1" @checked(in_array($l['level'], ['certain', 'other_request'], true))> <b>{{ __('Do this one') }}</b></label></div>
                            @if (in_array('set_request_no', $l['actions'], true))
                                <div class="col-auto"><label><input type="checkbox" class="form-check-input me-1" name="line[{{ $i }}][request_no]" value="1" checked> {{ __('Put the request number on the card') }}</label></div>
                            @endif
                            @if (in_array('set_appointment', $l['actions'], true))
                                <div class="col-auto"><label><input type="checkbox" class="form-check-input me-1" name="line[{{ $i }}][appointment]" value="1" checked> {{ __('Put the appointment date on the card') }}</label></div>
                            @endif
                            @if (in_array('attach', $l['actions'], true))
                            <div class="col-auto"><label><input type="checkbox" class="form-check-input me-1" name="line[{{ $i }}][attach]" value="1" checked> {{ __('Attach file to') }}</label></div>
                            <div class="col-auto">
                                <select name="line[{{ $i }}][slot]" class="form-select form-select-sm ai-slot">
                                    @foreach ($slots as $k => $label)<option value="{{ $k }}" @selected($k === 'employee_doc_3')>{{ $label }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-auto ai-mode d-none">
                                <span class="small text-danger me-1">{{ __('This slot already has a file:') }}</span>
                                <label class="me-2"><input type="radio" name="line[{{ $i }}][mode]" value="replace"> {{ __('Replace') }}</label>
                                <label><input type="radio" name="line[{{ $i }}][mode]" value="append"> {{ __('Add to it') }}</label>
                            </div>
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        @endforeach
        @if ($job->status === 'planned' && collect($job->plan['lines'])->filter(fn ($l) => ! empty($l['actions']) && ! empty($l['card']))->isNotEmpty())
            <button type="button" class="btn btn-success" id="aiDocsSave"><i class="bi bi-save"></i> {{ __('Save ticked items') }}</button>
        @endif
    </form>
@endif

{{-- ───────── เอกสารของลูกจ้างเอง → อัปเดตคนเดิม ───────── --}}
@if (in_array($job->kind, ['workflow', 'resolution'], true) && in_array($job->status, ['planned', 'done'], true))
    @php $ap = $job->options['appointment'] ?? []; $can = $job->status === 'planned'; $tick = ($job->options['action'] ?? '') === 'tick'; @endphp
    @if ($tick)
    <div class="alert alert-info small">{{ __('Proposed by the AI from a chat command. Nothing is saved yet. Ticking here is the same as ticking the step on the Workflow card — it never finishes the job or moves the employee; do that yourself on the card.') }}</div>
    <form method="POST" action="{{ route('ai-updates.apply-workflow', $job) }}" id="aiWfApply">@csrf
        <div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr><th></th><th>{{ __('Employee') }}</th><th>{{ __('Employer') }}</th><th>{{ __('Work type') }}</th><th>{{ __('Current step') }}</th><th>{{ __('Will tick') }}</th><th></th></tr></thead>
            <tbody>@foreach ($job->plan['lines'] as $i => $l)
                <tr>
                    <td>@if ($can && $l['kind'] === 'fill')<input type="checkbox" class="form-check-input" name="pick[{{ $i }}]" value="1" checked>@endif</td>
                    <td>{{ $l['name'] }}</td><td class="small">{{ $l['employer'] }}</td><td class="small">{{ $l['work_type'] }}</td><td class="small">{{ $l['step'] }}</td>
                    <td class="small">{{ $l['tick_names'] ?: '—' }}</td>
                    <td><span class="badge {{ $kindBadge[$l['kind']][0] }}">{{ $l['kind'] === 'fill' ? __('Tick') : $kindBadge[$l['kind']][1] }}</span></td>
                </tr>
            @endforeach</tbody>
        </table></div>
        @if ($can)<button type="button" class="btn btn-primary" id="aiWfSave"><i class="bi bi-check2-square"></i> {{ __('Tick the selected steps') }}</button>@endif
    </form>
    @else
    <div class="alert alert-info small">{{ __('Proposed by the AI from a chat command. Nothing is saved yet. Cards without an appointment are ticked; cards that already have a different appointment are not ticked — tick them only if the new one should replace it.') }}</div>
    <div class="mb-2"><b>{{ __('New appointment') }}:</b> {{ \Illuminate\Support\Carbon::parse($ap['date'])->format('d/m/Y H:i') }} @if (! empty($ap['location'])) · {{ $ap['location'] }} @endif</div>
    <form method="POST" action="{{ route('ai-updates.apply-workflow', $job) }}" id="aiWfApply">@csrf
        <div class="table-responsive"><table class="table table-sm align-middle">
            <thead><tr><th></th><th>{{ __('Employee') }}</th><th>{{ __('Employer') }}</th><th>{{ __('Work type') }}</th><th>{{ __('Current step') }}</th><th>{{ __('Current appointment') }}</th><th></th></tr></thead>
            <tbody>@foreach ($job->plan['lines'] as $i => $l)
                <tr>
                    <td>@if ($can && $l['kind'] !== 'same')<input type="checkbox" class="form-check-input" name="pick[{{ $i }}]" value="1" @checked($l['kind'] === 'fill')>@endif</td>
                    <td>{{ $l['name'] }}</td><td class="small">{{ $l['employer'] }}</td><td class="small">{{ $l['work_type'] }}</td><td class="small">{{ $l['step'] }}</td>
                    <td class="small">{{ $l['old_date'] ? \Illuminate\Support\Carbon::parse($l['old_date'])->format('d/m/Y H:i') : '—' }} @if ($l['old_location']) · {{ $l['old_location'] }} @endif</td>
                    <td><span class="badge {{ $kindBadge[$l['kind']][0] }}">{{ $kindBadge[$l['kind']][1] }}</span></td>
                </tr>
            @endforeach</tbody>
        </table></div>
        @if ($can)<button type="button" class="btn btn-primary" id="aiWfSave"><i class="bi bi-check2-circle"></i> {{ __('Save ticked appointments') }}</button>@endif
    </form>
    @endif
@endif

@if (in_array($job->kind, ['people', 'batch'], true) && in_array($job->status, ['planned', 'done'], true))
    @php
        $plabel = ['employeePassport' => __('Passport No.'), 'passportType' => __('Passport type'), 'passportExpiryDate' => __('Passport expiry'), 'employeeDob' => __('Date of birth'),
            'employeeNationality' => __('Nationality'), 'visaExpiryDate' => __('Visa expiry'), 'employeeWorkPermit' => __('Work permit No.'), 'workPermitExpiryDate' => __('Work permit expiry'),
            'employee_id_number' => __('ID number'), 'pinkCardNo' => __('Pink card No.'), 'name_list_number' => __('RA No. (outsource)'),
            'employeeNameTh' => __('Full Name (TH)'), 'job_title' => __('Job title'), 'department' => __('Department'), 'startDate' => __('Start date'),
            'ninetyDayReportDate' => __('90-day report'), 'passport_issue_date' => __('Passport issue date'), 'workPermitIssueDate' => __('Work permit issue date'),
            'visaEndorsementDate' => __('Visa endorsement date'), 'sso_issue_date' => __('SSO issue date'), 'sso_expiry_date' => __('SSO expiry date'), 'insurance_expiry_date' => __('Insurance expiry date')];
    @endphp
    @if ($job->kind === 'batch')
        <div class="alert alert-info small">{{ __('Proposed by the AI from a chat command for set #:id. Nothing is saved yet. Empty fields are ticked; people who already have a different value are not ticked — tick them only if the new value should replace it.', ['id' => $job->ai_doc_job_id]) }}
            @if ($job->docJob)<a href="{{ route('ai-docs.show', $job->docJob) }}" target="_blank">{{ __('Open the set') }}</a>@endif</div>
    @else
    <div class="alert alert-info small">{{ __('Each file was matched to an employee already in the system. Empty fields are ticked to fill; different values are not ticked. Files go to slots that are still empty unless you choose otherwise.') }}</div>
    @endif
    <form method="POST" action="{{ route('ai-updates.apply-people', $job) }}" id="aiPeopleApply">
        @csrf
        @foreach ($job->plan['lines'] as $i => $l)
            @php $p = $l['employee_id'] ? ($people[$l['employee_id']] ?? null) : null; $can = $p && in_array($l['level'], ['certain', 'probable'], true) && $job->status === 'planned'; @endphp
            <div class="card mb-3 {{ $l['level'] === 'certain' ? 'border-success' : ($l['level'] === 'probable' ? 'border-warning' : '') }}" data-aidv-scope="{{ $i }}">
                <div class="card-header d-flex flex-wrap gap-2 align-items-center">
                    <b>{{ $l['file'] }}</b>
                    <span class="badge {{ $levelBadge[$l['level']][0] ?? 'bg-secondary' }}">{{ $l['level'] === 'probable' ? __('Same name only — please confirm the person') : ($levelBadge[$l['level']][1] ?? $l['level']) }}</span>
                    @if ($p)<span class="ms-auto"><i class="bi bi-person"></i> <a href="{{ route('employees.edit', $p->id) }}" target="_blank">{{ $p->employeeNameEn }}</a>
                        · {{ optional(\App\Models\Employer::find($p->employer_id))->employerNameTh }}</span>@endif
                </div>
                <div class="card-body">
                    @if ($l['candidates'])
                        <div class="small">{{ __('Possible people') }}: {{ collect($l['candidates'])->map(fn ($id) => optional($people[$id] ?? null)->employeeNameEn)->filter()->implode(' / ') }}</div>
                    @elseif (! $p)
                        <div class="small text-muted">{{ __('No employee with this passport, work permit, ID number or exact name was found. You can create them with the button at the bottom of this page.') }}</div>
                    @endif
                    @if ($can && $l['level'] === 'probable')
                        <label class="d-block mb-2"><input type="checkbox" class="form-check-input me-1" name="line[{{ $i }}][person]" value="1"> <b>{{ __('Yes, this is the same person') }}</b></label>
                    @endif
                    @if ($p && isset($l['current']))
                        {{-- 2026-12-10: ทุกช่อง แก้ได้ · ช่องที่ AI อ่านได้อยู่บน · ช่องอื่นกรอกเพิ่มเองได้ (AI จะจำว่าค่านั้นอยู่ตรงไหนในเอกสาร) --}}
                        @php
                            $isDate = fn ($f) => in_array($f, \App\Services\AiAssistant\AiFieldLearn::DATE_FIELDS, true);
                            $aiRows = collect($l['changes'])->reject(fn ($c) => $c['kind'] === 'same')->keys()->all();
                            $sameRows = collect($l['changes'])->where('kind', 'same')->keys()->all();
                            $otherRows = collect(\App\Http\Controllers\AiUpdateController::PEOPLE_FIELDS)->reject(fn ($f) => isset($l['changes'][$f]))->values()->all();
                            $row = function ($f, $c) use ($i, $l, $can, $isDate, $plabel, $kindBadge) {
                                $val = $c['value'] ?? '';
                                $cur = $l['current'][$f] ?? '';
                                $checked = $c && in_array($c['kind'], ['fill', 'fix', 'renew'], true);
                                return ['f' => $f, 'label' => $plabel[$f] ?? \App\Services\AiAssistant\AiAccuracy::label($f), 'cur' => $cur, 'val' => $val, 'c' => $c, 'checked' => $checked, 'date' => $isDate($f)];
                            };
                        @endphp
                        <table class="table table-sm align-middle mb-1 ai-people-fields">
                            <thead><tr><th style="width:2rem"></th><th>{{ __('Field') }}</th><th>{{ __('Now in system') }}</th><th>{{ __('Value to save (you can edit)') }}</th><th></th></tr></thead>
                            <tbody>
                            @foreach ($aiRows as $f)
                                @php $r = $row($f, $l['changes'][$f]); @endphp
                                <tr class="{{ $r['c']['kind'] === 'conflict' ? 'table-danger' : ($r['c']['kind'] === 'renew' ? 'table-success' : '') }}">
                                    <td>@if ($can)<input type="checkbox" class="form-check-input ai-pick" name="line[{{ $i }}][pick][{{ $f }}]" value="1" @checked($r['checked'])>@endif</td>
                                    <td>{{ $r['label'] }}</td>
                                    <td class="text-muted">{{ $r['cur'] !== '' ? $r['cur'] : '—' }}</td>
                                    <td>@if ($can)<input type="{{ $r['date'] ? 'date' : 'text' }}" data-aidv-field="{{ $f }}" class="form-control form-control-sm ai-val {{ ! empty($r['c']['unsure']) ? 'border-warning' : '' }}" name="line[{{ $i }}][val][{{ $f }}]" value="{{ $r['val'] }}">@else<b>{{ $r['c']['new'] }}</b>@endif</td>
                                    <td><span class="badge {{ $kindBadge[$r['c']['kind']][0] }}">{{ $kindBadge[$r['c']['kind']][1] }}</span>@if (! empty($r['c']['unsure'])) <span class="badge bg-warning text-dark">{{ __('unsure') }}</span>@endif</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                        @if ($sameRows)<div class="small text-muted mb-1">{{ __(':n field(s) already correct.', ['n' => count($sameRows)]) }}</div>@endif
                        @if ($can)
                            <details class="mb-2"><summary class="small text-primary">{{ __('Other fields you can fill in (:n) — the AI learns where the value is in the document', ['n' => count($otherRows) + count($sameRows)]) }}</summary>
                                <table class="table table-sm align-middle mb-0 ai-people-fields"><tbody>
                                @foreach (array_merge($sameRows, $otherRows) as $f)
                                    @php $r = $row($f, null); @endphp
                                    <tr>
                                        <td style="width:2rem"><input type="checkbox" class="form-check-input ai-pick" name="line[{{ $i }}][pick][{{ $f }}]" value="1"></td>
                                        <td>{{ $r['label'] }}</td>
                                        <td class="text-muted">{{ $r['cur'] !== '' ? $r['cur'] : '—' }}</td>
                                        <td><input type="{{ $r['date'] ? 'date' : 'text' }}" data-aidv-field="{{ $f }}" class="form-control form-control-sm ai-val" name="line[{{ $i }}][val][{{ $f }}]" value="" placeholder="{{ $r['cur'] !== '' ? __('Leave empty to keep') : '' }}"></td>
                                        <td></td>
                                    </tr>
                                @endforeach
                                </tbody></table>
                            </details>
                        @endif
                    @elseif ($p && $l['changes'])
                        <table class="table table-sm align-middle mb-2">
                            <thead><tr><th></th><th>{{ __('Field') }}</th><th>{{ __('Now in system') }}</th><th>{{ __('From the document') }}</th><th></th></tr></thead>
                            <tbody>
                            @foreach ($l['changes'] as $f => $c)
                                @continue($c['kind'] === 'same')
                                <tr class="{{ $c['kind'] === 'conflict' ? 'table-danger' : ($c['kind'] === 'renew' ? 'table-success' : '') }}">
                                    <td>@if ($can)<input type="checkbox" class="form-check-input" name="line[{{ $i }}][pick][{{ $f }}]" value="1" @checked(in_array($c['kind'], ['fill', 'fix', 'renew'], true))>@endif</td>
                                    <td>{{ $plabel[$f] ?? \App\Services\AiAssistant\AiAccuracy::label($f) }}</td>
                                    <td class="text-muted">{{ $c['old'] !== '' ? $c['old'] : '—' }}</td>
                                    <td class="fw-semibold {{ ! empty($c['unsure']) ? 'bg-warning-subtle' : '' }}">{{ $c['new'] }}</td>
                                    <td><span class="badge {{ $kindBadge[$c['kind']][0] }}">{{ $kindBadge[$c['kind']][1] }}</span></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                        @php $same = collect($l['changes'])->where('kind', 'same')->count(); @endphp
                        @if ($same)<div class="small text-muted mb-2">{{ __(':n field(s) already correct.', ['n' => $same]) }}</div>@endif
                    @endif
                    @if ($p && isset($l['images']) && $l['images'])
                        {{-- 2026-12-10: แต่ละรูปเลือกช่องเองได้ (ค่าเริ่มต้น = ช่องที่ AI วาง) · ย้ายช่อง = AI จำไว้ครั้งหน้า --}}
                        <div class="small fw-semibold mt-2">{{ __('Files — check each page goes to the right slot') }}</div>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                        @foreach ($l['images'] as $k => $im)
                            <div class="border rounded p-1 text-center" style="width: 150px">
                                <a href="{{ route('ai-updates.file', [$job, $im['img']]) }}" data-aidv="{{ route('ai-updates.file', [$job, $im['img']]) }}" data-aidv-key="{{ $im['img'] }}" data-aidv-label="{{ $l['file'] }} · {{ $im['slot'] ? ($slots[$im['slot']] ?? $im['slot']) : __('not placed') }}"><img src="{{ route('ai-updates.file', [$job, preg_replace('/\.jpg$/', '-t.jpg', $im['img'])]) }}" onerror="this.onerror=null;this.src=this.parentNode.href" style="height:90px;max-width:140px;object-fit:contain" class="d-block mx-auto"></a>
                                @if ($can)
                                    <select class="form-select form-select-sm mt-1" name="line[{{ $i }}][place][{{ $k }}]" style="font-size:11px">
                                        <option value="">{{ __('— Do not attach —') }}</option>
                                        @foreach ($slots as $sk => $sl)<option value="{{ $sk }}" @selected($im['slot'] === $sk)>{{ $sl }}</option>@endforeach
                                    </select>
                                @else <div class="small">{{ $im['slot'] ? ($slots[$im['slot']] ?? $im['slot']) : '—' }}</div> @endif
                            </div>
                        @endforeach
                        </div>
                        @if ($can && ! empty($l['filled_slots']))
                            <div class="small text-muted mb-1">{{ __('If a page goes into a slot that already has a file:') }}</div>
                            @foreach ($l['filled_slots'] as $fs)
                                @php $rep = in_array($fs, $l['replace_slots'] ?? [], true); @endphp
                                <div class="small d-flex gap-2 align-items-center"><span style="min-width: 14rem">{{ $slots[$fs] ?? $fs }}</span>
                                    <label><input type="radio" name="line[{{ $i }}][mode][{{ $fs }}]" value="append" @checked(! $rep)> {{ __('Add to it') }}</label>
                                    <label><input type="radio" name="line[{{ $i }}][mode][{{ $fs }}]" value="replace" @checked($rep)> {{ __('Replace') }}</label>
                                    @if ($rep)<span class="badge bg-success">{{ __('Newer document') }}</span>@endif
                                </div>
                            @endforeach
                        @endif
                    @else
                    @if ($p && $l['slots'])
                        <div class="small fw-semibold">{{ __('Attach files') }}</div>
                        @foreach ($l['slots'] as $slot => $imgs)
                            @php $has = in_array($slot, $l['filled_slots'] ?? [], true); @endphp
                            <div class="d-flex flex-wrap gap-2 align-items-center small mb-1">
                                @if ($can)<input type="checkbox" class="form-check-input" name="line[{{ $i }}][attach][{{ $slot }}]" value="1" @checked(! $has || in_array($slot, $l['replace_slots'] ?? [], true))>@endif
                                <span>{{ $slots[$slot] ?? $slot }} ({{ count($imgs) }})</span>
                                @foreach (array_slice($imgs, 0, 3) as $img)<a href="{{ route('ai-updates.file', [$job, $img]) }}" target="_blank"><img src="{{ route('ai-updates.file', [$job, preg_replace('/\.jpg$/', '-t.jpg', $img)]) }}" onerror="this.onerror=null;this.src=this.parentNode.href" style="height:40px" class="border rounded"></a>@endforeach
                                @php $rep = in_array($slot, $l['replace_slots'] ?? [], true); @endphp
                                @if ($has && $can)
                                    <span class="{{ $rep ? 'text-success' : 'text-danger' }}">{{ $rep ? __('Newer document — replace the old file?') : __('This slot already has a file:') }}</span>
                                    <label><input type="radio" name="line[{{ $i }}][mode][{{ $slot }}]" value="replace" @checked($rep)> {{ __('Replace') }}</label>
                                    <label><input type="radio" name="line[{{ $i }}][mode][{{ $slot }}]" value="append"> {{ __('Add to it') }}</label>
                                @endif
                            </div>
                        @endforeach
                    @endif
                    @endif
                </div>
            </div>
        @endforeach
        @if ($job->status === 'planned')
            <button type="button" class="btn btn-success" id="aiPeopleSave"><i class="bi bi-save"></i> {{ __('Save ticked items') }}</button>
        @endif
    </form>
    @php $notFound = $job->kind === 'people' ? collect($job->plan['lines'] ?? [])->where('level', 'none')->count() : 0; @endphp
    @if ($notFound && \App\Services\AiAssistant\DocsHub::canCreate(auth()->user()))
        {{-- คนที่ไม่พบในระบบ → ไปหน้าสร้างลูกจ้างจากเอกสาร (ใช้ผลอ่านเดิม) --}}
        <form method="POST" action="{{ route('ai-updates.people-to-create', $job) }}" class="mt-3">@csrf
            <button class="btn btn-outline-primary"><i class="bi bi-person-plus"></i> {{ __('Create the :n person(s) not found as new employees', ['n' => $notFound]) }}</button>
            <span class="small text-muted ms-2">{{ __('Opens "Create employees from documents" with what the AI already read — no second reading.') }}</span>
        </form>
    @endif
@endif

{{-- ───────── ฝ่ายการเงิน: สลิป ↔ ใบเสร็จ (รายงานอย่างเดียว) ───────── --}}
@if ($job->kind === 'finance' && $job->status === 'done')
    @php
        $fp = $job->plan ?? []; $sm = $fp['summary'] ?? []; $rc = collect($fp['receipts'] ?? [])->keyBy('key');
        $money = fn ($v) => $v === null ? '—' : number_format((float) $v, 2);
        $noteTxt = ['ok_fee' => [__('OK — 10 baht payment fee'), 'bg-success'], 'ok_same' => [__('OK — same amount'), 'bg-success'],
            'amount_diff' => [__('Amounts differ — please check'), 'bg-danger'], 'no_amount' => [__('Amount not readable — please check'), 'bg-warning text-dark'],
            'ambiguous' => [__('Several receipts fit — please check'), 'bg-warning text-dark'], 'no_receipt' => [__('No receipt found for this slip'), 'bg-secondary']];
        $kindTxt = ['change_employer' => __('Change of employer request (100 + 300)'), 'mou_renew' => __('MOU renewal (1,800)'), 'notify_in' => __('Notify-in')];
    @endphp
    <div class="alert alert-info small">{{ __('Report only — nothing in the program was changed. Slips are paired with receipts by request number, or by amount and date. A slip 10 baht higher than its receipt is the payment fee.') }}</div>
    <div class="row g-2 mb-3">
        @foreach ([['slips', __('Slips')], ['receipts', __('DOE receipts')], ['matched', __('Paired')], ['slips_alone', __('Slips without a receipt')], ['receipts_alone', __('Receipts without a slip')]] as [$k, $lb])
            <div class="col"><div class="card card-body text-center py-2"><div class="fs-4 fw-semibold">{{ $sm[$k] ?? 0 }}</div><div class="small text-muted">{{ $lb }}</div></div></div>
        @endforeach
    </div>
    <div class="small mb-3">{{ __('Paid by slips') }}: <b>{{ $money($sm['paid'] ?? 0) }}</b> · {{ __('Receipts total') }}: <b>{{ $money($sm['receipts_total'] ?? 0) }}</b> · {{ __('Payment fees in paired items') }}: <b>{{ $money($sm['fees'] ?? 0) }}</b></div>

    <h6>{{ __('Slips') }}</h6>
    <div class="table-responsive mb-3"><table class="table table-sm align-middle">
        <thead><tr><th></th><th>{{ __('File') }}</th><th>{{ __('Amount') }}</th><th>{{ __('Date') }}</th><th>{{ __('Reference') }}</th><th>{{ __('Paired receipt') }}</th><th>{{ __('Result') }}</th></tr></thead>
        <tbody>@forelse ($fp['slips'] ?? [] as $s)
            @php $r = $s['match'] ? ($rc[$s['match']] ?? null) : null; @endphp
            <tr>
                <td>@if ($s['image'])<a href="{{ route('ai-updates.file', [$job, $s['image']]) }}" target="_blank"><img src="{{ route('ai-updates.file', [$job, preg_replace('/\.jpg$/', '-t.jpg', $s['image'])]) }}" onerror="this.onerror=null;this.src=this.parentNode.href" style="height:48px" class="border rounded"></a>@endif</td>
                <td class="small">{{ $s['file'] }} · {{ __('page :n', ['n' => $s['page']]) }}</td>
                <td>{{ $money($s['amount']) }} @if ($s['amount'] !== null && ! $s['sure'])<span class="badge bg-warning text-dark">{{ __('unsure') }}</span>@endif</td>
                <td class="small">{{ $s['date'] ? \Illuminate\Support\Carbon::parse($s['date'])->format('d/m/Y') : '—' }} {{ $s['time'] }}</td>
                <td class="small">{{ $s['ref'] ?: '—' }}@if (! empty($s['request_nos']))<div class="text-muted">{{ implode(', ', $s['request_nos']) }}</div>@endif</td>
                <td class="small">@if ($r){{ $r['request_no'] }} · {{ $r['name'] ?: '—' }} · {{ $money($r['total']) }} <span class="text-muted">({{ $s['how'] === 'request_no' ? __('by request number') : __('by amount and date') }})</span>@else — @endif</td>
                <td><span class="badge {{ $noteTxt[$s['note']][1] ?? 'bg-secondary' }}">{{ $noteTxt[$s['note']][0] ?? $s['note'] }}</span></td>
            </tr>
        @empty <tr><td colspan="7" class="text-muted">{{ __('No payment slips were found in these files.') }}</td></tr> @endforelse</tbody>
    </table></div>

    <h6>{{ __('DOE receipts') }}</h6>
    <div class="table-responsive"><table class="table table-sm align-middle">
        <thead><tr><th>{{ __('Request No.') }}</th><th>{{ __('Name') }}</th><th>{{ __('Receipt amount') }}</th><th>{{ __('Payment date') }}</th><th>{{ __('Looks like') }}</th><th>{{ __('Slip') }}</th></tr></thead>
        <tbody>@forelse ($fp['receipts'] ?? [] as $r)
            <tr class="@if ($r['slip'] === null) table-warning @endif">
                <td>{{ $r['request_no'] }}</td><td class="small">{{ $r['name'] ?: '—' }}<div class="text-muted">{{ $r['file'] }}</div></td>
                <td>{{ $money($r['total']) }}</td><td class="small">{{ $r['date'] ? \Illuminate\Support\Carbon::parse($r['date'])->format('d/m/Y') : '—' }}</td>
                <td class="small">{{ $kindTxt[$r['kind']] ?? '—' }}</td>
                <td class="small">@if ($r['slip'] !== null){{ $money($fp['slips'][$r['slip']]['amount'] ?? null) }}@else <span class="text-danger">{{ __('No slip') }}</span>@endif</td>
            </tr>
        @empty <tr><td colspan="6" class="text-muted">{{ __('No DOE receipts were found in these files.') }}</td></tr> @endforelse</tbody>
    </table></div>
@endif

{{-- ───────── ผลที่บันทึกแล้ว ───────── --}}
@if ($job->status === 'done' && $job->kind !== 'finance')
    <div class="alert alert-success mt-3">
        {{ __('Saved on :d', ['d' => optional($job->applied_at)->format('d/m/Y H:i')]) }} — {{ __(':n employee(s) updated.', ['n' => count($job->result['updated'] ?? [])]) }}
        @if (! empty($job->result['skipped'])) {{ __(':n item(s) skipped because the data changed in the meantime.', ['n' => $job->result['skipped']]) }}@endif
        @foreach ($job->result['errors'] ?? [] as $er)<div class="small text-danger">{{ $er }}</div>@endforeach
    </div>
@endif

    <form method="POST" action="{{ route('ai-updates.destroy', $job) }}" class="mt-4" id="aiUpdDel">@csrf @method('DELETE')
        @if ($job->user_id === auth()->id() || auth()->user()->hasRole('super-admin'))<button type="button" class="btn btn-outline-danger btn-sm" id="aiUpdDelBtn"><i class="bi bi-trash"></i> {{ __('Delete this job') }}</button>@endif
    </form>
</div>
@include('partials._ai_doc_viewer')
@endsection

@push('scripts')
<script>
document.querySelectorAll('.f-toggle').forEach(t => t.addEventListener('change', () => {
    document.querySelectorAll(`#aiExcelApply input[name="pick[]"][data-kind="fill"][data-field="${t.dataset.field}"]`).forEach(c => c.checked = t.checked);
}));
document.querySelectorAll('.ai-line').forEach(row => {
    const filled = JSON.parse(row.dataset.filled || '[]'), sel = row.querySelector('.ai-slot'), mode = row.querySelector('.ai-mode');
    if (!sel || !mode) return;
    const sync = () => { const has = filled.includes(sel.value); mode.classList.toggle('d-none', !has); if (!has) mode.querySelectorAll('input').forEach(r => r.checked = false); };
    sel.addEventListener('change', sync); sync();
});
function confirmSubmit(btnId, formId, msg, check) {
    const b = document.getElementById(btnId); if (!b) return;
    b.addEventListener('click', async () => {
        if (check && !check()) return;
        if (await appConfirm(msg)) document.getElementById(formId).submit();
    });
}
confirmSubmit('aiExcelSave', 'aiExcelApply', @json(__('Save the ticked items to the employees now?')));
confirmSubmit('aiDocsSave', 'aiDocsApply', @json(__('Fill in the request numbers and attach the files for the ticked items now?')), () => {
    for (const row of document.querySelectorAll('.ai-line')) {
        const go = row.querySelector('input[name$="[go]"]'), at = row.querySelector('input[name$="[attach]"]'), mode = row.querySelector('.ai-mode');
        if (go && go.checked && at && at.checked && mode && !mode.classList.contains('d-none') && !mode.querySelector('input:checked')) {
            appAlert(@json(__('Some slots already have a file. Please choose Replace or Add to it for each.'))); return false;
        }
    }
    return true;
});
confirmSubmit('aiPeopleSave', 'aiPeopleApply', @json(__('Save the ticked items to the employees now?')));
// แผงดูเอกสาร: ช่องที่กรอกตอนเปิดดูหน้าเอกสาร → ส่งไปกับฟอร์มว่าดูจากหน้าไหน (ให้ AI เรียนรู้ได้ตรงหน้า)
document.addEventListener('input', () => {
    const form = document.getElementById('aiPeopleApply'), seen = window.aiDocViewer?.seen || {};
    if (!form) return;
    for (const [scope, fields] of Object.entries(seen)) {
        for (const [f, key] of Object.entries(fields)) {
            const name = `line[${scope}][seen][${f}]`;
            let h = form.querySelector(`input[type=hidden][name="${name}"]`);
            if (!h) { h = document.createElement('input'); h.type = 'hidden'; h.name = name; form.appendChild(h); }
            h.value = key;
        }
    }
});
// แก้ค่าในช่องกรอก = ติ๊กช่องนั้นให้อัตโนมัติ (ลบจนว่าง = เอาติ๊กออก)
document.querySelectorAll('.ai-people-fields .ai-val').forEach(el => el.addEventListener('input', () => {
    const cb = el.closest('tr')?.querySelector('.ai-pick');
    if (cb) cb.checked = el.value.trim() !== '';
}));
confirmSubmit('aiWfSave', 'aiWfApply', @json(($job->options['action'] ?? '') === 'tick' ? __('Tick these steps on the Workflow cards now?') : __('Save the ticked appointments to the Workflow cards now?')));
confirmSubmit('aiUpdDelBtn', 'aiUpdDel', @json(__('Delete this job? Data already saved to employees stays.')));
</script>
@endpush
