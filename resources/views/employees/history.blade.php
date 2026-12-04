@extends('layouts.app')
@section('title', 'ลูกจ้างที่ถูกแจ้งออก')

@section('content')
<x-help-button manual="employment_history" title="{{ __('Employment History') }}" />
<div class="p-4 p-md-5 content-section">
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="mb-0">
        ลูกจ้างที่ถูกแจ้งออกทั้งหมด (รวม: {{ $totalEmployees }} คน)
    </h4>
</div>

<div class="card p-3 mb-3">
    <div class="d-flex flex-column flex-md-row flex-wrap justify-content-md-between align-items-center gap-3">
        <form method="GET" action="{{ route('employees.history') }}" class="d-flex flex-wrap align-items-center gap-2">
            <x-live-search-filter
                pick-field="employee_pick_id,job_owner_pick_id"
                endpoint="{{ route('employees.history.preview_search_combined') }}"
                name="employer_filter_name"
                id-target="employer_filter_id"
                id-value="{{ request('employer_filter_id') }}"
                placeholder="{{ __('Search employee, employer or job owner (name, ID, passport...)') }}"
                value="{{ request('employer_filter_name') }}"
                class="form-control form-control-sm"
                style="width: 340px;"
            />
            <x-live-search-filter
                endpoint="{{ route('employees.history.preview_search') }}"
                name="search"
                placeholder="{{ request('employer_filter_id') ? __('Search within this employer...') : (request('employer_filter_name') ? __('Narrow these results (employee, employer, job owner...)') : __('Pick an employer above to narrow further')) }}"
                value="{{ request('search') }}"
                class="form-control form-control-sm"
                style="width: 340px;"
                :disabled="!request('employer_filter_id') && !request('employer_filter_name')"
            />
            <x-nationality-select name="nationality" class="form-select form-select-sm" style="width: auto;" :selected="request('nationality')" :empty="'-- ' . __('All Nationalities') . ' --'" />
            <select name="mou_group" class="form-select form-select-sm" style="width: auto;">
                <option value="">-- ทุกประเภท มติ. --</option>
                @foreach(\App\Models\WorkPermitType::ordered()->get() as $wpType)
                    <option value="{{ $wpType->name }}" @if(request('mou_group') == $wpType->name) selected @endif>{{ $wpType->name }}</option>
                @endforeach
                <option value="อื่นๆ" @if(request('mou_group') == 'อื่นๆ') selected @endif>อื่นๆ</option>
            </select>
            <select name="pink_card" class="form-select form-select-sm" style="width: auto;">
                <option value="">-- บัตรชมพู --</option>
                <option value="yes" {{ request('pink_card') == 'yes' ? 'selected' : '' }}>มีบัตรชมพู</option>
                <option value="no" {{ request('pink_card') == 'no' ? 'selected' : '' }}>ไม่มีบัตรชมพู</option>
            </select>
            <select name="passport_type" class="form-select form-select-sm" style="width: auto;">
                <option value="">-- ประเภทพาสปอร์ต --</option>
                <option value="CI" {{ request('passport_type') == 'CI' ? 'selected' : '' }}>เล่ม CI</option>
                <option value="PJ" {{ request('passport_type') == 'PJ' ? 'selected' : '' }}>เล่ม PJ</option>
                <option value="TD" {{ request('passport_type') == 'TD' ? 'selected' : '' }}>เล่ม TD</option>
                <option value="International" {{ request('passport_type') == 'International' ? 'selected' : '' }}>เล่มอินเตอร์</option>
            </select>
            <button type="submit" class="btn btn-sm btn-primary">กรอง</button>
            <a href="{{ route('employees.history') }}" class="btn btn-sm btn-secondary">ล้างค่า</a>
        </form>
        <div class="d-flex align-items-center gap-2">
            <a href="{{ route('employees.export', array_merge(request()->query(), ['history' => 1])) }}" class="btn btn-sm btn-outline-success">
                <i class="bi bi-file-earmark-excel me-1"></i> Export CSV
            </a>
            <div class="btn-group btn-group-sm">
                <a href="{{ route('employees.history', array_merge(request()->query(), ['view' => 'card'])) }}" class="btn {{ $currentView == 'card' ? 'btn-primary' : 'btn-outline-secondary' }}">การ์ด</a>
                <a href="{{ route('employees.history', array_merge(request()->query(), ['view' => 'table'])) }}" class="btn {{ $currentView == 'table' ? 'btn-primary' : 'btn-outline-secondary' }}">ตาราง</a>
            </div>
            {{-- Items per page — the last pick is remembered for this browser (RemembersPerPage). --}}
            <div class="btn-group btn-group-sm" title="{{ __('Items per page:') }}">
                @foreach($perPageOptions as $option)
                    <a href="{{ route('employees.history', array_merge(request()->query(), ['per_page' => $option, 'page' => null])) }}" class="btn {{ $currentPerPage == $option ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $option }}</a>
                @endforeach
            </div>
        </div>
    </div>
</div>

{{-- Use the component with a slot for the transfer action --}}
<x-bulk-action-bar id="history-bulk-action-bar" checkboxSelector=".history-employee-checkbox">
    <li>
        <a class="dropdown-item" href="#" id="history-bulk-transfer-btn">
            <i class="bi bi-person-up me-2"></i>{{ __('ย้ายนายจ้าง') }}
        </a>
    </li>
    @can('move-attachments')
    <li><a class="dropdown-item text-warning-emphasis" href="#" id="history-bulk-move-attachments-btn"><i class="bi bi-folder-symlink-fill me-2"></i>{{ __('Move Attachment Files') }}</a></li>
    @endcan
    <li><a class="dropdown-item" href="#" id="history-bulk-advanced-export-btn"><i class="bi bi-file-earmark-spreadsheet me-2"></i>{{ __('Advanced Export') }}</a></li>
    @can('manage-tickets')
    <li><a class="dropdown-item" href="#" id="history-bulk-generate-pdf-btn"><i class="bi bi-file-earmark-pdf me-2"></i>{{ __('Automated PDF') }}</a></li>
    @endcan
</x-bulk-action-bar>

<div id="employeeListContainer">
    @if($currentView === 'card')
        <div class="list-group emp-tile-grid">
            @forelse($employees as $employee)
                <div class="position-relative">
                    @include('employees._history_card', ['employee' => $employee, 'loop' => $loop, 'pagination' => $employees])
                </div>
            @empty
                <p class="text-center text-muted">ไม่พบลูกจ้างที่ถูกแจ้งออก</p>
            @endforelse
        </div>
    @else
        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th style="width: 1%;"><input class="form-check-input" type="checkbox" id="history-select-all-checkbox-table"></th>
                        <th style="width: 1%;"></th>
                        <th scope="col">Employee</th>
                        <th scope="col">Employer</th>
                        <th scope="col">Terminated Date</th>
                        <th scope="col">Reason</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody id="historyTableBody">
                    @forelse($employees as $employee)
                    <tr id="history-row-{{ $employee->id }}">
                        <td><input class="form-check-input history-employee-checkbox" type="checkbox" value="{{ $employee->id }}" data-employee-id="{{ $employee->id }}"></td>
                        <td style="width: 1%;">
                             <i class="bi bi-grid-3x2-gap-fill text-muted cursor-grab"
                                draggable="true"
                                data-drag-payload="{{ json_encode([
                                    'id' => $employee->id,
                                    'title' => $employee->employeeFullName,
                                    'subtitle' => 'Terminated: ' . ($employee->terminated_at ? $employee->terminated_at->format('d/m/Y') : ''),
                                    'url' => route('employees.history') . '?highlight_employee=' . $employee->id
                                ]) }}"
                                data-share-menu data-share-type="employee" data-share-id="{{ $employee->id }}"
                                ondragstart="window.startDragGlobal(event, 'employee', JSON.parse(this.dataset.dragPayload))"
                                title="{{ __('Drag') }}"></i>
                        </td>
                        <td>
                            <div class="d-flex align-items-center">
                                <img src="{{ $employee->photo_url }}" alt="Photo" class="employee-photo-thumb" style="width: 40px; height: 40px; object-fit: cover; border-radius: 50%; margin-right: 0.75rem;">
                                <div>
                                    <div class="fw-bold">{{ $employee->employeeNameEn ?? 'N/A' }}</div>
                                    <div class="text-muted">{{ $employee->employeeFullName }}</div>
                                </div>
                            </div>
                        </td>
                        <td class="text-muted">{{ $employee->employer->employerNameTh ?? 'N/A' }}</td>
                        <td>
                            {{ $employee->terminated_at ? $employee->terminated_at->format('d/m/Y') : '-' }}
                            <span class="badge bg-secondary">{{ $employee->days_since_termination }} วัน</span>
                        </td>
                        <td>{{ $employee->termination_reason ?: '-' }}</td>
                        <td class="text-nowrap">
                            <button class="btn btn-sm btn-success btn-reinstate" title="Restore" data-employee-id="{{ $employee->id }}"><i class="bi bi-arrow-counterclockwise"></i></button>
                            <button class="btn btn-sm btn-danger btn-move-to-trash" title="Move to Trash" data-employee-id="{{ $employee->id }}"><i class="bi bi-trash3-fill"></i></button>
                            <button class="btn btn-sm btn-info btn-transfer-employee" title="Transfer Employer" data-employee-id="{{ $employee->id }}" data-employee-name="{{ $employee->employeeFullName }}"><i class="bi bi-person-up"></i></button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="text-center text-muted">ไม่พบลูกจ้างที่ถูกแจ้งออก</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
    </div>

    <div class="mt-4">
        {{ $employees->links() }}
    </div>
</div>

@include('partials._employee_action_modals')
{{-- Already on every page for users who can edit employees (layouts/app.blade.php) —
     only include our own copy when that's not the case, so the IDs are never duplicated. --}}
@unless(auth()->user()->can('edit-employees'))
    @include('employees.modals.advanced_export')
@endunless

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    // Highlight Logic
    const highlightEmployeeId = "{{ request('highlight_employee') }}";
    if (highlightEmployeeId) {
        let target = document.getElementById(`history-row-${highlightEmployeeId}`);
        if (target) {
            setTimeout(() => {
                target.scrollIntoView({ behavior: 'smooth', block: 'center' });
                // Add highlight style or class
                target.classList.add('table-primary'); // Using bootstrap class for table row
                target.style.transition = 'background-color 0.5s ease';

                // If it's a card view, it might need different styling
                if (!target.classList.contains('list-group-item')) {
                     // Table row logic
                     // Maybe add border
                     target.style.outline = '2px solid #F97316';
                } else {
                     // Card view logic
                     target.style.border = '2px solid #F97316';
                     target.style.backgroundColor = '#fff7ed';
                }

                // Remove highlight after some time? User usually prefers persistence until click
                // setTimeout(() => {
                //    target.classList.remove('table-primary');
                //    target.style.outline = '';
                //    target.style.backgroundColor = '';
                // }, 5000);
            }, 500);
        }
    }

    // The remembered selection (every page, until "Clear Selection") — components/bulk-action-bar.
    const historySelectedIds = function () {
        const fn = window.bulkBarSelectedIds && window.bulkBarSelectedIds['history-bulk-action-bar'];
        return fn ? fn() : Array.from(document.querySelectorAll('.history-employee-checkbox:checked')).map(cb => cb.value);
    };

    const bulkMoveAttachmentsBtn = document.getElementById('history-bulk-move-attachments-btn');
    if (bulkMoveAttachmentsBtn) {
        bulkMoveAttachmentsBtn.addEventListener('click', function(e) {
            e.preventDefault();
            const selected = historySelectedIds();
            window.openBulkMoveAttachmentsModal(selected);
        });
    }

    const bulkExportBtn = document.getElementById('history-bulk-advanced-export-btn');
    if (bulkExportBtn) {
        bulkExportBtn.addEventListener('click', function(e) {
            e.preventDefault();
            const selected = historySelectedIds();

            if (selected.length === 0) {
                showToast('{{ __('Please select employees first.') }}', 'danger');
                return;
            }

            document.getElementById('export_employee_ids').value = JSON.stringify(selected);
            const modalEl = document.getElementById('advancedExportModal');
            const modal = new bootstrap.Modal(modalEl);
            modal.show();
        });
    }

    const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    let transferModalInstance = null;
    let isBulkTransfer = false;

    // We no longer need to manually manage the bulk action bar display, as the component does it.
    // However, we need to hook up the "Transfer" button in the dropdown.

    const transferBtn = document.getElementById('history-bulk-transfer-btn');
    const tableSelectAllCheckbox = document.getElementById('history-select-all-checkbox-table');

    // Modal elements
    const transferModalEl = document.getElementById('transferEmployeeModal');
    const employeeToTransferIdInput = document.getElementById('employee-to-transfer-id');
    const employeeToTransferNameSpan = document.getElementById('employee-to-transfer-name');
    const employerSearchInput = document.getElementById('employer-search-input');
    const employerSearchResultsDiv = document.getElementById('employer-search-results');
    const selectedEmployerDisplay = document.getElementById('selected-employer-display');
    const selectedEmployerNameSpan = document.getElementById('selected-employer-name');
    const confirmTransferBtn = document.getElementById('confirm-transfer-btn');

    let selectedEmployer = null;

    function openTransferModal() {
        employerSearchInput.value = '';
        employerSearchResultsDiv.innerHTML = '';
        employerSearchResultsDiv.style.display = 'block';
        selectedEmployer = null;
        selectedEmployerDisplay.style.display = 'none';
        confirmTransferBtn.disabled = true;

        if (!transferModalInstance) {
            transferModalInstance = new bootstrap.Modal(transferModalEl);
        }
        transferModalInstance.show();
    }

    const performAction = (url, body = {}) => {
        const method = body._method || 'POST';
        if(body._method) delete body._method;

        fetch(url, {
            method: method,
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'Accept': 'application/json'
            },
            body: Object.keys(body).length ? JSON.stringify(body) : null
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                showToast(data.message || 'Action completed successfully.', 'success');
                setTimeout(() => window.location.reload(), 1500);
            } else {
                showToast(data.message || 'An unknown error occurred.', 'danger');
            }
        })
        .catch(error => {
            console.error(`Error performing action to ${url}:`, error);
            showToast('An error occurred while communicating with the server.', 'danger');
        });
    };

    // List container event delegation for individual actions
    const listContainer = document.getElementById('employeeListContainer');
    if (listContainer) {
        listContainer.addEventListener('click', (event) => {
            const target = event.target.closest('button');
            if (!target) return;
            const employeeId = target.dataset.employeeId;

            if (target.classList.contains('btn-reinstate')) {
                Swal.fire({ title: 'ยืนยันการคืนสถานะ', text: "ลูกจ้างจะถูกย้ายกลับไปอยู่ในรายชื่อลูกจ้างปัจจุบัน", icon: 'question', showCancelButton: true, confirmButtonText: 'ยืนยัน', cancelButtonText: 'ยกเลิก' })
                    .then(result => {
                        if (result.isConfirmed) {
                            performAction(`/employees/${employeeId}/reinstate`);
                        }
                    });
            } else if (target.classList.contains('btn-move-to-trash')) {
                Swal.fire({ title: 'ยืนยันการย้ายไปถังขยะ', text: "ลูกจ้างจะถูกย้ายไปที่ถังขยะส่วนกลาง", icon: 'warning', showCancelButton: true, confirmButtonText: 'ยืนยัน', cancelButtonText: 'ยกเลิก', confirmButtonColor: '#d33' })
                    .then(result => {
                        if (result.isConfirmed) {
                            performAction(`/employees/${employeeId}`, { _method: 'DELETE' });
                        }
                    });
            } else if (target.classList.contains('btn-transfer-employee')) {
                isBulkTransfer = false;
                employeeToTransferIdInput.value = employeeId;
                employeeToTransferNameSpan.textContent = `คุณกำลังจะย้ายลูกจ้าง: ${target.dataset.employeeName}`;
                openTransferModal();
            }
        });
    }

    // Sync table header checkbox with the component's logic if needed,
    // but the component handles its own select all.
    // However, if we have a table view, we might have a checkbox in the thead.
    // The component has a "select all" inside it.
    // If we want the table header checkbox to also work, we need to listen to it.
    if(tableSelectAllCheckbox) {
        tableSelectAllCheckbox.addEventListener('change', (event) => {
            const isChecked = event.target.checked;
            document.querySelectorAll('.history-employee-checkbox').forEach(cb => {
                cb.checked = isChecked;
                // Dispatch change event so the component updates its count
                cb.dispatchEvent(new Event('change', { bubbles: true }));
            });
        });
    }

    if (transferBtn) {
        transferBtn.addEventListener('click', (e) => {
            e.preventDefault();
            const selectedCheckboxes = historySelectedIds().map(id => ({ dataset: { employeeId: id } }));
            if (selectedCheckboxes.length === 0) return;
            isBulkTransfer = true;
            const employeeIds = Array.from(selectedCheckboxes).map(cb => cb.dataset.employeeId);
            employeeToTransferIdInput.value = JSON.stringify(employeeIds);
            employeeToTransferNameSpan.textContent = `คุณกำลังจะย้ายลูกจ้างที่เลือกจำนวน ${selectedCheckboxes.length} คน`;
            openTransferModal();
        });
    }

    const debounce = (func, delay) => {
        let timeout;
        return function(...args) {
            clearTimeout(timeout);
            timeout = setTimeout(() => func.apply(this, args), delay);
        };
    };

    const handleEmployerSearch = debounce(() => {
        const searchTerm = employerSearchInput.value.trim();
        if (searchTerm.length < 2) {
            employerSearchResultsDiv.innerHTML = '';
            return;
        }
        employerSearchResultsDiv.innerHTML = '<p class="text-muted p-2">กำลังค้นหา...</p>';

        fetch(`/api-web/employers/list?search=${encodeURIComponent(searchTerm)}`)
            .then(response => response.ok ? response.json() : Promise.reject('Network response was not ok'))
            .then(data => {
                employerSearchResultsDiv.innerHTML = data.length === 0 ? '<p class="text-muted p-2">ไม่พบข้อมูลนายจ้าง</p>' : '';
                data.forEach(employer => {
                    const item = document.createElement('button');
                    item.type = 'button';
                    item.className = 'list-group-item list-group-item-action';
                    item.innerHTML = `<strong>${employer.employerNameTh}</strong> <small class="text-muted">(${employer.employerId})</small>`;
                    item.dataset.employerId = employer.id;
                    item.dataset.employerName = employer.employerNameTh;
                    employerSearchResultsDiv.appendChild(item);
                });
            })
            .catch(error => {
                console.error('Error fetching employers:', error);
                employerSearchResultsDiv.innerHTML = '<p class="text-danger p-2">เกิดข้อผิดพลาดในการค้นหา</p>';
            });
    }, 300);

    if(employerSearchInput) {
        employerSearchInput.addEventListener('keyup', handleEmployerSearch);
    }

    if(employerSearchResultsDiv) {
        employerSearchResultsDiv.addEventListener('click', (event) => {
            const target = event.target.closest('button');
            if (!target) return;
            selectedEmployer = { id: target.dataset.employerId, name: target.dataset.employerName };
            selectedEmployerNameSpan.textContent = selectedEmployer.name;
            selectedEmployerDisplay.style.display = 'block';
            confirmTransferBtn.disabled = false;
            employerSearchResultsDiv.style.display = 'none';
            employerSearchInput.value = '';
        });
    }

    if(confirmTransferBtn) {
        confirmTransferBtn.addEventListener('click', () => {
            if (!selectedEmployer) return showToast('กรุณาเลือกนายจ้างใหม่ก่อน', 'danger');
            const { id: newEmployerId, name: newEmployerName } = selectedEmployer;

            const swalHtml = isBulkTransfer
                ? `คุณต้องการย้ายลูกจ้างที่เลือกทั้งหมดไปยัง <strong>${newEmployerName}</strong> ใช่หรือไม่?`
                : `คุณต้องการย้ายลูกจ้างไปยัง <strong>${newEmployerName}</strong> ใช่หรือไม่?`;

            Swal.fire({ title: 'ยืนยันการย้ายนายจ้าง', html: swalHtml, icon: 'warning', showCancelButton: true, confirmButtonText: 'ยืนยัน', cancelButtonText: 'ยกเลิก' })
                .then(result => {
                    if (result.isConfirmed) {
                        if (isBulkTransfer) {
                            const employeeIds = JSON.parse(employeeToTransferIdInput.value);
                            performAction('/employees/bulk-transfer', { employee_ids: employeeIds, new_employer_id: newEmployerId });
                        } else {
                            const employeeId = employeeToTransferIdInput.value;
                            performAction(`/employees/${employeeId}/transfer`, { new_employer_id: newEmployerId });
                        }
                    }
                });
        });
    }

    // Handle Bulk Generate PDF (History)
    const bulkGeneratePdfBtn = document.getElementById('history-bulk-generate-pdf-btn');
    if (bulkGeneratePdfBtn) {
        bulkGeneratePdfBtn.addEventListener('click', function(e) {
            e.preventDefault();
            // Since this page uses .history-employee-checkbox and not the global one (yet),
            // we must collect them manually from the DOM.
            const selected = historySelectedIds();

            if (selected.length === 0) {
                showToast('{{ __('Please select employees first.') }}', 'danger');
                return;
            }

            // Create form to post to generation modal setup
            const form = document.createElement('form');
            form.method = 'POST';
            // Use relative path to avoid protocol mismatch (http vs https) redirects which strip POST data
            form.action = '{{ route("admin.pdf-templates.generate.modal", [], false) }}';

            const csrf = document.createElement('input');
            csrf.type = 'hidden';
            csrf.name = '_token';
            csrf.value = document.querySelector('meta[name="csrf-token"]').content;
            form.appendChild(csrf);

            selected.forEach(id => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'employees[]';
                input.value = id;
                form.appendChild(input);
            });

            document.body.appendChild(form);
            form.submit();
        });
    }

    if (transferModalEl) {
        transferModalEl.addEventListener('show.bs.modal', () => document.body.classList.add('modal-stack-active'));
        transferModalEl.addEventListener('hidden.bs.modal', () => document.body.classList.remove('modal-stack-active'));
    }
});
</script>
<style>
.modal-stack-active {
    overflow: hidden;
}
.modal-stack-active .modal.fade.show:not(#transferEmployeeModal) {
    opacity: 0.5;
}
</style>
@endpush
@endsection
