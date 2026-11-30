@php
    // Popup asked when the picked employees belong to several employers (built
    // here, not inline in @json([...]) — Blade's @json can't parse a multi-line array).
    $downloadEmployerText = [
        'title' => __('Separate the files by employer?'),
        'intro' => __('The selected employees are from :n employers.'),
        'count' => __(':count employee(s)'),
        'start' => __('Start Download'),
        'folders' => __('A folder per employer'),
        'foldersHint' => __('Each employer gets its own folder, e.g. "Employer A (5 people)", with its employees inside — merged PDF: one PDF per employer.'),
        'together' => __('All together'),
        'togetherHint' => __('Same as before — not separated by employer.'),
    ];
@endphp
<!-- Download Options Modal -->
<div class="modal fade" id="downloadOptionsModal" tabindex="-1" aria-labelledby="downloadOptionsModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="downloadOptionsModalLabel">Download Employee Files</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="downloadOptionsForm">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Download Mode</label>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="download_type" id="dlTypeZip" value="zip" checked>
                            <label class="form-check-label" for="dlTypeZip">
                                Separate Files (ZIP)
                                <small class="d-block text-muted">Creates folders for each employee with individual files.</small>
                            </label>
                        </div>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="radio" name="download_type" id="dlTypePdf" value="pdf">
                            <label class="form-check-label" for="dlTypePdf">
                                Merged PDF
                                <small class="d-block text-muted">Combines all selected files into a single PDF per employee (or one giant PDF).</small>
                            </label>
                        </div>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="radio" name="download_type" id="dlTypeZipSingle" value="zip_single">
                            <label class="form-check-label" for="dlTypeZipSingle">
                                Single Folder (ZIP)
                                <small class="d-block text-muted">Combines all files from all selected employees into one single folder.</small>
                            </label>
                        </div>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="radio" name="download_type" id="dlTypePdfIndividual" value="pdf_individual">
                            <label class="form-check-label" for="dlTypePdfIndividual">
                                Merged PDF (Individual)
                                <small class="d-block text-muted">Combines files into a single PDF per employee, then zips them together.</small>
                            </label>
                        </div>
                    </div>

                    <hr>

                    <!-- Download Profiles / Stamping Options -->
                    @php
                        $downloadProfiles = \App\Models\DownloadProfile::all();
                    @endphp
                    <div class="mb-3 p-3 bg-light border rounded">
                        <h6 class="fw-bold mb-3"><i class="bi bi-printer"></i> Document Stamping Options</h6>

                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" id="stampEmployeeInfo" name="stamp_employee_info" value="1" checked>
                            <label class="form-check-label" for="stampEmployeeInfo">Stamp Employee Name & ID (Top Right)</label>
                        </div>

                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" id="stampCompanyInfo" name="stamp_company_info" value="1">
                            <label class="form-check-label" for="stampCompanyInfo">Stamp Company Info & Logo (Top Left)</label>
                        </div>

                        <div class="mt-2 ms-4" id="downloadProfileSelectContainer" style="display: none;">
                            <label for="downloadProfileId" class="form-label small text-muted">Select Company Profile:</label>
                            <select class="form-select form-select-sm" id="downloadProfileId" name="download_profile_id">
                                <option value="">-- No Profile Selected --</option>
                                @foreach($downloadProfiles as $profile)
                                    <option value="{{ $profile->id }}">{{ $profile->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Select Files to Include</label>
                        <div class="small text-muted mb-1">{{ __('Documents follow the order you tick them — no. 1 comes first (top of the PDF, for one combined PDF and for one PDF per employee).') }}</div>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <div class="oc-summary flex-grow-1" data-oc-summary></div>
                            <button type="button" class="btn btn-sm btn-outline-secondary py-0" data-oc-clear><i class="bi bi-arrow-counterclockwise me-1"></i>{{ __('Clear and pick again') }}</button>
                        </div>
                        <div class="row">
                            <!-- Column 1 -->
                            <div class="col-6">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="photo" id="chkPhoto">
                                    <label class="form-check-label" for="chkPhoto">รูปถ่าย (Photo)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="passport" id="chkPassport">
                                    <label class="form-check-label" for="chkPassport">1. พาสปอร์ต (Passport)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="visa" id="chkVisa">
                                    <label class="form-check-label" for="chkVisa">2. วีซ่า (Visa)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="work_permit" id="chkWorkPermit">
                                    <label class="form-check-label" for="chkWorkPermit">3. ใบอนุญาต Work Permit</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="pink_card" id="chkPinkCard">
                                    <label class="form-check-label" for="chkPinkCard">4. บัตรชมพู (Pink Card)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="tor_ror_38" id="chkTorRor38">
                                    <label class="form-check-label" for="chkTorRor38">5. ทร. 38</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="insurance" id="chkInsurance">
                                    <label class="form-check-label" for="chkInsurance">ไฟล์แนบประกัน (Insurance)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="medical_certificate" id="chkMedicalCertificate">
                                    <label class="form-check-label" for="chkMedicalCertificate">ใบรับรองแพทย์ (Medical Certificate)</label>
                                </div>
                            </div>
                            <!-- Column 2 -->
                            <div class="col-6">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="report_90_day" id="chkReport90Day">
                                    <label class="form-check-label" for="chkReport90Day">6. รายงานตัว 90 วัน</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="residence_notification" id="chkResidenceNotification">
                                    <label class="form-check-label" for="chkResidenceNotification">7. ใบแจ้งที่พักอาศัย</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="hometown_doc" id="chkHometownDoc">
                                    <label class="form-check-label" for="chkHometownDoc">8. เอกสารบ้านเกิด</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="other_doc_1" id="chkOther1">
                                    <label class="form-check-label" for="chkOther1">9. {{ \App\Support\OtherDocumentNames::employee(1) }}</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="other_doc_2" id="chkOther2">
                                    <label class="form-check-label" for="chkOther2">10. {{ \App\Support\OtherDocumentNames::employee(2) }}</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="other_doc_3" id="chkOther3">
                                    <label class="form-check-label" for="chkOther3">11. {{ \App\Support\OtherDocumentNames::employee(3) }}</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="other_doc_4" id="chkOther4">
                                    <label class="form-check-label" for="chkOther4">12. {{ \App\Support\OtherDocumentNames::employee(4) }}</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="other_doc_5" id="chkOther5">
                                    <label class="form-check-label" for="chkOther5">13. {{ \App\Support\OtherDocumentNames::employee(5) }}</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="other_doc_6" id="chkOther6">
                                    <label class="form-check-label" for="chkOther6">14. {{ \App\Support\OtherDocumentNames::employee(6) }}</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="other_doc_7" id="chkOther7">
                                    <label class="form-check-label" for="chkOther7">15. {{ \App\Support\OtherDocumentNames::employee(7) }}</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="other_doc_8" id="chkOther8">
                                    <label class="form-check-label" for="chkOther8">16. {{ \App\Support\OtherDocumentNames::employee(8) }}</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="other_doc_9" id="chkOther9">
                                    <label class="form-check-label" for="chkOther9">17. {{ \App\Support\OtherDocumentNames::employee(9) }}</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="files[]" value="other_doc_10" id="chkOther10">
                                    <label class="form-check-label" for="chkOther10">18. {{ \App\Support\OtherDocumentNames::employee(10) }}</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <input type="hidden" id="downloadEmployeeIds">
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="btnConfirmDownload">Start Download</button>
            </div>
        </div>
    </div>
</div>

<!-- Download Center Modal -->
<div class="modal fade" id="downloadCenterModal" tabindex="-1" aria-labelledby="downloadCenterModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="downloadCenterModalLabel">Download Center</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted">Background tasks are listed here. Click 'Download' when ready.</p>
                <div class="table-responsive">
                    <table class="table table-sm table-hover">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Type</th>
                                <th>Date</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody id="downloadTasksTableBody">
                            <tr><td colspan="5" class="text-center">Loading...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-outline-primary" id="btnRefreshDownloads">Refresh</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
    const initDownloadModals = () => {
        // Wait for bootstrap to be available (deferred loading)
        if (typeof bootstrap === 'undefined') {
            setTimeout(initDownloadModals, 100);
            return;
        }

        let downloadModal = new bootstrap.Modal(document.getElementById('downloadOptionsModal'));
        let downloadCenterModal = new bootstrap.Modal(document.getElementById('downloadCenterModal'));
        let downloadCenterInterval = null;
        // Tasks started from this page that should download by themselves once
        // ready — the file is now built after the response (big downloads no
        // longer time out), so it's usually not ready yet when "Start" returns.
        const autoDownloadTaskIds = new Set();
        function triggerDownload(url) {
            const iframe = document.createElement('iframe');
            iframe.style.display = 'none';
            iframe.src = url;
            document.body.appendChild(iframe);
            setTimeout(() => iframe.remove(), 60000);
        }

        // --- 1. Handle Triggering Download Options ---
        // From Single Action — delegated, so cards loaded later (e.g. the
        // Completed Work History popup) work too.
        document.addEventListener('click', function(e) {
            const btn = e.target.closest('.btn-download-single');
            if (!btn) return;
            e.preventDefault();
            const empId = btn.dataset.employeeId;
            document.getElementById('downloadEmployeeIds').value = JSON.stringify([empId]);
            downloadModal.show();
        });

        const downloadOptionsForm = document.getElementById('downloadOptionsForm');
        const downloadOrder = (window.OrderedChecks && downloadOptionsForm)
            ? OrderedChecks.attach(downloadOptionsForm, { selector: 'input[name="files[]"]', summary: downloadOptionsForm.querySelector('[data-oc-summary]') })
            : null;
        // Nothing is pre-ticked: the user ticks the documents in the order wanted
        // (1 = first). Closing the window starts the next download fresh, like Advanced Export.
        document.getElementById('downloadOptionsModal').addEventListener('hidden.bs.modal', function () {
            if (downloadOrder) downloadOrder.clear();
        });

        // From Bulk Action (This function should be called by your bulk action handler)
        window.openBulkDownloadModal = function(employeeIds) {
            if (!employeeIds || employeeIds.length === 0) {
                showToast('Please select employees first.', 'danger');
                return;
            }
            document.getElementById('downloadEmployeeIds').value = JSON.stringify(employeeIds);
            downloadModal.show();
        };

        // --- 1.5 Handle Download Profile Toggle ---
        const stampCompanyInfoCheckbox = document.getElementById('stampCompanyInfo');
        const profileSelectContainer = document.getElementById('downloadProfileSelectContainer');
        const downloadProfileSelect = document.getElementById('downloadProfileId');

        if (stampCompanyInfoCheckbox) {
            stampCompanyInfoCheckbox.addEventListener('change', function() {
                if (this.checked) {
                    profileSelectContainer.style.display = 'block';
                } else {
                    profileSelectContainer.style.display = 'none';
                    downloadProfileSelect.value = ''; // Reset selection
                }
            });
        }

        // --- 2. Handle Confirm Download ---
        document.getElementById('btnConfirmDownload').addEventListener('click', function() {
            const type = document.querySelector('input[name="download_type"]:checked').value;
            // In tick order (public/js/ordered-checks.js) — the job merges / lists them in this order.
            const files = downloadOrder ? downloadOrder.values() : Array.from(document.querySelectorAll('input[name="files[]"]:checked')).map(cb => cb.value);
            const empIds = JSON.parse(document.getElementById('downloadEmployeeIds').value || '[]');

            const stampEmployeeInfo = document.getElementById('stampEmployeeInfo').checked;
            const stampCompanyInfo = document.getElementById('stampCompanyInfo').checked;
            const downloadProfileId = document.getElementById('downloadProfileId').value;

            if (files.length === 0) {
                showToast('Please select at least one file type.', 'danger');
                return;
            }

            if (stampCompanyInfo && !downloadProfileId) {
                showToast('Please select a company profile to stamp.', 'danger');
                return;
            }

            const btn = this;
            btn.disabled = true;
            btn.innerText = 'Starting...';

            // Employees of several employers → ask: a folder per employer
            // ("นายจ้าง ก (5 คน)/…") or everything together as before.
            const askEmployerFolders = function () {
                const body = new FormData();
                body.append('employee_ids', JSON.stringify(empIds));
                body.append('_token', '{{ csrf_token() }}');
                return fetch(@json(route('employees.advanced_export.employers')), { method: 'POST', body: body, headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
                    .then(r => r.ok ? r.json() : { employers: [] })
                    .catch(() => ({ employers: [] }))
                    .then(function (data) {
                        const employers = data.employers || [];
                        if (employers.length < 2 || !window.appChoice) return false;
                        const T = @json($downloadEmployerText);
                        const esc = v => String(v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
                        const list = '<div class="text-start small border rounded p-2" style="max-height: 9rem; overflow-y: auto;">'
                            + employers.map(em => '<div class="d-flex justify-content-between gap-2"><span>' + esc(em.name) + '</span><span class="text-muted text-nowrap">'
                                + esc(T.count.replace(':count', em.count)) + '</span></div>').join('') + '</div>';
                        return appChoice('<div class="mb-2">' + esc(T.intro.replace(':n', employers.length)) + '</div>' + list, {
                            title: T.title,
                            confirmText: T.start,
                            value: 'folders',
                            choices: [
                                { value: 'folders', label: T.folders, hint: T.foldersHint },
                                { value: 'together', label: T.together, hint: T.togetherHint },
                            ],
                        }).then(choice => choice === null ? null : choice === 'folders');
                    });
            };

            askEmployerFolders().then(function (employerFolders) {
            if (employerFolders === null) { // popup cancelled
                btn.disabled = false;
                btn.innerText = 'Start Download';
                return;
            }
            fetch('{{ route("admin.downloads.initiate") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    employee_ids: empIds,
                    selected_files: files,
                    type: type,
                    stamp_employee_info: stampEmployeeInfo,
                    stamp_company_info: stampCompanyInfo,
                    download_profile_id: stampCompanyInfo ? downloadProfileId : null,
                    employer_folders: !!employerFolders
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    downloadModal.hide();
                    showToast(data.message, 'success');

                    // Open Download Center to show progress
                    loadDownloadTasks();
                    downloadCenterModal.show();

                    // Auto download if ready, otherwise as soon as the Download Center sees it finish
                    if (data.download_url) {
                        // Direct Download for all types using iframe method to prevent page reload/navigation
                        triggerDownload(data.download_url);
                    } else if (data.task_id) {
                        autoDownloadTaskIds.add(data.task_id);
                    }
                } else {
                    showToast('Error starting download.', 'danger');
                }
            })
            .catch(err => {
                console.error(err);
                showToast('An unexpected error occurred.', 'danger');
            })
            .finally(() => {
                btn.disabled = false;
                btn.innerText = 'Start Download';
            });
            });
        });

        // --- 3. Handle Download Center ---
        function loadDownloadTasks() {
            const tbody = document.getElementById('downloadTasksTableBody');
            // Only show loading if empty, to avoid flickering on refresh
            if (!tbody.innerHTML.trim() || tbody.innerText.includes('Loading') || tbody.innerText.includes('No tasks')) {
                 tbody.innerHTML = '<tr><td colspan="5" class="text-center">Loading...</td></tr>';
            }

            fetch('{{ route("admin.downloads.index") }}')
            .then(res => res.json())
            .then(tasks => {
                tbody.innerHTML = '';
                if (tasks.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="5" class="text-center">No tasks found.</td></tr>';
                    return;
                }
                tasks.forEach(task => {
                    let badgeClass = 'bg-secondary';
                    if (task.status === 'completed') badgeClass = 'bg-success';
                    else if (task.status === 'processing') badgeClass = 'bg-warning text-dark';
                    else if (task.status === 'failed') badgeClass = 'bg-danger';

                    let actionBtn = '';
                    if (task.status === 'completed') {
                        const url = '{{ route("admin.downloads.download", ":id") }}'.replace(':id', task.id);
                        if (autoDownloadTaskIds.has(task.id)) {
                            autoDownloadTaskIds.delete(task.id);
                            triggerDownload(url);
                        }
                        actionBtn = `<a href="${url}" class="btn btn-sm btn-success" download><i class="bi bi-download"></i> Download</a>`;
                        // A 'completed' task can still be missing some requested files
                        // (never uploaded, or the file went missing from storage) —
                        // ProcessDownload records that in error_message even though the
                        // task itself succeeded, so it doesn't look like everything
                        // downloaded fine when some files were silently skipped.
                        if (task.error_message) {
                            // A visible link (not just an icon) — opens the full list of what was not included.
                            window.downloadTaskNotes = window.downloadTaskNotes || {};
                            window.downloadTaskNotes[task.id] = task.error_message;
                            actionBtn += ` <button type="button" class="btn btn-sm btn-link text-warning-emphasis p-0 ms-1 align-baseline" onclick="appAlert(window.downloadTaskNotes[${Number(task.id)}].split(' || ').join('\\n\\n'), {title: @js(__('Some files were not included')), icon: 'warning'})"><i class="bi bi-exclamation-triangle-fill me-1"></i>{{ __('Some files were not included — see details') }}</button>`;
                        }
                    } else if (task.status === 'failed') {
                        autoDownloadTaskIds.delete(task.id);
                        actionBtn = `
                            <span class="text-danger fw-bold">Failed</span>
                            <i class="bi bi-info-circle ms-1 text-muted" data-bs-toggle="tooltip" title="${task.error_message}"></i>
                        `;
                    } else {
                        const prog = task.progress && task.progress.total ? ` ${task.progress.done}/${task.progress.total}` : '';
                        actionBtn = `<span class="text-muted spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> <span class="text-muted">Processing...${prog}</span>`;
                    }

                    const date = new Date(task.created_at).toLocaleString('th-TH');
                    // Pretty type
                    let displayType = task.type.toUpperCase();
                    if(task.type === 'zip_single') displayType = 'ZIP (Single Folder)';
                    if(task.type === 'pdf_individual') displayType = 'PDF (Individual)';
                    if(task.type === 'expense_claim_pdf') displayType = @js(__('Expense claim — PDF'));
                    if(task.type === 'expense_claim_zip') displayType = @js(__('Expense claim — ZIP per person'));

                    tbody.innerHTML += `
                        <tr>
                            <td>${task.id}</td>
                            <td>${displayType}</td>
                            <td>${date}</td>
                            <td><span class="badge ${badgeClass}">${task.status}</span></td>
                            <td>${actionBtn}</td>
                        </tr>
                    `;
                });

                // Initialize tooltips
                var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
                var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
                    return new bootstrap.Tooltip(tooltipTriggerEl);
                });
            })
            .catch(err => {
                console.error(err);
                // Only show error if list is empty, otherwise keep old list
                if(tbody.children.length === 1 && tbody.innerText.includes('Loading')) {
                     tbody.innerHTML = '<tr><td colspan="5" class="text-center text-danger">Error loading tasks.</td></tr>';
                }
            });
        }

        document.getElementById('btnRefreshDownloads').addEventListener('click', loadDownloadTasks);

        // Auto-refresh when modal is open
        const centerModalEl = document.getElementById('downloadCenterModal');
        centerModalEl.addEventListener('shown.bs.modal', function () {
            loadDownloadTasks();
            // Poll every 3 seconds
            downloadCenterInterval = setInterval(loadDownloadTasks, 3000);
        });

        centerModalEl.addEventListener('hidden.bs.modal', function () {
            if (downloadCenterInterval) {
                clearInterval(downloadCenterInterval);
                downloadCenterInterval = null;
            }
        });

        // Expose function globally if needed or just rely on button click
        window.openDownloadCenter = function() {
            loadDownloadTasks();
            downloadCenterModal.show();
        };

        // Documents made in the background elsewhere (e.g. the expense-claim PDF,
        // 2026-11-28): <form data-bg-download> posts, gets a task id, and the
        // Download Center shows the progress and starts the download when ready.
        window.startBackgroundDownload = function (taskId) {
            if (taskId) autoDownloadTaskIds.add(taskId);
            window.openDownloadCenter();
        };
        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-bg-download')) return;
            e.preventDefault();
            const btn = form.querySelector('button');
            if (btn) btn.disabled = true;
            fetch(form.action, { method: 'POST', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(form) })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data && data.task_id) {
                        showToast(data.message, 'success');
                        window.startBackgroundDownload(data.task_id);
                    } else {
                        showToast(@js(__('Could not start making the document. Please try again.')), 'danger');
                    }
                })
                .catch(function () { showToast(@js(__('Could not start making the document. Please try again.')), 'danger'); })
                .finally(function () { if (btn) btn.disabled = false; });
        });

        // "View PDF" (2026-11-30): the same background document, opened in the file viewer
        // when ready — nothing downloaded (e.g. an approver checking a claim). A result that is
        // not one PDF (a very big claim split into a ZIP) goes to the Download Center instead.
        window.startBackgroundView = function (taskId, title) {
            const url = '{{ route("admin.downloads.download", ":id") }}'.replace(':id', taskId);
            const started = Date.now();
            const tick = function () {
                fetch('{{ route("admin.downloads.index") }}', { headers: { 'Accept': 'application/json' } })
                    .then(function (r) { return r.json(); })
                    .then(function (tasks) {
                        const t = (tasks || []).find(function (x) { return x.id === taskId; });
                        if (t && t.status === 'completed') {
                            if (/\.pdf$/i.test(t.file_path || '') && window.openAttachViewer) {
                                window.openAttachViewer([{ url: url + '?disposition=inline', name: title || '', image: false }], 0);
                            } else {
                                showToast(@js(__('This document is in several files (ZIP) — download it from the Download Center.')), 'warning');
                                window.startBackgroundDownload(taskId);
                            }
                            return;
                        }
                        if (t && t.status === 'failed') {
                            if (window.appAlert) appAlert(t.error_message || @js(__('Could not make the document.')), { icon: 'error' });
                            return;
                        }
                        if (Date.now() - started > 15 * 60 * 1000) {
                            window.startBackgroundDownload(taskId); // still working: follow it in the Download Center
                            return;
                        }
                        setTimeout(tick, 1500);
                    })
                    .catch(function () { setTimeout(tick, 3000); });
            };
            tick();
        };
        document.addEventListener('submit', function (e) {
            const form = e.target;
            if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-bg-view')) return;
            e.preventDefault();
            const btn = form.querySelector('button');
            if (btn) { btn.disabled = true; btn.dataset.html = btn.innerHTML; btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>'; }
            const done = function () { if (btn) { btn.disabled = false; btn.innerHTML = btn.dataset.html; } };
            fetch(form.action, { method: 'POST', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(form) })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data && data.task_id) {
                        showToast(@js(__('Preparing the PDF to view…')), 'info');
                        window.startBackgroundView(data.task_id, form.getAttribute('data-bg-view') || '');
                        // the button stays busy until the viewer opens (or a few seconds)
                        setTimeout(done, 4000);
                    } else {
                        done();
                        showToast(@js(__('Could not start making the document. Please try again.')), 'danger');
                    }
                })
                .catch(function () { done(); showToast(@js(__('Could not start making the document. Please try again.')), 'danger'); });
        });

        // Listen for a custom event (optional, if you add a navbar link)
        document.addEventListener('open-download-center', function() {
            window.openDownloadCenter();
        });
    };
    initDownloadModals();
});
</script>
@endpush
