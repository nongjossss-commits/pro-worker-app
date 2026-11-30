@can('view-finance')
{{-- .modal-dialog-near-fullscreen / .modal-dialog-large are defined globally
     in public/css/large-modals.css (loaded by layouts/app.blade.php), so
     they're available here and in any modal that AJAX-loads this partial
     (e.g. Financial Hub's financialTabModal). --}}
@php
    // ตรวจให้แน่ใจว่า relations ที่ x-data ต้องใช้โหลดครบ
    // สำคัญสำหรับ Workflow ที่ controller ไม่ได้ eager load financialGroups
    // ใช้ loadMissing เพื่อ no-op ถ้า controller โหลดมาแล้ว (Pre-Prod, Sales, Registration, Renewal)
    $production->loadMissing([
        'financialGroups.transactions.items',
        'financialGroups.transactions.payments',
        'financialGroups.transactions.itemPayments',
        'financialGroups.advanceItems',
    ]);

    // employee->registrationSteps is a single global (un-tab-scoped) pivot
    // relation covering every resolution tab the employee has ever touched,
    // and each tab's steps restart their own order at 1 — so without scoping
    // down to this order's own tab first, an employee who still carries
    // pivot rows from a DIFFERENT tab can show that tab's step name here
    // instead of their real progress in the tab this document belongs to.
    // Same fix as HasResolutionTab::highestStepInTab()/_employee_card.blade.php.
    $tabStepIds = $production->resolution_tab_id
        ? \App\Models\RegistrationStep::where('resolution_tab_id', $production->resolution_tab_id)->pluck('id')
        : null;

    // Cancelled AFTER being priced / billed: the employee stays on their bills
    // (amount unchanged), shown as cancelled. Cancelled = the job item was
    // cancelled, the whole card was cancelled, or — for a Registration /
    // Renewal resolution bill, whose items stay "pending" — the employee was
    // cancelled in that menu (2026-11-20).
    $financeCardCancelled = str_ends_with((string) $production->status, 'cancelled');
    $resolutionCancelStatus = str_starts_with((string) $production->status, 'registration_resolution') ? 'registration_cancelled'
        : (str_starts_with((string) $production->status, 'renewal_resolution') ? 'renewal_cancelled' : null);

    // Deleted (to the trash) after being billed: still listed on their bill,
    // shown as deleted — the job item or the employee itself (2026-11-20).
    $financeItems = $production->items->concat(
        \App\Models\ProductionItem::onlyTrashed()
            ->where('production_order_id', $production->id)
            ->whereHas('transactions')
            ->with('employeeWithTrashed')
            ->get()
    );

    // Work expenses recorded on these employees' job cards (2026-11-28) — the
    // cost per head shown on each installment; click a total for the details.
    // Pre-Production / Workflow: the card is the production item; Registration /
    // Renewal: the employee on this order's resolution tab.
    $expUser = auth()->user();
    $canSeeExpenses = $expUser && ($expUser->can('create-employee-expenses') || $expUser->can('manage-expense-claims') || $expUser->can('approve-expense-claims') || $expUser->can('view-finance'));
    $expenseCtxType = str_starts_with((string) $production->status, 'registration_resolution') ? 'registration'
        : (str_starts_with((string) $production->status, 'renewal_resolution') ? 'renewal' : 'production_item');
    $expenseByItem = [];
    if ($canSeeExpenses && $financeItems->isNotEmpty() && \Illuminate\Support\Facades\Schema::hasTable('employee_expenses')) {
        $rows = \App\Models\EmployeeExpense::whereIn('employee_id', $financeItems->pluck('employee_id')->filter()->unique())
            ->where(function ($q) use ($financeItems, $production, $expenseCtxType) {
                $q->where(fn ($q) => $q->where('context_type', 'production_item')->whereIn('context_id', $financeItems->pluck('id')));
                if ($expenseCtxType !== 'production_item' && $production->resolution_tab_id) {
                    $q->orWhere(fn ($q) => $q->where('context_type', $expenseCtxType)->where('context_id', $production->resolution_tab_id));
                }
            })
            ->selectRaw('employee_id, context_type, context_id, count(*) as n, sum(total) as total, sum(case when in_group then 1 else 0 end) as grp, sum(case when expense_claim_id is null then 0 else 1 end) as claimed')
            ->groupBy('employee_id', 'context_type', 'context_id')->get();
        foreach ($financeItems as $it) {
            $hit = $rows->first(fn ($r) => ($r->context_type === 'production_item' && (int) $r->context_id === (int) $it->id)
                || ($r->context_type !== 'production_item' && (int) $r->employee_id === (int) $it->employee_id));
            $expenseByItem[$it->id] = $hit ? ['total' => round((float) $hit->total, 2), 'n' => (int) $hit->n, 'grp' => (int) $hit->grp, 'claimed' => (int) $hit->claimed] : null;
        }
    }
    // "ไม่คิดค่าใช้จ่าย" (2026-11-30) — requests of this job, the right to make / approve them
    $waiverReady = \Illuminate\Support\Facades\Schema::hasTable('finance_waivers');
    $waiverPanel = [
        'waivers' => $waiverReady ? \App\Models\FinanceWaiver::forPanel($production) : [],
        'canWaive' => $waiverReady && (bool) auth()->user()?->can('waive-charges'),
        'storeUrl' => route('finance.waivers.store', $production->id),
        'actionUrl' => url('finance/waivers/__ID__/__ACTION__'),
        't' => [
            'people' => __('people'),
            'pickTab' => __('Pick a finance tab first.'),
            'pickPeople' => __('Pick at least one employee.'),
            'needReason' => __('Please give the reason.'),
            'confirmSend' => __('Send this "no charge" request for approval? It takes effect only after another person with the right approves it.'),
            'confirmApprove' => __('Approve: these employees are closed in this finance tab with no charge and no bill. Continue?'),
            'confirmWithdraw' => __('Withdraw this request? The employees go back to "not billed".'),
            'rejectTitle' => __('Reject this request — why?'),
            'cancelTitle' => __('Cancel this "no charge" — why? The employees go back to "not billed".'),
            'reasonPlaceholder' => __('Reason'),
            'confirm' => __('Confirm'),
            'close' => __('Close'),
            'failed' => __('Could not save. Please try again.'),
        ],
    ];
@endphp
<div x-data="withFinanceWaivers(financialManager({
    financialGroups: {{ json_encode($production->financialGroups) }},
    transactions: {{ json_encode($production->financialGroups->pluck('transactions')->flatten()) }},
    productionItems: {{ json_encode($financeItems->map(function($item) use ($tabStepIds, $financeCardCancelled, $resolutionCancelStatus, $expenseByItem, $expenseCtxType, $production, $canSeeExpenses) {
        $lastStepName = null;
        $emp = $item->employee ?? ($item->employee_id ? $item->employeeWithTrashed : null);
        $tempData = $item->new_employee_data;

        if ($emp) {
            if (request()->is('production/registration*') || request()->is('production/renewal*')) {
                $empSteps = $tabStepIds ? $emp->registrationSteps->whereIn('id', $tabStepIds) : $emp->registrationSteps;
                $lastStepName = $empSteps->sortByDesc('order')->first()?->name;
            } else {
                $lastStepName = $item->completedWorkTypeSteps?->sortByDesc('order')->first()?->name;
            }
        }

        return [
            'id' => $item->id,
            'name' => $emp ? ($emp->employeeNameTh ?? $emp->employeeNameEn) : ($tempData['name_th'] ?? $tempData['name_en'] ?? 'ลูกจ้างชั่วคราว'),
            'name_en' => $emp ? $emp->employeeNameEn : ($tempData['name_en'] ?? ''),
            'title_en' => $emp ? $emp->employeeTitleEn : ($tempData['title_en'] ?? ''),
            'photo' => $emp ? ($emp->employeePhoto ? asset('storage/' . $emp->employeePhoto) : '') : (!empty($tempData['photo']) ? asset('storage/' . $tempData['photo']) : ''),
            'nationality' => $emp ? $emp->employeeNationality : ($tempData['nationality'] ?? ''),
            'insurance_type' => $emp ? $emp->insurance_type : '',
            'passport' => $emp ? $emp->employeePassport : ($tempData['passport'] ?? ''),
            'has_visa' => $emp ? !empty($emp->visaExpiryDate) : false,
            'employee_id' => $item->employee_id,
            'last_step_name' => $lastStepName,
            'status' => $item->status,
            'is_deleted' => $item->trashed() || ($emp && $emp->trashed()),
            'is_cancelled' => $item->status === 'cancelled' || $financeCardCancelled
                || ($resolutionCancelStatus && $emp && $emp->status === $resolutionCancelStatus),
            // Extra searchable identifiers — see matchesEmployeeSearch() in
            // financial-manager.js. Temp (not-yet-created) employees have
            // none of these yet, so they simply won't match on them.
            'work_permit' => $emp ? $emp->employeeWorkPermit : ($tempData['work_permit'] ?? ''),
            'id_number' => $emp ? $emp->employee_id_number : ($tempData['id_number'] ?? ''),
            'ra_number' => $emp ? $emp->name_list_number : '',
            'reference_id' => $emp ? $emp->employee_reference_id : '',
            // work expenses of this employee's job card — total / count / in a group / on a claim (2026-11-28)
            'expense' => $expenseByItem[$item->id] ?? null,
            'expense_ctx' => ($canSeeExpenses && $item->employee_id) ? [
                'type' => $expenseCtxType,
                'id' => $expenseCtxType === 'production_item' ? $item->id : $production->resolution_tab_id,
            ] : null,
        ];
    })) }},
    employees: {{ json_encode(($employees ?? collect())->map(function($emp) use ($tabStepIds) {
        $lastStepName = null;
        if (request()->is('production/registration*') || request()->is('production/renewal*')) {
            $empSteps = $tabStepIds ? $emp->registrationSteps->whereIn('id', $tabStepIds) : $emp->registrationSteps;
            $lastStepName = $empSteps->sortByDesc('order')->first()?->name;
        }

        return [
            'id' => $emp->id,
            'name' => $emp->employeeNameTh ?? $emp->employeeNameEn,
            'name_en' => $emp->employeeNameEn,
            'title_en' => $emp->employeeTitleEn,
            'photo' => $emp->employeePhoto ? asset('storage/' . $emp->employeePhoto) : '',
            'nationality' => $emp->employeeNationality,
            'insurance_type' => $emp->insurance_type,
            'passport' => $emp->employeePassport,
            'has_visa' => !empty($emp->visaExpiryDate),
            'last_step_name' => $lastStepName,
            'status' => $emp->status,
            'work_permit' => $emp->employeeWorkPermit,
            'id_number' => $emp->employee_id_number,
            'ra_number' => $emp->name_list_number,
            'reference_id' => $emp->employee_reference_id
        ];
    })) }},
    productionId: {{ $production->id }},
    employeeCount: {{ $employeeCount ?? $production->items->count() }},
    csrfToken: '{{ csrf_token() }}'
}), {{ json_encode($waiverPanel) }})"
@insurance-updated.window="updateEmployeeInsurance($event.detail.employeeId, $event.detail.insuranceType)"
class="row">

    <!-- TAB NAVIGATION -->
    <div class="col-12 mb-3">
        <div class="d-flex align-items-center justify-content-between border-bottom pb-2">
            <ul class="nav nav-tabs border-0 flex-wrap" id="financialTabs" role="tablist">
                <template x-for="(group, index) in financialGroups" :key="group.id">
                    <li class="nav-item d-flex align-items-stretch" role="presentation">
                        {{-- Tab switch button --}}
                        <button class="nav-link pe-2"
                                :class="{ 'active fw-bold': activeGroupId === group.id }"
                                @click="switchGroup(group.id)"
                                type="button"
                                role="tab"
                                @dblclick.prevent="renameGroup(group.id, group.name)">
                            <span x-text="group.name || '{{ __('Untitled') }}'"></span>
                        </button>
                        {{-- Inline action toolbar (sibling of tab button — reliable click, not nested) --}}
                        <div class="d-flex align-items-center gap-1 ps-1 pe-2"
                             :style="activeGroupId === group.id ? '' : 'border-bottom: 1px solid #dee2e6;'">
                            <button type="button"
                                    class="btn btn-link btn-sm p-1 text-muted"
                                    @click.prevent="renameGroup(group.id, group.name)"
                                    :title="'{{ __('Rename Tab') }}'"
                                    style="line-height: 1;">
                                <i class="bi bi-pencil-square" style="font-size: 0.85rem;"></i>
                            </button>
                            <button type="button"
                                    class="btn btn-link btn-sm p-1 text-danger"
                                    x-show="index > 0"
                                    @click.prevent="deleteGroup(group.id)"
                                    :title="'{{ __('Delete Tab') }}'"
                                    style="line-height: 1;">
                                <i class="bi bi-x-circle-fill" style="font-size: 0.85rem;"></i>
                            </button>
                        </div>
                    </li>
                </template>
                <li class="nav-item ms-2 align-self-center">
                    <button class="btn btn-sm btn-outline-success" @click="addNewGroup()">
                        <i class="bi bi-plus-circle-fill me-1"></i>{{ __('Add Tab') }}
                    </button>
                </li>
            </ul>
        </div>
        <div class="small text-muted mt-1 ps-1" style="font-size: 0.75rem;">
            <i class="bi bi-info-circle me-1"></i>{{ __('คลิกที่ไอคอน ดินสอ เพื่อตั้งชื่อแท็บ (เช่น "ค่ามัดจำ", "ค่าวีซ่า", "งวดเปลี่ยนนายจ้าง") — หรือดับเบิ้ลคลิกที่ชื่อแท็บก็ได้') }}
        </div>
    </div>

    <!-- Left Column: Summary & Pricing Logic -->
    <div class="col-md-5">

        {{-- Left column tabs (instead of one long scroll): pricing | advance & tax | summary | documents.
             The totals strip stays visible on every tab. State: financial-manager.js leftTab. --}}
        <div class="card shadow-sm border-0 mb-3 fin-left-head">
            <div class="card-header bg-white p-0 border-bottom-0">
                <ul class="nav nav-tabs nav-fill small px-2 pt-2 fin-left-nav">
                    <li class="nav-item"><button type="button" class="nav-link px-2" :class="{ 'active fw-bold': leftTab === 'pricing' }" @click="leftTab = 'pricing'"><i class="bi bi-calculator me-1"></i>{{ __('Pricing') }}</button></li>
                    <li class="nav-item"><button type="button" class="nav-link px-2" :class="{ 'active fw-bold': leftTab === 'tax' }" @click="leftTab = 'tax'"><i class="bi bi-percent me-1"></i>{{ __('Advance & Tax') }}</button></li>
                    <li class="nav-item"><button type="button" class="nav-link px-2" :class="{ 'active fw-bold': leftTab === 'summary' }" @click="leftTab = 'summary'"><i class="bi bi-clipboard-data me-1"></i>{{ __('Summary') }}</button></li>
                    <li class="nav-item"><button type="button" class="nav-link px-2" :class="{ 'active fw-bold': leftTab === 'docs' }" @click="leftTab = 'docs'"><i class="bi bi-printer me-1"></i>{{ __('Documents') }}</button></li>
                </ul>
            </div>
            <div class="d-flex flex-wrap justify-content-between gap-2 px-3 py-2 small bg-body-tertiary rounded-bottom fin-left-strip">
                <span>{{ __('Grand Total Receivable') }}: <strong class="text-success" x-text="formatCurrency(grandTotalReceivable)"></strong></span>
                <span>{{ __('Total Paid') }}: <strong x-text="formatCurrency(totalPaidAmount)"></strong></span>
                <span>{{ __('Balance Due') }}: <strong class="text-danger" x-text="formatCurrency(remainingBalance)"></strong></span>
            </div>
        </div>

        <!-- Pricing Logic Card -->
        <div class="card shadow-sm border-0 mb-3" x-show="leftTab === 'pricing' || leftTab === 'tax'">
            <div class="card-body">
                <div x-show="leftTab === 'pricing'">
                <!-- Mode Selection -->
                <div class="mb-3">
                    <label class="form-label small text-muted">{{ __('Pricing Mode') }}</label>
                    <div class="btn-group w-100" role="group">
                        <input type="radio" class="btn-check" name="pricing_mode" :id="'mode_fixed_' + productionId" value="fixed" x-model="pricingMode" @change="updateTotal()">
                        <label class="btn btn-outline-primary btn-sm" :for="'mode_fixed_' + productionId">{{ __('Fixed Total') }}</label>

                        <input type="radio" class="btn-check" name="pricing_mode" :id="'mode_per_head_' + productionId" value="per_head" x-model="pricingMode" @change="updateTotal()">
                        <label class="btn btn-outline-primary btn-sm" :for="'mode_per_head_' + productionId">{{ __('Per Head (Tiered)') }}</label>
                    </div>
                </div>

                <!-- Fixed Price Items (multiple rows, each with its own note) -->
                <div x-show="pricingMode === 'fixed'" class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="form-label mb-0">{{ __('Total Project Value') }} <span x-show="vatEnabled && !vatIncluded">{{ __('(Excl. VAT)') }}</span><span x-show="vatEnabled && vatIncluded">{{ __('(Incl. VAT)') }}</span></label>
                        <button class="btn btn-sm btn-outline-primary" type="button" @click="addFixedItem()">
                            <i class="bi bi-plus-lg"></i> {{ __('Add Item') }}
                        </button>
                    </div>
                    <div class="border rounded p-2 mb-2 bg-light">
                        <template x-for="fItem in availableFixedItems" :key="fItem.id">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <div class="input-group input-group-sm" style="max-width: 160px;">
                                    <span class="input-group-text">฿</span>
                                    <input type="number" class="form-control" x-model="fItem.amount" @input="updateTotal()" placeholder="0.00">
                                </div>
                                <input type="text" class="form-control form-control-sm" x-model="fItem.description" placeholder="{{ __('หมายเหตุ เช่น ค่ารถ, ค่าอาหารกลางวัน') }}">
                                <button type="button" class="btn btn-sm btn-outline-danger flex-shrink-0" @click="removeFixedItemById(fItem.id)">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </div>
                        </template>
                        <template x-if="availableFixedItems.length === 0">
                            <div class="text-center text-muted small fst-italic py-2">— {{ __('ยังไม่มีรายการ — กดปุ่ม "Add Item" ด้านบนเพื่อเพิ่ม') }} —</div>
                        </template>
                    </div>
                    <div class="d-flex justify-content-end small fw-bold">
                        {{ __('รวม (ยังไม่ได้วางบิล)') }}: <span class="ms-1 text-success" x-text="formatCurrency(unusedFixedItemsTotal)"></span>
                    </div>
                    <div class="form-text" style="font-size: 0.7rem;" x-show="fixedItems.length > availableFixedItems.length">
                        {{ __('รายการที่ถูกใช้สร้างงวดงานไปแล้วจะไม่แสดงที่นี่ — ลบงวดงานนั้นเพื่อให้กลับมาแก้ไขได้อีกครั้ง') }}
                    </div>
                </div>

                <!-- Tiered Pricing Inputs -->
                <div x-show="pricingMode === 'per_head'" class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="form-label mb-0">{{ __('Pricing Tiers') }}</label>
                        <button class="btn btn-sm btn-outline-primary" @click="addTier()">
                            <i class="bi bi-plus-lg"></i> {{ __('Add Tier') }}
                        </button>
                    </div>

                    {{-- Stacked card layout — each tier is a card with controls on top + full-width note below --}}
                    <div class="border rounded p-2 mb-2 bg-light">
                        <template x-for="(tier, index) in pricingTiers" :key="index">
                            <div class="card border mb-2 shadow-sm">
                                <div class="card-body p-2">
                                    {{-- Row 1: Price | Assigned | Delete --}}
                                    <div class="d-flex align-items-end gap-2 flex-wrap mb-2">
                                        <div style="min-width: 90px; flex: 1 1 110px;">
                                            <label class="form-label text-muted small mb-1" style="font-size: 0.7rem;">{{ __('Price (฿)') }}</label>
                                            <input type="number" class="form-control form-control-sm" x-model="tier.price" @input="updateTotal()" placeholder="Price">
                                        </div>
                                        {{-- (2026-11-30) a tier is a price option: nobody is put in it here any more —
                                             the price is picked per employee on the installment --}}
                                        <div style="flex: 0 0 auto;">
                                            <label class="form-label text-muted small mb-1" style="font-size: 0.7rem;">{{ __('On installments') }}</label>
                                            <div class="form-control form-control-sm bg-body-tertiary text-center" style="width: 70px;" :title="@js(__('Employees at this price on installments not fully paid yet'))">
                                                <i class="bi bi-people me-1 text-muted"></i><span class="fw-bold" x-text="tierUsedCount(tier)"></span>
                                            </div>
                                        </div>
                                        <div class="ms-auto">
                                            <button type="button"
                                                    class="btn btn-outline-danger d-inline-flex align-items-center justify-content-center"
                                                    @click="removeTier(index)"
                                                    :title="'{{ __('ลบงวดราคานี้') }}'"
                                                    style="width: 31px; height: 31px; padding: 0;">
                                                <i class="bi bi-trash" style="font-size: .9rem;"></i>
                                            </button>
                                        </div>
                                    </div>
                                    {{-- Row 2: Note (full-width) + Edit pencil --}}
                                    <div>
                                        <label class="form-label text-muted small mb-1" style="font-size: 0.7rem;">
                                            {{ __('Note') }}
                                            <i class="bi bi-info-circle ms-1" title="{{ __('หมายเหตุจะแสดงในใบแจ้งหนี้/ใบเสร็จด้วย') }}" style="font-size: 0.7rem;"></i>
                                        </label>
                                        <div class="d-flex align-items-stretch gap-2">
                                            <div class="flex-grow-1 small bg-white border rounded px-2 py-1 fin-tier-note"
                                                 style="overflow-wrap: anywhere; min-height: 31px; max-height: 120px; overflow-y: auto; cursor: pointer;"
                                                 @click="editTierNote(index)"
                                                 :title="'{{ __('คลิกเพื่อแก้ไขหมายเหตุ') }}'">
                                                <template x-if="tier.note && tier.note.trim()">
                                                    <span style="white-space: pre-wrap;" x-text="tier.note.trim()"></span>
                                                </template>
                                                <template x-if="!tier.note || !tier.note.trim()">
                                                    <span class="text-muted fst-italic">{{ __('— คลิกเพื่อเพิ่มหมายเหตุ —') }}</span>
                                                </template>
                                            </div>
                                            <button type="button" class="btn btn-sm btn-outline-primary d-flex align-items-center justify-content-center flex-shrink-0 align-self-start"
                                                    @click.stop="editTierNote(index)"
                                                    :title="'{{ __('แก้ไขหมายเหตุ') }}'"
                                                    style="width: 31px; height: 31px; padding: 0;">
                                                <i class="bi bi-pencil-square" style="font-size: 1rem;"></i>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>
                        <template x-if="pricingTiers.length === 0">
                            <div class="text-center text-muted small fst-italic py-3">— {{ __('ยังไม่มีงวดราคา — กดปุ่ม "Add Tier" ด้านบนเพื่อเพิ่ม') }} —</div>
                        </template>
                    </div>

                    <!-- Validation Message -->
                    <div class="d-flex flex-column gap-1 small mt-2">
                        <div class="d-flex justify-content-between">
                            <span>{{ __('Total Employees') }}: <strong x-text="employeeCount"></strong></span>
                            <span :title="@js(__('On installments not fully paid yet — fully paid ones are under the Fully paid tab'))">{{ __('On installments') }}: <strong class="text-info" x-text="billedEmployeeCount"></strong></span>
                        </div>
                        <div class="d-flex justify-content-between text-muted" style="font-size: 0.75rem;">
                            <span>{{ __('Not on an installment yet') }}: <strong class="text-warning" x-text="notBilledEmployeeCount"></strong></span>
                            <span>{{ __('No price yet') }}: <strong :class="billedUnpricedCount ? 'text-danger' : ''" x-text="billedUnpricedCount"></strong></span>
                        </div>
                        <div class="text-muted" style="font-size: 0.72rem;"><i class="bi bi-info-circle me-1"></i>{{ __('Tiers are the price options of this tab. Put employees on an installment, then pick each one\'s tier there — at once or later.') }} {{ __('The numbers count installments not fully paid yet.') }}</div>
                    </div>
                </div>

                <!-- Discount: ย้ายไปอยู่ในแต่ละ Installment/Transaction แล้ว -->
                <div class="mb-3">
                    <small class="text-muted"><i class="bi bi-info-circle me-1"></i>{{ __('ส่วนลด: ตั้งค่าได้ในแต่ละรายการ Installment ที่สร้างขึ้น') }}</small>
                </div>
                </div>{{-- /pricing tab --}}

                <div x-show="leftTab === 'tax'">
                <!-- Advance Payments Section (NEW) -->
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="form-label mb-0 fw-bold small text-primary">{{ __('Advance Payments / Expenses') }}</label>
                        <button class="btn btn-sm btn-outline-primary py-0" style="font-size: 10px;" @click="addAdvanceItem()">
                            <i class="bi bi-plus"></i> Add Item
                        </button>
                    </div>
                    <div class="table-responsive border rounded p-2 mb-2 bg-light">
                        <table class="table table-sm table-borderless mb-0">
                            <thead>
                                <tr class="text-muted small">
                                    <th>{{ __('Description') }}</th>
                                    <th style="width: 60px;">{{ __('Qty') }}</th>
                                    <th style="width: 140px;">{{ __('Price') }}</th>
                                    <th style="width: 20px;"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(item, index) in advanceItems" :key="index">
                                    <tr>
                                        <td><input type="text" class="form-control form-control-sm" x-model="item.description" placeholder="Visa, Medical..."></td>
                                        <td><input type="number" class="form-control form-control-sm px-1" x-model="item.quantity" @input="updateTotal()"></td>
                                        <td><input type="number" class="form-control form-control-sm px-1" x-model="item.unit_price" @input="updateTotal()"></td>
                                        <td>
                                            <button class="btn btn-sm btn-link text-danger p-0" @click="removeAdvanceItem(index)">
                                                <i class="bi bi-x"></i>
                                            </button>
                                        </td>
                                    </tr>
                                </template>
                                <tr x-show="advanceItems.length === 0">
                                    <td colspan="4" class="text-center text-muted small fst-italic py-2">No advance payments added.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="d-flex justify-content-end align-items-center gap-3 small fw-bold">
                         <div class="text-muted">Total: <span x-text="formatCurrency(advanceTotal)"></span></div>
                         <div class="text-success">Paid: <span x-text="formatCurrency(advancePaid)"></span></div>
                         <div :class="{'text-danger': advanceRemaining > 0, 'text-success': advanceRemaining <= 0}">
                            Balance: <span x-text="formatCurrency(advanceRemaining)"></span>
                         </div>
                    </div>
                </div>

                <!-- VAT & WHT Settings -->
                <div class="mb-3 border-top pt-3">
                    <label class="form-label small text-muted">{{ __('Tax Settings (Service Fee Only)') }}</label>
                    {{-- (2026-11-30) these are the tab's settings: the Document Center's documents and the
                         starting values of each NEW installment — an installment's own tax is in its Payment History --}}
                    <div class="small text-muted mb-2" style="font-size: .72rem;"><i class="bi bi-info-circle me-1"></i>{{ __('Used for the Document Center\'s documents and as the starting tax of each new installment. Each installment\'s own tax is set in its Payment History — installments already made keep theirs.') }}</div>

                    <!-- VAT Toggle -->
                    <div class="d-flex align-items-center justify-content-between mb-2 pb-2" :class="vatEnabled ? 'border-bottom' : ''">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" :id="'vatEnabled_' + productionId" x-model="vatEnabled" @change="updateTotal()">
                            <label class="form-check-label small fw-bold" :for="'vatEnabled_' + productionId">{{ __('Enable VAT') }}</label>
                        </div>
                    </div>

                    <!-- VAT Settings -->
                    <div class="d-flex align-items-center justify-content-between mb-3" x-show="vatEnabled">
                        <div class="form-check form-switch ps-4">
                            <input class="form-check-input" type="checkbox" :id="'vatIncluded_' + productionId" x-model="vatIncluded" @change="updateTotal()">
                            <label class="form-check-label small text-muted" :for="'vatIncluded_' + productionId">{{ __('Price Includes VAT') }}</label>
                        </div>
                        <div class="input-group input-group-sm" style="width: 120px;">
                            <span class="input-group-text">VAT</span>
                            <input type="number" step="0.1" class="form-control text-end" x-model="vatRate" @input="updateTotal()">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>

                    <!-- WHT -->
                    <div class="d-flex align-items-center justify-content-between">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" :id="'whtEnabled_' + productionId" x-model="whtEnabled" @change="updateTotal()">
                            <label class="form-check-label small" :for="'whtEnabled_' + productionId">{{ __('Withholding Tax (WHT)') }}</label>
                        </div>
                        <div class="input-group input-group-sm" style="width: 160px;" x-show="whtEnabled">
                            <span class="input-group-text">WHT</span>
                            <input type="number" step="0.1" class="form-control text-end" x-model="whtRate" @input="updateTotal()">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                    <div x-show="whtEnabled" class="form-text small mt-1 text-end">
                        <span class="badge bg-info text-dark">{{ __('International Standard') }}</span> {{ __('Deducted from Base Amount') }}
                    </div>
                </div>
                </div>{{-- /advance & tax tab --}}

                <!-- Save Pricing Button -->
                <button class="btn btn-primary btn-sm w-100" @click="saveFinancialData()" :disabled="isSavingSettings">
                    <i class="bi bi-save me-1"></i> {{ __('Save Pricing & Advance Items') }}
                </button>
            </div>
        </div>

        <!-- Financial Summary -->
        <div class="card shadow-sm border-0 mb-3" x-show="leftTab === 'summary'">
            <div class="card-header bg-white fw-bold">{{ __('Financial Summary') }}</div>
            <div class="card-body">
                <div class="d-flex justify-content-between mb-1 small">
                    <span class="text-muted">{{ __('Service Fee (Gross)') }}:</span>
                    <span x-text="formatCurrency(baseTotal)"></span>
                </div>
                <div class="d-flex justify-content-between mb-1 small text-success" x-show="discount > 0">
                    <span>Discount:</span>
                    <span>- <span x-text="formatCurrency(discount)"></span></span>
                </div>

                <div class="d-flex justify-content-between mb-1">
                    <span class="text-muted">{{ __('Service Base (Excl. VAT)') }}:</span>
                    <span x-text="formatCurrency(subtotalAmount)"></span>
                </div>
                <div class="d-flex justify-content-between mb-1">
                    <span class="text-muted">VAT (<span x-text="vatRate"></span>%):</span>
                    <span x-text="formatCurrency(vatAmount)"></span>
                </div>

                <div class="d-flex justify-content-between mb-2 fw-bold bg-light p-1 rounded">
                    <span>Service Total (Inc. VAT):</span>
                    <span class="text-primary" x-text="formatCurrency(totalAmount)"></span>
                </div>

                 <!-- Advance Section in Summary -->
                <div class="d-flex justify-content-between mb-1 text-info small" x-show="advanceTotal > 0">
                    <span>+ Advance Payments (No VAT):</span>
                    <span x-text="formatCurrency(advanceTotal)"></span>
                </div>

                <div x-show="whtEnabled" class="d-flex justify-content-between mb-1 text-danger small">
                    <span>Less WHT (<span x-text="whtRate"></span>%):</span>
                    <span>- <span x-text="formatCurrency(whtAmount)"></span></span>
                </div>

                <hr class="my-2">

                <div class="d-flex justify-content-between border-top pt-2 mt-2">
                    <span class="fw-bold fs-6">{{ __('Grand Total Receivable') }}:</span>
                    <span class="fw-bold fs-6 text-success" x-text="formatCurrency(grandTotalReceivable)"></span>
                </div>

                <div class="d-flex justify-content-between mb-1 small text-success">
                    <span class="text-muted">{{ __('Total Paid') }}:</span>
                    <span x-text="formatCurrency(totalPaidAmount)"></span>
                </div>
                <div class="d-flex justify-content-between mb-1 small text-danger" x-show="totalCreditAmount > 0">
                    <span class="text-muted">{{ __('Credited (Credit Notes)') }}:</span>
                    <span>- <span x-text="formatCurrency(totalCreditAmount)"></span></span>
                </div>
                <div class="d-flex justify-content-between mb-1 small text-danger fw-bold">
                    <span class="text-muted">{{ __('Balance Due') }}:</span>
                    <span x-text="formatCurrency(remainingBalance)"></span>
                </div>

                <hr>

                <div class="d-flex justify-content-between mb-1 small">
                    <span class="text-muted">{{ __('Scheduled') }}:</span>
                    <span x-text="formatCurrency(scheduledAmount)" :class="{'text-success': isFullyScheduled, 'text-warning': !isFullyScheduled}"></span>
                </div>
                <div class="d-flex justify-content-between mb-1 small">
                    <span class="text-muted">{{ __('Remaining') }}:</span>
                    <span x-text="formatCurrency(remainingSchedule)" class="text-danger fw-bold"></span>
                </div>
            </div>
        </div>

        <!-- Document Center & Headers -->
        <div class="card shadow-sm border-0 mb-3" x-show="leftTab === 'docs'">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span><i class="bi bi-printer me-2"></i>{{ __('Document Center') }}</span>
                <button class="btn btn-xs btn-outline-secondary" @click="showCustomHeaderModal = true">
                    <i class="bi bi-pencil"></i> {{ __('Edit') }}
                </button>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label small text-muted">Active Profile</label>
                    <div class="d-flex align-items-center gap-2">
                        <div x-show="useCustomHeader" class="badge bg-warning text-dark">{{ __('Custom Override') }}</div>
                        <div x-show="!useCustomHeader" class="badge bg-secondary">{{ __('System Profile') }}</div>
                    </div>
                    <div class="small mt-1 text-truncate fw-bold" x-text="headerNameDisplay"></div>
                </div>

                <div class="d-grid gap-2">
                     <!-- Quotation Dropdown (Updated) -->
                     <div class="form-check form-switch mb-1" style="padding-left: 2.5em;" title="{{ __('When off, the quotation shows a per-unit price with no grand total — for when the exact headcount isn\'t committed yet.') }}">
                        <input class="form-check-input" type="checkbox" role="switch" :id="'quotationShowTotalSwitch-' + uid" x-model="quotationShowTotal">
                        <label class="form-check-label small" :for="'quotationShowTotalSwitch-' + uid">{{ __('Quotation: Show Grand Total') }}</label>
                    </div>
                     <div class="btn-group">
                        <button type="button" class="btn btn-outline-secondary btn-sm dropdown-toggle text-start" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-file-earmark-text me-2"></i>{{ __('Quotation (ใบเสนอราคา)') }}
                        </button>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="#" @click.prevent="openDocument('quotation', null, 'combined', false, false, null, quotationShowTotal); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }">{{ __('Combined (Service + Advance)') }}</a></li>
                            <li><a class="dropdown-item" href="#" @click.prevent="openDocument('quotation', null, 'service_only', false, false, null, quotationShowTotal); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }">{{ __('Service Fee Only') }}</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" @click.prevent="openSelectionModal('quotation'); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }">{{ __('Select Installment(s)...') }}</a></li>
                            {{-- (2026-11-30) price tiers × number of people, or the people picked by name --}}
                            <li x-show="pricingMode === 'per_head' && pricingTiers.length > 0"><hr class="dropdown-divider"></li>
                            <li x-show="pricingMode === 'per_head' && pricingTiers.length > 0"><a class="dropdown-item fw-semibold" href="#" @click.prevent="openQuoteBuilder(); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }"><i class="bi bi-ui-checks me-1"></i>{{ __('Choose price tiers / employees...') }}</a></li>
                        </ul>
                    </div>

                     <!-- Invoice Dropdown (New) -->
                     <div class="btn-group">
                        <button type="button" class="btn btn-outline-secondary btn-sm dropdown-toggle text-start" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="bi bi-file-text me-2"></i>{{ __('Invoice (ใบแจ้งหนี้)') }}
                        </button>
                        <ul class="dropdown-menu">
                            <li><a class="dropdown-item" href="#" @click.prevent="openDocument('invoice', null, 'combined'); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }">{{ __('Combined (Service + Advance)') }}</a></li>
                            <li><a class="dropdown-item" href="#" @click.prevent="openDocument('invoice', null, 'service_only'); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }">{{ __('Service Fee Only') }}</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" @click.prevent="openSelectionModal('invoice'); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }">{{ __('Select Installment(s)...') }}</a></li>
                        </ul>
                    </div>

                    <!-- Advanced Generation Dropdown -->
                     <div class="btn-group">
                        <button type="button" class="btn btn-outline-secondary btn-sm dropdown-toggle text-start" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                            <i class="bi bi-file-earmark-spreadsheet me-2"></i>{{ __('Tax Invoice (ใบกำกับภาษี)') }}
                        </button>
                        <ul class="dropdown-menu">
                            <li class="px-3 pt-1 pb-2" @click.stop>
                                <label class="form-label small text-muted mb-1"><i class="bi bi-calendar-event me-1"></i>{{ __('Document date') }}</label>
                                <input type="date" data-doc-date-shared class="form-control form-control-sm" :max="todayYmd()" x-init="docDatePicker($el)" :value="documentDate || todayYmd()" @input="documentDate = $event.target.value">
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" @click.prevent="openDocument('tax_invoice', null, 'combined'); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }">{{ __('Combined (Service + Advance)') }}</a></li>
                            <li><a class="dropdown-item" href="#" @click.prevent="openDocument('tax_invoice', null, 'service_only'); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }">{{ __('Service Fee Only') }}</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" @click.prevent="openSelectionModal('tax_invoice'); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }">{{ __('Select Installment(s)...') }}</a></li>
                        </ul>
                    </div>

                     <div class="btn-group">
                        <button type="button" class="btn btn-outline-secondary btn-sm dropdown-toggle text-start" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false">
                            <i class="bi bi-receipt me-2"></i>{{ __('Receipt / Invoice') }}
                        </button>
                        <ul class="dropdown-menu">
                            <li class="px-3 pt-1 pb-2" @click.stop>
                                <label class="form-label small text-muted mb-1"><i class="bi bi-calendar-event me-1"></i>{{ __('Document date') }}</label>
                                <input type="date" data-doc-date-shared class="form-control form-control-sm" :max="todayYmd()" x-init="docDatePicker($el)" :value="documentDate || todayYmd()" @input="documentDate = $event.target.value">
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" @click.prevent="openDocument('receipt', null, 'combined'); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }">{{ __('Combined (Receipt)') }}</a></li>
                            <li><a class="dropdown-item" href="#" @click.prevent="openDocument('receipt', null, 'service_only'); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }">{{ __('Receipt (Service Fee)') }}</a></li>
                            <li><a class="dropdown-item" href="#" @click.prevent="openSelectionModal('receipt'); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }">{{ __('Select Installment(s)...') }}</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="#" @click.prevent="openDocument('advance_receipt', null, 'advance_only'); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }">{{ __('Advance Receipt (Total List)') }}</a></li>
                            <li><a class="dropdown-item" href="#" @click.prevent="openSelectionModal('advance_receipt'); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }">{{ __('Advance Receipt (Select Transaction)') }}</a></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bill To / Customer Settings -->
        <div class="card shadow-sm border-0 mb-3" x-show="leftTab === 'docs'">
            <div class="card-header bg-white fw-bold d-flex justify-content-between align-items-center">
                <span><i class="bi bi-person-badge me-2"></i>{{ __('Bill To (Customer)') }}</span>
                <button class="btn btn-xs btn-outline-secondary" @click="showCustomCustomerModal = true">
                    <i class="bi bi-pencil"></i> {{ __('Edit') }}
                </button>
            </div>
            <div class="card-body">
                <div class="mb-2">
                    <label class="form-label small text-muted">Active Customer</label>
                    <div class="d-flex align-items-center gap-2">
                         <div x-show="customCustomer" class="badge bg-warning text-dark">{{ __('Custom Override') }}</div>
                         <div x-show="!customCustomer" class="badge bg-secondary">{{ __('Active Customer') }}</div>
                    </div>
                    <div class="small mt-1 text-truncate fw-bold" x-text="customerNameDisplay"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Right Column: Transactions -->
    <div class="col-md-7">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0 fw-bold">{{ __('Installments & Payments') }}</h5>
                <button class="btn btn-primary btn-sm" @click="openAddModal()">
                    <i class="bi bi-plus-lg"></i> {{ __('Add Installment') }}
                </button>
            </div>
            <div class="card-body p-0">
                {{-- Fully paid installments move to their own tab 24h after being paid (financial-manager.js isArchivedPaid) --}}
                <ul class="nav nav-tabs small px-3 pt-2 fin-txn-view-tabs">
                    <li class="nav-item">
                        <button type="button" class="nav-link py-1" :class="{ 'active fw-bold': txnView === 'active' }" @click="txnView = 'active'">
                            {{ __('Current items') }} <span class="badge rounded-pill bg-secondary" x-text="activeTxnCount"></span>
                        </button>
                    </li>
                    <li class="nav-item">
                        <button type="button" class="nav-link py-1" :class="{ 'active fw-bold': txnView === 'paid' }" @click="txnView = 'paid'">
                            <i class="bi bi-check2-circle me-1"></i>{{ __('Fully paid') }} <span class="badge rounded-pill bg-success" x-text="archivedPaidCount"></span>
                        </button>
                    </li>
                    {{-- "ไม่คิดค่าใช้จ่าย" — employees closed without a bill, approved by another person (2026-11-30) --}}
                    <li class="nav-item">
                        <button type="button" class="nav-link py-1" :class="{ 'active fw-bold': txnView === 'waivers' }" @click="txnView = 'waivers'">
                            <i class="bi bi-slash-circle me-1"></i>{{ __('No charge') }}
                            <span class="badge rounded-pill bg-info text-dark" x-text="groupWaivers.filter(x => x.status === 'approved').length"></span>
                            <span class="badge rounded-pill bg-warning text-dark" x-show="waiverPendingCount > 0" :title="@js(__('Waiting for approval'))"><i class="bi bi-hourglass-split"></i> <span x-text="waiverPendingCount"></span></span>
                        </button>
                    </li>
                </ul>
                {{-- Fully paid tab: by month (latest first) + totals; "All months" = monthly summary, click a month to open it --}}
                <div class="px-3 py-2 border-bottom" x-show="txnView === 'paid'">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <label class="small fw-semibold mb-0">{{ __('Month fully paid') }}</label>
                        <select class="form-select form-select-sm w-auto" @change="paidMonth = $event.target.value">
                            <option value="all" :selected="effectivePaidMonth === 'all'">{{ __('All months') }} ({{ __('Monthly summary') }})</option>
                            <template x-for="m in paidMonths" :key="m.key">
                                <option :value="m.key" :selected="m.key === effectivePaidMonth" x-text="m.label + ' (' + m.count + ')'"></option>
                            </template>
                        </select>
                        <span class="small text-muted">{{ __('Installments fully paid more than 24 hours ago.') }}</span>
                    </div>
                    <div class="d-flex flex-wrap gap-3 small mt-2" x-show="paidMonths.length">
                        <span>{{ __('Installments') }}: <strong x-text="paidMonthSummary.count"></strong></span>
                        <span>{{ __('Net amount') }}: <strong x-text="formatCurrency(paidMonthSummary.net)"></strong></span>
                        <span class="text-success">{{ __('Received') }}: <strong x-text="formatCurrency(paidMonthSummary.paid)"></strong></span>
                    </div>
                    <div class="table-responsive mt-2" x-show="effectivePaidMonth === 'all' && paidMonths.length">
                        <table class="table table-sm table-hover align-middle mb-0 small">
                            <thead>
                                <tr>
                                    <th>{{ __('Month') }}</th>
                                    <th class="text-center">{{ __('Installments') }}</th>
                                    <th class="text-end">{{ __('Net amount') }}</th>
                                    <th class="text-end">{{ __('Received') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="m in paidMonths" :key="m.key">
                                    <tr role="button" @click="paidMonth = m.key">
                                        <td class="text-primary" x-text="m.label"></td>
                                        <td class="text-center" x-text="m.count"></td>
                                        <td class="text-end" x-text="formatCurrency(m.net)"></td>
                                        <td class="text-end text-success" x-text="formatCurrency(m.paid)"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                        <div class="small text-muted mt-1">{{ __('Click a month to see its installments.') }}</div>
                    </div>
                </div>
                <div class="p-3" x-show="txnView === 'waivers'" x-cloak>
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                        <div class="small text-body-secondary" style="max-width: 560px;">
                            <i class="bi bi-info-circle me-1"></i>{{ __('For employees whose work is not charged in this finance tab: the company bears it (a fix / damage), or it is charged on another bill. They are closed here without a bill or income. Takes effect only when another person with the right approves it.') }}
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-info" x-show="canWaive" @click="openWaiverForm()">
                            <i class="bi bi-slash-circle me-1"></i>{{ __('Request no charge') }}
                        </button>
                    </div>
                    {{-- why the request button is not there — the database not updated yet / no right (2026-11-30) --}}
                    <div class="alert alert-warning small py-2 mb-2" x-show="!canWaive">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        @if(! $waiverReady)
                            {{ __("This needs a database update first (php artisan migrate) — until then a \"no charge\" request can't be made.") }}
                        @else
                            {{ __("You don't have the right to request \"no charge\" — ask a Super Admin to tick \"No charge\" for you on your user page.") }}
                        @endif
                        {{ __('Note: the "Add Installment" button makes a bill to charge — not a "no charge".') }}
                    </div>
                    <div class="text-center text-muted small py-3" x-show="groupWaivers.length === 0">— {{ __('No "no charge" requests in this finance tab.') }} —</div>
                    <template x-for="x in groupWaivers" :key="x.id">
                        <div class="border rounded p-2 mb-2" :class="x.status === 'approved' ? 'border-info' : (x.status === 'pending' ? 'border-warning' : '')">
                            <div class="d-flex flex-wrap justify-content-between gap-2">
                                <div>
                                    <span class="badge" :class="'bg-' + x.status_color + (x.status_color === 'warning' || x.status_color === 'info' ? ' text-dark' : '')" x-text="x.status_label"></span>
                                    <span class="badge bg-body-tertiary text-body border ms-1" x-text="x.kind_label"></span>
                                    <span class="small text-muted ms-1" x-text="'#' + x.id"></span>
                                </div>
                                <div class="d-flex flex-wrap gap-1">
                                    <button type="button" class="btn btn-sm btn-success" x-show="x.can_decide" @click="waiverAction(x, 'approve')"><i class="bi bi-check2 me-1"></i>{{ __('Approve') }}</button>
                                    <button type="button" class="btn btn-sm btn-outline-danger" x-show="x.can_decide" @click="waiverAction(x, 'reject')"><i class="bi bi-x-lg me-1"></i>{{ __('Reject') }}</button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" x-show="x.can_withdraw" @click="waiverAction(x, 'withdraw')">{{ __('Withdraw') }}</button>
                                    <button type="button" class="btn btn-sm btn-outline-danger" x-show="x.can_cancel" @click="waiverAction(x, 'cancel')">{{ __('Cancel no charge') }}</button>
                                </div>
                            </div>
                            <div class="small mt-1"><span class="text-muted">{{ __('Employees') }}:</span> <span class="fw-semibold" x-text="waiverEmployeeNames(x)"></span> <span class="text-muted" x-text="'(' + (x.item_ids || []).length + ')'"></span></div>
                            <div class="small"><span class="text-muted">{{ __('Reason') }}:</span> <span x-text="x.reason"></span></div>
                            <div class="small" x-show="x.reference"><span class="text-muted">{{ __('Charged on / reference') }}:</span> <span x-text="x.reference"></span></div>
                            <div class="small d-flex flex-wrap gap-1 mt-1" x-show="(x.files || []).length">
                                <template x-for="(f, i) in x.files" :key="i">
                                    <button type="button" class="btn btn-sm btn-outline-secondary py-0" @click="openWaiverFile(x, i)"><i class="bi bi-paperclip me-1"></i><span x-text="f.name"></span></button>
                                </template>
                            </div>
                            <div class="small text-muted mt-1">
                                <span x-text="@js(__('Request made by')) + ' ' + (x.requested_by || '-') + ' · ' + x.requested_at"></span>
                                <template x-if="x.decided_at"><span x-text="' · ' + (x.status === 'rejected' ? @js(__('Rejected by')) : @js(__('Approved by'))) + ' ' + (x.decided_by || '-') + ' · ' + x.decided_at + (x.decision_note ? ' — ' + x.decision_note : '')"></span></template>
                                <template x-if="x.cancelled_at"><span x-text="' · ' + @js(__('Cancelled by')) + ' ' + (x.cancelled_by || '-') + ' · ' + x.cancelled_at + (x.cancel_reason ? ' — ' + x.cancel_reason : '')"></span></template>
                            </div>
                            <div class="small text-warning-emphasis mt-1" x-show="x.status === 'pending' && !x.can_decide && !x.can_withdraw">{{ __('Waiting for another person with the right to approve it.') }}</div>
                        </div>
                    </template>
                </div>
                <div class="table-responsive" x-show="txnView !== 'waivers' && !(txnView === 'paid' && effectivePaidMonth === 'all' && paidMonths.length)">
                    <!-- SECTION 1: Service Fees / Income -->
                    <div class="bg-light px-3 py-2 fw-bold text-muted border-bottom text-xs text-uppercase">
                        {{ __('Income / Service Fees') }}
                    </div>
                    <table class="table table-hover align-middle mb-0 text-sm">
                        <thead class="bg-light">
                            <tr>
                                <th class="ps-3">{{ __('Description') }}</th>
                                <th>{{ __('Due Date') }}</th>
                                <th class="text-end">{{ __('Amount') }}</th>
                                <th class="text-end">{{ __('Paid') }}</th>
                                <th class="text-center">{{ __('Status') }}</th>
                                <th class="text-end pe-3">{{ __('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="t in shownIncomeTransactions" :key="t.id">
                                <tr>
                                    <td class="ps-3">
                                        <div class="fw-bold" x-text="formatType(t.type)"></div>
                                        <div class="small text-muted" x-text="t.notes || '-'"></div>
                                        {{-- per-head: employees on it without a price yet — pick it in Payment History (2026-11-30) --}}
                                        <template x-if="txUnpricedCount(t) > 0">
                                            <button type="button" class="badge border-0 bg-warning text-dark mt-1" @click="openPayModal(t)" :title="@js(__('Pick their price tier in Payment History → Edit Employees'))">
                                                <i class="bi bi-exclamation-triangle me-1"></i><span x-text="@js(__('No price yet: :n')).replace(':n', txUnpricedCount(t))"></span>
                                            </button>
                                        </template>
                                        <template x-if="t.discount_amount > 0">
                                            <div class="small text-danger mt-1">
                                                <i class="bi bi-tag-fill me-1"></i>ส่วนลด: <span x-text="formatCurrency(t.discount_amount)"></span>
                                                <span x-show="t.discount_description" class="text-muted ms-1">(<span x-text="t.discount_description"></span>)</span>
                                            </div>
                                        </template>
                                        <template x-if="t.credit_amount > 0">
                                            <div class="small text-danger mt-1">
                                                <i class="bi bi-file-earmark-minus-fill me-1"></i>ใบลดหนี้: <span x-text="formatCurrency(t.credit_amount)"></span>
                                            </div>
                                        </template>
                                        {{-- work expenses of this installment's people (cost) — 2026-11-28 --}}
                                        <template x-if="billExpense(t).total > 0">
                                            <div class="small mt-1 text-warning-emphasis" :title="@js(__("Work expenses recorded on these employees' job cards"))">
                                                <i class="bi bi-receipt-cutoff me-1"></i>{{ __('Work expenses') }}: <strong x-text="formatCurrency(billExpense(t).total)"></strong>
                                                <span class="text-muted">· {{ __('per head') }} <span x-text="formatCurrency(billExpense(t).perHead)"></span></span>
                                            </div>
                                        </template>
                                        <div x-show="t.slip_path" class="mt-1">
                                            <a href="#" @click.prevent="viewPDF('/storage/' + t.slip_path, 'View Slip')" class="badge bg-info text-decoration-none">View Slip</a>
                                        </div>
                                    </td>
                                    <td x-text="formatDate(t.due_date)"></td>
                                    <td class="text-end" x-text="formatCurrency(t.amount)"></td>
                                    <td class="text-end">
                                        <span x-text="formatCurrency(t.paid_amount || 0)"></span><br>
                                        <small class="text-muted" x-show="t.amount - (parseFloat(t.discount_amount) || 0) - (parseFloat(t.credit_amount) || 0) - (t.paid_amount || 0) > 0">Remaining: <span x-text="formatCurrency(Math.max(0, t.amount - (parseFloat(t.discount_amount) || 0) - (parseFloat(t.credit_amount) || 0) - (t.paid_amount || 0)))"></span></small>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge" :class="statusClass(t.status)" x-text="formatStatus(t.status)"></span>
                                        <div class="text-muted" style="font-size:.7rem" x-show="paidMoveHoursLeft(t)" x-text="@js(__('Moves to Fully paid in :hours h')).replace(':hours', paidMoveHoursLeft(t))"></div>
                                    </td>
                                    <td class="text-end pe-3">
                                        <div class="btn-group">
                                            <button class="btn btn-sm btn-outline-success py-0" @click="openPayModal(t)" title="Update Payment">
                                                <i class="bi bi-cash"></i>
                                            </button>
                                            <button class="btn btn-sm btn-outline-primary py-0" @click="openCreateInvoiceModal(t)" title="สร้างใบแจ้งหนี้ / Create Invoice">
                                                <i class="bi bi-receipt"></i>
                                            </button>
                                            <a class="btn btn-sm btn-outline-warning py-0" :href="'{{ route('finance.credit-notes.create') }}?financial_transaction_id=' + t.id" target="_blank" title="ออกใบลดหนี้ / Issue Credit Note">
                                                <i class="bi bi-file-earmark-minus"></i>
                                            </a>
                                            <button class="btn btn-sm btn-outline-danger py-0" x-show="t.status !== 'paid'" @click="deleteTransaction(t.id)" title="Delete">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="txnView === 'active' && shownIncomeTransactions.length === 0">
                                <td colspan="6" class="text-center py-4 text-muted">No income transactions recorded.</td>
                            </tr>
                            <tr x-show="txnView === 'paid' && shownIncomeTransactions.length === 0">
                                <td colspan="6" class="text-center py-4 text-muted">{{ __('No fully paid installments yet.') }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <!-- SECTION 2: Reserve Fund / Advance Payments -->
                    <div class="bg-light px-3 py-2 fw-bold text-primary border-top border-bottom text-xs text-uppercase mt-2">
                        {{ __('Reserve Fund / Advance Payments') }} (เงินสำรองจ่าย)
                    </div>
                    <table class="table table-hover align-middle mb-0 text-sm">
                        <thead class="bg-light">
                            <tr>
                                <th class="ps-3">{{ __('Description') }}</th>
                                <th>{{ __('Due Date') }}</th>
                                <th class="text-end">{{ __('Amount') }}</th>
                                <th class="text-end">{{ __('Paid') }}</th>
                                <th class="text-center">{{ __('Status') }}</th>
                                <th class="text-end pe-3">{{ __('Actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <template x-for="t in shownAdvanceTransactions" :key="t.id">
                                <tr>
                                    <td class="ps-3">
                                        <div class="fw-bold text-primary" x-text="formatType(t.type)"></div>
                                        <div class="small text-muted" x-text="t.notes || '-'"></div>
                                        <template x-if="t.discount_amount > 0">
                                            <div class="small text-danger mt-1">
                                                <i class="bi bi-tag-fill me-1"></i>ส่วนลด: <span x-text="formatCurrency(t.discount_amount)"></span>
                                                <span x-show="t.discount_description" class="text-muted ms-1">(<span x-text="t.discount_description"></span>)</span>
                                            </div>
                                        </template>
                                        <div x-show="t.slip_path" class="mt-1">
                                            <a href="#" @click.prevent="viewPDF('/storage/' + t.slip_path, 'View Slip')" class="badge bg-info text-decoration-none">View Slip</a>
                                        </div>
                                    </td>
                                    <td x-text="formatDate(t.due_date)"></td>
                                    <td class="text-end text-primary" x-text="formatCurrency(t.amount)"></td>
                                    <td class="text-end">
                                        <span x-text="formatCurrency(t.paid_amount)"></span><br>
                                        <small class="text-muted" x-show="t.amount - (parseFloat(t.discount_amount) || 0) - t.paid_amount > 0">Remaining: <span x-text="formatCurrency(Math.max(0, t.amount - (parseFloat(t.discount_amount) || 0) - t.paid_amount))"></span></small>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge" :class="statusClass(t.status)" x-text="formatStatus(t.status)"></span>
                                        <div class="text-muted" style="font-size:.7rem" x-show="paidMoveHoursLeft(t)" x-text="@js(__('Moves to Fully paid in :hours h')).replace(':hours', paidMoveHoursLeft(t))"></div>
                                    </td>
                                    <td class="text-end pe-3">
                                        <div class="btn-group">
                                            <button class="btn btn-sm btn-outline-success py-0" @click="openPayModal(t)" title="Update Payment">
                                                <i class="bi bi-cash"></i>
                                            </button>
                                            <button class="btn btn-sm btn-outline-danger py-0" x-show="t.status !== 'paid'" @click="deleteTransaction(t.id)" title="Delete">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                            <tr x-show="txnView === 'active' && shownAdvanceTransactions.length === 0">
                                <td colspan="6" class="text-center py-4 text-muted">No reserve fund transactions.</td>
                            </tr>
                            <tr x-show="txnView === 'paid' && shownAdvanceTransactions.length === 0">
                                <td colspan="6" class="text-center py-4 text-muted">{{ __('No fully paid installments yet.') }}</td>
                            </tr>
                        </tbody>
                    </table>

                </div>
            </div>
        </div>
    </div>

    <!-- Modals -->

    <!-- Custom Header Modal -->
    <div class="modal fade" :id="'customHeaderModal-' + productionId" tabindex="-1" x-show="showCustomHeaderModal" style="display: none;" :class="{ 'show d-block': showCustomHeaderModal }">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Document Header Settings</h5>
                    <button type="button" class="btn-close" @click="showCustomHeaderModal = false"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info py-2 px-3 small border-0 bg-opacity-10 d-flex align-items-center mb-4 rounded-3">
                        <i class="bi bi-info-circle-fill me-2 fs-6"></i>
                        <div>
                            Select a saved profile to automatically apply logos, signatures, and stamps.
                            <a href="{{ route('finance.profiles.builder') }}" target="_blank" class="alert-link fw-bold ms-1">Manage Profiles</a>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Select Biller Profile (Issuer)</label>
                        <select class="form-select form-select-sm" x-model="customHeader.biller_profile_id">
                            <option value="">-- Use Default System Profile --</option>
                            @foreach(\App\Models\FinancialProfile::where('type', 'biller')->latest()->get() as $p)
                                <option value="{{ $p->id }}">{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-semibold text-secondary">Select Customer Profile (Client)</label>
                        <select class="form-select form-select-sm" x-model="customHeader.customer_profile_id">
                            <option value="">-- Use Default Client Data --</option>
                            @foreach(\App\Models\FinancialProfile::where('type', 'customer')->latest()->get() as $p)
                                <option value="{{ $p->id }}">{{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <hr>

                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" :id="'useCustomHeaderToggle-' + productionId" x-model="useCustomHeader">
                        <label class="form-check-label fw-bold text-danger" :for="'useCustomHeaderToggle-' + productionId">Manual Override Data (Without Profile)</label>
                    </div>

                    <div x-show="useCustomHeader" class="bg-light p-3 border rounded">
                        <div class="mb-2">
                            <label class="form-label small">Company Name</label>
                            <input type="text" class="form-control form-control-sm" x-model="customHeader.name">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small">Address</label>
                            <textarea class="form-control form-control-sm" rows="3" x-model="customHeader.address"></textarea>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label small">Tax ID</label>
                                <input type="text" class="form-control form-control-sm" x-model="customHeader.tax_id">
                            </div>
                            <div class="col-6">
                                <label class="form-label small">Phone</label>
                                <input type="text" class="form-control form-control-sm" x-model="customHeader.phone">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" @click="showCustomHeaderModal = false">Close</button>
                    <button type="button" class="btn btn-primary btn-sm" @click="saveFinancialData(); showCustomHeaderModal = false;">Save & Apply</button>
                </div>
            </div>
        </div>
    </div>
    <!-- Backdrop for manual modal -->
    <div class="modal-backdrop fade show" x-show="showCustomHeaderModal" style="z-index: 1040;"></div>

    <!-- Manage Employees Modal (Tier Assignment) -->
    <div class="modal fade" :id="'manageEmployeesModal-' + productionId" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable modal-lg">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h5 class="modal-title fs-6 fw-bold">Assign Employees to Price Tier</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-2">
                    <div class="d-flex justify-content-between mb-2 gap-2">
                        <ul class="nav nav-pills nav-pills-sm custom-nav-pills w-50" style="font-size: 0.8rem;">
                            <li class="nav-item flex-fill text-center">
                                <button class="nav-link w-100 py-1 px-2" :class="{ 'active': tierEmployeeFilter === 'active' }" @click="tierEmployeeFilter = 'active'" type="button">Active</button>
                            </li>
                            <li class="nav-item flex-fill text-center">
                                <button class="nav-link w-100 py-1 px-2" :class="{ 'active': tierEmployeeFilter === 'cancelled' }" @click="tierEmployeeFilter = 'cancelled'" type="button">Cancelled</button>
                            </li>
                        </ul>
                        <div class="d-flex gap-1 w-50">
                            <input type="text" class="form-control form-control-sm" placeholder="{{ __('Search by name, passport, work permit, ID no., RA no., reference no....') }}" x-model="modalSearch">
                            <button class="btn btn-sm btn-outline-secondary" @click="selectAllForModal()" title="Select All Visible">
                                <i class="bi bi-check-all"></i>
                            </button>
                            <button class="btn btn-sm btn-outline-secondary" @click="deselectAllForModal()" title="Clear Selection">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                    </div>

                    @if(is_null($production->work_type_id))
                    {{-- Manual bills only — someone whose identity the client sent
                         but who isn't a registered Employee yet. Scoped to just
                         this order (see ProductionController::storeDraftEmployee(),
                         which re-checks work_type_id server-side). --}}
                    <div class="mb-2">
                        <button type="button" class="btn btn-sm btn-outline-primary w-100" @click="showDraftEmployeeForm = !showDraftEmployeeForm">
                            <i class="bi bi-person-plus"></i> {{ __('Add Draft Person (Not Yet in the System)') }}
                        </button>
                        <div class="border rounded p-2 mt-1 bg-light" x-show="showDraftEmployeeForm" x-cloak>
                            <div class="row g-1">
                                <div class="col-6"><input type="text" class="form-control form-control-sm" placeholder="{{ __('Name (Thai)') }}" x-model="draftEmployeeForm.name_th"></div>
                                <div class="col-6"><input type="text" class="form-control form-control-sm" placeholder="{{ __('Name (English)') }}" x-model="draftEmployeeForm.name_en"></div>
                                <div class="col-6"><input type="text" class="form-control form-control-sm" placeholder="{{ __('Nationality') }}" x-model="draftEmployeeForm.nationality"></div>
                                <div class="col-6"><input type="text" class="form-control form-control-sm" placeholder="{{ __('Passport No.') }}" x-model="draftEmployeeForm.passport"></div>
                                <div class="col-6"><input type="text" class="form-control form-control-sm" placeholder="{{ __('ID No.') }}" x-model="draftEmployeeForm.id_number"></div>
                                <div class="col-6"><input type="text" class="form-control form-control-sm" placeholder="{{ __('Work Permit No.') }}" x-model="draftEmployeeForm.work_permit"></div>
                                <div class="col-12"><input type="file" class="form-control form-control-sm" accept="image/*" @change="onDraftEmployeePhotoChange($event)"></div>
                            </div>
                            <div class="text-end mt-2">
                                <button type="button" class="btn btn-sm btn-secondary" @click="showDraftEmployeeForm = false; resetDraftEmployeeForm();">{{ __('Cancel') }}</button>
                                <button type="button" class="btn btn-sm btn-primary" @click="submitDraftEmployee()" :disabled="draftEmployeeSaving">
                                    <span x-show="!draftEmployeeSaving">{{ __('Add') }}</span>
                                    <span x-show="draftEmployeeSaving" x-cloak>{{ __('Saving...') }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                    @endif

                    <div class="list-group list-group-flush border rounded small" style="max-height: max(300px, calc(100vh - 270px)); overflow-y: auto;">
                        <template x-for="item in allEmployeesForTier" :key="item.id">
                            <label class="list-group-item list-group-item-action d-flex gap-2 align-items-center py-2"
                                   style="cursor: pointer;">
                                <input class="form-check-input me-1 mt-0" type="checkbox" :value="item.id" x-model="modalSelectedIds">

                                <div class="d-flex align-items-center gap-2 overflow-hidden w-100">
                                    <img :src="item.photo || 'https://ui-avatars.com/api/?name=User&background=random'" class="rounded-circle flex-shrink-0" style="width: 32px; height: 32px; object-fit: cover;">
                                    <div class="d-flex flex-column" style="line-height: 1.2; min-width: 0;">
                                        <div class="fw-bold text-wrap" style="font-size: 0.85rem;">
                                            <span x-text="item.name_en ? ((item.title_en ? item.title_en + ' ' : '') + item.name_en) : item.name"></span>
                                            <!-- Insurance Badge -->
                                            <template x-if="item.insurance_type && item.insurance_type !== '-' && item.insurance_type !== 'No' && item.insurance_type !== 'ไม่มี'">
                                                <span class="badge rounded-pill ms-1" style="font-size: 0.6rem;"
                                                      :class="{
                                                          'bg-primary': item.insurance_type === 'ประกันสังคม',
                                                          'bg-warning text-dark': item.insurance_type === 'ประกันเอกชน',
                                                          'bg-success': item.insurance_type === 'ประกันโรงพยาบาล',
                                                          'bg-secondary': item.insurance_type !== 'ประกันสังคม' && item.insurance_type !== 'ประกันเอกชน' && item.insurance_type !== 'ประกันโรงพยาบาล'
                                                      }"
                                                      x-text="item.insurance_type"></span>
                                            </template>
                                            <template x-if="!item.insurance_type || item.insurance_type === '-' || item.insurance_type === 'No' || item.insurance_type === 'ไม่มี'">
                                                <span class="badge bg-secondary rounded-pill ms-1" style="font-size: 0.6rem;">None</span>
                                            </template>
                                            <!-- Passport Badge -->
                                            <template x-if="item.passport && item.passport !== '-' && item.passport !== 'No' && item.passport !== 'ไม่มี'">
                                                <span class="badge bg-info text-dark rounded-pill ms-1" style="font-size: 0.6rem;">{{ __('Passport') }}</span>
                                            </template>
                                            <template x-if="!item.passport || item.passport === '-' || item.passport === 'No' || item.passport === 'ไม่มี'">
                                                <span class="badge bg-light text-dark border rounded-pill ms-1" style="font-size: 0.6rem;">{{ __('No Passport') }}</span>
                                            </template>
                                            <!-- Visa Badge -->
                                            <template x-if="item.has_visa">
                                                <span class="badge bg-success rounded-pill ms-1" style="font-size: 0.6rem;">{{ __('Visa') }}</span>
                                            </template>
                                            <template x-if="!item.has_visa">
                                                <span class="badge bg-secondary rounded-pill ms-1" style="font-size: 0.6rem;">{{ __('None') }}</span>
                                            </template>
                                            <!-- Last Step Badge -->
                                            <template x-if="item.last_step_name">
                                                <span class="badge border border-primary text-primary rounded-pill ms-1" style="font-size: 0.6rem;" x-text="item.last_step_name"></span>
                                            </template>
                                        </div>
                                        <div class="d-flex align-items-center gap-1 text-muted" style="font-size: 0.75rem;">
                                             <span class="text-truncate" x-text="item.nationality"></span>
                                             <template x-if="item.nationality === 'Myanmar' || item.nationality === 'เมียนมา' || item.nationality === 'พม่า'"><span style="font-size: 1rem;">🇲🇲</span></template>
                                             <template x-if="item.nationality === 'Laos' || item.nationality === 'ลาว'"><span style="font-size: 1rem;">🇱🇦</span></template>
                                             <template x-if="item.nationality === 'Cambodia' || item.nationality === 'กัมพูชา'"><span style="font-size: 1rem;">🇰🇭</span></template>
                                        </div>
                                    </div>
                                </div>

                                <!-- Indicator if assigned to another tier -->
                                <template x-if="getTierForItem(item.id) && activeTierIndex !== null && pricingTiers.indexOf(getTierForItem(item.id)) !== activeTierIndex">
                                    <span class="badge bg-warning text-dark ms-auto fw-normal" style="font-size: 0.7em;">
                                        In <span x-text="getTierForItem(item.id).price"></span>
                                    </span>
                                </template>

                                <!-- Indicator if already billed -->
                                <template x-if="billedItemIds.has(item.id)">
                                    <span class="badge bg-info ms-1 fw-normal" style="font-size: 0.7em;">Billed</span>
                                </template>
                            </label>
                        </template>
                        <div x-show="allEmployeesForTier.length === 0" class="p-3 text-center text-muted">No employees found.</div>
                    </div>
                </div>
                <div class="modal-footer py-1 bg-light">
                     <div class="d-flex w-100 justify-content-between align-items-center">
                        <div class="small text-muted">
                            Selected: <strong x-text="modalSelectedIds.length"></strong>
                        </div>
                        <div>
                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-primary btn-sm" @click="saveTierSelection()">Save Changes</button>
                        </div>
                     </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Custom Customer Modal -->
    <div class="modal fade" :id="'customCustomerModal-' + productionId" tabindex="-1" x-show="showCustomCustomerModal" style="display: none;" :class="{ 'show d-block': showCustomCustomerModal }">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Bill To (Customer) Settings</h5>
                    <button type="button" class="btn-close" @click="showCustomCustomerModal = false"></button>
                </div>
                <div class="modal-body">
                    <!-- Load from Employer -->
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Quick Load: From Employer Addresses</label>
                        <div class="input-group input-group-sm">
                            <select class="form-select" x-model="selectedEmployerAddressId" @change="loadEmployerData()">
                                <option value="">-- Select Address --</option>
                                @foreach($production->employer?->addresses ?? [] as $address)
                                    <option value="{{ $address->id }}"
                                            data-name-th="{{ $production->employer?->employerNameTh }}"
                                            data-name-en="{{ $production->employer?->employerNameEn }}"
                                            data-tax-id="{{ $production->employer?->employerTaxId }}"
                                            data-phone="{{ $production->employer?->employerPhone }}"
                                            data-address-th="{{ $address->full_address_th }}"
                                            data-address-en="{{ $address->full_address_en }}"
                                            >
                                        {{ $address->type === 'registered' ? '(Registered) ' : '' }} {{ Str::limit($address->full_address_th, 40) }}
                                    </option>
                                @endforeach
                            </select>
                            <button class="btn btn-outline-secondary" type="button" @click="loadEmployerData()">Load</button>
                        </div>
                    </div>

                    <hr>

                    <!-- Load from Agent -->
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Quick Load: From Agent</label>
                        <div class="input-group input-group-sm">
                            <select class="form-select" x-model="selectedAgentId" @change="loadAgentData()">
                                <option value="">-- Select Agent --</option>
                                @foreach(\App\Models\Agent::all() as $agent)
                                    <option value="{{ $agent->id }}"
                                            data-name="{{ $agent->agentNameEn }}"
                                            data-phone="{{ $agent->agentPhone ?? '' }}"
                                            >{{ $agent->agentNameEn }}</option>
                                @endforeach
                            </select>
                            <button class="btn btn-outline-secondary" type="button" @click="loadAgentData()">Load</button>
                        </div>
                    </div>

                    <hr>

                    <div class="form-check form-switch mb-3">
                        <input class="form-check-input" type="checkbox" :id="'useCustomCustomerToggle-' + productionId" x-model="useCustomCustomer">
                        <label class="form-check-label fw-bold" :for="'useCustomCustomerToggle-' + productionId">Override Default (Employer)</label>
                    </div>

                    <div x-show="useCustomCustomer">
                        <div class="mb-2">
                            <label class="form-label small">Client Name</label>
                            <input type="text" class="form-control form-control-sm" x-model="customCustomerData.name">
                        </div>
                        <div class="mb-2">
                            <label class="form-label small">Address</label>
                            <textarea class="form-control form-control-sm" rows="3" x-model="customCustomerData.address"></textarea>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label small">Tax ID</label>
                                <input type="text" class="form-control form-control-sm" x-model="customCustomerData.tax_id">
                            </div>
                            <div class="col-6">
                                <label class="form-label small">Phone</label>
                                <input type="text" class="form-control form-control-sm" x-model="customCustomerData.phone">
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" @click="showCustomCustomerModal = false">Close</button>
                    <button type="button" class="btn btn-primary btn-sm" @click="saveFinancialData(); showCustomCustomerModal = false;">Save & Apply</button>
                </div>
            </div>
        </div>
    </div>
    <div class="modal-backdrop fade show" x-show="showCustomCustomerModal" style="z-index: 1040;"></div>


    <!-- Add Transaction Modal -->
    {{-- "ไม่คิดค่าใช้จ่าย" request (2026-11-30) --}}
    <div class="modal fade" tabindex="-1" x-ref="waiverModal">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title fw-bold"><i class="bi bi-slash-circle me-1"></i>{{ __('Request no charge') }}</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info small py-2">{{ __("The employees picked are closed in this finance tab without a bill or income once ANOTHER person with the right approves it. Until then they are held (they can't be put on an installment). Everything is recorded.") }}</div>
                    <label class="form-label small fw-semibold mb-1">{{ __('Employees not on a bill in this finance tab') }}</label>
                    <div class="d-flex gap-2 mb-1">
                        <input type="text" class="form-control form-control-sm" x-model="waiverForm.search" placeholder="{{ __('Search name / passport / work permit') }}">
                        <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" @click="toggleAllWaiverCandidates(true)">{{ __('Tick all') }}</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary text-nowrap" @click="toggleAllWaiverCandidates(false)">{{ __('Untick all') }}</button>
                    </div>
                    {{-- each person as in "Add Installment": photo, name, insurance / passport / visa, step,
                         nationality — plus the passport / work permit numbers, to pick the right one (2026-11-30) --}}
                    <div class="border rounded mb-3 bg-body-tertiary" style="max-height: max(260px, calc(100vh - 560px)); overflow-y: auto;">
                        <div class="list-group list-group-flush">
                        <template x-for="c in waiverCandidates" :key="c.key">
                            <label class="list-group-item py-2 px-2 d-flex gap-2 align-items-center bg-body mb-0" style="font-size: 0.8rem; cursor: pointer;"
                                   :class="waiverForm.ids.includes(c.key) ? 'border-start border-3 border-info' : ''">
                                <input type="checkbox" class="form-check-input mt-0 flex-shrink-0" :value="c.key" x-model="waiverForm.ids">
                                <img :src="c.photo || 'https://ui-avatars.com/api/?name=' + encodeURIComponent(c.name_en || c.name || 'User') + '&background=random'"
                                     class="rounded-circle flex-shrink-0 border" style="width: 44px; height: 44px; object-fit: cover;" alt=""
                                     @click.prevent.stop="c.photo && window.openAttachViewer && window.openAttachViewer([{ url: c.photo, name: c.name_en || c.name, image: true }], 0)">
                                <div class="d-flex flex-column flex-grow-1" style="line-height: 1.25; min-width: 0;">
                                    <div class="fw-bold text-wrap">
                                        <span x-text="c.name_en ? ((c.title_en ? c.title_en + ' ' : '') + c.name_en) : c.name"></span>
                                        <span class="text-muted fw-normal" x-show="c.name_en && c.name && c.name !== c.name_en" x-text="'(' + c.name + ')'"></span>
                                        <span class="badge bg-secondary ms-1" style="font-size: 0.6rem;" x-show="c.cancelled">{{ __('Cancelled') }}</span>
                                        <template x-if="c.insurance_type && c.insurance_type !== '-' && c.insurance_type !== 'No' && c.insurance_type !== 'ไม่มี'">
                                            <span class="badge rounded-pill ms-1" style="font-size: 0.6rem;"
                                                :class="{
                                                    'bg-primary': c.insurance_type === 'ประกันสังคม',
                                                    'bg-warning text-dark': c.insurance_type === 'ประกันเอกชน',
                                                    'bg-success': c.insurance_type === 'ประกันโรงพยาบาล',
                                                    'bg-secondary': c.insurance_type !== 'ประกันสังคม' && c.insurance_type !== 'ประกันเอกชน' && c.insurance_type !== 'ประกันโรงพยาบาล'
                                                }"
                                                x-text="c.insurance_type"></span>
                                        </template>
                                        <span class="badge rounded-pill ms-1" style="font-size: 0.6rem;" :class="c.has_visa ? 'bg-success' : 'bg-secondary'" x-text="c.has_visa ? @js(__('Visa')) : @js(__('Not Visa'))"></span>
                                        <template x-if="c.last_step_name">
                                            <span class="badge border border-primary text-primary rounded-pill ms-1" style="font-size: 0.6rem;" x-text="c.last_step_name"></span>
                                        </template>
                                    </div>
                                    <div class="d-flex flex-wrap align-items-center gap-2 text-muted" style="font-size: 0.72rem;">
                                        <span x-show="c.passport"><i class="bi bi-passport me-1"></i>{{ __('Passport') }}: <span class="text-body" x-text="c.passport"></span></span>
                                        <span x-show="c.work_permit"><i class="bi bi-person-vcard me-1"></i>WP: <span class="text-body" x-text="c.work_permit"></span></span>
                                        <span x-show="c.id_number"><i class="bi bi-hash"></i><span class="text-body" x-text="c.id_number"></span></span>
                                        <span x-show="c.nationality">
                                            <span x-text="c.nationality"></span>
                                            <template x-if="c.nationality === 'Myanmar' || c.nationality === 'เมียนมา' || c.nationality === 'พม่า'"><span>🇲🇲</span></template>
                                            <template x-if="c.nationality === 'Laos' || c.nationality === 'ลาว'"><span>🇱🇦</span></template>
                                            <template x-if="c.nationality === 'Cambodia' || c.nationality === 'กัมพูชา'"><span>🇰🇭</span></template>
                                        </span>
                                    </div>
                                </div>
                            </label>
                        </template>
                        </div>
                        <div class="text-center text-muted small py-3" x-show="waiverCandidates.length === 0">{{ __('Everyone in this finance tab is on a bill or already on a request.') }}</div>
                    </div>
                    <div class="small text-muted mb-3">{{ __('Picked') }}: <strong x-text="waiverForm.ids.length"></strong></div>

                    <label class="form-label small fw-semibold mb-1">{{ __('Why no charge') }}</label>
                    <div class="mb-3">
                        <label class="form-check mb-1"><input class="form-check-input" type="radio" value="company" x-model="waiverForm.kind"> <span class="form-check-label small">{{ __('Company bears it (fix / damage)') }} — {{ __("no income; any expense paid out stays as the company's cost") }}</span></label>
                        <label class="form-check mb-0"><input class="form-check-input" type="radio" value="elsewhere" x-model="waiverForm.kind"> <span class="form-check-label small">{{ __('Charged on another bill') }} — {{ __('billed together with another job / bill; nothing to bill here') }}</span></label>
                    </div>
                    <label class="form-label small fw-semibold mb-1">{{ __('Reason') }} <span class="text-danger">*</span></label>
                    <textarea class="form-control form-control-sm mb-3" rows="3" x-model="waiverForm.reason" placeholder="{{ __('What happened / why there is no charge (at least 5 characters)') }}"></textarea>
                    <label class="form-label small fw-semibold mb-1">{{ __('Charged on / reference') }} ({{ __('optional') }})</label>
                    <input type="text" class="form-control form-control-sm mb-3" x-model="waiverForm.reference" maxlength="255" placeholder="{{ __('e.g. the other bill #60-38, a document number') }}">
                    <label class="form-label small fw-semibold mb-1">{{ __('Related documents') }} ({{ __('optional') }})</label>
                    <input type="file" class="form-control form-control-sm" x-ref="waiverFiles" multiple accept="image/*,application/pdf">
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="button" class="btn btn-info btn-sm" @click="submitWaiver()" :disabled="waiverSaving">
                        <span class="spinner-border spinner-border-sm me-1" x-show="waiverSaving"></span>{{ __('Send for approval') }}
                    </button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" :id="'addTransactionModal-' + productionId" tabindex="-1" x-ref="addModal">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title">Add Installment</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <form @submit.prevent="addTransaction(false)">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-2">
                                    <label class="form-label small">Type</label>
                                    <select class="form-select form-select-sm" x-model="newTransaction.type" required>
                                        <option value="installment">Installment (งวดงาน)</option>
                                        <option value="down_payment">Down Payment (มัดจำ)</option>
                                        <option value="full_payment">Full Payment (จ่ายเต็ม)</option>
                                        <option value="advance_payment">Advance Payment (เงินสำรองจ่าย)</option>
                                    </select>
                                </div>
                                <div class="mb-2" x-show="pricingMode === 'per_head'" x-cloak>
                                    <label class="form-label small fw-bold mb-1">{{ __('Collection Mode') }}</label>
                                    <div class="btn-group w-100" role="group">
                                        <input type="radio" class="btn-check" :name="'newTransactionCollectionMode-' + uid" :id="'newTxnCollectionModeLump-' + uid" value="lump_sum" x-model="newTransaction.payment_collection_mode">
                                        <label class="btn btn-outline-success btn-sm" :for="'newTxnCollectionModeLump-' + uid">{{ __('Lump Sum') }}</label>
                                        <input type="radio" class="btn-check" :name="'newTransactionCollectionMode-' + uid" :id="'newTxnCollectionModeIndividual-' + uid" value="per_employee" x-model="newTransaction.payment_collection_mode">
                                        <label class="btn btn-outline-success btn-sm" :for="'newTxnCollectionModeIndividual-' + uid">{{ __('Individual') }}</label>
                                    </div>
                                    <div class="form-text" style="font-size: 0.7rem;">{{ __('Individual: each employee pays their own share, tracked and receipted separately from the amount below.') }}</div>
                                    <div class="form-text" style="font-size: 0.7rem;">{{ __('You can change this until the first payment is collected. After that the bill stays collected this way.') }}</div>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small">Amount</label>
                                    <input type="number" step="0.01" class="form-control form-control-sm" x-model="newTransaction.amount" required>
                                    <div class="form-text small">Remaining: <span x-text="formatCurrency(remainingSchedule)"></span></div>
                                </div>
                                <div class="mb-2" x-show="pricingMode === 'fixed' && fixedItems.length > 0" x-cloak>
                                    <label class="form-label small fw-bold mb-1">{{ __('เลือกรายการราคารวมคงที่ที่จะใช้ในงวดนี้') }}</label>
                                    <div class="border rounded bg-light p-1" style="max-height: 160px; overflow-y: auto;">
                                        <template x-for="fItem in availableFixedItems" :key="fItem.id">
                                            <label class="d-flex align-items-center gap-2 py-1 px-2 bg-white rounded mb-1" style="font-size: 0.8rem; cursor: pointer;">
                                                <input type="checkbox" class="form-check-input mt-0" :checked="selectedFixedItemIds.includes(fItem.id)" @change="toggleFixedItemForNewTransaction(fItem)">
                                                <span class="flex-grow-1 text-truncate" x-text="fItem.description || '{{ __('ไม่มีหมายเหตุ') }}'"></span>
                                                <span class="fw-bold text-nowrap" x-text="formatCurrency(fItem.amount)"></span>
                                            </label>
                                        </template>
                                        <div class="text-center text-muted small fst-italic py-1" x-show="availableFixedItems.length === 0">
                                            {{ __('ไม่มีรายการเหลือ — ถูกใช้ไปในงวดงานอื่นหมดแล้ว') }}
                                        </div>
                                    </div>
                                    <div class="form-text" style="font-size: 0.7rem;">{{ __('เลือกได้หลายรายการ ยอดเงินด้านบนจะรวมให้อัตโนมัติ และแต่ละรายการจะแยกแสดงเป็นบรรทัดของตัวเองในใบแจ้งหนี้/ใบเสร็จ') }}</div>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small">Due Date</label>
                                    <input type="date" class="form-control form-control-sm" x-model="newTransaction.due_date">
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small">Notes</label>
                                    <textarea class="form-control form-control-sm" x-model="newTransaction.notes" rows="2"></textarea>
                                </div>
                                <div class="mb-2 border-top pt-2">
                                    <label class="form-label small fw-bold text-danger"><i class="bi bi-tag me-1"></i>{{ __('Discount / ส่วนลด') }}</label>
                                    <div class="input-group input-group-sm mb-1">
                                        <span class="input-group-text">฿</span>
                                        <input type="number" class="form-control" x-model="newTransaction.discount_amount" placeholder="0.00" step="0.01" min="0">
                                    </div>
                                    <input type="text" class="form-control form-control-sm" x-model="newTransaction.discount_description" placeholder="{{ __('รายละเอียดส่วนลด เช่น ลดราคาพิเศษ') }}">
                                </div>
                            </div>
                            <div class="col-md-6 border-start">
                                <label class="form-label small fw-bold mb-1">Select Employees</label>
                                <ul class="nav nav-pills nav-pills-sm custom-nav-pills mb-2" style="font-size: 0.75rem;">
                                    <li class="nav-item flex-fill text-center">
                                        <button class="nav-link w-100 py-0" :class="{ 'active': newTransactionEmployeeFilter === 'active' }" @click="newTransactionEmployeeFilter = 'active'" type="button">Active</button>
                                    </li>
                                    <li class="nav-item flex-fill text-center">
                                        <button class="nav-link w-100 py-0" :class="{ 'active': newTransactionEmployeeFilter === 'cancelled' }" @click="newTransactionEmployeeFilter = 'cancelled'" type="button">Cancelled</button>
                                    </li>
                                </ul>
                                <input type="text" class="form-control form-control-sm mb-2" placeholder="{{ __('Search by name, passport, work permit, ID no., RA no., reference no....') }}" x-model="newTransactionSearch">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div class="small text-muted" style="font-size: 0.75rem;">
                                        Selected: <span x-text="selectedTransactionItems.length"></span>
                                        <span x-show="pricingMode === 'per_head'">(Auto-calc active)</span>
                                    </div>
                                    <div class="btn-group btn-group-sm">
                                        <button type="button" class="btn btn-outline-secondary py-0" style="font-size: 0.7rem;" @click="selectAllAvailable()">All</button>
                                        <button type="button" class="btn btn-outline-secondary py-0" style="font-size: 0.7rem;" @click="deselectAllTransactionItems()">None</button>
                                    </div>
                                </div>
                                {{-- per-head (2026-11-30): the price of each employee is picked here — or later, in Payment History --}}
                                <div class="d-flex align-items-center gap-2 mb-2 flex-wrap" x-show="pricingMode === 'per_head' && pricingTiers.length > 0 && selectedTransactionItems.length > 0" x-cloak>
                                    <span class="small text-muted" style="font-size: 0.75rem;">{{ __('Price for everyone ticked') }}:</span>
                                    <select class="form-select form-select-sm w-auto" style="font-size: 0.75rem;" @change="if ($event.target.value !== '__') { setAllNewItemTiers($event.target.value); } $event.target.value = '__'">
                                        <option value="__">— {{ __('choose') }} —</option>
                                        <option value="">{{ __('No price yet') }}</option>
                                        <template x-for="t in pricingTiers" :key="'all-' + t.id"><option :value="t.id" x-text="tierLabel(t)"></option></template>
                                    </select>
                                    <span class="badge bg-warning-subtle text-warning-emphasis border" x-show="newUnpricedCount > 0" x-text="@js(__('No price yet: :n')).replace(':n', newUnpricedCount)"></span>
                                </div>
                                <div class="border rounded bg-light" style="max-height: max(250px, calc(100vh - 330px)); overflow-y: auto;">
                                    <div class="list-group list-group-flush">
                                        <!-- Available Items -->
                                        <template x-for="item in availableItems" :key="item.id">
                                            <label class="list-group-item py-1 px-2 d-flex gap-2 align-items-center bg-white flex-wrap" style="font-size: 0.8rem;">
                                                <input class="form-check-input mt-0" type="checkbox" :value="item.id" x-model="selectedTransactionItems" @change="recalcAmount()">
                                                <span class="badge bg-light text-dark border ms-auto" x-show="pricingMode !== 'per_head'" x-text="getItemPrice(item.id)" style="font-size: 0.65rem;"></span>
                                                {{-- the tier of this person (ticked only) — the one they were in before is chosen for them --}}
                                                <select class="form-select form-select-sm ms-auto order-last" style="width: auto; max-width: 100%; font-size: 0.72rem;"
                                                        x-show="pricingMode === 'per_head' && pricingTiers.length > 0 && selectedTransactionItems.some(v => v == item.id)" x-cloak
                                                        :class="newItemPrice(item.id) === null ? 'border-warning text-warning-emphasis' : ''"
                                                        @click.stop @change="setNewItemTier(item.id, $event.target.value)">
                                                    <option value="" :selected="newItemTier(item.id) === ''">{{ __('No price yet') }}</option>
                                                    <template x-for="t in pricingTiers" :key="'nt-' + item.id + '-' + t.id"><option :value="t.id" :selected="String(newItemTier(item.id)) === String(t.id)" x-text="tierLabel(t)"></option></template>
                                                </select>
                                                <div class="d-flex align-items-center gap-2 overflow-hidden w-100">
                                                    <img :src="item.photo || 'https://ui-avatars.com/api/?name=User&background=random'" class="rounded-circle flex-shrink-0" style="width: 24px; height: 24px; object-fit: cover;">
                                                    <div class="d-flex flex-column" style="line-height: 1.1; min-width: 0;">
                                                        <div class="fw-bold text-wrap">
                                                            <span x-text="item.name_en ? ((item.title_en ? item.title_en + ' ' : '') + item.name_en) : item.name"></span>
                                                            <template x-if="item.insurance_type && item.insurance_type !== '-' && item.insurance_type !== 'No' && item.insurance_type !== 'ไม่มี'">
                                                                <span class="badge rounded-pill ms-1" style="font-size: 0.6rem;"
                                                                    :class="{
                                                                        'bg-primary': item.insurance_type === 'ประกันสังคม',
                                                                        'bg-warning text-dark': item.insurance_type === 'ประกันเอกชน',
                                                                        'bg-success': item.insurance_type === 'ประกันโรงพยาบาล',
                                                                        'bg-secondary': item.insurance_type !== 'ประกันสังคม' && item.insurance_type !== 'ประกันเอกชน' && item.insurance_type !== 'ประกันโรงพยาบาล'
                                                                    }"
                                                                    x-text="item.insurance_type"></span>
                                                            </template>
                                                            <template x-if="!item.insurance_type || item.insurance_type === '-' || item.insurance_type === 'No' || item.insurance_type === 'ไม่มี'">
                                                                <span class="badge bg-secondary rounded-pill ms-1" style="font-size: 0.6rem;">None</span>
                                                            </template>
                                                            <!-- Passport Badge -->
                                                            <template x-if="item.passport && item.passport !== '-' && item.passport !== 'No' && item.passport !== 'ไม่มี'">
                                                                <span class="badge bg-info text-dark rounded-pill ms-1" style="font-size: 0.6rem;">{{ __('Passport') }}</span>
                                                            </template>
                                                            <template x-if="!item.passport || item.passport === '-' || item.passport === 'No' || item.passport === 'ไม่มี'">
                                                                <span class="badge bg-light text-dark border rounded-pill ms-1" style="font-size: 0.6rem;">{{ __('No Passport') }}</span>
                                                            </template>
                                                            <!-- Visa Badge -->
                                                            <template x-if="item.has_visa">
                                                                <span class="badge bg-success rounded-pill ms-1" style="font-size: 0.6rem;">{{ __('Visa') }}</span>
                                                            </template>
                                                            <template x-if="!item.has_visa">
                                                                <span class="badge bg-secondary rounded-pill ms-1" style="font-size: 0.6rem;">{{ __('Not Visa') }}</span>
                                                            </template>
                                                            <!-- Last Step Badge -->
                                                            <template x-if="item.last_step_name">
                                                                <span class="badge border border-primary text-primary rounded-pill ms-1" style="font-size: 0.6rem;" x-text="item.last_step_name"></span>
                                                            </template>
                                                        </div>
                                                        <div class="d-flex align-items-center gap-1 text-muted" style="font-size: 0.7rem;">
                                                             <span class="text-truncate" x-text="item.nationality"></span>
                                                             <template x-if="item.nationality === 'Myanmar' || item.nationality === 'เมียนมา' || item.nationality === 'พม่า'"><span style="font-size: 0.8rem;">🇲🇲</span></template>
                                                             <template x-if="item.nationality === 'Laos' || item.nationality === 'ลาว'"><span style="font-size: 0.8rem;">🇱🇦</span></template>
                                                             <template x-if="item.nationality === 'Cambodia' || item.nationality === 'กัมพูชา'"><span style="font-size: 0.8rem;">🇰🇭</span></template>
                                                        </div>
                                                    </div>
                                                </div>
                                            </label>
                                        </template>
                                        <div x-show="availableItems.length === 0" class="p-2 text-center text-muted small">
                                            {{ __('Everyone of this job card is already on an installment of this tab.') }}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="d-flex gap-2 mt-3">
                             <button type="button" class="btn btn-outline-secondary btn-sm flex-grow-1" @click="if($el.closest('form').reportValidity()) { addTransaction(true); }" :disabled="isSavingTransaction">Save & Close</button>
                             <button type="submit" class="btn btn-primary btn-sm flex-grow-1" :disabled="isSavingTransaction">Save & Add Another</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Update Payment Modal -->
    <div class="modal fade" :id="'updatePaymentModal-' + productionId" tabindex="-1" x-ref="payModal">
        <div class="modal-dialog modal-dialog-near-fullscreen modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title">Payment History & Details</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <!-- Left Column: Payments History -->
                        <div class="col-md-5">
                            <h6 class="fw-bold mb-3 border-bottom pb-2">Payments</h6>

                            <!-- Collection Mode — only offered for per-head pricing, since a
                                 lump-sum-priced bill has no per-person amount to collect against. -->
                            <div class="mb-3" x-show="pricingMode === 'per_head'" x-cloak>
                                <label class="form-label small fw-bold mb-1">{{ __('Collection Mode') }}</label>
                                <div class="btn-group w-100" role="group">
                                    <input type="radio" class="btn-check" :name="'collectionMode-' + uid" :id="'collectionModeLump-' + uid" value="lump_sum" x-model="editingTransaction.payment_collection_mode" :disabled="paymentCollectionModeLocked">
                                    <label class="btn btn-outline-success btn-sm" :for="'collectionModeLump-' + uid">{{ __('Lump Sum') }}</label>
                                    <input type="radio" class="btn-check" :name="'collectionMode-' + uid" :id="'collectionModeIndividual-' + uid" value="per_employee" x-model="editingTransaction.payment_collection_mode" :disabled="paymentCollectionModeLocked">
                                    <label class="btn btn-outline-success btn-sm" :for="'collectionModeIndividual-' + uid">{{ __('Individual') }}</label>
                                </div>
                                <div class="form-text" style="font-size: 0.7rem;" x-show="!paymentCollectionModeLocked">{{ __('Individual: each employee pays their own share, tracked and receipted separately from the amount below.') }}</div>
                                <div class="form-text" style="font-size: 0.7rem;" x-show="!paymentCollectionModeLocked">{{ __('You can change this until the first payment is collected. After that the bill stays collected this way.') }}</div>
                                <div class="form-text text-warning" style="font-size: 0.7rem;" x-show="paymentCollectionModeLocked" x-cloak>
                                    <i class="bi bi-lock-fill me-1"></i>{{ __('Locked — this bill already has payments recorded. Delete them first to switch collection mode.') }}
                                </div>
                            </div>

                            <!-- Lump Sum: the existing single-amount payment list + form, unchanged. -->
                            <div x-show="editingTransaction.payment_collection_mode !== 'per_employee'">
                            <!-- Payment List -->
                            <div class="list-group list-group-flush mb-3 border rounded shadow-sm" style="max-height: max(250px, calc(100vh - 640px)); overflow-y: auto;">
                                <template x-for="pay in editingTransaction.payments" :key="pay.id">
                                    <div class="list-group-item py-2 px-3">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <div class="fw-bold" :class="parseFloat(pay.amount) < 0 ? 'text-danger' : 'text-success'" x-text="formatCurrency(pay.amount)"></div>
                                            <div class="text-muted small" x-text="formatDate(pay.paid_at)"></div>
                                        </div>
                                        <div x-show="pay.kind" x-cloak><span class="badge bg-warning-subtle text-warning-emphasis mb-1" x-text="paymentKindLabel(pay)"></span></div>
                                        <div class="small text-muted mb-1 d-flex justify-content-between align-items-center">
                                            <span x-text="pay.bank_account ? pay.bank_account.bank_name : 'No Account'"></span>
                                            <div class="d-flex gap-1 align-items-center">
                                                <template x-if="pay.receipt_generated_at">
                                                    <span class="badge bg-success" style="font-size: 0.6rem;" title="Document Generated"><i class="bi bi-check-circle"></i> Generated</span>
                                                </template>
                                                <template x-if="!pay.receipt_generated_at && !pay.kind">
                                                    <span class="badge bg-secondary" style="font-size: 0.6rem;" title="Not Generated"><i class="bi bi-dash-circle"></i> Not Generated</span>
                                                </template>
                                                <a x-show="pay.slip_path" :href="'/storage/' + pay.slip_path" target="_blank" class="badge bg-success text-decoration-none" title="ดูไฟล์"><i class="bi bi-eye-fill"></i></a>
                                                <a x-show="pay.slip_path" href="#" @click.prevent="viewPDF('/storage/' + pay.slip_path, 'View Slip')" class="badge bg-danger text-decoration-none" title="PDF"><i class="bi bi-file-earmark-pdf-fill"></i></a>
                                            </div>
                                        </div>
                                        <div class="d-flex justify-content-between align-items-center mt-2">
                                            <div class="small fst-italic text-muted text-truncate" style="max-width: 40%;" x-text="pay.notes"></div>
                                            <div class="d-flex gap-1">
                                                <div class="btn-group" x-show="!pay.kind">
                                                    <button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" data-bs-auto-close="outside" data-bs-popper-config='{"strategy":"fixed"}' aria-expanded="false">
                                                        Doc
                                                    </button>
                                                    <ul class="dropdown-menu shadow" style="font-size: 0.8rem;">
                                                        <li class="px-2 pt-1 pb-2" @click.stop>
                                                            <label class="form-label small text-muted mb-1">{{ __('Document date') }}</label>
                                                            <input type="date" class="form-control form-control-sm" :max="todayYmd()" x-init="docDatePicker($el)" :value="paymentDocDate(pay)" @input="paymentDocDates[pay.id] = $event.target.value">
                                                            <div class="text-muted" style="font-size: 0.7rem;">{{ __('Defaults to the payment date') }}</div>
                                                        </li>
                                                        <li><hr class="dropdown-divider my-1"></li>
                                                        <li><a class="dropdown-item py-1" href="#" @click.prevent="generatePaymentDocument(pay.id, 'receipt'); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }"><i class="bi bi-receipt me-1"></i> Receipt</a></li>
                                                        <li><a class="dropdown-item py-1" href="#" @click.prevent="generatePaymentDocument(pay.id, 'tax_invoice'); if(typeof bootstrap !== 'undefined') { bootstrap.Dropdown.getOrCreateInstance($el.closest('.btn-group').querySelector('.dropdown-toggle')).hide(); }"><i class="bi bi-file-earmark-text me-1"></i> Tax Invoice</a></li>
                                                    </ul>
                                                </div>
                                                <div class="btn-group">
                                                    <button type="button" class="btn btn-sm btn-outline-primary py-0 px-1" @click="editPayment(pay)" x-show="!pay.kind">
                                                        <i class="bi bi-pencil"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" @click="deletePayment(pay.id)">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                                <div x-show="!editingTransaction.payments || editingTransaction.payments.length === 0" class="text-center text-muted p-3 small">
                                    No payments recorded yet.
                                </div>
                            </div>

                            <!-- Add New Payment Form -->
                            <div class="card shadow-sm border-success" :class="{'border-primary': editingPaymentId, 'border-success': !editingPaymentId}">
                                <div class="card-header text-white py-1 small fw-bold d-flex justify-content-between align-items-center" :class="{'bg-primary': editingPaymentId, 'bg-success': !editingPaymentId}">
                                    <span x-text="editingPaymentId ? 'Edit Payment' : 'Add Payment'"></span>
                                    <button type="button" class="btn-close btn-close-white" style="font-size: 0.5rem;" x-show="editingPaymentId" @click="cancelEditPayment()"></button>
                                </div>
                                <div class="card-body p-2">
                                    <div class="row g-2 mb-2">
                                        <div class="col-6">
                                            <label class="form-label small mb-0">Amount</label>
                                            <input type="number" step="0.01" class="form-control form-control-sm" x-model="newPayment.amount">
                                        </div>
                                        <div class="col-6">
                                            <label class="form-label small mb-0">Date</label>
                                            <input type="date" class="form-control form-control-sm" x-model="newPayment.paid_at">
                                        </div>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small mb-0">Account</label>
                                        <select class="form-select form-select-sm" x-model="newPayment.bank_account_id">
                                            <option value="">-- Select Account --</option>
                                            @foreach(\App\Models\BankAccount::where('is_active', true)->get() as $bank)
                                                <option value="{{ $bank->id }}">{{ $bank->bank_name }} {{ $bank->account_number ? '('.$bank->account_number.')' : '' }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small mb-0">Slip / หลักฐานการจ่ายเงิน</label>
                                        <div class="input-group input-group-sm">
                                            <input type="file" :id="'paymentSlipInput-' + uid" class="form-control form-control-sm" onchange="if(window.interceptFileSelect) window.interceptFileSelect(event)" @change="handlePaymentSlipSelect" accept="image/*,application/pdf" multiple>
                                            <button type="button" class="btn btn-outline-secondary" title="สแกน/ถ่ายรูป" @click="document.dispatchEvent(new CustomEvent('open-document-scanner', { detail: { inputId: 'paymentSlipInput-' + uid } }))">
                                                <i class="bi bi-camera"></i>
                                            </button>
                                        </div>
                                        {{-- x-show on a plain wrapper: Bootstrap's d-flex is !important and kept these visible --}}
                                        <div x-show="editingPaymentId && newPayment.slip_path && !paymentSlipFile"><div class="mt-1 d-flex gap-1">
                                            <a :href="'/storage/' + newPayment.slip_path" target="_blank" class="btn btn-success btn-sm py-0 px-2" title="ดูไฟล์">
                                                <i class="bi bi-eye-fill"></i> ดูไฟล์
                                            </a>
                                            <a href="#" @click.prevent="viewPDF('/storage/' + newPayment.slip_path, 'View Slip')" class="btn btn-danger btn-sm py-0 px-2" title="ดู PDF">
                                                <i class="bi bi-file-earmark-pdf-fill"></i> PDF
                                            </a>
                                        </div></div>
                                        <div x-show="paymentSlipFile" class="mt-1 small text-warning">
                                            <i class="bi bi-info-circle"></i> เลือกไฟล์ใหม่แล้ว
                                        </div>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label small mb-0">Notes</label>
                                        <input type="text" class="form-control form-control-sm" x-model="newPayment.notes">
                                    </div>
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-sm w-100" :class="editingPaymentId ? 'btn-primary' : 'btn-success'" @click="editingPaymentId ? updatePayment() : addPayment()" :disabled="isSavingPayment">
                                            <span x-show="isSavingPayment" class="spinner-border spinner-border-sm me-1"></span>
                                            <span x-text="editingPaymentId ? 'Save Changes' : 'Save Payment'"></span>
                                        </button>
                                        <button type="button" class="btn btn-secondary btn-sm w-50" x-show="editingPaymentId" @click="cancelEditPayment()">
                                            Cancel
                                        </button>
                                    </div>
                                </div>
                            </div>
                            </div>

                            <!-- Individual: per-employee collection. Each saved round is one Payment below,
                                 same as a lump-sum payment (documents, ledger, totals). -->
                            <div x-show="editingTransaction.payment_collection_mode === 'per_employee'" x-cloak>
                                <div class="ic-summary mb-3">
                                    <div class="d-flex justify-content-between align-items-baseline flex-wrap gap-1">
                                        <span class="small text-body-secondary">{{ __('Collected so far') }}</span>
                                        <span class="fw-bold fs-5 text-success" x-text="formatCurrency(individualCollectedTotal)"></span>
                                    </div>
                                    <div class="progress my-2" style="height: 6px;"><div class="progress-bar bg-success" :style="'width:' + individualProgress + '%'"></div></div>
                                    <div class="d-flex justify-content-between small text-body-secondary mb-3">
                                        <span><span x-text="individualPaidPeople"></span>/<span x-text="individualPeopleCount"></span> {{ __('people') }} {{ __('Fully Paid') }}</span>
                                        <span>{{ __('Remaining') }} <strong class="text-danger" x-text="formatCurrency(individualBillRemaining)"></strong></span>
                                    </div>
                                    <button type="button" class="btn btn-success w-100" @click="openIndividualCollectionModal()">
                                        <i class="bi bi-people-fill me-1"></i> {{ __('Open Individual Collection') }}
                                    </button>
                                </div>

                                <div class="fw-bold small mb-2"><i class="bi bi-receipt me-1"></i>{{ __('Payments (one total per round)') }}</div>
                                <div class="ic-rounds">
                                    <template x-for="pay in editingTransaction.payments" :key="pay.id">
                                        <div class="ic-round" :class="pay.receipt_generated_at ? 'is-locked' : ''">
                                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                                <span class="fw-bold fs-6" :class="parseFloat(pay.amount) < 0 ? 'text-danger' : 'text-success'" x-text="formatCurrency(pay.amount)"></span>
                                                <span class="badge bg-warning-subtle text-warning-emphasis" x-show="pay.kind" x-text="paymentKindLabel(pay)"></span>
                                                <span class="small text-body-secondary" x-text="formatDate(pay.paid_at)"></span>
                                                <span class="small text-body-secondary text-truncate" x-text="pay.bank_account ? pay.bank_account.bank_name : '{{ __('No account') }}'"></span>
                                                <span class="ms-auto ic-lock" x-show="pay.receipt_generated_at"><i class="bi bi-lock-fill me-1"></i>{{ __('Document issued — cannot be changed') }}</span>
                                                <span class="ms-auto ic-open" x-show="!pay.receipt_generated_at && !pay.kind">{{ __('No document yet') }}</span>
                                            </div>
                                            <div class="small fst-italic text-body-secondary text-truncate" x-show="pay.notes" x-text="pay.notes"></div>
                                            <div class="d-flex align-items-center gap-1 mt-2 flex-wrap">
                                                <button type="button" class="btn btn-sm btn-light border py-0 px-2" @click="expandedRoundId = expandedRoundId === pay.id ? null : pay.id">
                                                    <i class="bi" :class="expandedRoundId === pay.id ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
                                                    <span x-text="roundEntries(pay.id).length"></span> {{ __('people') }}
                                                </button>
                                                <div class="ms-auto d-flex gap-1">
                                                    
                                                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" x-show="!pay.receipt_generated_at" @click="deletePayment(pay.id)" title="{{ __('Delete') }}"><i class="bi bi-trash"></i></button>
                                                </div>
                                            </div>
                                            <div class="ic-docs" x-show="!pay.kind">
                                                <div class="ic-doc-date">
                                                    <label class="form-label">{{ __('Document date') }}</label>
                                                    <input type="date" class="form-control form-control-sm" :max="todayYmd()" x-init="docDatePicker($el)" :value="paymentDocDate(pay)" @input="paymentDocDates[pay.id] = $event.target.value">
                                                </div>
                                                <button type="button" class="btn btn-sm btn-outline-primary" @click="generatePaymentDocument(pay.id, 'receipt')"><i class="bi bi-receipt me-1"></i>{{ __('Receipt') }}</button>
                                                <button type="button" class="btn btn-sm btn-outline-primary" @click="generatePaymentDocument(pay.id, 'tax_invoice')"><i class="bi bi-file-earmark-text me-1"></i>{{ __('Tax Invoice') }}</button>
                                            </div>
                                            <div class="ic-round-people" x-show="expandedRoundId === pay.id" x-cloak>
                                                <template x-for="entry in roundEntries(pay.id)" :key="entry.id">
                                                    <div class="ic-entry">
                                                        <span class="text-truncate flex-grow-1" x-text="entryPersonName(entry)"></span>
                                                        <span class="text-body-secondary text-truncate ic-entry-note" x-show="entry.notes" x-text="entry.notes"></span>
                                                        <span class="fw-bold" :class="parseFloat(entry.amount) < 0 ? 'text-danger' : 'text-success'" x-text="formatCurrency(entry.amount)"></span>
                                                        <span class="ic-actions" x-show="!pay.receipt_generated_at && !pay.kind">
                                                            <button type="button" class="btn btn-sm btn-outline-primary py-0 px-1" @click="openEntryEdit(entry)" title="{{ __('Edit') }}"><i class="bi bi-pencil"></i></button>
                                                            <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" @click="deleteItemPaymentEntry(entry)" title="{{ __('Delete') }}"><i class="bi bi-trash"></i></button>
                                                        </span>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>
                                    </template>
                                    <div class="text-center text-body-secondary small py-3" x-show="!editingTransaction.payments || editingTransaction.payments.length === 0">
                                        {{ __('No payments yet — press the button above to collect.') }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Right Column: Transaction Options & Items -->
                        <div class="col-md-7 border-start ps-3">
                            <form @submit.prevent="updateTransaction" :id="'updateTransactionForm-' + productionId">
                                <h6 class="fw-bold mb-3 border-bottom pb-2">Transaction Options</h6>

                                <!-- Summary Display -->
                                <div class="d-flex justify-content-between small mb-3 bg-light p-2 rounded border flex-wrap gap-1">
                                    <div><span class="text-muted">Total:</span> <span class="fw-bold" x-text="formatCurrency(editingTransaction.amount)"></span>
                                        <span class="text-muted" x-show="editExtraTotal > 0" x-cloak>(<span x-text="formatCurrency((parseFloat(editingTransaction.amount) || 0) - editExtraTotal)"></span> + {{ __('Additional charges') }} <span x-text="formatCurrency(editExtraTotal)"></span>)</span>
                                    </div>
                                    <div x-show="editingTransaction.discount_amount > 0"><span class="text-muted">Discount:</span> <span class="fw-bold text-warning" x-text="'-' + formatCurrency(editingTransaction.discount_amount)"></span></div>
                                    <div><span class="text-muted">Paid:</span> <span class="fw-bold text-success" x-text="formatCurrency(editingTransaction.paid_amount || 0)"></span></div>
                                    <div><span class="text-muted">Remaining:</span> <span class="fw-bold text-danger" x-text="formatCurrency(Math.max(0, editingTransaction.amount - (parseFloat(editingTransaction.discount_amount) || 0) - (editingTransaction.paid_amount || 0)))"></span></div>
                                    <div class="w-100" x-show="billExpense(editingTransaction).total > 0" x-cloak>
                                        <span class="text-muted"><i class="bi bi-receipt-cutoff me-1 text-warning"></i>{{ __('Work expenses of these employees') }}:</span>
                                        <span class="fw-bold text-warning-emphasis" x-text="formatCurrency(billExpense(editingTransaction).total)"></span>
                                        <span class="text-muted">(<span x-text="billExpense(editingTransaction).people"></span>/<span x-text="billExpense(editingTransaction).heads"></span> {{ __('people') }} · {{ __('per head') }} <span x-text="formatCurrency(billExpense(editingTransaction).perHead)"></span>)</span>
                                        <span class="text-muted small">— {{ __("click an employee's expense amount below for the details") }}</span>
                                    </div>
                                </div>
                                {{-- a price lowered below what was already received: asked on Update (2026-11-21) --}}
                                <div class="alert alert-warning py-1 px-2 small mb-3" x-show="editOverpaidBy > 0" x-cloak>
                                    <i class="bi bi-exclamation-triangle me-1"></i>{{ __('Received more than the new total by') }} <strong x-text="formatCurrency(editOverpaidBy)"></strong> — {{ __('when you press Update you choose to keep it as income, refund it, or use it for another bill.') }}
                                </div>

                                <!-- Read-only breakdown of fixed-total items used to build this installment -->
                                <div class="mb-3" x-show="Array.isArray(editingTransaction.line_items) && editingTransaction.line_items.length > 0" x-cloak>
                                    <label class="form-label small text-muted mb-1">{{ __('รายการที่ใช้ประกอบงวดนี้') }}</label>
                                    <div class="border rounded p-2 bg-light small">
                                        <template x-for="(li, liIndex) in (editingTransaction.line_items || [])" :key="liIndex">
                                            <div class="d-flex justify-content-between">
                                                <span x-text="li.description || '{{ __('ไม่มีหมายเหตุ') }}'"></span>
                                                <span class="fw-bold" x-text="formatCurrency(li.amount)"></span>
                                            </div>
                                        </template>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-6 mb-2">
                                        <label class="form-label small">Status Override</label>
                                        <select class="form-select form-select-sm" x-model="editingTransaction.status">
                                            <option value="pending">Pending</option>
                                            <option value="partial">Partial</option>
                                            <option value="paid">Paid</option>
                                        </select>
                                    </div>
                                    <div class="col-6 mb-2">
                                        <label class="form-label small">Receive to Account (Legacy)</label>
                                        <select class="form-select form-select-sm" x-model="editingTransaction.bank_account_id" disabled title="Please update account via the Payments tab below.">
                                            <option value="">-- Legacy Field --</option>
                                            @foreach(\App\Models\BankAccount::where('is_active', true)->get() as $bank)
                                                <option value="{{ $bank->id }}">{{ $bank->bank_name }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>

                                <div class="mb-2" x-show="editingTransaction.type !== 'advance_payment' && editingTransaction.type !== 'advance_receipt'">
                                    <label class="form-label small">WHT (หัก ณ ที่จ่าย <span x-text="(editingTransaction.tax_wht_rate === '' || editingTransaction.tax_wht_rate == null) ? 3 : parseFloat(editingTransaction.tax_wht_rate)"></span>%)</label>{{-- the rate of this installment (2026-11-30) --}}
                                    <select class="form-select form-select-sm mb-1" x-model="editingTransaction.wht_status">
                                        <option value="not_required">Not Required</option>
                                        <option value="pending">Pending</option>
                                        <option value="received">Received</option>
                                    </select>
                                    <input type="number" step="0.01" class="form-control form-control-sm mt-1" x-model="editingTransaction.withholding_tax_amount" placeholder="WHT Amount" x-show="editingTransaction.wht_status !== 'not_required'">

                                    <!-- WHT Upload Area -->
                                    <div class="mt-2" x-show="editingTransaction.wht_status !== 'not_required'">
                                        <label class="form-label small text-muted">WHT Document (50 ทวิ)</label>
                                        <input type="file" class="d-none" :id="'whtInput-' + editingTransaction.id" @change="handleWhtFileSelect" accept=".pdf,image/*">
                                        <div class="btn-group w-100">
                                            <button type="button" class="btn btn-outline-secondary btn-sm" @click="document.getElementById('whtInput-' + editingTransaction.id).click()">
                                                <i class="bi bi-file-earmark-text me-1"></i> <span x-text="editingTransaction.wht_file ? 'Change WHT File' : 'Upload WHT'"></span>
                                            </button>
                                            <a x-show="editingTransaction.wht_document_path && !editingTransaction.wht_file" :href="'/storage/' + editingTransaction.wht_document_path" target="_blank" class="btn btn-outline-info btn-sm">
                                                <i class="bi bi-eye"></i>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                                {{-- this installment's own tax (2026-11-30): for the documents made from it
                                     (its invoice / tax invoice / receipts) — the amounts it collects don't change --}}
                                <div class="card border-info-subtle mb-2">
                                    <div class="card-header py-1 px-2 bg-info-subtle bg-opacity-50 d-flex align-items-center gap-2">
                                        <label class="form-label small mb-0 fw-bold text-info-emphasis"><i class="bi bi-percent me-1"></i>{{ __('Tax of this installment') }}</label>
                                        <span class="small text-muted ms-auto" style="font-size: .7rem;">{{ __('For the documents of this installment') }}</span>
                                    </div>
                                    <div class="card-body p-2">
                                        <div class="d-flex flex-wrap align-items-center gap-3 mb-1">
                                            <div class="form-check form-switch mb-0">
                                                <input class="form-check-input" type="checkbox" role="switch" :id="'txVat-' + productionId" x-model="editingTransaction.tax_vat_enabled">
                                                <label class="form-check-label small" :for="'txVat-' + productionId">{{ __('VAT') }}</label>
                                            </div>
                                            <div class="input-group input-group-sm" style="width: 110px;" x-show="editingTransaction.tax_vat_enabled">
                                                <input type="number" step="0.01" min="0" max="100" class="form-control" x-model="editingTransaction.tax_vat_rate">
                                                <span class="input-group-text">%</span>
                                            </div>
                                            <div class="form-check form-switch mb-0" x-show="editingTransaction.tax_vat_enabled">
                                                <input class="form-check-input" type="checkbox" role="switch" :id="'txVatInc-' + productionId" x-model="editingTransaction.tax_vat_included">
                                                <label class="form-check-label small" :for="'txVatInc-' + productionId">{{ __('Price includes VAT') }}</label>
                                            </div>
                                        </div>
                                        <div class="d-flex flex-wrap align-items-center gap-3">
                                            <div class="form-check form-switch mb-0">
                                                <input class="form-check-input" type="checkbox" role="switch" :id="'txWht-' + productionId" x-model="editingTransaction.tax_wht_enabled">
                                                <label class="form-check-label small" :for="'txWht-' + productionId">{{ __('Withholding tax (WHT)') }}</label>
                                            </div>
                                            <div class="input-group input-group-sm" style="width: 110px;" x-show="editingTransaction.tax_wht_enabled">
                                                <input type="number" step="0.01" min="0" max="100" class="form-control" x-model="editingTransaction.tax_wht_rate">
                                                <span class="input-group-text">%</span>
                                            </div>
                                        </div>
                                        <div class="small text-muted mt-1 border-top pt-1" style="font-size: .72rem;">
                                            {{ __('On its documents') }}:
                                            <span x-text="@js(__('before VAT')) + ' ' + formatCurrency(editTaxPreview.base)"></span>
                                            <span x-show="editTaxPreview.vat > 0"> · VAT <span x-text="formatCurrency(editTaxPreview.vat)"></span></span>
                                            · {{ __('Total') }} <strong x-text="formatCurrency(editTaxPreview.total)"></strong>
                                            <span x-show="editTaxPreview.wht > 0"> · WHT <span x-text="formatCurrency(editTaxPreview.wht)"></span> · {{ __('Net') }} <strong x-text="formatCurrency(editTaxPreview.net)"></strong></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small">Notes</label>
                                    <textarea class="form-control form-control-sm" x-model="editingTransaction.notes" rows="2"></textarea>
                                </div>

                                <!-- Discount / ส่วนลด -->
                                <div class="card border-warning mb-2">
                                    <div class="card-header py-1 px-2 bg-warning bg-opacity-10">
                                        <label class="form-label small mb-0 text-warning fw-bold"><i class="bi bi-tag-fill me-1"></i>Discount / ส่วนลด</label>
                                    </div>
                                    <div class="card-body p-2">
                                        <div class="row g-2">
                                            <div class="col-5">
                                                <div class="input-group input-group-sm">
                                                    <span class="input-group-text">฿</span>
                                                    <input type="number" step="0.01" min="0" class="form-control form-control-sm" x-model="editingTransaction.discount_amount" placeholder="0.00">
                                                </div>
                                            </div>
                                            <div class="col-7">
                                                <input type="text" class="form-control form-control-sm" x-model="editingTransaction.discount_description" placeholder="รายละเอียดส่วนลด">
                                            </div>
                                        </div>
                                        <div class="small text-muted mt-1" x-show="editingTransaction.discount_amount > 0">
                                            ยอดหลังหักส่วนลด: <span class="fw-bold text-success" x-text="formatCurrency(editingTransaction.amount - (parseFloat(editingTransaction.discount_amount) || 0))"></span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Additional Charge / ค่าใช้จ่ายเพิ่มเติม — adds straight onto this bill's
                                     Amount + Notes so it shows correctly in every total and on the printed document
                                     without needing a separate bill. -->
                                <div class="card border-info mb-2">
                                    <div class="card-header py-1 px-2 bg-info bg-opacity-10">
                                        <label class="form-label small mb-0 text-info fw-bold"><i class="bi bi-plus-circle-fill me-1"></i>{{ __('ค่าใช้จ่ายเพิ่มเติม') }}</label>
                                    </div>
                                    <div class="card-body p-2">
                                        <div class="row g-2">
                                            <div class="col-5">
                                                <div class="input-group input-group-sm">
                                                    <span class="input-group-text">฿</span>
                                                    <input type="number" step="0.01" min="0" class="form-control form-control-sm" x-model="newExtraCharge.amount" placeholder="0.00">
                                                </div>
                                            </div>
                                            <div class="col-7">
                                                <input type="text" class="form-control form-control-sm" x-model="newExtraCharge.description" placeholder="{{ __('เหตุผล เช่น ค่าอาหารกลางวัน') }}">
                                            </div>
                                        </div>
                                        <button type="button" class="btn btn-sm btn-outline-info w-100 mt-2" @click="addExtraCharge()">
                                            <i class="bi bi-plus-lg me-1"></i>{{ __('เพิ่มเข้าบิลนี้') }}
                                        </button>
                                        <div class="form-text" style="font-size: 0.7rem;">{{ __('Each one is its own line on this bill, the printed bill and individual collection — press Update below to save.') }}</div>
                                        {{-- this bill's additional charges, one line each (2026-11-20) --}}
                                        <div class="mt-2" x-show="editExtraCharges.length > 0" x-cloak>
                                            <template x-for="c in editExtraCharges" :key="c.id">
                                                <div class="d-flex align-items-center gap-2 border rounded bg-white px-2 py-1 mb-1 small">
                                                    <i class="bi bi-plus-circle text-info"></i>
                                                    <span class="flex-grow-1 text-truncate" x-text="c.description"></span>
                                                    <span class="badge bg-warning-subtle text-warning-emphasis" x-show="c.kind === 'overpayment'">{{ __('Kept as income') }}</span>
                                                    <span class="fw-bold" x-text="formatCurrency(c.amount)"></span>
                                                    <span class="badge bg-success-subtle text-success-emphasis" x-show="extraChargeCollected(c.id) > 0" x-text="'{{ __('Received') }} ' + formatCurrency(extraChargeCollected(c.id))"></span>
                                                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" @click="removeExtraCharge(c)" :disabled="extraChargeCollected(c.id) > 0"
                                                        :title="extraChargeCollected(c.id) > 0 ? '{{ __('Money was already received for this additional charge — delete that payment first.') }}' : '{{ __('Remove') }}'"><i class="bi bi-x-lg"></i></button>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </div>

                                <div class="mb-2">
                                    <label class="form-label small">Proof of Payment / Slip</label>
                                    <!-- Hidden Input -->
                                    <input type="file" class="d-none" :id="'slipInput-' + editingTransaction.id" @change="handleFileSelect" multiple onchange="if(window.interceptFileSelect) window.interceptFileSelect(event)">

                                    <div class="d-flex flex-column gap-2 mt-1">
                                        <div class="btn-group w-100">
                                            <!-- Scan/Edit -->
                                            <button type="button" class="btn btn-outline-primary btn-sm"
                                                    @click="$dispatch('open-document-scanner', {
                                                        inputId: 'slipInput-' + editingTransaction.id,
                                                        initialUrl: editingTransaction.slip_path ? '/storage/' + editingTransaction.slip_path : null
                                                    })">
                                                <i class="bi" :class="editingTransaction.slip_path ? 'bi-pencil-square' : 'bi-camera-fill'"></i>
                                                <span x-text="editingTransaction.slip_path ? 'Edit / Scan' : 'Scan Document'"></span>
                                            </button>

                                            <!-- View -->
                                            <template x-if="editingTransaction.slip_path">
                                                <a href="#" @click.prevent="viewPDF('/storage/' + editingTransaction.slip_path, 'View Slip')" class="btn btn-outline-secondary btn-sm" title="View">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                            </template>

                                            <!-- Download -->
                                            <template x-if="editingTransaction.slip_path">
                                                <a :href="'/storage/' + editingTransaction.slip_path" download class="btn btn-outline-secondary btn-sm" title="Download">
                                                    <i class="bi bi-download"></i>
                                                </a>
                                            </template>
                                        </div>

                                        <!-- Selected File Name -->
                                        <div x-show="selectedFile" class="small text-success">
                                            <i class="bi bi-check-circle-fill me-1"></i>
                                            <span x-text="selectedFile ? selectedFile.name : ''"></span>
                                        </div>
                                    </div>
                                </div>
                             </div>
                             <div class="col-md-6 border-start">
                                <div class="d-flex align-items-center justify-content-between mb-1">
                                    <label class="form-label small fw-bold mb-0">Edit Employees</label>
                                    <button type="button" class="btn btn-sm py-0" :class="editAddOpen ? 'btn-primary' : 'btn-outline-primary'" @click="editAddOpen = !editAddOpen; editAddSearch = ''" style="font-size: 0.75rem;">
                                        <i class="bi me-1" :class="editAddOpen ? 'bi-x-lg' : 'bi-person-plus'"></i><span x-text="editAddOpen ? '{{ __('Close') }}' : '{{ __('Add employees') }}'"></span>
                                    </button>
                                </div>
                                {{-- "+ Add employees": priced employees not on any bill of this tab yet (2026-11-20) --}}
                                <div class="border border-primary-subtle rounded p-2 mb-2 bg-primary-subtle bg-opacity-25" x-show="editAddOpen" x-cloak>
                                    <div class="small text-muted mb-1" style="font-size: 0.72rem;">{{ __('Employees of this job card not on any installment of this tab yet — press + to put them on this bill, then pick their price.') }}</div>
                                    <input type="text" class="form-control form-control-sm mb-1" placeholder="{{ __('Search by name, passport, work permit, ID no., RA no., reference no....') }}" x-model="editAddSearch">
                                    <div style="max-height: 220px; overflow-y: auto;">
                                        <template x-for="item in editAddableItems" :key="'add-' + item.id">
                                            <div class="d-flex align-items-center gap-2 bg-white border rounded px-2 py-1 mb-1" style="font-size: 0.8rem;">
                                                <img :src="item.photo || 'https://ui-avatars.com/api/?name=User&background=random'" class="rounded-circle flex-shrink-0" style="width: 22px; height: 22px; object-fit: cover;">
                                                <span class="fw-bold text-truncate flex-grow-1" x-text="item.name_en ? ((item.title_en ? item.title_en + ' ' : '') + item.name_en) : item.name"></span>
                                                <span x-show="item.cancelled" class="badge bg-secondary flex-shrink-0" style="font-size: 0.6em;" title="{{ __('Cancelled after being priced — stays on its bill') }}"><i class="bi bi-x-circle me-1"></i>{{ __('Cancelled') }}</span>
                                                <span x-show="item.deleted" class="badge bg-danger flex-shrink-0" style="font-size: 0.6em;" title="{{ __('Deleted (in the trash) after being billed — stays on its bill') }}"><i class="bi bi-trash3 me-1"></i>{{ __('Deleted') }}</span>
                                                <span class="badge bg-light text-dark border" x-show="pricingMode === 'per_head' && getTierForItem(item.id)" x-text="formatCurrency(getItemPrice(item.id))"></span>
                                                <button type="button" class="btn btn-sm btn-success py-0 px-2" @click="addEmployeeToBill(item.id)" title="{{ __('Add to this bill') }}"><i class="bi bi-plus-lg"></i></button>
                                            </div>
                                        </template>
                                        <div class="text-center text-muted small py-2" x-show="editAddableItems.length === 0">{{ __('Everyone of this job card is already on an installment of this tab.') }}</div>
                                    </div>
                                </div>
                                <ul class="nav nav-pills nav-pills-sm custom-nav-pills mb-2" style="font-size: 0.75rem;">
                                    <li class="nav-item flex-fill text-center">
                                        <button class="nav-link w-100 py-0" :class="{ 'active': editTransactionEmployeeFilter === 'active' }" @click="editTransactionEmployeeFilter = 'active'" type="button">Active</button>
                                    </li>
                                    <li class="nav-item flex-fill text-center">
                                        <button class="nav-link w-100 py-0" :class="{ 'active': editTransactionEmployeeFilter === 'cancelled' }" @click="editTransactionEmployeeFilter = 'cancelled'" type="button">Cancelled</button>
                                    </li>
                                </ul>
                                <input type="text" class="form-control form-control-sm mb-2" placeholder="{{ __('Search by name, passport, work permit, ID no., RA no., reference no....') }}" x-model="editTransactionSearch">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <div class="small text-muted" style="font-size: 0.75rem;">
                                        Selected: <span x-text="selectedTransactionItems.length"></span>
                                        <span x-show="pricingMode === 'per_head'">(Auto-calc active)</span>
                                    </div>
                                    <div class="btn-group btn-group-sm">
                                        <button type="button" class="btn btn-outline-secondary py-0" style="font-size: 0.7rem;" @click="selectedTransactionItems = [...new Set([...selectedTransactionItems, ...editModalItems.map(i => i.id)])]; recalcEditAmount()">All</button>
                                        <button type="button" class="btn btn-outline-secondary py-0" style="font-size: 0.7rem;" @click="selectedTransactionItems = selectedTransactionItems.filter(v => itemHasCollected(v)); recalcEditAmount()">None</button>
                                    </div>
                                </div>
                                <div class="border rounded bg-light" style="max-height: max(250px, calc(100vh - 330px)); overflow-y: auto;">
                                    <div class="list-group list-group-flush">
                                        <!-- Show ALL items for edit (Available + Currently Attached) -->
                                        <template x-for="item in editModalItems" :key="item.id">
                                            <label class="list-group-item py-1 px-2 d-flex gap-2 align-items-center flex-wrap" style="font-size: 0.8rem;"
                                                   :class="isLeavingBill(item) ? 'bg-danger-subtle' : (item.attached ? 'bg-white' : 'bg-success-subtle')">
                                                {{-- someone already paid for on this bill can't be ticked off (2026-11-20) --}}
                                                <input class="form-check-input mt-0" type="checkbox" :value="item.id" x-model="selectedTransactionItems" @change="recalcEditAmount()"
                                                       :disabled="item.attached && itemHasCollected(item.id) && selectedTransactionItems.some(v => v == item.id)"
                                                       :title="itemHasCollected(item.id) ? '{{ __('Money was already received for this person on this bill — delete those payments first.') }}' : ''">
                                                <span class="badge border ms-auto" style="font-size: 0.65rem;"
                                                      :class="pricingMode === 'per_head' && !editItemPriced(item.id) ? 'bg-warning text-dark' : 'bg-light text-dark'"
                                                      x-text="pricingMode === 'per_head' && !editItemPriced(item.id) ? @js(__('No price yet')) : formatCurrency(editItemPrice(item.id))"></span>
                                                <div class="d-flex align-items-center gap-2 overflow-hidden w-100">
                                                    <img :src="item.photo || 'https://ui-avatars.com/api/?name=User&background=random'" class="rounded-circle flex-shrink-0" style="width: 24px; height: 24px; object-fit: cover;">
                                                    <div class="d-flex flex-column" style="line-height: 1.1; min-width: 0;">
                                                        <div class="fw-bold text-wrap">
                                                            <span x-text="item.name_en ? ((item.title_en ? item.title_en + ' ' : '') + item.name_en) : item.name"></span>
                                                            <template x-if="item.insurance_type && item.insurance_type !== '-' && item.insurance_type !== 'No' && item.insurance_type !== 'ไม่มี'">
                                                                <span class="badge rounded-pill ms-1" style="font-size: 0.6rem;"
                                                                    :class="{
                                                                        'bg-primary': item.insurance_type === 'ประกันสังคม',
                                                                        'bg-warning text-dark': item.insurance_type === 'ประกันเอกชน',
                                                                        'bg-success': item.insurance_type === 'ประกันโรงพยาบาล',
                                                                        'bg-secondary': item.insurance_type !== 'ประกันสังคม' && item.insurance_type !== 'ประกันเอกชน' && item.insurance_type !== 'ประกันโรงพยาบาล'
                                                                    }"
                                                                    x-text="item.insurance_type"></span>
                                                            </template>
                                                            <template x-if="!item.insurance_type || item.insurance_type === '-' || item.insurance_type === 'No' || item.insurance_type === 'ไม่มี'">
                                                                <span class="badge bg-secondary rounded-pill ms-1" style="font-size: 0.6rem;">None</span>
                                                            </template>
                                                            <!-- Passport Badge -->
                                                            <template x-if="item.passport && item.passport !== '-' && item.passport !== 'No' && item.passport !== 'ไม่มี'">
                                                                <span class="badge bg-info text-dark rounded-pill ms-1" style="font-size: 0.6rem;">{{ __('Passport') }}</span>
                                                            </template>
                                                            <template x-if="!item.passport || item.passport === '-' || item.passport === 'No' || item.passport === 'ไม่มี'">
                                                                <span class="badge bg-light text-dark border rounded-pill ms-1" style="font-size: 0.6rem;">{{ __('No Passport') }}</span>
                                                            </template>
                                                            <!-- Visa Badge -->
                                                            <template x-if="item.has_visa">
                                                                <span class="badge bg-success rounded-pill ms-1" style="font-size: 0.6rem;">{{ __('Visa') }}</span>
                                                            </template>
                                                            <template x-if="!item.has_visa">
                                                                <span class="badge bg-secondary rounded-pill ms-1" style="font-size: 0.6rem;">{{ __('Not Visa') }}</span>
                                                            </template>
                                                            <!-- Last Step Badge -->
                                                            <template x-if="item.last_step_name">
                                                                <span class="badge border border-primary text-primary rounded-pill ms-1" style="font-size: 0.6rem;" x-text="item.last_step_name"></span>
                                                            </template>
                                                        </div>
                                                        <div class="d-flex align-items-center gap-1 text-muted" style="font-size: 0.7rem;">
                                                             <span class="text-truncate" x-text="item.nationality"></span>
                                                             <template x-if="item.nationality === 'Myanmar' || item.nationality === 'เมียนมา' || item.nationality === 'พม่า'"><span style="font-size: 0.8rem;">🇲🇲</span></template>
                                                             <template x-if="item.nationality === 'Laos' || item.nationality === 'ลาว'"><span style="font-size: 0.8rem;">🇱🇦</span></template>
                                                             <template x-if="item.nationality === 'Cambodia' || item.nationality === 'กัมพูชา'"><span style="font-size: 0.8rem;">🇰🇭</span></template>
                                                        </div>
                                                    </div>
                                                </div>
                                                <span x-show="isItemAttached(item.id) && !isLeavingBill(item)" class="badge bg-success ms-auto flex-shrink-0" style="font-size: 0.6em;">Linked</span>
                                                <span x-show="!item.attached" class="badge bg-primary ms-auto flex-shrink-0" style="font-size: 0.6em;">{{ __('New') }}</span>
                                                <span x-show="item.cancelled" class="badge bg-secondary flex-shrink-0" style="font-size: 0.6em;" title="{{ __('Cancelled after being priced — stays on its bill') }}"><i class="bi bi-x-circle me-1"></i>{{ __('Cancelled') }}</span>
                                                <span x-show="item.deleted" class="badge bg-danger flex-shrink-0" style="font-size: 0.6em;" title="{{ __('Deleted (in the trash) after being billed — stays on its bill') }}"><i class="bi bi-trash3 me-1"></i>{{ __('Deleted') }}</span>
                                                <span x-show="editTierOverrides[item.id] && !isLeavingBill(item)" class="badge bg-warning text-dark flex-shrink-0" style="font-size: 0.6em;" x-text="'{{ __('New price') }} ' + formatCurrency(editItemPrice(item.id))"></span>
                                                <span x-show="itemHasCollected(item.id)" class="badge bg-success-subtle text-success-emphasis flex-shrink-0" style="font-size: 0.6em;" x-text="'{{ __('Received') }} ' + formatCurrency(itemCollectedAmount(item.id))"></span>
                                                <button type="button" x-show="itemExpense(item.id)" class="badge border-0 bg-warning-subtle text-warning-emphasis flex-shrink-0" style="font-size: 0.6em;" @click.prevent.stop="openItemExpense(item.id)"
                                                        :title="@js(__('Work expenses — click for the details'))">
                                                    <i class="bi bi-receipt-cutoff me-1"></i><span x-text="'{{ __('Expenses') }} ' + formatCurrency(itemExpense(item.id) ? itemExpense(item.id).total : 0)"></span>
                                                    <span x-show="itemExpense(item.id) && itemExpense(item.id).grp" class="ms-1">· {{ __('Group') }}</span>
                                                </button>
                                                {{-- the price can change even after money was received (2026-11-21) --}}
                                                <button type="button" class="btn btn-sm btn-outline-primary py-0 px-1 flex-shrink-0" style="font-size: 0.65rem;"
                                                        x-show="pricingMode === 'per_head' && pricingTiers.length > 0 && !isLeavingBill(item) && selectedTransactionItems.some(v => v == item.id)"
                                                        @click.prevent="chooseTierForItem(item)" title="{{ __('Change price tier') }}">
                                                    <i class="bi bi-pencil-square me-1"></i><span x-text="editItemPriced(item.id) ? @js(__('Change price')) : @js(__('Set price'))"></span>
                                                </button>
                                                {{-- ticked off: leaves this bill on Update — or pick another price tier and keep them on it --}}
                                                {{-- x-show on a plain wrapper: Bootstrap's d-flex is !important and would keep it visible --}}
                                                <div class="w-100" x-show="isLeavingBill(item)" x-cloak>
                                                    <div class="d-flex align-items-center gap-2 flex-wrap ps-4">
                                                        <span class="small text-danger"><i class="bi bi-box-arrow-right me-1"></i>{{ __('Leaves this installment when you press Update — back to "not billed yet"') }}</span>
                                                        <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 ms-auto" x-show="pricingMode === 'per_head' && pricingTiers.length > 0" @click.prevent="chooseTierForItem(item)" style="font-size: 0.72rem;">
                                                            <i class="bi bi-pencil-square me-1"></i>{{ __('Change price tier') }}
                                                        </button>
                                                    </div>
                                                </div>
                                            </label>
                                        </template>
                                    </div>
                                </div>
                             </div>
                        </div>
                        <button type="submit" :form="'updateTransactionForm-' + productionId" class="btn btn-success btn-sm w-100 mt-3">Update</button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="d-none" x-ref="ftText" data-text="{{ json_encode([
        'pickTierTitle' => __('Pick the price tier for this employee'),
        'pickTierOk' => __('Use this price'),
        'noPriceYet' => __('No price yet'),
        'quoteEmpty' => __('Type the number of people (or pick employees) for at least one price.'),
        'cancel' => __('Cancel'),
        // money received above the bill's new total (2026-11-21)
        'ovpTitle' => __('More money received than the new total'),
        'ovpReceived' => __('Received on this bill'),
        'ovpNewTotal' => __('New bill total'),
        'ovpExtra' => __('Extra money'),
        'ovpWho' => __('Paid more than their new price:'),
        'ovpKeep' => __('Keep it as extra income'),
        'ovpKeepHint' => __('A line "Overpayment kept as income" is added to this bill — nothing is paid back.'),
        'ovpRefund' => __('Refund it to the customer'),
        'ovpRefundHint' => __('Recorded as money paid back (an expense in the books when a bank account is picked).'),
        'ovpTransfer' => __('Use it for another bill of this employer'),
        'ovpTransferHint' => __('Taken off this bill and counted as paid on the bill you pick — no money moves in the bank.'),
        'ovpTransferNone' => __('No other unpaid bill of this employer owes enough.'),
        'ovpReallocate' => __('Count it toward others on this bill'),
        'ovpReallocateHint' => __('The extra paid for this person goes to people on this bill who still owe.'),
        'ovpRefundDate' => __('Date the money was paid back'),
        'ovpRefundBank' => __('Paid back from account'),
        'ovpNoBank' => __('— No account (not posted to the books) —'),
        'ovpTarget' => __('Bill to use it for'),
        'ovpOwes' => __('owes'),
        'ovpNote' => __('Note (optional)'),
        'ovpOk' => __('Save'),
        'ovpPick' => __('Choose what to do with the extra money.'),
        'kind_refund' => __('Refund to the customer'),
        'kind_transfer_out' => __('Moved to another bill'),
        'kind_transfer_in' => __('Moved from another bill'),
        'kind_adjustment' => __('Moved within this bill'),
        'undoKindTitle' => __('Undo this entry?'),
        'undoKindText' => __('It was made when a price was lowered. Undoing it puts the money back as it was (a move between bills is undone on both bills).'),
    ], JSON_UNESCAPED_UNICODE) }}" data-banks="{{ json_encode(\App\Models\BankAccount::where('is_active', true)->get()->map(fn ($b) => ['id' => $b->id, 'label' => trim($b->bank_name . ' ' . ($b->account_number ? '(' . $b->account_number . ')' : ''))])->values(), JSON_UNESCAPED_UNICODE) }}"></div>

    <!-- Individual Collection Modal — one screen for one collection round: type what
         each person paid now, press save once → their entries + ONE Payment
         (FinancialController::saveItemPaymentRound()). Styles: .ic-* in public/css/large-modals.css -->
    @php
        $icText = [
            'noAccountTitle' => __('No bank account selected'),
            'noAccountText' => __('This Payment will not be posted to any bank balance. Save it anyway?'),
            'saveAnyway' => __('Save anyway'),
            'saved' => __('Payment created'),
            'updated' => __('Updated'),
            'overPerson' => __('Some amounts are more than that person still owes.'),
            'overBill' => __('The total is more than what is left on this bill.'),
            'needDate' => __('Please choose the date the money was received.'),
            'editTitle' => __('Edit this person\'s payment'),
            'amount' => __('Amount'),
            'date' => __('Date'),
            'notes' => __('Notes'),
            'save' => __('Save'),
            'cancel' => __('Cancel'),
            'deleteTitle' => __('Delete this payment?'),
            'deleteText' => __('The Payment total for this round goes down by this amount.'),
            'deleted' => __('Deleted'),
        ];
    @endphp
    <div class="modal fade" :id="'individualCollectionModal-' + productionId" tabindex="-1" x-ref="individualCollectionModal" data-text="{{ json_encode($icText, JSON_UNESCAPED_UNICODE) }}">
        <div class="modal-dialog modal-xl modal-dialog-scrollable ic-dialog">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title"><i class="bi bi-people-fill me-1"></i> {{ __('Individual Collection') }}</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <div class="ic-stats">
                    <div class="ic-stat"><span>{{ __('Bill amount') }}</span><strong x-text="formatCurrency(individualEffectiveAmount)"></strong></div>
                    <div class="ic-stat"><span>{{ __('Collected so far') }}</span><strong class="text-success" x-text="formatCurrency(individualCollectedTotal)"></strong></div>
                    <div class="ic-stat"><span>{{ __('Remaining') }}</span><strong class="text-danger" x-text="formatCurrency(individualBillRemaining)"></strong></div>
                    <div class="ic-stat"><span>{{ __('Fully Paid') }}</span><strong><span x-text="individualPaidPeople"></span>/<span x-text="individualPeopleCount"></span> {{ __('people') }}</strong></div>
                </div>
                <div class="progress rounded-0" style="height: 4px;"><div class="progress-bar bg-success" :style="'width:' + individualProgress + '%'"></div></div>

                <div class="modal-body p-0">
                    <div class="ic-tools">
                        <div class="input-group input-group-sm ic-search">
                            <span class="input-group-text"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control" placeholder="{{ __('Search by name, passport, work permit, ID no., RA no., reference no....') }}" x-model="individualSearch">
                        </div>
                        <div class="btn-group btn-group-sm" role="group">
                            <button type="button" class="btn" :class="individualFilter === 'all' ? 'btn-primary' : 'btn-outline-secondary'" @click="individualFilter = 'all'">{{ __('All') }}</button>
                            <button type="button" class="btn" :class="individualFilter === 'due' ? 'btn-primary' : 'btn-outline-secondary'" @click="individualFilter = 'due'">{{ __('Still owing') }}</button>
                            <button type="button" class="btn" :class="individualFilter === 'paid' ? 'btn-primary' : 'btn-outline-secondary'" @click="individualFilter = 'paid'">{{ __('Fully Paid') }}</button>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-success ms-auto" @click="fillAllIndividual()"><i class="bi bi-check2-all me-1"></i>{{ __('Fill in full for everyone shown') }}</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" x-show="individualDraftTotal > 0" @click="clearIndividualDrafts()">{{ __('Clear') }}</button>
                    </div>

                    <div class="ic-table">
                        <div class="ic-row ic-head">
                            <div>{{ __('Employee') }}</div>
                            <div class="ic-num">{{ __('Price') }}</div>
                            <div class="ic-num">{{ __('Paid') }}</div>
                            <div class="ic-num">{{ __('Remaining') }}</div>
                            <div>{{ __('Received this round') }}</div>
                            <div>{{ __('Notes') }}</div>
                            <div></div>
                        </div>
                        <template x-for="item in individualCollectionItems" :key="item.id">
                            <div class="ic-person" :class="{ 'is-paid': item.isFullyPaid, 'has-draft': draftAmount(item.id) > 0 }">
                                <div class="ic-row">
                                    <div class="ic-who">
                                        <img x-show="!item.isExtra" :src="item.photo || 'https://ui-avatars.com/api/?name=' + encodeURIComponent(item.name_en || item.name || 'User') + '&background=random'" alt="">
                                        <span x-show="item.isExtra" class="d-inline-flex align-items-center justify-content-center rounded-circle bg-info-subtle text-info-emphasis flex-shrink-0" style="width: 36px; height: 36px;"><i class="bi bi-plus-circle-fill"></i></span>
                                        <div class="ic-who-text">
                                            <div class="ic-name" x-text="item.displayName"></div>
                                            <div class="ic-meta" x-show="item.isExtra"><span class="ic-chip">{{ __('Additional charge') }}</span></div>
                                            <div class="ic-meta" x-show="!item.isExtra">
                                                <span class="ic-chip" x-show="item.deleted" style="background: var(--bs-danger-bg-subtle); color: var(--bs-danger-text-emphasis);"><i class="bi bi-trash3 me-1"></i>{{ __('Deleted') }}</span>
                                                <span class="ic-chip" x-show="item.cancelled" style="background: var(--bs-secondary-bg-subtle); color: var(--bs-secondary-text-emphasis);"><i class="bi bi-x-circle me-1"></i>{{ __('Cancelled') }}</span>
                                                <span x-show="item.nationality" x-text="item.nationality"></span>
                                                <template x-if="item.passport && item.passport !== '-' && item.passport !== 'No' && item.passport !== 'ไม่มี'"><span class="ic-chip">{{ __('Passport') }}</span></template>
                                                <template x-if="item.insurance_type && item.insurance_type !== '-' && item.insurance_type !== 'No' && item.insurance_type !== 'ไม่มี'"><span class="ic-chip" x-text="item.insurance_type"></span></template>
                                                <template x-if="item.last_step_name"><span class="ic-chip ic-chip-step" x-text="item.last_step_name"></span></template>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="ic-num" data-label="{{ __('Price') }}" x-text="formatCurrency(item.price)"></div>
                                    <div class="ic-num text-success" data-label="{{ __('Paid') }}" x-text="formatCurrency(item.paid)"></div>
                                    <div class="ic-num fw-bold" :class="item.remaining > 0 ? 'text-danger' : 'text-body-secondary'" data-label="{{ __('Remaining') }}" x-text="formatCurrency(item.remaining)"></div>
                                    <div class="ic-pay">
                                        <template x-if="!item.isFullyPaid">
                                            <div>
                                                <div class="input-group input-group-sm">
                                                    <span class="input-group-text">฿</span>
                                                    <input type="number" step="0.01" min="0" inputmode="decimal" class="form-control text-end" :class="draftOver(item) ? 'is-invalid' : ''" placeholder="0.00" x-model="draftFor(item.id).amount" :aria-label="item.displayName">
                                                    <button type="button" class="btn btn-outline-success" @click="draftFor(item.id).amount = item.remaining" title="{{ __('Fill in full') }}">{{ __('Full') }}</button>
                                                </div>
                                                <div class="ic-over" x-show="draftOver(item)">{{ __('More than this person still owes') }}</div>
                                            </div>
                                        </template>
                                        <template x-if="item.isFullyPaid">
                                            <span class="ic-done"><i class="bi bi-check-circle-fill me-1"></i>{{ __('Fully Paid') }}</span>
                                        </template>
                                    </div>
                                    <div class="ic-note">
                                        <input type="text" class="form-control form-control-sm" placeholder="{{ __('Notes') }}" x-model="draftFor(item.id).notes" x-show="!item.isFullyPaid">
                                    </div>
                                    <div class="ic-hist">
                                        <button type="button" class="btn btn-sm btn-light border py-0 px-2" x-show="itemHistoryEntries(item.id).length > 0" @click="toggleItemHistory(item.id)" title="{{ __('Payment history') }}">
                                            <i class="bi bi-clock-history"></i> <span x-text="itemHistoryEntries(item.id).length"></span>
                                        </button>
                                    </div>
                                </div>
                                <div class="ic-history" x-show="expandedItemHistoryId === item.id" x-cloak>
                                    <template x-for="entry in itemHistoryEntries(item.id)" :key="entry.id">
                                        <div class="ic-entry">
                                            <span class="fw-bold text-success" x-text="formatCurrency(entry.amount)"></span>
                                            <span class="text-body-secondary" x-text="formatDate(entry.paid_at)"></span>
                                            <span class="text-body-secondary text-truncate flex-grow-1" x-text="entry.notes"></span>
                                            <span class="ic-lock" x-show="isEntryLocked(entry)"><i class="bi bi-lock-fill me-1"></i>{{ __('Document issued — cannot be changed') }}</span>
                                            <span class="ic-open" x-show="!isEntryLocked(entry) && !entry.financial_payment_id">{{ __('Not combined yet') }}</span>
                                            <span class="ic-actions" x-show="!isEntryLocked(entry)">
                                                <button type="button" class="btn btn-sm btn-outline-primary py-0 px-1" @click="openEntryEdit(entry)" title="{{ __('Edit') }}"><i class="bi bi-pencil"></i></button>
                                                <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" @click="deleteItemPaymentEntry(entry)" title="{{ __('Delete') }}"><i class="bi bi-trash"></i></button>
                                            </span>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>
                        <div x-show="individualCollectionItems.length === 0" class="text-center text-body-secondary p-4 small">{{ __('No employees found.') }}</div>
                    </div>
                </div>

                <div class="modal-footer ic-footer">
                    <div class="ic-pending" x-show="pendingCollectionTotal > 0">
                        <i class="bi bi-info-circle me-1"></i>{{ __('Earlier entries not combined yet are included in this Payment') }}: <strong x-text="formatCurrency(pendingCollectionTotal)"></strong>
                    </div>
                    <div class="ic-footer-fields">
                        <div>
                            <label class="form-label">{{ __('Date received') }}</label>
                            <input type="date" name="ic_round_date" class="form-control form-control-sm" x-model="individualRoundDate">
                        </div>
                        <div>
                            <label class="form-label">{{ __('Receive to account') }}</label>
                            <select class="form-select form-select-sm" x-model="finalizeBankAccountId">
                                <option value="">-- {{ __('Select Account') }} --</option>
                                @foreach(\App\Models\BankAccount::where('is_active', true)->get() as $bank)
                                    <option value="{{ $bank->id }}">{{ $bank->bank_name }} {{ $bank->account_number ? '('.$bank->account_number.')' : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="form-label">{{ __('Notes') }}</label>
                            <input type="text" class="form-control form-control-sm" x-model="finalizeNotes" placeholder="{{ __('Notes') }}">
                        </div>
                    </div>
                    <div class="ic-footer-total">
                        <div class="ic-total-text">
                            <span>{{ __('Total this round') }}</span>
                            <strong x-text="formatCurrency(individualRoundTotal)"></strong>
                            <em x-show="individualDraftCount > 0"><span x-text="individualDraftCount"></span> {{ __('people') }}</em>
                        </div>
                        <button type="button" class="btn btn-success ic-save" @click="saveIndividualRound()" :disabled="isFinalizingCollection || individualRoundTotal <= 0">
                            <span x-show="isFinalizingCollection" class="spinner-border spinner-border-sm me-1"></span>
                            <i class="bi bi-check-lg me-1" x-show="!isFinalizingCollection"></i>{{ __('Save and create Payment') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Document Selection Modal -->
    {{-- Quotation from the price tiers (2026-11-30): pick tiers, the number of people of each,
         or the people by name — a printed quotation with the tab's tax settings, nothing saved --}}
    <div class="modal fade" :id="'quoteBuilderModal-' + productionId" tabindex="-1" x-ref="quoteBuilderModal">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title"><i class="bi bi-ui-checks me-1"></i>{{ __('Quotation from the price tiers') }}</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="small text-muted mb-2">{{ __('Type how many people for each price, or pick the employees by name (the number follows). Tiers left at 0 are not on the quotation.') }}</div>
                    <template x-for="(row, ri) in quoteRows" :key="'q-' + row.tier">
                        <div class="border rounded p-2 mb-2" :class="quoteRowQty(row) > 0 ? 'border-primary-subtle bg-primary-subtle bg-opacity-25' : ''">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <div class="fw-semibold flex-grow-1" style="min-width: 160px;">
                                    <span x-text="tierById(row.tier) ? formatCurrency(parseFloat(tierById(row.tier).price) || 0) : ''"></span>
                                    <span class="text-muted fw-normal small" x-show="tierById(row.tier) && tierById(row.tier).note" x-text="'— ' + (tierById(row.tier) ? tierById(row.tier).note : '')"></span>
                                </div>
                                <div class="input-group input-group-sm" style="width: 150px;">
                                    <span class="input-group-text">{{ __('People') }}</span>
                                    <input type="number" min="0" step="1" class="form-control" x-model="row.qty" :placeholder="row.employees.length">
                                </div>
                                <button type="button" class="btn btn-sm" :class="quotePickOpen === ri ? 'btn-primary' : 'btn-outline-primary'" @click="quotePickOpen = quotePickOpen === ri ? null : ri; quoteSearch = ''">
                                    <i class="bi bi-person-check me-1"></i>{{ __('Pick employees') }} <span class="badge bg-light text-dark ms-1" x-text="row.employees.length"></span>
                                </button>
                                <div class="text-end fw-bold" style="min-width: 110px;" x-text="formatCurrency(quoteRowTotal(row))"></div>
                            </div>
                            <div class="mt-2" x-show="quotePickOpen === ri" x-cloak>
                                <input type="text" class="form-control form-control-sm mb-1" x-model="quoteSearch" placeholder="{{ __('Search by name or passport...') }}">
                                <div class="border rounded bg-body" style="max-height: 220px; overflow-y: auto;">
                                    <template x-for="e in quoteEmployees.filter(e => !quoteSearch || (e.name + ' ' + (e.passport || '')).toLowerCase().includes(quoteSearch.toLowerCase()))" :key="'qe-' + ri + '-' + e.id">
                                        <label class="d-flex align-items-center gap-2 px-2 py-1 border-bottom small" style="cursor: pointer;">
                                            <input type="checkbox" class="form-check-input mt-0" :checked="row.employees.some(id => String(id) === String(e.id))" @change="toggleQuoteEmployee(row, e.id)">
                                            <img :src="e.photo || 'https://ui-avatars.com/api/?name=User&background=random'" class="rounded-circle" style="width: 22px; height: 22px; object-fit: cover;">
                                            <span class="flex-grow-1 text-truncate" x-text="e.name"></span>
                                            <span class="text-muted" x-text="e.passport || ''"></span>
                                            <span class="badge bg-secondary-subtle text-secondary-emphasis" x-show="quoteEmployeeRow(e.id) !== null && quoteEmployeeRow(e.id) !== ri" x-text="@js(__('Other price'))"></span>
                                        </label>
                                    </template>
                                    <div class="text-center text-muted small py-2" x-show="quoteEmployees.length === 0">{{ __('No employees on this job card.') }}</div>
                                </div>
                            </div>
                        </div>
                    </template>
                    <div class="d-flex flex-wrap align-items-center gap-3 border-top pt-2 mt-2">
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" :id="'quoteTotal-' + productionId" x-model="quotationShowTotal">
                            <label class="form-check-label small" :for="'quoteTotal-' + productionId">{{ __('Quotation: Show Grand Total') }}</label>
                        </div>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" :id="'quoteList-' + productionId" x-model="quoteIncludeList">
                            <label class="form-check-label small" :for="'quoteList-' + productionId">{{ __('Attach the list of employees picked') }}</label>
                        </div>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" :id="'quoteAdv-' + productionId" x-model="quoteWithAdvance">
                            <label class="form-check-label small" :for="'quoteAdv-' + productionId">{{ __('Include the advance items') }}</label>
                        </div>
                        <div class="ms-auto text-end">
                            <div class="small text-muted"><span x-text="quoteHeadcount"></span> {{ __('people') }} · {{ __('before tax') }}</div>
                            <div class="fs-5 fw-bold" x-text="formatCurrency(quoteTotal)"></div>
                        </div>
                    </div>
                    <div class="small text-muted mt-1"><i class="bi bi-info-circle me-1"></i>{{ __('VAT / WHT follow this tab\'s tax settings (Advance & Tax).') }}</div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
                    <button type="button" class="btn btn-primary btn-sm" @click="generateQuote()"><i class="bi bi-printer me-1"></i>{{ __('Make the quotation') }}</button>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" :id="'documentSelectionModal-' + productionId" tabindex="-1" x-ref="docSelectionModal">
        <div class="modal-dialog modal-sm">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title">Select Items</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="list-group list-group-flush mb-3">
                        <template x-for="t in modalFilteredTransactions" :key="t.id">
                            <label class="list-group-item px-0 py-2 d-flex gap-2">
                                <input class="form-check-input" type="checkbox" :value="t.id" x-model="selectedTransactionIds">
                                <div class="small">
                                    <div class="fw-bold" x-text="formatType(t.type)"></div>
                                    <div class="text-muted" x-text="formatCurrency(t.amount)"></div>
                                    <div class="text-muted" style="font-size: 0.75rem;" x-text="t.notes"></div>
                                </div>
                            </label>
                        </template>
                        <div x-show="modalFilteredTransactions.length === 0" class="text-center text-muted py-3">
                            No transactions available for this type.
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold mb-2">{{ __('Document Variant') }}</label>
                        <div class="form-check small">
                            <input class="form-check-input" type="radio" :id="'docVariantInvoice-' + productionId" value="invoice" x-model="docVariant">
                            <label class="form-check-label" :for="'docVariantInvoice-' + productionId">
                                {{ __('Document only (no list)') }}
                            </label>
                        </div>
                        <div class="form-check small">
                            <input class="form-check-input" type="radio" :id="'docVariantWithList-' + productionId" value="with_list" x-model="docVariant">
                            <label class="form-check-label" :for="'docVariantWithList-' + productionId">
                                {{ __('Document + Employee List') }}
                            </label>
                        </div>
                        <div class="form-check small">
                            <input class="form-check-input" type="radio" :id="'docVariantListOnly-' + productionId" value="list_only" x-model="docVariant">
                            <label class="form-check-label" :for="'docVariantListOnly-' + productionId">
                                {{ __('Employee List only (no document)') }}
                            </label>
                        </div>
                    </div>

                    <div class="mb-3" x-show="documentTypeTakesDate(documentTypeToGenerate)" x-cloak>
                        <label class="form-label small fw-bold mb-1" :for="'docDate-' + productionId"><i class="bi bi-calendar-event me-1"></i>{{ __('Document date') }}</label>
                        <input type="date" class="form-control form-control-sm" data-doc-date-shared :id="'docDate-' + productionId" :max="todayYmd()" x-init="docDatePicker($el)" x-model="documentDate">
                        <div class="form-text">{{ __('Set the day the money was actually received (can be earlier than today).') }}</div>
                    </div>

                    <div class="form-check form-switch mb-3" x-show="documentTypeToGenerate === 'quotation'" x-cloak>
                        <input class="form-check-input" type="checkbox" role="switch" :id="'quotationShowTotalModal-' + productionId" x-model="quotationShowTotal">
                        <label class="form-check-label small" :for="'quotationShowTotalModal-' + productionId">{{ __('Quotation: Show Grand Total') }}</label>
                    </div>

                    <button class="btn btn-primary btn-sm w-100" @click="generateSelectedDocument()" :disabled="selectedTransactionIds.length === 0">
                        Generate
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Create Invoice Modal (per-row from Income transactions) -->
    <div class="modal fade" :id="'createInvoiceModal-' + productionId" tabindex="-1" x-ref="createInvoiceModal">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header py-2">
                    <h6 class="modal-title">
                        <i class="bi bi-receipt me-1 text-primary"></i> สร้างใบแจ้งหนี้ / Create Invoice
                    </h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3 small text-muted">
                        งวดงาน: <span class="fw-bold text-dark" x-text="invoiceModalLabel"></span>
                    </div>

                    <div class="mb-3">
                        <label class="form-label small fw-bold mb-2">{{ __('Document Variant') }}</label>
                        <div class="form-check small">
                            <input class="form-check-input" type="radio" :id="'invVariantInvoice-' + productionId" value="invoice" x-model="invoiceModalVariant">
                            <label class="form-check-label" :for="'invVariantInvoice-' + productionId">
                                {{ __('Document only (no list)') }}
                            </label>
                        </div>
                        <div class="form-check small">
                            <input class="form-check-input" type="radio" :id="'invVariantWithList-' + productionId" value="with_list" x-model="invoiceModalVariant">
                            <label class="form-check-label" :for="'invVariantWithList-' + productionId">
                                {{ __('Document + Employee List') }}
                            </label>
                        </div>
                        <div class="form-check small">
                            <input class="form-check-input" type="radio" :id="'invVariantListOnly-' + productionId" value="list_only" x-model="invoiceModalVariant">
                            <label class="form-check-label" :for="'invVariantListOnly-' + productionId">
                                {{ __('Employee List only (no document)') }}
                            </label>
                        </div>
                    </div>

                    {{-- Payment Methods (ช่องทางการชำระเงิน) — appears at bottom-left of generated PDF --}}
                    <div class="border rounded p-2 mb-3 bg-light">
                        <div class="small fw-bold mb-2">
                            <i class="bi bi-credit-card-2-front me-1"></i> {{ __('Payment Methods') }}
                            <span class="text-muted fw-normal">— {{ __('Tick all channels the customer may use to pay this invoice.') }}</span>
                        </div>

                        {{-- Cash --}}
                        <div class="form-check form-check-inline small mb-1">
                            <input type="checkbox" class="form-check-input" :id="'invPmCash-' + productionId" x-model="invoiceModalUsingCash">
                            <label class="form-check-label" :for="'invPmCash-' + productionId">
                                <i class="bi bi-cash-stack me-1"></i> {{ __('Cash') }}
                            </label>
                        </div>

                        {{-- PromptPay --}}
                        <div class="form-check form-check-inline small mb-1">
                            <input type="checkbox" class="form-check-input" :id="'invPmPP-' + productionId" x-model="invoiceModalUsingPromptPay">
                            <label class="form-check-label" :for="'invPmPP-' + productionId">
                                <i class="bi bi-qr-code me-1"></i> {{ __('PromptPay') }}
                            </label>
                        </div>
                        <div x-show="invoiceModalUsingPromptPay" class="mb-2">
                            <input type="text" class="form-control form-control-sm" x-model="invoiceModalPromptPayId" placeholder="{{ __('Phone (10 digits) or Tax ID (13 digits)') }}">
                        </div>

                        {{-- Bank Transfer --}}
                        <div class="form-check small mb-1">
                            <input type="checkbox" class="form-check-input" :id="'invPmTr-' + productionId" x-model="invoiceModalUsingTransfer" @change="onInvoiceUsingTransferChange">
                            <label class="form-check-label fw-bold" :for="'invPmTr-' + productionId">
                                <i class="bi bi-bank2 me-1"></i> {{ __('Bank Transfer') }}
                            </label>
                        </div>

                        <div x-show="invoiceModalUsingTransfer" class="ms-1">
                            {{-- Warn if biller profile isn't selected --}}
                            <div x-show="!invoiceModalBillerProfileId" class="alert alert-warning small py-1 px-2 mb-2">
                                {{ __('No biller profile attached. You can still add a bank manually with Custom.') }}
                            </div>

                            {{-- Selected accounts list --}}
                            <template x-for="(t, idx) in invoiceModalTransferList" :key="idx">
                                <div class="d-flex align-items-center gap-2 border rounded p-1 mb-1 bg-white">
                                    <span class="rounded-circle d-inline-flex align-items-center justify-content-center text-white fw-bold flex-shrink-0"
                                          :style="`background:${invoiceBankBadge(t).color}; width:26px; height:26px; font-size:10px;`"
                                          x-text="invoiceBankBadge(t).initial"></span>
                                    <div class="small flex-grow-1" style="min-width:0;">
                                        <div class="fw-bold text-truncate" x-text="t.bank_name || '—'"></div>
                                        <div class="text-muted text-truncate" style="font-size:11px;">
                                            <span x-text="t.account_name || ''"></span>
                                            <span x-show="t.account_name && t.account_number"> · </span>
                                            <span x-text="t.account_number || ''"></span>
                                        </div>
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-danger py-0 px-1" @click="removeInvoiceTransfer(idx)"><i class="bi bi-x"></i></button>
                                </div>
                            </template>

                            {{-- "Add another" button when picker closed --}}
                            <div x-show="!invoiceModalBankPickerOpen && !invoiceModalShowCustomBank && invoiceModalTransferList.length > 0" class="mt-1">
                                <button type="button" class="btn btn-sm btn-outline-primary py-0" @click="openInvoiceBankPicker">
                                    <i class="bi bi-plus-circle"></i> {{ __('Add another bank account') }}
                                </button>
                            </div>

                            {{-- Picker dropdown --}}
                            <div x-show="invoiceModalBankPickerOpen" class="border rounded p-1 mt-1 bg-white">
                                <div class="d-flex gap-1 align-items-center mb-1">
                                    <input type="text" class="form-control form-control-sm flex-grow-1" x-model="invoiceModalBankSearch" placeholder="{{ __('Search bank...') }}">
                                    <button type="button" class="btn btn-sm btn-outline-secondary py-0" @click="openInvoiceCustomBank" title="{{ __('Custom') }}">
                                        <i class="bi bi-pencil-square"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary py-0" @click="closeInvoiceBankPicker" title="{{ __('Close') }}">
                                        <i class="bi bi-x"></i>
                                    </button>
                                </div>
                                <div style="max-height:200px; overflow-y:auto;">
                                    <template x-if="filteredInvoiceProfileBanks.length > 0">
                                        <div>
                                            <div class="px-1 py-1 text-muted bg-light fw-bold" style="font-size:11px;">{{ __('From this profile') }}</div>
                                            <template x-for="acc in filteredInvoiceProfileBanks" :key="'p'+acc.id">
                                                <div class="d-flex align-items-center gap-2 p-1 bank-pick" style="cursor:pointer;" @click="addInvoiceProfileTransfer(acc)">
                                                    <span class="rounded-circle d-inline-flex align-items-center justify-content-center text-white fw-bold"
                                                          :style="`background:${invoiceBankBadge(acc).color}; width:22px; height:22px; font-size:10px;`"
                                                          x-text="invoiceBankBadge(acc).initial"></span>
                                                    <div class="small flex-grow-1" style="min-width:0;">
                                                        <div class="fw-bold text-truncate" x-text="acc.bank_name"></div>
                                                        <div class="text-muted text-truncate" style="font-size:11px;" x-text="(acc.account_name || '') + ' · ' + (acc.account_number || '')"></div>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </template>

                                    <div x-show="invoiceModalBillerProfileId && invoiceProfileTransferBanks.length === 0" class="px-2 py-1 small text-muted">
                                        {{ __('No bank accounts on this profile. Use Custom or pick a preset bank below.') }}
                                    </div>

                                    <template x-if="invoiceModalThaiBanks.length > 0">
                                        <div>
                                            <div class="px-1 py-1 text-muted bg-light fw-bold mt-1" style="font-size:11px;">{{ __('Other Thai banks') }}</div>
                                            <template x-for="b in filteredInvoiceThaiBanks" :key="'b'+b.code">
                                                <div class="d-flex align-items-center gap-2 p-1 bank-pick" style="cursor:pointer;" @click="addInvoicePresetTransfer(b)">
                                                    <span class="rounded-circle d-inline-flex align-items-center justify-content-center text-white fw-bold"
                                                          :style="`background:${b.color}; width:22px; height:22px; font-size:10px;`"
                                                          x-text="b.initial"></span>
                                                    <span class="small flex-grow-1" x-text="b.name_th"></span>
                                                    <span class="text-muted" style="font-size:10px;" x-text="b.name_en"></span>
                                                </div>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            {{-- Custom inline form --}}
                            <div x-show="invoiceModalShowCustomBank" class="border rounded p-1 mt-1 bg-white">
                                <div class="small fw-bold mb-1">{{ __('Custom bank account') }}</div>
                                <div class="row g-1">
                                    <div class="col-12">
                                        <input type="text" class="form-control form-control-sm" x-model="invoiceModalCustomBank.bank_name" placeholder="{{ __('Bank name') }} *">
                                    </div>
                                    <div class="col-12">
                                        <input type="text" class="form-control form-control-sm" x-model="invoiceModalCustomBank.account_name" placeholder="{{ __('Account name') }}">
                                    </div>
                                    <div class="col-8">
                                        <input type="text" class="form-control form-control-sm" x-model="invoiceModalCustomBank.account_number" placeholder="{{ __('Account number') }}">
                                    </div>
                                    <div class="col-4 d-grid">
                                        <button type="button" class="btn btn-sm btn-success" @click="addInvoiceCustomBank">
                                            <i class="bi bi-check-lg"></i> {{ __('Add') }}
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex gap-2">
                        <button class="btn btn-light btn-sm flex-grow-1" data-bs-dismiss="modal">
                            ยกเลิก
                        </button>
                        <button class="btn btn-primary btn-sm flex-grow-1" @click="generateInvoiceFromButton()">
                            <i class="bi bi-file-earmark-text me-1"></i> สร้าง
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<!-- Load the external script (ensure it's loaded only once) -->
<script src="{{ asset('js/financial-manager.js') }}?v={{ @filemtime(public_path('js/financial-manager.js')) }}"></script>
@else
    <div class="alert alert-danger">
        <i class="bi bi-lock-fill me-2"></i> {{ __('Access Denied: You do not have permission to view financial data.') }}
    </div>
@endcan
