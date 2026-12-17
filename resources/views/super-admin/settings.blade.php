@extends('layouts.app')

@section('content')
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3">{{ __('Super Admin Menu Settings') }}</h1>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    {{-- Resolve active tab from the URL once so every <button> + <pane> agrees.
         Without this, hard-coded `active` on tab 1 fought with `request('tab')`
         on tabs 4/5, leaving two panes shown after upload redirects. --}}
    @php $activeTab = request('tab') ?: 'menu-settings'; @endphp

    <!-- Tabs Navigation -->
    <ul class="nav nav-tabs mb-4" id="superAdminSettingsTab" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $activeTab === 'menu-settings' ? 'active' : '' }}" id="menu-settings-tab" data-bs-toggle="tab" data-bs-target="#menu-settings" type="button" role="tab" aria-controls="menu-settings" aria-selected="{{ $activeTab === 'menu-settings' ? 'true' : 'false' }}">
                <i class="bi bi-menu-button-wide"></i> Menu Visibility & Access
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $activeTab === 'download-profiles' ? 'active' : '' }}" id="download-profiles-tab" data-bs-toggle="tab" data-bs-target="#download-profiles" type="button" role="tab" aria-controls="download-profiles" aria-selected="{{ $activeTab === 'download-profiles' ? 'true' : 'false' }}">
                <i class="bi bi-download"></i> Download Profiles
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $activeTab === 'attachment-settings' ? 'active' : '' }}" id="attachment-settings-tab" data-bs-toggle="tab" data-bs-target="#attachment-settings" type="button" role="tab" aria-controls="attachment-settings" aria-selected="{{ $activeTab === 'attachment-settings' ? 'true' : 'false' }}">
                <i class="bi bi-file-earmark-arrow-up"></i> Attachment Files Settings
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $activeTab === 'work-permit-types' ? 'active' : '' }}" id="work-permit-types-tab" data-bs-toggle="tab" data-bs-target="#work-permit-types" type="button" role="tab" aria-controls="work-permit-types" aria-selected="{{ $activeTab === 'work-permit-types' ? 'true' : 'false' }}">
                <i class="bi bi-card-list"></i> {{ __('Work Permit Types') }}
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $activeTab === 'employee-cap' ? 'active' : '' }}" id="employee-cap-tab" data-bs-toggle="tab" data-bs-target="#employee-cap" type="button" role="tab" aria-controls="employee-cap" aria-selected="{{ $activeTab === 'employee-cap' ? 'true' : 'false' }}">
                <i class="bi bi-people-fill"></i> {{ __('Employee Cap') }}
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $activeTab === 'card-fields' ? 'active' : '' }}" id="card-fields-tab" data-bs-toggle="tab" data-bs-target="#card-fields" type="button" role="tab" aria-controls="card-fields" aria-selected="{{ $activeTab === 'card-fields' ? 'true' : 'false' }}">
                <i class="bi bi-person-vcard"></i> {{ __('Employee Card Details') }}
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $activeTab === 'branding' ? 'active' : '' }}" id="branding-tab" data-bs-toggle="tab" data-bs-target="#branding" type="button" role="tab" aria-controls="branding" aria-selected="{{ $activeTab === 'branding' ? 'true' : 'false' }}">
                <i class="bi bi-palette-fill"></i> {{ __('Branding') }}
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link {{ $activeTab === 'program-pricelist' ? 'active' : '' }}" id="program-pricelist-tab" data-bs-toggle="tab" data-bs-target="#program-pricelist" type="button" role="tab" aria-controls="program-pricelist" aria-selected="{{ $activeTab === 'program-pricelist' ? 'true' : 'false' }}">
                <i class="bi bi-tags-fill"></i> {{ __('Program Sales') }}
            </button>
        </li>
    </ul>

    <div class="tab-content" id="superAdminSettingsTabContent">
        <!-- Tab 1: Menu Visibility & Access -->
        <div class="tab-pane fade {{ $activeTab === 'menu-settings' ? 'show active' : '' }}" id="menu-settings" role="tabpanel" aria-labelledby="menu-settings-tab">
            <div class="card">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle">
                    <thead class="table-dark">
                        <tr>
                            <th>Menu Name</th>
                            <th>Key</th>
                            <th class="text-center">Visibility</th>
                            <th class="text-center">Access Password</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($menus as $key => $label)
                            @php
                                $setting = $settings[$key] ?? null;
                                $isVisible = $setting ? $setting->is_visible : true; // Default visible
                                $hasPassword = $setting && !empty($setting->access_password);
                            @endphp
                            <tr>
                                <td class="fw-bold">{{ $label }}</td>
                                <td class="text-muted small"><code>{{ $key }}</code></td>
                                <td class="text-center">
                                    <div class="form-check form-switch d-flex justify-content-center">
                                        <input class="form-check-input" type="checkbox" role="switch"
                                               id="toggle-{{ $key }}"
                                               {{ $isVisible ? 'checked' : '' }}
                                               onchange="toggleVisibility('{{ $key }}', this.checked)">
                                        <label class="form-check-label ms-2" for="toggle-{{ $key }}">
                                            <span class="badge {{ $isVisible ? 'bg-success' : 'bg-danger' }}" id="badge-{{ $key }}">
                                                {{ $isVisible ? 'Visible' : 'Hidden' }}
                                            </span>
                                        </label>
                                    </div>
                                </td>
                                <td class="text-center">
                                    @if($hasPassword)
                                        <span class="badge bg-warning text-dark"><i class="bi bi-lock-fill me-1"></i> Protected</span>
                                    @else
                                        <span class="badge bg-light text-dark border"><i class="bi bi-unlock me-1"></i> None</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editMenuModal-{{ $key }}">
                                        <i class="bi bi-gear-fill"></i> Configure
                                    </button>
                                </td>
                            </tr>

                            <!-- Edit Modal -->
                            <div class="modal fade" id="editMenuModal-{{ $key }}" tabindex="-1" aria-hidden="true">
                                <div class="modal-dialog">
                                    <form action="{{ route('super-admin.settings.update') }}" method="POST">
                                        @csrf
                                        <input type="hidden" name="key" value="{{ $key }}">

                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title">Configure: {{ $label }}</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                            </div>
                                            <div class="modal-body">

                                                <!-- Password Setting -->
                                                <div class="mb-3">
                                                    <label class="form-label fw-bold">Access Password (Optional)</label>
                                                    <div class="input-group mb-2">
                                                        <span class="input-group-text"><i class="bi bi-key"></i></span>
                                                        <input type="password" class="form-control" name="password" placeholder="Set new password" autocomplete="new-password" data-lpignore="true" data-1p-ignore="true">
                                                    </div>
                                                    <div class="input-group">
                                                        <span class="input-group-text"><i class="bi bi-key-fill"></i></span>
                                                        <input type="password" class="form-control" name="password_confirmation" placeholder="Confirm password" autocomplete="new-password" data-lpignore="true" data-1p-ignore="true">
                                                    </div>
                                                    <div class="form-text">Leave blank to keep existing password (if any).</div>
                                                </div>

                                                @if($hasPassword)
                                                <div class="mb-3">
                                                    <div class="form-check">
                                                        <input class="form-check-input" type="checkbox" name="remove_password" value="1" id="removePassword-{{ $key }}">
                                                        <label class="form-check-label text-danger" for="removePassword-{{ $key }}">
                                                            Remove current password protection
                                                        </label>
                                                    </div>
                                                </div>
                                                @endif

                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                <button type="submit" class="btn btn-primary">Save Changes</button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 2: Download Profiles -->
        <div class="tab-pane fade {{ $activeTab === 'download-profiles' ? 'show active' : '' }}" id="download-profiles" role="tabpanel" aria-labelledby="download-profiles-tab">
            <div class="d-flex justify-content-end mb-3">
                <a href="{{ route('super-admin.download-profiles.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg"></i> Create New Profile
                </a>
            </div>
            <div class="card">
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle">
                            <thead class="table-dark">
                                <tr>
                                    <th>Logo</th>
                                    <th>Company/Office Name</th>
                                    <th>Phone Number</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($profiles as $profile)
                                    <tr>
                                        <td>
                                            @if($profile->logo_path)
                                                <img src="{{ Storage::disk('public')->url($profile->logo_path) }}" alt="Logo" style="height: 40px; max-width: 100px; object-fit: contain;">
                                            @else
                                                <span class="text-muted small">No Logo</span>
                                            @endif
                                        </td>
                                        <td class="fw-bold">{{ $profile->name }}</td>
                                        <td>{{ $profile->phone_number ?: '-' }}</td>
                                        <td class="text-end">
                                            <a href="{{ route('super-admin.download-profiles.edit', $profile->id) }}" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-pencil-fill"></i> Edit
                                            </a>
                                            <form id="delete-profile-form-{{ $profile->id }}" action="{{ route('super-admin.download-profiles.destroy', $profile->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="button" class="btn btn-sm btn-outline-danger" onclick="confirmDeleteProfile({{ $profile->id }})">
                                                    <i class="bi bi-trash-fill"></i> Delete
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center text-muted">No download profiles found.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tab 3: Attachment Files Settings -->
        <div class="tab-pane fade {{ $activeTab === 'attachment-settings' ? 'show active' : '' }}" id="attachment-settings" role="tabpanel" aria-labelledby="attachment-settings-tab">

            <div class="row">
                {{-- The old "Swap Attachment Files" tool (system-wide, all employees at
                     once) was removed from here — it's now the "Move Attachment Files"
                     bulk action next to the employee checkboxes on the Employees,
                     Notified-Out Employees, Registration Resolution, and Renewal
                     Resolution pages, scoped to whichever employees are selected. --}}

                <!-- Update Descriptions Section -->
                <div class="col-md-6 mb-4">
                    <div class="card h-100 border-primary">
                        <div class="card-header bg-primary text-white fw-bold">
                            <i class="bi bi-fonts"></i> Default Descriptions for "Other Documents"
                        </div>
                        <div class="card-body">
                            <div class="alert alert-info py-2 small mb-3">
                                <strong>{{ __('แก้ทีละช่อง:') }}</strong> {{ __('Type the slot\'s name and press Update — records still using the old default name (or none) change to the new one, names typed for a single record are kept, and it becomes the default for new records.') }}
                                <br>
                                <span class="text-muted">{{ __('Record เก่าจะไม่ถูกอัพเดทอัตโนมัติซ้ำ — Super Admin ต้องกดปุ่มที่นี่อีกครั้งเพื่อ force-update') }}</span>
                            </div>

                            <h6 class="fw-bold mt-2 text-secondary"><i class="bi bi-building me-1"></i>Employer - Other Documents</h6>
                            @for($i = 1; $i <= 3; $i++)
                                @php
                                    $key = "employer_other_{$i}_desc";
                                    $currentValue = $settings[$key]->value ?? '';
                                @endphp
                                <div class="mb-2" x-data="otherDocSlotEditor({ entity: 'employer', slot: {{ $i }}, initial: {{ json_encode($currentValue) }} })">
                                    <label class="form-label small mb-1">Other Doc {{ $i }}</label>
                                    <div class="input-group input-group-sm">
                                        <input type="text" class="form-control" x-model="value" placeholder="Default description (เช่น 'ใบเปลี่ยนนายจ้าง')" :disabled="saving">
                                        <button type="button" class="btn btn-primary" @click="save()" :disabled="saving || !dirty">
                                            <span x-show="!saving"><i class="bi bi-cloud-arrow-up me-1"></i>{{ __('Update') }}</span>
                                            <span x-show="saving" style="display: none;"><span class="spinner-border spinner-border-sm"></span></span>
                                        </button>
                                    </div>
                                    <div class="form-text small text-success" x-show="lastSaved" style="display: none;" x-text="lastSaved"></div>
                                </div>
                            @endfor

                            <hr>

                            <h6 class="fw-bold mt-3 text-secondary"><i class="bi bi-person me-1"></i>Employee - Other Documents</h6>
                            <div class="row g-2">
                                @for($i = 1; $i <= 10; $i++)
                                    @php
                                        $key = "employee_other_{$i}_desc";
                                        $currentValue = $settings[$key]->value ?? '';
                                    @endphp
                                    <div class="col-md-6" x-data="otherDocSlotEditor({ entity: 'employee', slot: {{ $i }}, initial: {{ json_encode($currentValue) }} })">
                                        <label class="form-label small mb-1">Other Doc {{ $i }} <span class="text-muted">(Slot {{ $i + 8 }})</span></label>
                                        <div class="input-group input-group-sm">
                                            <input type="text" class="form-control" x-model="value" placeholder="Default description" :disabled="saving">
                                            <button type="button" class="btn btn-primary" @click="save()" :disabled="saving || !dirty" :title="dirty ? '{{ __('Save & apply to all') }}' : '{{ __('No changes') }}'">
                                                <span x-show="!saving"><i class="bi bi-cloud-arrow-up"></i></span>
                                                <span x-show="saving" style="display: none;"><span class="spinner-border spinner-border-sm"></span></span>
                                            </button>
                                        </div>
                                        <div class="form-text small text-success" x-show="lastSaved" style="display: none;" x-text="lastSaved"></div>
                                    </div>
                                @endfor
                            </div>

                        </div>
                    </div>
                </div>
            </div>

        </div>

        <!-- Tab: Work Permit Types -->
        <div class="tab-pane fade {{ $activeTab === 'work-permit-types' ? 'show active' : '' }}" id="work-permit-types" role="tabpanel" aria-labelledby="work-permit-types-tab">
            <div class="card">
                <div class="card-header bg-secondary text-white fw-bold">
                    <i class="bi bi-card-list"></i> {{ __('Work Permit Types') }}
                </div>
                <div class="card-body">
                    <div class="alert alert-info py-2 small">
                        {{ __('These are the options offered wherever "ประเภทใบอนุญาตทำงาน" (Work Permit Type) is selected — employee forms, filters, and Auto Settings. Renaming a type here updates every employee currently using it (and every export), so exports always show the corrected name. "อื่นๆ" (Other) is always available separately and cannot be edited here.') }}
                    </div>

                    <div class="mb-3" style="max-width: 400px;">
                        <div class="input-group">
                            <input type="text" class="form-control" id="wptNewName" placeholder="{{ __('New type name') }}">
                            <button class="btn btn-primary" type="button" id="wptAddBtn">
                                <i class="bi bi-plus-lg me-1"></i>{{ __('Add') }}
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>{{ __('Name') }}</th>
                                    <th class="text-center">{{ __('In use by') }}</th>
                                    <th class="text-center">{{ __('Default') }}</th>
                                    <th class="text-end">{{ __('Actions') }}</th>
                                </tr>
                            </thead>
                            <tbody id="wptTableBody">
                                <tr><td colspan="4" class="text-center text-muted py-3">{{ __('Loading...') }}</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        {{-- Tab 4: Employee Cap (system-wide max) --}}
        <div class="tab-pane fade {{ $activeTab === 'employee-cap' ? 'show active' : '' }}" id="employee-cap" role="tabpanel" aria-labelledby="employee-cap-tab">
            <div class="card">
                <div class="card-body">
                    <h5 class="card-title">
                        <i class="bi bi-people-fill me-2"></i> {{ __('Maximum Active Employees') }}
                    </h5>
                    <p class="text-muted small mb-3">
                        {{ __('Caps how many active employees the whole system can hold. Once reached, new employee saves are blocked until an existing employee is removed or this cap is raised. Leave blank or set 0 for unlimited.') }}
                    </p>

                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <div class="border rounded p-3 bg-light text-center">
                                <div class="text-muted small">{{ __('Current Active Employees') }}</div>
                                <div class="display-6 fw-bold text-primary">{{ number_format($currentEmployees) }}</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="border rounded p-3 bg-light text-center">
                                <div class="text-muted small">{{ __('Current Cap') }}</div>
                                <div class="display-6 fw-bold {{ $maxEmployees ? 'text-dark' : 'text-success' }}">
                                    {{ $maxEmployees ? number_format($maxEmployees) : '∞' }}
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="border rounded p-3 text-center {{ $maxEmployees && $currentEmployees >= $maxEmployees ? 'bg-danger-subtle' : 'bg-light' }}">
                                <div class="text-muted small">{{ __('Remaining Slots') }}</div>
                                <div class="display-6 fw-bold {{ $maxEmployees && $currentEmployees >= $maxEmployees ? 'text-danger' : 'text-success' }}">
                                    {{ $maxEmployees ? number_format(max(0, $maxEmployees - $currentEmployees)) : '∞' }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <form action="{{ route('super-admin.settings.max-employees') }}" method="POST" class="row g-3 align-items-end">
                        @csrf
                        <div class="col-md-6">
                            <label class="form-label fw-bold">{{ __('Max Employees') }}</label>
                            <input type="number"
                                   name="max_employees"
                                   class="form-control form-control-lg"
                                   min="0"
                                   max="1000000"
                                   placeholder="{{ __('Blank or 0 = unlimited') }}"
                                   value="{{ $maxEmployees }}">
                        </div>
                        <div class="col-md-6 d-grid">
                            <button type="submit" class="btn btn-primary btn-lg">
                                <i class="bi bi-save-fill me-1"></i> {{ __('Save Cap') }}
                            </button>
                        </div>
                    </form>

                    @if($maxEmployees && $currentEmployees >= $maxEmployees)
                        <div class="alert alert-danger mt-3 mb-0">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>
                            {{ __('Cap reached — new employee saves are currently blocked across the whole system.') }}
                        </div>
                    @elseif($maxEmployees && ($maxEmployees - $currentEmployees) <= max(5, intdiv($maxEmployees, 20)))
                        <div class="alert alert-warning mt-3 mb-0">
                            <i class="bi bi-exclamation-circle-fill me-1"></i>
                            {{ __('Approaching the cap — only :n slots left.', ['n' => $maxEmployees - $currentEmployees]) }}
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Employee Card Details: which employee fields show on the employee tiles --}}
        <div class="tab-pane fade {{ $activeTab === 'card-fields' ? 'show active' : '' }}" id="card-fields" role="tabpanel" aria-labelledby="card-fields-tab">
            @include('super-admin.partials._employee_card_fields')
        </div>

        {{-- Tab 5: Branding (app name + logo + theme colors + manual export) --}}
        <div class="tab-pane fade {{ $activeTab === 'branding' ? 'show active' : '' }}" id="branding" role="tabpanel" aria-labelledby="branding-tab">

            {{-- Download All Manuals — training booklet branded with this installation's logo + name --}}
            <div class="card mb-3 border-primary">
                <div class="card-body d-flex align-items-center justify-content-between flex-wrap gap-3">
                    <div>
                        <h5 class="card-title mb-1">
                            <i class="bi bi-book-half me-2 text-primary"></i> {{ __('Download User Manuals (All-in-One PDF)') }}
                        </h5>
                        <p class="text-muted small mb-0">
                            {{ __('Opens every menu manual on one printable page — use the browser print dialog to save as PDF for training new staff.') }}
                            <br>
                            <span class="text-warning">
                                <i class="bi bi-info-circle"></i>
                                {{ __('Finance module is documented in a SEPARATE bundle below.') }}
                            </span>
                        </p>
                    </div>
                    <a href="{{ route('super-admin.manuals.bundle') }}" target="_blank" class="btn btn-primary">
                        <i class="bi bi-download me-1"></i> {{ __('Open Manual Bundle') }}
                    </a>
                </div>
                @include('super-admin.partials._manual_share', ['bundle' => 'main'])
            </div>

            {{-- Finance-only Manual Bundle — separately distributable add-on --}}
            <div class="card mb-3 border-success">
                <div class="card-body d-flex align-items-center justify-content-between flex-wrap gap-3">
                    <div>
                        <h5 class="card-title mb-1">
                            <i class="bi bi-cash-coin me-2 text-success"></i> {{ __('Download Finance Manual (Add-on Module)') }}
                        </h5>
                        <p class="text-muted small mb-0">
                            {{ __('Finance-only manual: Finance menu + Financial Profiles. Distribute this separately to customers who subscribed to the Finance add-on module.') }}
                        </p>
                    </div>
                    <a href="{{ route('super-admin.manuals.finance_bundle') }}" target="_blank" class="btn btn-success">
                        <i class="bi bi-download me-1"></i> {{ __('Open Finance Manual') }}
                    </a>
                </div>
                @include('super-admin.partials._manual_share', ['bundle' => 'finance'])
            </div>

            {{-- Training Edition — slide-friendly with annotated screenshots --}}
            <div class="card mb-3 border-warning">
                <div class="card-body d-flex align-items-center justify-content-between flex-wrap gap-3">
                    <div>
                        <h5 class="card-title mb-1">
                            <i class="bi bi-easel-fill me-2 text-warning"></i> {{ __('Training Edition — Main Bundle') }}
                            <span class="badge bg-warning text-dark ms-1">BETA</span>
                        </h5>
                        <p class="text-muted small mb-0">
                            {{ __('Slide-friendly training manual with annotated screenshots — optimized for projection during staff training. Excludes Sales + Finance (those are in the Finance Training Bundle).') }}
                            <br>
                            <span class="text-info">
                                <i class="bi bi-info-circle"></i>
                                {{ __('Upload screenshot files to public/images/manuals/{menu}/ — placeholder boxes show where they belong if missing.') }}
                            </span>
                        </p>
                    </div>
                    <a href="{{ route('super-admin.manuals.training_bundle') }}" target="_blank" class="btn btn-warning fw-bold">
                        <i class="bi bi-easel me-1"></i> {{ __('Open Training Bundle') }}
                    </a>
                </div>
                @include('super-admin.partials._manual_share', ['bundle' => 'training'])
            </div>

            {{-- Training Edition — Finance Bundle (Sales + Finance + Financial Profiles) --}}
            <div class="card mb-3 border-success">
                <div class="card-body d-flex align-items-center justify-content-between flex-wrap gap-3">
                    <div>
                        <h5 class="card-title mb-1">
                            <i class="bi bi-cash-coin me-2 text-success"></i> {{ __('Training Edition — Finance Bundle (Add-on)') }}
                            <span class="badge bg-success ms-1">BETA</span>
                        </h5>
                        <p class="text-muted small mb-0">
                            {{ __('Slide-friendly training manual for the Finance add-on module — includes Sales (quotation flow) + Finance + Financial Profiles. Distribute separately to customers who subscribed to the Finance module.') }}
                        </p>
                    </div>
                    <a href="{{ route('super-admin.manuals.training_finance_bundle') }}" target="_blank" class="btn btn-success fw-bold">
                        <i class="bi bi-cash-coin me-1"></i> {{ __('Open Finance Training Bundle') }}
                    </a>
                </div>
                @include('super-admin.partials._manual_share', ['bundle' => 'training_finance'])
            </div>

            {{-- App Name --}}
            <div class="card mb-3">
                <div class="card-body">
                    <h5 class="card-title">
                        <i class="bi bi-tag-fill me-2"></i> {{ __('App Name') }}
                    </h5>
                    <p class="text-muted small mb-3">
                        {{ __('Shown next to the logo in the sidebar and on welcome screens. Short name is optional — used in cramped spaces; if blank, the full name is used.') }}
                    </p>
                    <form action="{{ route('super-admin.brand.name.update') }}" method="POST" class="row g-3">
                        @csrf
                        <div class="col-md-7">
                            <label class="form-label small fw-bold mb-1">{{ __('Full name') }} *</label>
                            <input type="text" name="app_name" class="form-control" maxlength="100"
                                   value="{{ $brand['app_name'] }}" required>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label small fw-bold mb-1">{{ __('Short name (optional)') }}</label>
                            <input type="text" name="short_name" class="form-control" maxlength="60"
                                   value="{{ $brand['short_name'] !== $brand['app_name'] ? $brand['short_name'] : '' }}"
                                   placeholder="{{ __('Defaults to full name') }}">
                        </div>
                        <div class="col-12 d-grid">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-save-fill me-1"></i> {{ __('Save Name') }}
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="row g-3">

                {{-- Logo Manager --}}
                <div class="col-lg-7">
                    <div class="card h-100">
                        <div class="card-body">
                            <h5 class="card-title">
                                <i class="bi bi-image-fill me-2"></i> {{ __('App Logo') }}
                            </h5>
                            <p class="text-muted small mb-3">
                                {{ __('Upload one or more logos and pick which one appears in the sidebar. Recommended: square or wide ratio, PNG/JPG/SVG up to 2 MB.') }}
                            </p>

                            {{-- Upload form --}}
                            <form action="{{ route('super-admin.brand.logo.upload') }}" method="POST" enctype="multipart/form-data" class="d-flex gap-2 align-items-end mb-3 border rounded p-2 bg-light">
                                @csrf
                                <div class="flex-grow-1">
                                    <label class="form-label small fw-bold mb-1">{{ __('Upload new logo') }}</label>
                                    <input type="file" name="logo" class="form-control form-control-sm" accept="image/png,image/jpeg,image/jpg,image/webp,image/svg+xml" required>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <i class="bi bi-upload"></i> {{ __('Upload') }}
                                </button>
                            </form>

                            {{-- Existing logos grid --}}
                            @if(empty($brand['logos']))
                                <div class="text-muted small text-center p-4 border rounded">
                                    {{ __('No logos uploaded yet. The app is using the default logo.') }}
                                </div>
                            @else
                                <div class="row g-2">
                                    @foreach($brand['logos'] as $logo)
                                        @php $isActive = ($brand['active_logo'] ?? null) === $logo['path']; @endphp
                                        <div class="col-md-4 col-sm-6">
                                            <div class="border rounded p-2 h-100 d-flex flex-column {{ $isActive ? 'border-success border-2' : '' }}">
                                                <div class="text-center bg-light rounded mb-2 d-flex align-items-center justify-content-center" style="height: 110px;">
                                                    <img src="{{ asset('storage/' . $logo['path']) }}" alt="Logo" style="max-height: 100px; max-width: 100%;">
                                                </div>
                                                @if($isActive)
                                                    <span class="badge bg-success mb-2 align-self-start">
                                                        <i class="bi bi-check-circle-fill"></i> {{ __('Active') }}
                                                    </span>
                                                @endif
                                                <div class="d-flex gap-1 mt-auto">
                                                    @unless($isActive)
                                                        <form action="{{ route('super-admin.brand.logo.active') }}" method="POST" class="flex-grow-1">
                                                            @csrf
                                                            <input type="hidden" name="path" value="{{ $logo['path'] }}">
                                                            <button type="submit" class="btn btn-sm btn-outline-success w-100" title="{{ __('Use this logo') }}">
                                                                <i class="bi bi-check-lg"></i> {{ __('Use') }}
                                                            </button>
                                                        </form>
                                                    @endunless
                                                    <form action="{{ route('super-admin.brand.logo.delete') }}" method="POST" data-confirm="{{ __('Delete this logo?') }}" data-confirm-danger>
                                                        @csrf
                                                        <input type="hidden" name="path" value="{{ $logo['path'] }}">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('Delete') }}">
                                                            <i class="bi bi-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Theme Colors --}}
                <div class="col-lg-5">
                    <div class="card h-100">
                        <div class="card-body">
                            <h5 class="card-title">
                                <i class="bi bi-palette-fill me-2"></i> {{ __('Theme Colors') }}
                            </h5>
                            <p class="text-muted small mb-3">
                                {{ __('Pick the three colors that define this installation\'s look. Reload the page after saving to see the change everywhere.') }}
                            </p>

                            <form action="{{ route('super-admin.brand.colors.update') }}" method="POST" x-data="brandColorForm({
                                primary: '{{ $brand['primary_color'] }}',
                                sidebar: '{{ $brand['sidebar_color'] }}',
                                accent:  '{{ $brand['accent_color'] }}'
                            })">
                                @csrf

                                {{-- Primary --}}
                                <div class="mb-3">
                                    <label class="form-label small fw-bold mb-1">{{ __('Primary color') }}</label>
                                    <div class="text-muted small mb-1">{{ __('Buttons, links, badges, active highlights.') }}</div>
                                    <div class="input-group input-group-sm">
                                        <input type="color" class="form-control form-control-color" x-model="primary" style="max-width: 60px;">
                                        <input type="text" class="form-control" name="primary_color" x-model="primary" pattern="^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$" required>
                                    </div>
                                </div>

                                {{-- Sidebar --}}
                                <div class="mb-3">
                                    <label class="form-label small fw-bold mb-1">{{ __('Sidebar background') }}</label>
                                    <div class="text-muted small mb-1">{{ __('Background color of the left menu drawer.') }}</div>
                                    <div class="input-group input-group-sm">
                                        <input type="color" class="form-control form-control-color" x-model="sidebar" style="max-width: 60px;">
                                        <input type="text" class="form-control" name="sidebar_color" x-model="sidebar" pattern="^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$" required>
                                    </div>
                                </div>

                                {{-- Accent --}}
                                <div class="mb-3">
                                    <label class="form-label small fw-bold mb-1">{{ __('Accent color') }}</label>
                                    <div class="text-muted small mb-1">{{ __('Lighter highlight — hovers, focus rings, soft backgrounds.') }}</div>
                                    <div class="input-group input-group-sm">
                                        <input type="color" class="form-control form-control-color" x-model="accent" style="max-width: 60px;">
                                        <input type="text" class="form-control" name="accent_color" x-model="accent" pattern="^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$" required>
                                    </div>
                                </div>

                                {{-- Preview --}}
                                <div class="border rounded p-3 mb-3" :style="`background:${sidebar};`">
                                    <div class="text-muted small mb-2">{{ __('Preview') }}</div>
                                    <button type="button" class="btn btn-sm me-1" :style="`background:${primary}; color:#fff; border-color:${primary};`">{{ __('Primary button') }}</button>
                                    <span class="badge" :style="`background:${accent}; color:#fff;`">{{ __('Accent') }}</span>
                                </div>

                                {{-- Preset palettes --}}
                                <div class="mb-3">
                                    <div class="small fw-bold mb-1">{{ __('Quick presets') }}</div>
                                    <div class="d-flex gap-1 flex-wrap">
                                        @foreach([
                                            ['Orange (default)', '#F97316', '#FFFFFF', '#FB923C'],
                                            ['Blue', '#2563EB', '#FFFFFF', '#60A5FA'],
                                            ['Green', '#16A34A', '#FFFFFF', '#4ADE80'],
                                            ['Purple', '#7C3AED', '#FFFFFF', '#A78BFA'],
                                            ['Slate Dark', '#0F172A', '#1E293B', '#38BDF8'],
                                            ['Crimson', '#DC2626', '#FFFFFF', '#F87171'],
                                        ] as $p)
                                            <button type="button" class="btn btn-sm border" :style="`background:${'{{ $p[1] }}'}; color:#fff;`"
                                                    @click="primary='{{ $p[1] }}'; sidebar='{{ $p[2] }}'; accent='{{ $p[3] }}'">
                                                {{ $p[0] }}
                                            </button>
                                        @endforeach
                                    </div>
                                </div>

                                <div class="d-flex gap-2">
                                    <button type="submit" class="btn btn-primary flex-grow-1">
                                        <i class="bi bi-save-fill me-1"></i> {{ __('Save Colors') }}
                                    </button>
                                </div>
                            </form>

                            <form action="{{ route('super-admin.brand.colors.reset') }}" method="POST" class="mt-2"
                                  data-confirm="{{ __('Reset all theme colors to factory defaults?') }}" data-confirm-danger>
                                @csrf
                                <button type="submit" class="btn btn-outline-secondary btn-sm w-100">
                                    <i class="bi bi-arrow-counterclockwise"></i> {{ __('Reset to defaults') }}
                                </button>
                            </form>

                            <div class="alert alert-info small mt-3 mb-0">
                                <i class="bi bi-info-circle"></i>
                                {{ __('Tip: press Ctrl+Shift+R to hard-refresh the browser if colors don\'t update right away.') }}
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>

        {{-- Tab 6: Program Sales (Pricelist + Trial Contract + Service Contract + Provider Info) --}}
        <div class="tab-pane fade {{ $activeTab === 'program-pricelist' ? 'show active' : '' }}" id="program-pricelist" role="tabpanel" aria-labelledby="program-pricelist-tab">
            @php
                // Load all 4 stored configs from SuperAdminSetting
                $pricelistRaw = $settings['program_pricelist_config']->value ?? null;
                $pricelist = $pricelistRaw ? json_decode($pricelistRaw, true) : null;
                $pricelist = is_array($pricelist) ? $pricelist : [];

                $providerRaw = $settings['program_provider_info']->value ?? null;
                $provider = $providerRaw ? json_decode($providerRaw, true) : null;
                $provider = is_array($provider) ? $provider : [];

                $defaultPricelist = [
                    'title' => 'PRICELIST',
                    'subtitle' => date('Y') . ' Q' . ceil(date('n')/3),
                    'currency' => 'THB',
                    'features' => [
                        ['name' => 'System Implement', 'scope' => 'การพัฒนาและการตั้งค่าระบบมาตรฐาน (ครั้งเดียว)'],
                        ['name' => 'License + Hosting Management', 'scope' => 'License และ Hosting สำหรับเก็บข้อมูล (รายปี)'],
                        ['name' => 'Website Usage Training', 'scope' => 'อบรมการใช้งานเว็บไซต์ในบริษัท (3 Hrs.)'],
                        ['name' => 'Domain Management', 'scope' => 'ใช้ Subdomain ของระบบ'],
                        ['name' => 'SSL Set Up – Security Socket Layer', 'scope' => 'ติดตั้ง SSL ปกป้องเว็บไซต์ให้ปลอดภัย'],
                    ],
                    'tiers' => [
                        ['label' => '1,000 คน', 'sublabel' => 'STARTER',    'setup_fee' => 25000, 'annual_fee' => 10000],
                        ['label' => '2,000 คน', 'sublabel' => 'GROWTH',     'setup_fee' => 35000, 'annual_fee' => 15000],
                        ['label' => '3,000 คน', 'sublabel' => 'BUSINESS',   'setup_fee' => 50000, 'annual_fee' => 25000],
                        ['label' => '5,000 คน', 'sublabel' => 'ENTERPRISE', 'setup_fee' => 65000, 'annual_fee' => 30000],
                    ],
                    'footer_note' => 'ราคายังไม่รวมภาษีมูลค่าเพิ่ม (VAT 7%) — สามารถปรับแต่งตามขอบเขตงานจริงได้',
                ];
                $pricelist = array_replace_recursive($defaultPricelist, $pricelist);

                $defaultProvider = [
                    'name' => '',
                    'address' => '',
                    'tax_id' => '',
                    'phone' => '',
                    'email' => '',
                    'website' => '',
                    'signer_name' => '',
                    'signer_title' => '',
                ];
                $provider = array_replace($defaultProvider, $provider);
            @endphp

            {{-- Sub-navigation pills inside the tab --}}
            <ul class="nav nav-pills mb-4 gap-2" id="programSalesSubNav" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active" id="sub-provider-tab" data-bs-toggle="pill" data-bs-target="#sub-provider" type="button" role="tab">
                        <i class="bi bi-building me-1"></i> {{ __('Provider Info') }}
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="sub-pricelist-tab" data-bs-toggle="pill" data-bs-target="#sub-pricelist" type="button" role="tab">
                        <i class="bi bi-tags-fill me-1"></i> {{ __('Pricelist') }}
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="sub-trial-tab" data-bs-toggle="pill" data-bs-target="#sub-trial" type="button" role="tab">
                        <i class="bi bi-file-earmark-text me-1"></i> {{ __('Trial Contract') }}
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="sub-service-tab" data-bs-toggle="pill" data-bs-target="#sub-service" type="button" role="tab">
                        <i class="bi bi-file-earmark-check-fill me-1"></i> {{ __('Service Contract') }}
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link" id="sub-contract-status-tab" data-bs-toggle="pill" data-bs-target="#sub-contract-status" type="button" role="tab">
                        <i class="bi bi-shield-lock-fill me-1"></i> {{ __('Contract Status') }} <span class="badge bg-danger ms-1">NEW</span>
                    </button>
                </li>
            </ul>

            <div class="tab-content" id="programSalesSubContent">

                {{-- Sub 1: Provider Info (shared) --}}
                <div class="tab-pane fade show active" id="sub-provider" role="tabpanel">
                    <div class="alert alert-warning py-2 small mb-3">
                        <i class="bi bi-info-circle me-1"></i>
                        {{ __('ข้อมูลผู้ให้บริการนี้จะถูกใช้ในใบเสนอราคา + สัญญาทดลอง + สัญญาเช่าจริง — สามารถใช้ชื่อบริษัทอะไรก็ได้ในการออกเอกสาร') }}
                    </div>

                    <form action="{{ route('super-admin.program-sales.provider.save') }}" method="POST">
                        @csrf
                        <div class="card border-warning">
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-md-8">
                                        <label class="form-label small fw-bold">{{ __('ชื่อบริษัท / ผู้ให้บริการ') }} <span class="text-danger">*</span></label>
                                        <input type="text" name="name" class="form-control" value="{{ $provider['name'] }}" required placeholder="เช่น บริษัท XXX จำกัด">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold">{{ __('เลขประจำตัวผู้เสียภาษี') }}</label>
                                        <input type="text" name="tax_id" class="form-control" value="{{ $provider['tax_id'] }}" maxlength="13">
                                    </div>
                                    <div class="col-md-12">
                                        <label class="form-label small fw-bold">{{ __('ที่อยู่') }}</label>
                                        <textarea name="address" class="form-control" rows="2">{{ $provider['address'] }}</textarea>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold">{{ __('โทรศัพท์') }}</label>
                                        <input type="text" name="phone" class="form-control" value="{{ $provider['phone'] }}">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold">{{ __('Email') }}</label>
                                        <input type="email" name="email" class="form-control" value="{{ $provider['email'] }}">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold">{{ __('Website') }}</label>
                                        <input type="text" name="website" class="form-control" value="{{ $provider['website'] }}">
                                    </div>
                                    <hr class="my-2">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('ผู้มีอำนาจลงนาม (ชื่อ)') }}</label>
                                        <input type="text" name="signer_name" class="form-control" value="{{ $provider['signer_name'] }}">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('ตำแหน่ง') }}</label>
                                        <input type="text" name="signer_title" class="form-control" value="{{ $provider['signer_title'] }}" placeholder="กรรมการผู้จัดการ">
                                    </div>
                                </div>
                                <div class="d-flex justify-content-end mt-3">
                                    <button type="submit" class="btn btn-warning fw-bold px-4">
                                        <i class="bi bi-save-fill me-1"></i> {{ __('Save Provider Info') }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>

                {{-- Sub 2: Pricelist (kept from previous version) --}}
                <div class="tab-pane fade" id="sub-pricelist" role="tabpanel">
                    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
                        <div>
                            <h6 class="mb-0"><i class="bi bi-tags-fill me-1 text-warning"></i>{{ __('Pricelist') }}</h6>
                            <small class="text-muted">{{ __('ใบเสนอราคาแพ็คเกจ — แยกตามจำนวนคนที่รองรับ') }}</small>
                        </div>
                        <a href="{{ route('super-admin.program-pricelist.view') }}" target="_blank" class="btn btn-warning fw-bold">
                            <i class="bi bi-eye-fill me-1"></i> {{ __('View Pricelist (Print Ready)') }}
                        </a>
                    </div>

                    <form action="{{ route('super-admin.program-pricelist.save') }}" method="POST"
                          x-data="programPricelistForm({{ Js::from($pricelist) }})">
                        @csrf

                        <div class="card mb-3 border-warning">
                            <div class="card-header bg-warning bg-opacity-25 fw-bold">
                                <i class="bi bi-file-text me-1"></i>{{ __('Header') }}
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('Title') }}</label>
                                        <input type="text" name="title" class="form-control" x-model="data.title" placeholder="PRICELIST">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold">{{ __('Subtitle (รุ่น/ไตรมาส)') }}</label>
                                        <input type="text" name="subtitle" class="form-control" x-model="data.subtitle" placeholder="2026 Q1">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label small fw-bold">{{ __('Currency') }}</label>
                                        <input type="text" name="currency" class="form-control" x-model="data.currency" maxlength="5" placeholder="THB">
                                    </div>
                                    <div class="col-md-12">
                                        <label class="form-label small fw-bold">{{ __('Footer Note') }}</label>
                                        <textarea name="footer_note" class="form-control" rows="2" x-model="data.footer_note"></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="card mb-3 border-warning">
                            <div class="card-header bg-warning bg-opacity-25 fw-bold d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-people-fill me-1"></i>{{ __('Pricing Tiers (แยกตามจำนวนคน)') }}</span>
                                <button type="button" class="btn btn-sm btn-warning" @click="addTier()">
                                    <i class="bi bi-plus-lg me-1"></i>{{ __('Add Tier') }}
                                </button>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-bordered align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 38px;">#</th>
                                                <th style="min-width: 140px;">{{ __('Label (จำนวนคน)') }}</th>
                                                <th style="min-width: 140px;">{{ __('Sublabel (ชื่อแพ็คเกจ)') }}</th>
                                                <th style="min-width: 140px;">{{ __('Setup Fee (ค่าแรกเข้า)') }}</th>
                                                <th style="min-width: 140px;">{{ __('Annual Fee (รายปี)') }}</th>
                                                <th style="width: 50px;"></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <template x-for="(tier, idx) in data.tiers" :key="idx">
                                                <tr>
                                                    <td class="text-center text-muted" x-text="idx + 1"></td>
                                                    <td><input type="text" :name="'tiers[' + idx + '][label]'" class="form-control form-control-sm" x-model="tier.label"></td>
                                                    <td><input type="text" :name="'tiers[' + idx + '][sublabel]'" class="form-control form-control-sm" x-model="tier.sublabel"></td>
                                                    <td><input type="number" :name="'tiers[' + idx + '][setup_fee]'" class="form-control form-control-sm text-end" x-model.number="tier.setup_fee" min="0"></td>
                                                    <td><input type="number" :name="'tiers[' + idx + '][annual_fee]'" class="form-control form-control-sm text-end" x-model.number="tier.annual_fee" min="0"></td>
                                                    <td class="text-center">
                                                        <button type="button" class="btn btn-sm btn-outline-danger" @click="removeTier(idx)" :disabled="data.tiers.length <= 1"><i class="bi bi-trash"></i></button>
                                                    </td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div class="card mb-3 border-warning">
                            <div class="card-header bg-warning bg-opacity-25 fw-bold d-flex justify-content-between align-items-center">
                                <span><i class="bi bi-list-check me-1"></i>{{ __('Scope of Work / Features (รายการที่รวมในแพ็คเกจ)') }}</span>
                                <button type="button" class="btn btn-sm btn-warning" @click="addFeature()">
                                    <i class="bi bi-plus-lg me-1"></i>{{ __('Add Feature') }}
                                </button>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-bordered align-middle mb-0">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 38px;">#</th>
                                                <th style="min-width: 180px;">{{ __('Item') }}</th>
                                                <th>{{ __('Scope of Work') }}</th>
                                                <th style="width: 50px;"></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <template x-for="(feature, idx) in data.features" :key="idx">
                                                <tr>
                                                    <td class="text-center text-muted" x-text="idx + 1"></td>
                                                    <td><input type="text" :name="'features[' + idx + '][name]'" class="form-control form-control-sm" x-model="feature.name"></td>
                                                    <td><input type="text" :name="'features[' + idx + '][scope]'" class="form-control form-control-sm" x-model="feature.scope"></td>
                                                    <td class="text-center">
                                                        <button type="button" class="btn btn-sm btn-outline-danger" @click="removeFeature(idx)"><i class="bi bi-trash"></i></button>
                                                    </td>
                                                </tr>
                                            </template>
                                            <tr x-show="data.features.length === 0">
                                                <td colspan="4" class="text-center text-muted fst-italic py-3">— {{ __('ยังไม่มีรายการ — กดปุ่ม Add Feature เพื่อเพิ่ม') }} —</td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div class="d-flex justify-content-end gap-2">
                            <button type="submit" class="btn btn-warning fw-bold px-4">
                                <i class="bi bi-save-fill me-1"></i> {{ __('Save Pricelist') }}
                            </button>
                        </div>
                    </form>
                </div>

                {{-- Sub 3: Trial Contract --}}
                <div class="tab-pane fade" id="sub-trial" role="tabpanel">
                    <div class="alert alert-info py-2 small mb-3">
                        <i class="bi bi-info-circle me-1"></i>
                        {{ __('สัญญาทดลองใช้ — ไม่คิดค่าบริการ ลูกค้าทดลองใช้บน Server ทดสอบ ไม่มีการรับประกันข้อมูล สัญญานี้ไม่รวมฟีเจอร์การเงิน') }}
                    </div>

                    <div class="card border-info">
                        <div class="card-header bg-info bg-opacity-10 fw-bold"><i class="bi bi-file-earmark-text me-1"></i>{{ __('Generate Trial Contract') }}</div>
                        <div class="card-body">
                            <form action="{{ route('super-admin.program-sales.contract.view', ['type' => 'trial']) }}" method="GET" target="_blank">
                                <div class="row g-3">
                                    <div class="col-md-12">
                                        <label class="form-label small fw-bold">{{ __('ชื่อลูกค้า / บริษัท') }} <span class="text-danger">*</span></label>
                                        <input type="text" name="customer_name" class="form-control" required placeholder="บริษัท ABC จำกัด">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold">{{ __('เลขประจำตัวผู้เสียภาษี') }}</label>
                                        <input type="text" name="customer_tax_id" class="form-control" maxlength="13">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold">{{ __('โทรศัพท์') }}</label>
                                        <input type="text" name="customer_phone" class="form-control">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold">{{ __('Email') }}</label>
                                        <input type="email" name="customer_email" class="form-control">
                                    </div>
                                    <div class="col-md-12">
                                        <label class="form-label small fw-bold">{{ __('ที่อยู่ลูกค้า') }}</label>
                                        <textarea name="customer_address" class="form-control" rows="2"></textarea>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('ผู้มีอำนาจลงนาม (ฝ่ายลูกค้า)') }}</label>
                                        <input type="text" name="customer_signer_name" class="form-control">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('ตำแหน่ง') }}</label>
                                        <input type="text" name="customer_signer_title" class="form-control" placeholder="กรรมการผู้จัดการ">
                                    </div>
                                    <hr class="my-2">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('วันที่เริ่มทดลอง') }} <span class="text-danger">*</span></label>
                                        <input type="date" name="trial_start" class="form-control" required value="{{ date('Y-m-d') }}">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('วันที่สิ้นสุดทดลอง') }} <span class="text-danger">*</span></label>
                                        <input type="date" name="trial_end" class="form-control" required value="{{ date('Y-m-d', strtotime('+30 days')) }}">
                                    </div>
                                    <div class="col-md-12">
                                        <label class="form-label small fw-bold">{{ __('URL Server ทดสอบ') }}</label>
                                        <input type="text" name="test_server_url" class="form-control" placeholder="https://demo.example.com">
                                    </div>
                                    <hr class="my-2">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('พยาน 1 (ชื่อ)') }}</label>
                                        <input type="text" name="witness_1_name" class="form-control">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('พยาน 1 (ตำแหน่ง)') }}</label>
                                        <input type="text" name="witness_1_title" class="form-control">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('พยาน 2 (ชื่อ)') }}</label>
                                        <input type="text" name="witness_2_name" class="form-control">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('พยาน 2 (ตำแหน่ง)') }}</label>
                                        <input type="text" name="witness_2_title" class="form-control">
                                    </div>
                                    <hr class="my-2">
                                    <div class="col-md-12">
                                        <label class="form-label small fw-bold">{{ __('ภาษาของสัญญา (เลือกได้สูงสุด 2 ภาษา)') }}</label>
                                        <div class="d-flex flex-wrap gap-3 contract-lang-group" data-group="trial">
                                            <div class="form-check">
                                                <input class="form-check-input contract-lang-checkbox" type="checkbox" name="langs[]" value="th" id="trial_lang_th" checked>
                                                <label class="form-check-label" for="trial_lang_th">🇹🇭 ไทย</label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input contract-lang-checkbox" type="checkbox" name="langs[]" value="en" id="trial_lang_en">
                                                <label class="form-check-label" for="trial_lang_en">🇬🇧 English</label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input contract-lang-checkbox" type="checkbox" name="langs[]" value="zh" id="trial_lang_zh">
                                                <label class="form-check-label" for="trial_lang_zh">🇨🇳 中文</label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input contract-lang-checkbox" type="checkbox" name="langs[]" value="my" id="trial_lang_my">
                                                <label class="form-check-label" for="trial_lang_my">🇲🇲 မြန်မာ</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="d-flex justify-content-end gap-2 mt-3">
                                    <button type="submit" class="btn btn-info fw-bold px-4">
                                        <i class="bi bi-eye-fill me-1"></i> {{ __('Generate Trial Contract') }}
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                {{-- Sub 4: Service Contract --}}
                <div class="tab-pane fade" id="sub-service" role="tabpanel">
                    <div class="alert alert-success py-2 small mb-3">
                        <i class="bi bi-shield-check me-1"></i>
                        {{ __('สัญญาเช่าจริง — รองรับมาตรฐานสากล (ISO 27001 alignment, PDPA, TLS, encryption at rest, RBAC, daily backup) สัญญานี้ไม่รวมฟีเจอร์การเงิน') }}
                    </div>

                    <div class="card border-success">
                        <div class="card-header bg-success bg-opacity-10 fw-bold"><i class="bi bi-file-earmark-check-fill me-1"></i>{{ __('Generate Service Contract') }}</div>
                        <div class="card-body">
                            <form action="{{ route('super-admin.program-sales.contract.view', ['type' => 'service']) }}" method="GET" target="_blank">
                                <div class="row g-3">
                                    <div class="col-md-12">
                                        <label class="form-label small fw-bold">{{ __('ชื่อลูกค้า / บริษัท') }} <span class="text-danger">*</span></label>
                                        <input type="text" name="customer_name" class="form-control" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold">{{ __('เลขประจำตัวผู้เสียภาษี') }}</label>
                                        <input type="text" name="customer_tax_id" class="form-control" maxlength="13">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold">{{ __('โทรศัพท์') }}</label>
                                        <input type="text" name="customer_phone" class="form-control">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold">{{ __('Email') }}</label>
                                        <input type="email" name="customer_email" class="form-control">
                                    </div>
                                    <div class="col-md-12">
                                        <label class="form-label small fw-bold">{{ __('ที่อยู่ลูกค้า') }}</label>
                                        <textarea name="customer_address" class="form-control" rows="2"></textarea>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('ผู้มีอำนาจลงนาม (ฝ่ายลูกค้า)') }}</label>
                                        <input type="text" name="customer_signer_name" class="form-control">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('ตำแหน่ง') }}</label>
                                        <input type="text" name="customer_signer_title" class="form-control" placeholder="กรรมการผู้จัดการ">
                                    </div>
                                    <hr class="my-2">
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold">{{ __('แพ็คเกจ (Tier)') }} <span class="text-danger">*</span></label>
                                        <select name="package_tier" class="form-select" required>
                                            @foreach($pricelist['tiers'] as $t)
                                                <option value="{{ $t['label'] }}|{{ $t['sublabel'] }}|{{ $t['setup_fee'] }}|{{ $t['annual_fee'] }}">
                                                    {{ $t['sublabel'] }} — {{ $t['label'] }} ({{ number_format($t['setup_fee'], 0) }} + {{ number_format($t['annual_fee'], 0) }}/ปี)
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold">{{ __('วันที่เริ่มสัญญา') }} <span class="text-danger">*</span></label>
                                        <input type="date" name="service_start" class="form-control" required value="{{ date('Y-m-d') }}">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-bold">{{ __('ระยะเวลาสัญญา (ปี)') }}</label>
                                        <input type="number" name="service_years" class="form-control" min="1" max="10" value="1">
                                    </div>
                                    <hr class="my-2">
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('พยาน 1 (ชื่อ)') }}</label>
                                        <input type="text" name="witness_1_name" class="form-control">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('พยาน 1 (ตำแหน่ง)') }}</label>
                                        <input type="text" name="witness_1_title" class="form-control">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('พยาน 2 (ชื่อ)') }}</label>
                                        <input type="text" name="witness_2_name" class="form-control">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label small fw-bold">{{ __('พยาน 2 (ตำแหน่ง)') }}</label>
                                        <input type="text" name="witness_2_title" class="form-control">
                                    </div>
                                    <hr class="my-2">
                                    <div class="col-md-12">
                                        <label class="form-label small fw-bold">{{ __('ภาษาของสัญญา (เลือกได้สูงสุด 2 ภาษา)') }}</label>
                                        <div class="d-flex flex-wrap gap-3 contract-lang-group" data-group="service">
                                            <div class="form-check">
                                                <input class="form-check-input contract-lang-checkbox" type="checkbox" name="langs[]" value="th" id="service_lang_th" checked>
                                                <label class="form-check-label" for="service_lang_th">🇹🇭 ไทย</label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input contract-lang-checkbox" type="checkbox" name="langs[]" value="en" id="service_lang_en">
                                                <label class="form-check-label" for="service_lang_en">🇬🇧 English</label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input contract-lang-checkbox" type="checkbox" name="langs[]" value="zh" id="service_lang_zh">
                                                <label class="form-check-label" for="service_lang_zh">🇨🇳 中文</label>
                                            </div>
                                            <div class="form-check">
                                                <input class="form-check-input contract-lang-checkbox" type="checkbox" name="langs[]" value="my" id="service_lang_my">
                                                <label class="form-check-label" for="service_lang_my">🇲🇲 မြန်မာ</label>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="d-flex justify-content-end gap-2 mt-3">
                                    <button type="submit" class="btn btn-success fw-bold px-4">
                                        <i class="bi bi-eye-fill me-1"></i> {{ __('Generate Service Contract') }}
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                {{-- Sub 5: Contract Status — lifecycle + read-only enforcement --}}
                <div class="tab-pane fade" id="sub-contract-status" role="tabpanel">
                    @include('super-admin.partials._contract_status')
                </div>

            </div>
        </div>

    </div>
</div>

<script>
    function programPricelistForm(initial) {
        return {
            data: {
                title: initial.title || '',
                subtitle: initial.subtitle || '',
                currency: initial.currency || 'THB',
                footer_note: initial.footer_note || '',
                tiers: Array.isArray(initial.tiers) ? initial.tiers.map(t => ({
                    label: t.label || '',
                    sublabel: t.sublabel || '',
                    setup_fee: Number(t.setup_fee) || 0,
                    annual_fee: Number(t.annual_fee) || 0,
                })) : [],
                features: Array.isArray(initial.features) ? initial.features.map(f => ({
                    name: f.name || '',
                    scope: f.scope || '',
                })) : [],
            },
            addTier() {
                this.data.tiers.push({ label: '', sublabel: '', setup_fee: 0, annual_fee: 0 });
            },
            removeTier(idx) {
                if (this.data.tiers.length <= 1) return;
                this.data.tiers.splice(idx, 1);
            },
            addFeature() {
                this.data.features.push({ name: '', scope: '' });
            },
            removeFeature(idx) {
                this.data.features.splice(idx, 1);
            }
        };
    }

    function brandColorForm(initial) {
        return {
            primary: initial.primary || '#F97316',
            sidebar: initial.sidebar || '#FFFFFF',
            accent:  initial.accent  || '#FB923C',
        };
    }
</script>

@push('scripts')
<script>
    document.addEventListener("DOMContentLoaded", function() {
        const urlParams = new URLSearchParams(window.location.search);
        const tab = urlParams.get('tab');
        if (tab) {
            const tabButton = document.getElementById(tab + '-tab');
            if (tabButton) {
                const bootstrapTab = new bootstrap.Tab(tabButton);
                bootstrapTab.show();
            }
        }
    });

    // Contract language pickers (Trial / Service tabs) — cap each group at 2
    // selected languages by disabling the rest once 2 are checked.
    document.querySelectorAll('.contract-lang-group').forEach(function (group) {
        const boxes = group.querySelectorAll('.contract-lang-checkbox');
        function enforceLimit() {
            const checked = Array.from(boxes).filter(b => b.checked);
            boxes.forEach(function (b) {
                b.disabled = !b.checked && checked.length >= 2;
            });
        }
        boxes.forEach(b => b.addEventListener('change', enforceLimit));
        enforceLimit();
    });

    function toggleVisibility(key, isVisible) {
        // Optimistic UI Update
        const badge = document.getElementById('badge-' + key);
        if (isVisible) {
            badge.classList.remove('bg-danger');
            badge.classList.add('bg-success');
            badge.textContent = 'Visible';
        } else {
            badge.classList.remove('bg-success');
            badge.classList.add('bg-danger');
            badge.textContent = 'Hidden';
        }

        fetch('{{ route('super-admin.settings.update-visibility') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
            },
            body: JSON.stringify({ key: key, is_visible: isVisible })
        })
        .then(res => res.json())
        .then(data => {
            if(data.success) {
                // Update Sidebar
                reloadSidebar();
                showToast('Visibility updated successfully', 'success');
            } else {
                showToast('Update failed', 'danger');
                // Revert checkbox and badge if failed
                document.getElementById('toggle-' + key).checked = !isVisible;
                if (!isVisible) { // we tried to hide, so revert to visible
                    badge.classList.remove('bg-danger');
                    badge.classList.add('bg-success');
                    badge.textContent = 'Visible';
                } else {
                    badge.classList.remove('bg-success');
                    badge.classList.add('bg-danger');
                    badge.textContent = 'Hidden';
                }
            }
        })
        .catch(err => {
            console.error(err);
            showToast('Network error', 'danger');
             // Revert checkbox
             document.getElementById('toggle-' + key).checked = !isVisible;
        });
    }

    function reloadSidebar() {
        // Append timestamp to prevent browser caching, and 'refresh' to force server cache clear
        const url = '{{ route('super-admin.sidebar') }}' + '?t=' + new Date().getTime() + '&refresh=1';
        fetch(url)
        .then(res => res.text())
        .then(html => {
            document.getElementById('main-nav').innerHTML = html;
        });
    }

    function confirmDeleteProfile(profileId) {
        Swal.fire({
            title: 'Are you sure?',
            text: "Are you sure you want to delete this profile?",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#d33',
            cancelButtonColor: '#3085d6',
            confirmButtonText: 'Yes, delete it!'
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('delete-profile-form-' + profileId).submit();
            }
        });
    }

    // Per-slot AJAX editor for "Other Documents" defaults
    document.addEventListener('alpine:init', () => {
        Alpine.data('otherDocSlotEditor', ({ entity, slot, initial }) => ({
            entity, slot,
            value: initial || '',
            original: initial || '',
            saving: false,
            lastSaved: '',
            get dirty() { return (this.value || '') !== (this.original || ''); },
            save() {
                if (this.saving || !this.dirty) return;
                const entityLabel = this.entity === 'employer' ? 'นายจ้าง' : 'ลูกจ้าง';
                const newValue = (this.value || '').trim();
                const wasEmpty = !this.original;
                const isEmpty = !newValue;
                let msg = `จะ${isEmpty ? 'ล้าง' : 'ตั้ง'}ค่า default ของ Other Doc ${this.slot} (${entityLabel}) เป็น:\n\n"${newValue || '(ว่าง)'}"\n\n${entityLabel}ที่ยังใช้ชื่อเดิม (หรือยังว่าง) จะเปลี่ยนเป็นชื่อนี้ — ชื่อที่ตั้งเองของแต่ละราย จะไม่ถูกแก้\n\nดำเนินการ?`;
                Swal.fire({
                    title: 'อัพเดต Slot ' + this.slot,
                    text: msg,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#0d6efd',
                    confirmButtonText: 'ยืนยัน, อัพเดต',
                    cancelButtonText: 'ยกเลิก'
                }).then((result) => {
                    if (!result.isConfirmed) return;
                    this.saving = true;
                    const fd = new FormData();
                    fd.append('_token', '{{ csrf_token() }}');
                    fd.append('entity', this.entity);
                    fd.append('slot', this.slot);
                    fd.append('value', newValue);
                    fetch('{{ route("super-admin.attachments.descriptions.single") }}', {
                        method: 'POST',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                        body: fd
                    })
                    .then(r => r.json())
                    .then(data => {
                        if (data.success) {
                            this.value = newValue;
                            this.original = newValue;
                            this.lastSaved = '✓ ' + data.message;
                            Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: data.message, showConfirmButton: false, timer: 2500 });
                        } else {
                            Swal.fire('Error', data.message || 'Failed', 'error');
                        }
                    })
                    .catch(err => Swal.fire('Error', err.message, 'error'))
                    .finally(() => { this.saving = false; });
                });
            }
        }));
    });
</script>

<script>
    // --- Work Permit Types tab ---
    (function () {
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content
            || '{{ csrf_token() }}';
        const tbody = document.getElementById('wptTableBody');
        const addBtn = document.getElementById('wptAddBtn');
        const newNameInput = document.getElementById('wptNewName');

        if (!tbody) return; // tab not on this page render

        function escapeHtml(str) {
            const div = document.createElement('div');
            div.textContent = str;
            return div.innerHTML;
        }

        function loadTypes() {
            fetch('{{ route('admin.work-permit-types.index') }}', { headers: { 'Accept': 'application/json' } })
                .then(res => res.json())
                .then(data => {
                    if (!data.success) throw new Error(data.message || 'Load failed');
                    if (data.types.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">{{ __('No types yet.') }}</td></tr>';
                        return;
                    }
                    tbody.innerHTML = data.types.map(t => `
                        <tr data-id="${t.id}">
                            <td><span class="wpt-name">${escapeHtml(t.name)}</span></td>
                            <td class="text-center">${t.usage_count}</td>
                            <td class="text-center">${t.is_default ? '<i class="bi bi-star-fill text-warning" title="{{ __('Default Tab') }}"></i>' : ''}</td>
                            <td class="text-end">
                                <button type="button" class="btn btn-sm btn-outline-secondary wpt-edit-btn" title="{{ __('Edit Name') }}"><i class="bi bi-pencil-fill"></i></button>
                                <button type="button" class="btn btn-sm btn-outline-danger wpt-delete-btn" title="{{ __('Delete') }}" ${t.is_default ? 'disabled' : ''}><i class="bi bi-trash-fill"></i></button>
                            </td>
                        </tr>
                    `).join('');
                })
                .catch(err => {
                    tbody.innerHTML = '<tr><td colspan="4" class="text-center text-danger py-3">' + escapeHtml(err.message) + '</td></tr>';
                });
        }

        function addType() {
            const name = (newNameInput.value || '').trim();
            if (!name) {
                Swal.fire('{{ __('Error') }}', '{{ __('Please enter a tab name') }}', 'warning');
                return;
            }
            fetch('{{ route('admin.work-permit-types.store') }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                body: JSON.stringify({ name }),
            })
            .then(res => res.json())
            .then(data => {
                if (!data.success) throw new Error(data.message || 'Failed');
                newNameInput.value = '';
                Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: data.message, showConfirmButton: false, timer: 2000 });
                loadTypes();
            })
            .catch(err => Swal.fire('{{ __('Error') }}', err.message, 'error'));
        }

        function editType(id, currentName) {
            Swal.fire({
                title: '{{ __('Edit Tab Name') }}',
                input: 'text',
                inputValue: currentName,
                showCancelButton: true,
                confirmButtonText: '{{ __('Save') }}',
                cancelButtonText: '{{ __('Cancel') }}',
                confirmButtonColor: '#3b82f6',
                inputValidator: (value) => {
                    if (!value || !value.trim()) return '{{ __('Please enter a tab name') }}';
                }
            }).then((result) => {
                if (!result.isConfirmed || !result.value) return;
                fetch('{{ url('admin/work-permit-types') }}/' + id, {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                    body: JSON.stringify({ name: result.value.trim() }),
                })
                .then(res => res.json())
                .then(data => {
                    if (!data.success) throw new Error(data.message || 'Failed');
                    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: data.message, showConfirmButton: false, timer: 3000 });
                    loadTypes();
                })
                .catch(err => Swal.fire('{{ __('Error') }}', err.message, 'error'));
            });
        }

        function deleteType(id, name) {
            Swal.fire({
                title: '{{ __('Delete Tab?') }}',
                html: `{{ __('Are you sure you want to delete') }} <strong>${escapeHtml(name)}</strong>?`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#EF4444',
                cancelButtonColor: '#6c757d',
                confirmButtonText: '{{ __('Delete') }}',
                cancelButtonText: '{{ __('Cancel') }}',
            }).then((result) => {
                if (!result.isConfirmed) return;
                fetch('{{ url('admin/work-permit-types') }}/' + id, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                })
                .then(res => res.json())
                .then(data => {
                    if (!data.success) throw new Error(data.message || 'Failed');
                    Swal.fire({ toast: true, position: 'top-end', icon: 'success', title: data.message, showConfirmButton: false, timer: 2000 });
                    loadTypes();
                })
                .catch(err => Swal.fire('{{ __('Error') }}', err.message, 'error'));
            });
        }

        if (addBtn) addBtn.addEventListener('click', addType);
        if (newNameInput) newNameInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); addType(); } });

        tbody.addEventListener('click', function (e) {
            const row = e.target.closest('tr[data-id]');
            if (!row) return;
            const id = row.dataset.id;
            const name = row.querySelector('.wpt-name')?.textContent || '';

            if (e.target.closest('.wpt-edit-btn')) editType(id, name);
            if (e.target.closest('.wpt-delete-btn')) deleteType(id, name);
        });

        // Load once the tab is actually shown (avoids fetching if this
        // Super Admin never opens this tab this visit) — also load
        // immediately if it's already the active tab on page load.
        const tabBtn = document.getElementById('work-permit-types-tab');
        if (tabBtn) tabBtn.addEventListener('shown.bs.tab', loadTypes, { once: true });
        if (document.getElementById('work-permit-types')?.classList.contains('active')) loadTypes();
    })();
</script>
@endpush
@endsection
