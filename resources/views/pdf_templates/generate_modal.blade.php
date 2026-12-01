@extends('layouts.app')

@section('content')
<div class="container py-4">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-white py-3">
                    <h5 class="mb-0 fw-bold">Generate Automated PDF</h5>
                </div>
                <div class="card-body p-4" x-data="pdfGenerator()">

                    <div class="alert alert-info mb-4">
                        <i class="bi bi-info-circle me-2"></i>
                        You have selected <strong>{{ count($employees) }}</strong> employees.
                    </div>

                    <form action="{{ route('admin.pdf-templates.generate.process') }}" method="POST" id="generateForm" @submit.prevent="handleSubmit">
                        @csrf
                        <input type="hidden" name="redirect_url" value="{{ $redirect_url }}">

                        <!-- Hidden Employee IDs (Used for Sync Download) -->
                        @foreach($employees as $id)
                            <input type="hidden" name="employees[]" value="{{ $id }}" class="hidden-employee-id">
                        @endforeach
                        {{-- where each employee was ticked (job card / resolution tab) — the "เลขที่คำขอ"
                             of that card is printed; filled below from the remembered selection (2026-12-01) --}}
                        <input type="hidden" name="request_contexts" id="requestContextsInput" value="{{ is_string($request_contexts ?? null) ? $request_contexts : json_encode($request_contexts ?? new \stdClass) }}">

                        @php
                            $filterEmployerOptions = collect([]);
                            $targetEmployerOptions = collect([]);

                            if(isset($employers) && $employers->count() > 0) {
                                // Filter Options (Includes 'Global')
                                $filterEmployerOptions = collect([
                                    [
                                        'id' => 'global',
                                        'name_th' => 'Global Templates Only (ส่วนกลาง)',
                                        'name_en' => 'Global',
                                        'search_str' => 'global templates only ส่วนกลาง'
                                    ]
                                ])->merge(
                                    $employers->map(fn($e) => [
                                        'id' => $e->id,
                                        'name_th' => $e->employerNameTh,
                                        'name_en' => $e->employerNameEn,
                                        'search_str' => strtolower($e->employerNameTh . ' ' . $e->employerNameEn)
                                    ])
                                );

                                // Target Options (Real Employers Only)
                                $targetEmployerOptions = $employers->map(fn($e) => [
                                    'id' => $e->id,
                                    'name_th' => $e->employerNameTh,
                                    'name_en' => $e->employerNameEn,
                                    'search_str' => strtolower($e->employerNameTh . ' ' . $e->employerNameEn)
                                ])->values();
                            }
                        @endphp

                        {{-- Section 1: Select Employer (For Filtering Templates) --}}
                        @if(isset($employers) && $employers->count() > 0)
                        <div class="mb-4">
                            <label class="form-label fw-bold">1. Select Employer (Owner of Template)</label>

                            <div x-data="employerSelector()" @click.outside="open = false; search = selectedName">
                                <div class="position-relative">
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                                        <input type="text"
                                               class="form-control"
                                               placeholder="Type to search employer or select Global..."
                                               x-model="search"
                                               @focus="open = true; search = ''"
                                               @keydown.escape="open = false"
                                               autocomplete="off">
                                        <button class="btn btn-outline-secondary dropdown-toggle" type="button" @click="open = !open"></button>
                                    </div>

                                    <div class="card position-absolute w-100 shadow mt-1 border-0"
                                         style="z-index: 1050; max-height: 250px; overflow-y: auto; display: none;"
                                         x-show="open"
                                         x-transition>
                                        <ul class="list-group list-group-flush">
                                            <template x-for="opt in filteredOptions" :key="opt.id">
                                                <li class="list-group-item list-group-item-action cursor-pointer d-flex justify-content-between align-items-center"
                                                    @click="selectOption(opt)">
                                                    <div>
                                                        <div class="fw-bold" x-text="opt.name_th"></div>
                                                        <div class="small text-muted" x-text="opt.name_en"></div>
                                                    </div>
                                                    <i class="bi bi-check2 text-primary" x-show="selectedEmployerId == opt.id"></i>
                                                </li>
                                            </template>
                                            <li class="list-group-item text-muted text-center" x-show="filteredOptions.length === 0">
                                                No results found
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @endif

                        <!-- Section 2: Template Selection (searchable — same list-group
                             pattern as Select Employer above, but reads live from this.templates
                             since that list is refetched when the employer filter changes). -->
                        <div class="mb-4">
                            <label class="form-label fw-bold">2. Select Template</label>
                            <input type="hidden" name="template_id" x-model="selectedTemplateId" required>
                            <div @click.outside="templateDropdownOpen = false">
                                <div class="position-relative">
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                                        <input type="text"
                                               class="form-control"
                                               :placeholder="selectedTemplateId ? selectedTemplateLabel : '-- Choose Template --'"
                                               x-model="templateSearch"
                                               @focus="templateDropdownOpen = true"
                                               @keydown.escape="templateDropdownOpen = false"
                                               :disabled="isLoadingTemplates"
                                               autocomplete="off">
                                        <button class="btn btn-outline-secondary dropdown-toggle" type="button" @click="templateDropdownOpen = !templateDropdownOpen"></button>
                                        <button type="button" class="btn btn-outline-secondary" @click="fetchTemplates()" title="Refresh">
                                            <i class="bi" :class="isLoadingTemplates ? 'bi-hourglass-split' : 'bi-arrow-clockwise'"></i>
                                        </button>
                                    </div>
                                    <div class="card position-absolute w-100 shadow mt-1 border-0"
                                         style="z-index: 1050; max-height: 250px; overflow-y: auto; display: none;"
                                         x-show="templateDropdownOpen"
                                         x-transition>
                                        <ul class="list-group list-group-flush">
                                            <template x-for="t in filteredTemplates" :key="t.id">
                                                <li class="list-group-item list-group-item-action cursor-pointer d-flex justify-content-between align-items-center"
                                                    @click="selectedTemplateId = t.id; templateSearch = ''; templateDropdownOpen = false">
                                                    <div x-text="t.name + (t.type === 'global' ? ' (Global)' : '')"></div>
                                                    <i class="bi bi-check2 text-primary" x-show="selectedTemplateId == t.id"></i>
                                                </li>
                                            </template>
                                            <li class="list-group-item text-muted text-center" x-show="filteredTemplates.length === 0">
                                                No results found
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                            <div class="form-text text-muted" x-show="isLoadingTemplates">Loading templates...</div>
                        </div>

                        <!-- Section 2.5: Target Employer Selection (Only for Global) -->
                        @if(isset($employers) && $employers->count() > 0)
                        <div class="mb-4" x-show="selectedTemplateType === 'global'" x-transition>
                            <label class="form-label fw-bold text-primary">2.5 Target Employer (For Document Data)</label>
                            <p class="text-sm text-muted mb-2">
                                <i class="bi bi-info-circle"></i>
                                Since you selected a <strong>Global Template</strong>, you can optionally choose which employer's data to insert.
                                If left blank, employer fields will be empty.
                            </p>

                            <!-- Hidden input bound to main scope -->
                            <input type="hidden" name="target_employer_id" x-model="targetEmployerId">

                            <div x-data="targetEmployerSelector()" @click.outside="open = false; search = selectedName">
                                <div class="position-relative">
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="bi bi-building"></i></span>
                                        <input type="text"
                                               class="form-control"
                                               placeholder="Type to search Target Employer..."
                                               x-model="search"
                                               @focus="open = true; search = ''"
                                               @keydown.escape="open = false"
                                               autocomplete="off">
                                        <button class="btn btn-outline-secondary dropdown-toggle" type="button" @click="open = !open"></button>
                                        <button class="btn btn-outline-danger" type="button" @click="clearSelection()" title="Clear Selection" x-show="selectedEmployerId">
                                            <i class="bi bi-x"></i>
                                        </button>
                                    </div>

                                    <div class="card position-absolute w-100 shadow mt-1 border-0"
                                         style="z-index: 1050; max-height: 250px; overflow-y: auto; display: none;"
                                         x-show="open"
                                         x-transition>
                                        <ul class="list-group list-group-flush">
                                            <template x-for="opt in filteredOptions" :key="opt.id">
                                                <li class="list-group-item list-group-item-action cursor-pointer d-flex justify-content-between align-items-center"
                                                    @click="selectOption(opt)">
                                                    <div>
                                                        <div class="fw-bold" x-text="opt.name_th"></div>
                                                        <div class="small text-muted" x-text="opt.name_en"></div>
                                                    </div>
                                                    <i class="bi bi-check2 text-primary" x-show="selectedEmployerId == opt.id"></i>
                                                </li>
                                            </template>
                                            <li class="list-group-item text-muted text-center" x-show="filteredOptions.length === 0">
                                                No results found
                                            </li>
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        </div>
                        @endif

                        <!-- Section 2.6: Target Importer Selection (Auto-detected) -->
                        <div class="mb-4" x-show="needsImporter" x-transition>
                            <label class="form-label fw-bold text-success">Target Importer (บริษัทนำเข้า)</label>
                            <p class="text-sm text-muted mb-2">
                                <i class="bi bi-info-circle"></i>
                                This template contains Importer fields. Select a real Importer, or use another
                                Employer's data in the importer slot instead (fields with no equivalent, like
                                license no./dates, are left blank).
                            </p>

                            <input type="hidden" name="target_importer_source" x-model="targetImporterSource">
                            <div class="d-flex gap-3 mb-2">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="target_importer_source_ui" id="importerSourceImporter" value="importer" x-model="targetImporterSource">
                                    <label class="form-check-label" for="importerSourceImporter">ใช้บริษัทนำเข้า (Importer)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="target_importer_source_ui" id="importerSourceEmployer" value="employer" x-model="targetImporterSource">
                                    <label class="form-check-label" for="importerSourceEmployer">ใช้ข้อมูลนายจ้างรายอื่นแทน</label>
                                </div>
                            </div>

                            <div x-show="targetImporterSource === 'importer'">
                                <input type="hidden" name="target_importer_id" x-model="targetImporterId">
                                <select class="form-select" x-model="targetImporterId">
                                    <option value="">-- Leave Blank --</option>
                                    @foreach($importers as $importer)
                                        <option value="{{ $importer->id }}">{{ $importer->importerNameTh }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div x-show="targetImporterSource === 'employer'">
                                <p class="text-sm text-muted mb-2">
                                    Must be a different employer from the one already selected for this document.
                                </p>
                                <input type="hidden" name="target_importer_employer_id" x-model="targetImporterEmployerId">
                                <div x-data="targetImporterEmployerSelector()" @click.outside="open = false; search = selectedName">
                                    <div class="position-relative">
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="bi bi-building"></i></span>
                                            <input type="text"
                                                   class="form-control"
                                                   placeholder="Type to search Employer..."
                                                   x-model="search"
                                                   @focus="open = true; search = ''"
                                                   @keydown.escape="open = false"
                                                   autocomplete="off">
                                            <button class="btn btn-outline-secondary dropdown-toggle" type="button" @click="open = !open"></button>
                                            <button class="btn btn-outline-danger" type="button" @click="clearSelection()" title="Clear Selection" x-show="selectedEmployerId">
                                                <i class="bi bi-x"></i>
                                            </button>
                                        </div>

                                        <div class="card position-absolute w-100 shadow mt-1 border-0"
                                             style="z-index: 1050; max-height: 250px; overflow-y: auto; display: none;"
                                             x-show="open"
                                             x-transition>
                                            <ul class="list-group list-group-flush">
                                                <template x-for="opt in filteredOptions" :key="opt.id">
                                                    <li class="list-group-item list-group-item-action cursor-pointer d-flex justify-content-between align-items-center"
                                                        @click="selectOption(opt)">
                                                        <div>
                                                            <div class="fw-bold" x-text="opt.name_th"></div>
                                                            <div class="small text-muted" x-text="opt.name_en"></div>
                                                        </div>
                                                        <i class="bi bi-check2 text-primary" x-show="selectedEmployerId == opt.id"></i>
                                                    </li>
                                                </template>
                                                <li class="list-group-item text-muted text-center" x-show="filteredOptions.length === 0">
                                                    No results found
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Section 2.7: Target Delegate Selection (Auto-detected) -->
                        <div class="mb-4" x-show="needsDelegate" x-transition>
                            <label class="form-label fw-bold text-info">Target Company Employee (พนักงานบริษัท / Delegate)</label>
                            <p class="text-sm text-muted mb-2">
                                <i class="bi bi-info-circle"></i>
                                This template contains Delegate fields. Please select a Company Employee.
                            </p>

                            <input type="hidden" name="target_delegate_id" x-model="targetDelegateId">
                            <select class="form-select" x-model="targetDelegateId">
                                <option value="">-- Leave Blank --</option>
                                @foreach($delegates as $delegate)
                                    <option value="{{ $delegate->id }}">{{ $delegate->delegateNameTh }}</option>
                                @endforeach
                            </select>
                        </div>

                        <!-- Section 3: Output Option -->
                        <div class="mb-4">
                            <label class="form-label fw-bold">3. Output Destination</label>
                            <div class="d-flex gap-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="output_type" id="outputDownload" value="download" x-model="outputType">
                                    <label class="form-check-label" for="outputDownload">
                                        Download immediately (Zip/PDF)
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="output_type" id="outputSlot" value="save_to_slot" x-model="outputType">
                                    <label class="form-check-label" for="outputSlot">
                                        Save to Employee Record (Attachment Slot)
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Slot Name Configuration -->
                        <div class="mb-4 p-3 bg-light rounded border" x-show="outputType === 'save_to_slot'" x-transition>
                            <label class="form-label fw-bold">Select Attachment Slot</label>
                            <p class="text-sm text-gray-500 mb-2">
                                Choose where to attach this document on the record.
                                Note: This will overwrite any existing file in the selected slot.
                            </p>

                            <select name="slot_name" class="form-select" :required="outputType === 'save_to_slot'" x-model="slotName">
                                <option value="">-- Select Slot --</option>
                                <optgroup label="Employee Documents (เอกสารลูกจ้าง)">
                                    @for($i = 1; $i <= 10; $i++)
                                        @php $dbIndex = $i + 8; @endphp
                                        <option value="employee_doc_{{ $dbIndex }}">Employee Other Document {{ $i }} (เอกสารอื่นๆ {{ $i }})</option>
                                    @endfor
                                </optgroup>
                                <optgroup label="Employer Documents (เอกสารนายจ้าง)">
                                    @for($i = 1; $i <= 3; $i++)
                                        <option value="employer_doc_other_{{ $i }}">Employer Other Document {{ $i }} (เอกสารอื่นๆ {{ $i }})</option>
                                    @endfor
                                </optgroup>
                            </select>
                        </div>

                        <div class="d-flex justify-content-end gap-2 pt-3 border-top">
                            <a href="{{ $redirect_url }}" class="btn btn-light">Cancel</a>
                            <button type="submit" class="btn btn-primary" :disabled="isProcessing">
                                <i class="bi bi-file-earmark-pdf me-2"></i>Generate Documents
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Progress Modal (For Save to Slot) --}}
    <div class="modal fade" id="progressModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
        <!-- (Same as before) -->
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-body text-center p-5">
                    <div class="mb-4">
                        <div class="spinner-border text-primary" role="status" style="width: 3rem; height: 3rem;">
                            <span class="visually-hidden">Loading...</span>
                        </div>
                    </div>
                    <h5 class="modal-title fw-bold mb-3">Processing Documents...</h5>

                    <div class="progress mb-2" style="height: 20px;">
                        <div id="saveProgressBar" class="progress-bar progress-bar-striped progress-bar-animated" role="progressbar" style="width: 0%">0%</div>
                    </div>

                    <p class="text-muted mb-0" id="saveProgressText">Preparing...</p>

                    <div class="mt-3 d-none" id="saveErrorDetails">
                        <div class="alert alert-danger text-start small">
                            <strong>Errors occurred:</strong>
                            <ul id="errorList" class="mb-0 ps-3"></ul>
                        </div>
                        <button class="btn btn-sm btn-outline-secondary" onclick="window.location.reload()">Reload Page</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<!-- SweetAlert2 -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('pdfGenerator', () => ({
            outputType: 'download',
            isProcessing: false,
            slotName: '',
            templates: @json($templates),
            selectedTemplateId: '',
            selectedTemplateType: '',
            templateSearch: '',
            templateDropdownOpen: false,
            needsImporter: false,
            needsDelegate: false,
            isLoadingTemplates: false,
            selectedEmployerId: 'global', // Filter
            targetEmployerId: '', // Target (for Data)
            targetImporterId: '',
            targetImporterSource: 'importer', // 'importer' | 'employer' — importer-slot data source
            targetImporterEmployerId: '', // used when targetImporterSource === 'employer'
            targetDelegateId: '',
            redirectUrl: @json($redirect_url),

            // The employer already driving this document's employer.* fields —
            // used to exclude it from the "use another employer as importer" picker.
            // Global templates: whichever Target Employer was picked (2.5).
            // Non-global templates: the template-owner Employer picked in step 1.
            get effectiveEmployerId() {
                if (this.selectedTemplateType === 'global') return this.targetEmployerId;
                return this.selectedEmployerId !== 'global' ? this.selectedEmployerId : '';
            },

            get filteredTemplates() {
                const term = this.templateSearch.toLowerCase().trim();
                if (!term) return this.templates;
                return this.templates.filter(t => t.name.toLowerCase().includes(term));
            },

            get selectedTemplateLabel() {
                const t = this.templates.find(x => x.id == this.selectedTemplateId);
                if (!t) return '';
                return t.name + (t.type === 'global' ? ' (Global)' : '');
            },

            init() {
                // Filter Listener
                window.addEventListener('employer-selected', (e) => {
                    this.selectedEmployerId = e.detail.id;
                    this.fetchTemplates();
                });

                // Target Listener
                window.addEventListener('target-employer-selected', (e) => {
                    this.targetEmployerId = e.detail.id;
                });

                // Importer-slot "use another employer" listener
                window.addEventListener('target-importer-employer-selected', (e) => {
                    this.targetImporterEmployerId = e.detail.id;
                });

                // Watch for template changes
                this.$watch('selectedTemplateId', (val) => {
                    const t = this.templates.find(x => x.id == val);
                    this.selectedTemplateType = t ? t.type : '';
                    if (this.selectedTemplateType !== 'global') {
                         this.targetEmployerId = ''; // Reset target if not global
                    }

                    // Check if template needs importer or delegate
                    this.needsImporter = false;
                    this.needsDelegate = false;

                    if (t && t.field_mapping) {
                        let mappings = t.field_mapping;
                        if (typeof mappings === 'string') {
                            try { mappings = JSON.parse(mappings); } catch(e) { mappings = []; }
                        }

                        if (Array.isArray(mappings)) {
                            mappings.forEach(item => {
                                if (item.type === 'db' && item.key) {
                                    if (item.key.startsWith('importer.')) this.needsImporter = true;
                                    if (item.key.startsWith('delegate.')) this.needsDelegate = true;
                                }
                            });
                        }
                    }
                });
            },

            fetchTemplates() {
                this.isLoadingTemplates = true;
                this.selectedTemplateId = '';
                this.templateSearch = '';
                this.templateDropdownOpen = false;
                const url = `{{ route('admin.pdf-templates.list') }}?employer_id=${this.selectedEmployerId}`;
                fetch(url)
                    .then(res => res.json())
                    .then(data => {
                        this.templates = data;
                        this.isLoadingTemplates = false;
                    })
                    .catch(err => {
                        console.error(err);
                        this.isLoadingTemplates = false;
                    });
            },

            handleSubmit(e) {
                if (this.isProcessing) return;
                const form = e.target;

                // template_id moved from a native <select required> to a hidden
                // input (for the searchable dropdown), so browser validation no
                // longer catches an empty selection — check explicitly instead.
                if (!this.selectedTemplateId) {
                    Swal.fire({ icon: 'warning', title: 'Select a Template', text: 'Please choose a template before generating documents.' });
                    return;
                }

                // Logic: Global Template + Empty Target
                if (this.selectedTemplateType === 'global' && !this.targetEmployerId) {
                     Swal.fire({
                         title: 'No Target Employer Selected',
                         text: 'You have selected a Global Template but no Target Employer. The employer fields in the document will be left blank. Are you sure?',
                         icon: 'warning',
                         showCancelButton: true,
                         confirmButtonText: 'Yes, leave blank',
                         cancelButtonText: 'No, let me select'
                     }).then((result) => {
                         if (result.isConfirmed) {
                             this.checkImporterAndDelegate(form);
                         }
                     });
                     return;
                }

                this.checkImporterAndDelegate(form);
            },

            checkImporterAndDelegate(form) {
                let warnings = [];
                const importerFilled = this.targetImporterSource === 'employer'
                    ? !!this.targetImporterEmployerId
                    : !!this.targetImporterId;
                if (this.needsImporter && !importerFilled) {
                    warnings.push('Importer');
                }
                if (this.needsDelegate && !this.targetDelegateId) {
                    warnings.push('Company Employee (Delegate)');
                }

                if (warnings.length > 0) {
                    Swal.fire({
                         title: 'Missing Selection',
                         text: `This template requires ${warnings.join(' and ')} information, but you left it blank. Are you sure you want to proceed?`,
                         icon: 'warning',
                         showCancelButton: true,
                         confirmButtonText: 'Yes, leave blank',
                         cancelButtonText: 'No, let me select'
                     }).then((result) => {
                         if (result.isConfirmed) {
                             this.processSubmit(form);
                         }
                     });
                     return;
                }

                this.processSubmit(form);
            },

            processSubmit(form) {
                // 1. Download Mode
                if (this.outputType === 'download') {
                    this.isProcessing = true;
                    form.submit();
                    setTimeout(() => this.isProcessing = false, 5000);
                    return;
                }

                // 2. Save to Slot Mode
                if (this.outputType === 'save_to_slot') {
                    this.startBatchProcessing(form);
                }
            },

            async startBatchProcessing(form) {
                this.isProcessing = true;
                const employeeInputs = form.querySelectorAll('.hidden-employee-id');
                const employeeIds = Array.from(employeeInputs).map(i => i.value);
                const csrfToken = document.querySelector('meta[name="csrf-token"]').content;

                if (employeeIds.length === 0) {
                    alert('No employees selected.');
                    this.isProcessing = false;
                    return;
                }

                // Show Modal
                const modalEl = document.getElementById('progressModal');
                const modal = new bootstrap.Modal(modalEl);
                modal.show();

                const progressBar = document.getElementById('saveProgressBar');
                const progressText = document.getElementById('saveProgressText');
                const errorDiv = document.getElementById('saveErrorDetails');
                const errorList = document.getElementById('errorList');

                // Reset UI
                progressBar.style.width = '0%';
                progressBar.textContent = '0%';
                progressBar.classList.remove('bg-danger', 'bg-success');
                progressText.textContent = 'Starting...';
                errorDiv.classList.add('d-none');
                errorList.innerHTML = '';

                // Batch Config
                const BATCH_SIZE = 5;
                const total = employeeIds.length;
                let processed = 0;
                let failed = 0;

                for (let i = 0; i < total; i += BATCH_SIZE) {
                    const chunk = employeeIds.slice(i, i + BATCH_SIZE);

                    progressText.textContent = `Processing batch ${Math.ceil((i+1)/BATCH_SIZE)} of ${Math.ceil(total/BATCH_SIZE)}...`;

                    try {
                        const response = await fetch('{{ route("admin.pdf-templates.generate.process") }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                                'Accept': 'application/json'
                            },
                            body: JSON.stringify({
                                employees: chunk,
                                template_id: this.selectedTemplateId,
                                output_type: 'save_to_slot',
                                slot_name: this.slotName,
                                target_employer_id: this.targetEmployerId,
                                target_importer_id: this.targetImporterId,
                                target_importer_source: this.targetImporterSource,
                                target_importer_employer_id: this.targetImporterEmployerId,
                                target_delegate_id: this.targetDelegateId,
                                request_contexts: document.getElementById('requestContextsInput')?.value || ''
                            })
                        });

                        const result = await response.json();

                        if (!response.ok) throw new Error('Network error');

                        if (Array.isArray(result)) {
                            result.forEach(r => {
                                if (r.status === 'error') {
                                    failed++;
                                    const li = document.createElement('li');
                                    li.textContent = `Emp ID ${r.employee}: ${r.message}`;
                                    errorList.appendChild(li);
                                }
                            });
                        }

                    } catch (err) {
                        console.error(err);
                        failed += chunk.length;
                        const li = document.createElement('li');
                        li.textContent = `Batch error: ${err.message}`;
                        errorList.appendChild(li);
                    }

                    processed += chunk.length;
                    const percent = Math.round((processed / total) * 100);
                    progressBar.style.width = `${percent}%`;
                    progressBar.textContent = `${percent}%`;
                }

                if (failed > 0) {
                    progressText.textContent = `Completed with ${failed} errors.`;
                    progressBar.classList.add('bg-danger');
                    errorDiv.classList.remove('d-none');
                    this.isProcessing = false;
                } else {
                    progressText.textContent = 'All documents generated successfully!';
                    progressBar.classList.add('bg-success');
                    setTimeout(() => {
                        window.location.href = this.redirectUrl;
                    }, 1500);
                }
            }
        }));

        Alpine.data('employerSelector', () => ({
            search: '',
            open: false,
            selectedEmployerId: 'global',
            selectedName: 'Global Templates Only (ส่วนกลาง)',
            options: @json($filterEmployerOptions ?? []),

            init() {
                this.search = this.selectedName;
            },

            get filteredOptions() {
                if (this.search === '') return this.options;
                const term = this.search.toLowerCase();
                return this.options.filter(o => o.search_str.includes(term));
            },

            selectOption(opt) {
                this.selectedEmployerId = opt.id;
                this.selectedName = opt.name_th + ' (' + opt.name_en + ')';
                this.search = opt.name_th;
                this.open = false;
                window.dispatchEvent(new CustomEvent('employer-selected', { detail: { id: opt.id } }));
            }
        }));

        // Clone of employerSelector for Target Selection
        Alpine.data('targetEmployerSelector', () => ({
            search: '',
            open: false,
            selectedEmployerId: '', // Default Empty
            selectedName: '',
            options: @json($targetEmployerOptions ?? []),

            init() {
                // No default selection
            },

            get filteredOptions() {
                if (this.search === '') return this.options;
                const term = this.search.toLowerCase();
                return this.options.filter(o => o.search_str.includes(term));
            },

            selectOption(opt) {
                this.selectedEmployerId = opt.id;
                this.selectedName = opt.name_th + ' (' + opt.name_en + ')';
                this.search = opt.name_th;
                this.open = false;
                window.dispatchEvent(new CustomEvent('target-employer-selected', { detail: { id: opt.id } }));
            },

            clearSelection() {
                this.selectedEmployerId = '';
                this.selectedName = '';
                this.search = '';
                window.dispatchEvent(new CustomEvent('target-employer-selected', { detail: { id: '' } }));
            }
        }));

        // Importer-slot "use another employer instead" picker — same shape as
        // targetEmployerSelector, but excludes whichever employer is already
        // driving this document's employer.* fields (the outer component's effectiveEmployerId).
        Alpine.data('targetImporterEmployerSelector', () => ({
            search: '',
            open: false,
            selectedEmployerId: '',
            selectedName: '',
            options: @json($targetEmployerOptions ?? []),

            get filteredOptions() {
                // Alpine 3 has no $parent: the outer component's data is reachable
                // through `this` (it threw before, leaving the list empty) (2026-11-27)
                const excludeId = this.effectiveEmployerId || '';
                let opts = this.options.filter(o => String(o.id) !== String(excludeId) || !excludeId);
                if (this.search === '') return opts;
                const term = this.search.toLowerCase();
                return opts.filter(o => o.search_str.includes(term));
            },

            selectOption(opt) {
                this.selectedEmployerId = opt.id;
                this.selectedName = opt.name_th + ' (' + opt.name_en + ')';
                this.search = opt.name_th;
                this.open = false;
                window.dispatchEvent(new CustomEvent('target-importer-employer-selected', { detail: { id: opt.id } }));
            },

            clearSelection() {
                this.selectedEmployerId = '';
                this.selectedName = '';
                this.search = '';
                window.dispatchEvent(new CustomEvent('target-importer-employer-selected', { detail: { id: '' } }));
            }
        }));
    });
</script>
@endpush
@push('scripts')
<script>
// "เลขที่คำขอ" of the card each employee was ticked on (Workflow / Pre-Production job card,
// Registration / Renewal tab) — taken from the remembered selection; an employee ticked in
// the Employees menu has none → their own number is printed (2026-12-01)
document.addEventListener('DOMContentLoaded', function () {
    const input = document.getElementById('requestContextsInput');
    if (!input) return;
    let map = {};
    try { map = JSON.parse(input.value || '{}') || {}; } catch (e) { map = {}; }
    const ids = Array.from(document.querySelectorAll('.hidden-employee-id')).map(i => String(i.value));
    const picked = (window.getGlobalSelectedData ? window.getGlobalSelectedData() : []);
    picked.forEach(function (row) {
        const id = String(row.id);
        if (ids.includes(id) && row.request_ctx && !map[id]) map[id] = row.request_ctx;
    });
    input.value = JSON.stringify(map);
});
</script>
@endpush
@endsection
