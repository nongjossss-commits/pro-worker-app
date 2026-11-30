
if (typeof window.financialManager === 'undefined') {
    window.financialManager = function(initialData) {
        return {
            // One id per finance panel: a page can hold several (e.g. Renewal with more than one
            // employer's finance open). Fixed ids / radio names were shared between them, so a
            // click went to another panel's hidden radio (2026-11-20).
            uid: 'fm' + Math.random().toString(36).slice(2, 9),
            // --- Groups (Tabs) ---
            financialGroups: initialData.financialGroups || [],
            activeGroupId: null,
            // Left column tab: 'pricing' | 'tax' (advance & tax) | 'summary' | 'docs'
            leftTab: 'pricing',
            // Installments list: 'active' (unpaid + paid < 24h) | 'paid' (fully paid > 24h)
            txnView: 'active',
            // "Fully paid" tab month: '' = latest month, 'all' = monthly summary, 'YYYY-MM' | 'none'
            paidMonth: '',

            // --- Data ---
            pricingMode: 'per_head',
            fixedItems: [], // [{ description, amount }] — replaces the old single fixedTotal number
            pricingTiers: [],
            employeeCount: initialData.employeeCount || 0,
            discount: 0,

            // Manage Employees Modal State
            activeTierIndex: null,
            modalSelectedIds: [],
            modalSearch: '',

            // "Add Draft Person" mini-form inside the Manage Employees modal —
            // manual bills only (server-side guarded too, see storeDraftEmployee()).
            showDraftEmployeeForm: false,
            draftEmployeeSaving: false,
            draftEmployeeForm: { name_th: '', name_en: '', title_en: '', nationality: '', passport: '', id_number: '', work_permit: '', photo: null },

            // Advance Items
            advanceItems: [],
            productionItems: initialData.productionItems || [], // List of {id, name, employee_id} (Scoped to Current Stage)
            employees: initialData.employees || [], // List of candidates {id, name} (Scoped to Current Stage)
            selectedTransactionItems: [], // List of IDs (ProductionItem ID or 'emp_ID')
            selectedFixedItemIds: [], // fixedItems.id picked to include in the "Add Installment" form (Fixed Total mode)

            // Employee Filter State
            tierEmployeeFilter: 'active', // 'active' or 'cancelled'
            newTransactionEmployeeFilter: 'active',
            editTransactionEmployeeFilter: 'active',
            newTransactionSearch: '',
            editTransactionSearch: '',

            // Tax Settings
            vatEnabled: true,
            vatIncluded: false,
            vatRate: 7,
            whtEnabled: false,
            whtRate: 3,

            // Custom Header Data
            showCustomHeaderModal: false,
            useCustomHeader: false,
            customHeader: { name:'', address:'', tax_id:'', phone:'', logo:'', biller_profile_id: '', customer_profile_id: '' },
            selectedProfileId: '',

            // Custom Customer (Bill To) Data
            showCustomCustomerModal: false,
            useCustomCustomer: false,
            customCustomerData: { name:'', address:'', tax_id:'', phone:'' },
            selectedAgentId: '',
            selectedEmployerAddressId: '',

            // Calculated values
            totalAmount: 0, // Service Fee Inc VAT
            baseTotal: 0, // Service Fee Gross
            subtotalAmount: 0, // Service Fee Ex VAT
            vatAmount: 0,
            whtAmount: 0,
            advanceTotal: 0, // No VAT
            grandTotalReceivable: 0, // Net Receivable + Advance Total
            netReceivable: 0, // Service Fee Total - WHT

            // Transaction State
            transactions: initialData.transactions || [],
            newTransaction: { type: 'installment', amount: '', due_date: '', notes: '', discount_amount: '', discount_description: '', payment_collection_mode: 'lump_sum' },
            editingTransaction: { payments: [] },
            selectedFile: null,
            editingPaymentId: null,
            newPayment: { amount: '', paid_at: '', bank_account_id: '', notes: '', slip_path: null },
            // "ค่าใช้จ่ายเพิ่มเติม" typed into the bill being edited in Payment History (e.g. "ค่ารถ") —
            // becomes its own line (editingTransaction.extra_charges), part of the amount, saved by Update (2026-11-20).
            newExtraCharge: { description: '', amount: '' },
            // Edit Employees (Payment History): the add-employees list is open; a new price tier picked
            // for an employee of this bill ({itemId: {tier, price}}) (2026-11-20).
            editAddOpen: false,
            editAddSearch: '',
            editTierOverrides: {},
            // "Add installment": the tier picked per employee ({itemId | emp_X: tierId}, '' = no price yet) —
            // tiers are only price options now; nobody has to be put in a tier before billing (2026-11-30)
            newItemTiers: {},
            // Document Center → Quotation → "Choose price tiers / employees" (2026-11-30):
            // rows {tier, qty, employees: [employee ids]} — a printed quotation, nothing saved
            quoteRows: [],
            quoteIncludeList: false,
            quoteWithAdvance: false,
            quotePickOpen: null,
            quoteSearch: '',
            editStatusAsOpened: null,
            paymentSlipFile: null,
            isSavingPayment: false,

            // --- Per-Employee Collection (payment_collection_mode === 'per_employee') ---
            // What each person paid in the round being typed in the Individual
            // Collection popup, by item id — nothing is saved until the save button.
            individualDrafts: {},
            individualRoundDate: '',
            individualFilter: 'all', // all | due | paid
            expandedItemHistoryId: null, // production_item_id whose past entries are shown
            expandedRoundId: null, // Payment whose people are shown in the Pay modal
            individualSearch: '',
            finalizeBankAccountId: '',
            finalizeNotes: '',
            isFinalizingCollection: false,

            // Separate Saving States
            isSavingSettings: false,
            isSavingTransaction: false,

            selectedTransactionIds: [],
            documentTypeToGenerate: '',
            // Date printed on receipts / tax invoices / advance receipts
            // (back-dating to when the money arrived). YYYY-MM-DD.
            documentDate: '',
            paymentDocDates: {},
            includeEmployeeList: false,
            // Quotation only — when off, the document shows a per-unit price
            // with no grand total (for when the exact headcount isn't
            // committed yet). Always true (= old behaviour) for every other
            // document type.
            quotationShowTotal: true,
            // รูปแบบเอกสาร: 'invoice' = ใบเท่านั้น, 'with_list' = ใบ+รายชื่อ, 'list_only' = รายชื่อเท่านั้น
            docVariant: 'invoice',

            // Quick Create Invoice Modal (per-row in Income transactions)
            invoiceModalTransactionId: null,
            invoiceModalLabel: '',
            invoiceModalIncludeList: false,
            // รูปแบบเอกสารใน modal สร้าง invoice รายการเดียว — สอดคล้องกับ docVariant
            invoiceModalVariant: 'invoice',

            // Payment Methods (ช่องทางการชำระเงิน) inside Create Invoice modal.
            // The chosen banks/methods are serialized to base64 JSON and sent
            // to ProductionDocumentController via `payment_methods` query arg.
            invoiceModalBillerProfileId: null,
            invoiceModalProfileBanks: [],     // bank accounts of the biller profile
            invoiceModalThaiBanks: [],        // preset Thai banks (loaded once on init)
            invoiceModalUsingCash: false,
            invoiceModalUsingTransfer: false,
            invoiceModalUsingPromptPay: false,
            invoiceModalPromptPayId: '',
            invoiceModalTransferList: [],     // [{bank_code,bank_name,account_name,account_number}]
            invoiceModalBankPickerOpen: false,
            invoiceModalBankSearch: '',
            invoiceModalShowCustomBank: false,
            invoiceModalCustomBank: { bank_name:'', account_name:'', account_number:'' },

            // Context
            productionId: initialData.productionId,
            csrfToken: initialData.csrfToken,

            init() {
                if (this.financialGroups.length > 0) {
                    this.switchGroup(this.financialGroups[0].id);
                }
                // per-head total = the people on the installments with a price (2026-11-30):
                // follows every installment added / edited / deleted
                if (this.$watch) this.$watch('transactions', () => this.updateTotal());

                // Listen for insurance-updated event from _employee_card.blade.php
                window.addEventListener('insurance-updated', (e) => {
                    if (e.detail && e.detail.employeeId) {
                        this.updateEmployeeInsurance(e.detail.employeeId, e.detail.insuranceType);
                    }
                });
            },

            switchGroup(groupId) {
                this.activeGroupId = groupId;
                const group = this.financialGroups.find(g => g.id === groupId);
                if (!group) return;

                // Load Group Data (Safely handle nulls)
                const data = group.financial_data || {};

                this.pricingMode = data.pricing_mode || 'per_head';
                // Fixed-total items: migrate an old single fixed_base_amount into one row so nothing is lost.
                this.fixedItems = Array.isArray(data.fixed_items) && data.fixed_items.length
                    ? data.fixed_items
                    : (parseFloat(data.fixed_base_amount) > 0 ? [{ description: '', amount: parseFloat(data.fixed_base_amount) }] : []);
                // Every item needs a stable id so an installment built from it can be
                // traced back (and the item hidden from the picker while that installment exists).
                this.fixedItems.forEach(it => { if (!it.id) it.id = this.makeFixedItemId(); });
                this.selectedFixedItemIds = [];
                // Ensure reference sharing with group data
                if (!data.pricing_tiers) data.pricing_tiers = [];
                this.pricingTiers = data.pricing_tiers;
                this.discount = data.discount || 0;

                // Load Advance Items
                this.advanceItems = group.advance_items || [];

                this.vatEnabled = data.vat_enabled !== false;
                this.vatIncluded = !!data.vat_included;
                this.vatRate = data.vat_rate !== undefined && data.vat_rate !== null && data.vat_rate !== '' ? parseFloat(data.vat_rate) : 7;
                this.whtEnabled = !!data.wht_enabled;
                this.whtRate = data.wht_rate !== undefined && data.wht_rate !== null && data.wht_rate !== '' ? parseFloat(data.wht_rate) : 3;

                this.useCustomHeader = !!(data.custom_header && (data.custom_header.name || data.custom_header.address || data.custom_header.tax_id || data.custom_header.phone || data.custom_header.logo));
                this.customHeader = data.custom_header || { name:'', address:'', tax_id:'', phone:'', logo:'', biller_profile_id: '', customer_profile_id: '' };
                this.selectedProfileId = data.profile_id || '';

                this.useCustomCustomer = !!data.customer_override;
                this.customCustomerData = data.customer_override || { name:'', address:'', tax_id:'', phone:'' };

                // Initialize item_ids if missing; every tier has an id (an older one: its place
                // in the list, stored when the prices are saved — the same rule as the server)
                this.pricingTiers.forEach((t, i) => {
                    if (!Array.isArray(t.item_ids)) t.item_ids = [];
                    if (!t.id) t.id = 'idx' + i;
                });

                // Default tier if empty
                if (this.pricingMode === 'per_head' && this.pricingTiers.length === 0) {
                    this.pricingTiers.push({ id: this.makeTierId(), price: 0, count: 0, note: 'Standard Price', item_ids: [] });
                }

                this.updateTotal();
            },

            updateEmployeeInsurance(employeeId, newType) {
                // Update Production Items (if linked)
                this.productionItems.forEach(item => {
                    if (item.employee_id == employeeId) {
                        item.insurance_type = newType;
                    }
                });

                // Update Candidates (if not linked)
                this.employees.forEach(emp => {
                    if (emp.id == employeeId) {
                        emp.insurance_type = newType;
                    }
                });

                // Force Alpine reactivity if array mutation is deep (though simple prop update usually works)
                // If items are used in filtered lists (like allEmployeesForTier), they are computed properties so they should react.
            },

            // --- Helper Methods for Tier Management ---
            getTierForItem(itemId) {
                // Returns the tier object if the item is assigned to one
                return this.pricingTiers.find(t => {
                    if (!t.item_ids) return false;
                    if (typeof itemId === 'string' && itemId.startsWith('emp_')) {
                        return t.item_ids.includes(itemId);
                    }
                    return t.item_ids.includes(parseInt(itemId));
                });
            },

            getItemPrice(itemId) {
                const tier = this.getTierForItem(itemId);
                return tier ? parseFloat(tier.price || 0) : 0;
            },

            // ── Price tiers = price options (2026-11-30) ──────────────────────────
            // Employees go on an installment straight away; each one's tier is picked
            // there (then or later). Someone put in a tier BEFORE (tier.item_ids) keeps
            // that tier until another is picked for them. Same rule as App\Support\PerHeadPricing.
            tierById(id) {
                if (id === '' || id === null || id === undefined) return null;
                return this.pricingTiers.find(t => String(t.id) === String(id)) || null;
            },
            tierLabel(t) {
                return t ? this.formatCurrency(parseFloat(t.price || 0)) + (t.note ? ' — ' + t.note : '') : '';
            },
            legacyTierId(itemId) {
                const t = this.getTierForItem(itemId);
                return t ? t.id : '';
            },
            newItemTier(id) {
                return Object.prototype.hasOwnProperty.call(this.newItemTiers, id) ? this.newItemTiers[id] : this.legacyTierId(id);
            },
            setNewItemTier(id, tierId) {
                this.newItemTiers = { ...this.newItemTiers, [id]: tierId };
                this.recalcAmount();
            },
            setAllNewItemTiers(tierId) {
                const m = { ...this.newItemTiers };
                this.selectedTransactionItems.forEach(id => { m[id] = tierId; });
                this.newItemTiers = m;
                this.recalcAmount();
            },
            /** Price picked for someone in "Add installment" — null = no price yet. */
            newItemPrice(id) {
                const t = this.tierById(this.newItemTier(id));
                return t ? parseFloat(t.price || 0) : null;
            },
            get newUnpricedCount() {
                if (this.pricingMode !== 'per_head') return 0;
                return this.selectedTransactionItems.filter(id => this.newItemPrice(id) === null).length;
            },

            // Price an employee is on this bill at: the price picked on the bill (pivot
            // unit_price — editing/deleting a tier later does not change it), else the
            // tier picked, else the tier they were put in before; none = 0 (no price yet).
            billItemPrice(itemId, tx) {
                const att = (tx && Array.isArray(tx.items)) ? tx.items.find(i => i.id == itemId) : null;
                const snap = att && att.pivot ? att.pivot.unit_price : null;
                if (snap !== null && snap !== undefined && snap !== '') return parseFloat(snap);
                if (att && att.pivot && att.pivot.price_tier_id) {
                    const t = this.tierById(att.pivot.price_tier_id);
                    return t ? parseFloat(t.price || 0) : 0;
                }
                return this.getItemPrice(itemId);
            },
            billItemTierId(itemId, tx) {
                const att = (tx && Array.isArray(tx.items)) ? tx.items.find(i => i.id == itemId) : null;
                if (att && att.pivot && att.pivot.price_tier_id) return String(att.pivot.price_tier_id);
                return this.legacyTierId(itemId);
            },
            /** Does this person have a price on this bill? */
            billItemPriced(itemId, tx) {
                const att = (tx && Array.isArray(tx.items)) ? tx.items.find(i => i.id == itemId) : null;
                const snap = att && att.pivot ? att.pivot.unit_price : null;
                if (snap !== null && snap !== undefined && snap !== '') return true;
                if (att && att.pivot && att.pivot.price_tier_id) return !!this.tierById(att.pivot.price_tier_id);
                return !!this.getTierForItem(itemId);
            },
            /** People on a bill without a price yet (per-head). */
            txUnpricedCount(t) {
                if (this.pricingMode !== 'per_head') return 0;
                return (t.items || []).filter(i => !this.billItemPriced(i.id, t)).length;
            },
            /** People on the bills of this tab whose tier is this one. */
            // Counts on the price tiers / under them = installments NOT fully paid yet (2026-11-30):
            // a fully paid one leaves the count, so it goes up and down with the work still
            // open — paid ones are under the "Fully paid" tab. Display only.
            get openIncomeTransactions() {
                return this.incomeTransactions.filter(t => t.status !== 'paid');
            },
            tierUsedCount(tier) {
                let n = 0;
                this.openIncomeTransactions.forEach(t => (t.items || []).forEach(i => {
                    if (this.billItemPriced(i.id, t) && String(this.billItemTierId(i.id, t)) === String(tier.id)) n++;
                }));
                return n;
            },
            _employeesOn(list) {
                const emp = new Set();
                list.forEach(t => (t.items || []).forEach(i => emp.add(i.employee_id != null ? 'e' + i.employee_id : 'i' + i.id)));
                return emp;
            },
            /** Employees on an installment of this tab not fully paid yet. */
            get billedEmployeeCount() {
                return this._employeesOn(this.openIncomeTransactions).size;
            },
            /** Employees of this card on no installment of this tab at all (paid ones count as billed). */
            get notBilledEmployeeCount() {
                return Math.max(0, this.employeeCount - this._employeesOn(this.incomeTransactions).size);
            },
            get billedUnpricedCount() {
                return this.openIncomeTransactions.reduce((n, t) => n + this.txUnpricedCount(t), 0);
            },

            assignItemsToTier(tierIndex, itemIds) {
                // Ensure IDs are integers OR emp_ strings
                // Fix: Do not parseInt candidate IDs (emp_ prefix)
                const processedIds = itemIds.map(id => {
                    if (typeof id === 'string' && id.startsWith('emp_')) return id;
                    return parseInt(id);
                });

                // 1. Remove these items from all other tiers
                this.pricingTiers.forEach((t, idx) => {
                    if (idx !== tierIndex && t.item_ids) {
                        // Filter out if present in the new selection
                        t.item_ids = t.item_ids.filter(existingId => {
                            // Check if existingId is in processedIds
                            return !processedIds.some(newId => newId == existingId);
                        });
                    }
                });

                // 2. Overwrite target tier with new selection
                // KEY CHANGE: We must PRESERVE items that are NOT visible in the current stage (Pre-Prod vs Workflow)
                // but are already in the tier.
                // The `modalSelectedIds` (which feeds `itemIds` here) only represents the selection state of VISIBLE items.

                const targetTier = this.pricingTiers[tierIndex];
                const existingIds = targetTier.item_ids || [];

                // Find items that are currently visible in the modal
                // (i.e. those in allEmployeesForTier)
                const visibleEmployees = this.allEmployeesForTier.map(e => e.id);

                // Items that are in the tier but NOT in the visible list (belong to other stage)
                // We must keep these safe.
                const hiddenIds = existingIds.filter(id => !visibleEmployees.includes(id) && !visibleEmployees.includes(parseInt(id)));

                // Combine hidden items + new selection from visible items
                targetTier.item_ids = [...hiddenIds, ...processedIds];

                // 3. Update count for display (Global Count)
                targetTier.count = targetTier.item_ids.length;

                this.updateTotal();
            },

            selectAllForModal() {
                // allEmployeesForTier already reflects the active/cancelled
                // filter AND the search box (see its getter), so this just
                // selects everything currently visible — union'd with the
                // existing selection so items hidden by the current search
                // aren't silently unselected.
                const visibleIds = this.allEmployeesForTier.map(i => i.id);
                this.modalSelectedIds = [...new Set([...this.modalSelectedIds, ...visibleIds])];
            },

            deselectAllForModal() {
                this.modalSelectedIds = [];
            },

            unassignItem(itemId) {
                 this.pricingTiers.forEach(t => {
                    if (t.item_ids) {
                        t.item_ids = t.item_ids.filter(id => {
                            if (typeof itemId === 'string' && itemId.startsWith('emp_')) {
                                return id !== itemId;
                            }
                            return id !== parseInt(itemId);
                        });
                        t.count = t.item_ids.length;
                    }
                });
                this.updateTotal();
            },

            // --- Employee Filter Logic ---
            isCancelledStatus(status) {
                if (!status) return false;
                return status.endsWith('cancelled') || status === 'cancelled';
            },

            /**
             * A person of this order who was cancelled — the job item, the whole card,
             * or (Registration / Renewal bills) the employee in that menu. The server
             * works it out (is_cancelled, financial-tab.blade.php) (2026-11-20).
             */
            isItemCancelled(item) {
                return !!(item && (item.is_cancelled || this.isCancelledStatus(item.status)));
            },
            /** Deleted (to the trash) after being billed — only listed on that bill (2026-11-20). */
            isItemDeleted(item) {
                return !!(item && item.is_deleted);
            },
            isItemIdCancelled(itemId) {
                return this.isItemCancelled(this.productionItems.find(p => p.id == itemId));
            },

            // Shared search-matching for every employee-picker list in this
            // component (Price Tier modal, New Transaction, Edit Transaction)
            // — matches name (Thai + English), passport, work permit,
            // เลขประจำตัว, เลข RA, and รหัสพนักงาน (reference no.), not just
            // the display name.
            matchesEmployeeSearch(item, query) {
                if (!query) return true;
                const term = query.toLowerCase();
                const fields = [
                    item.name, item.name_en, item.title_en, item.passport,
                    item.work_permit, item.id_number, item.ra_number, item.reference_id,
                ];
                return fields.some(f => f && String(f).toLowerCase().includes(term));
            },

            get allEmployeesForTier() {
                // Return Merged List for Price Tier Modal
                // กัน crash ถ้า data load fail — return empty list ดีกว่า throw
                if (!Array.isArray(this.transactions) || !Array.isArray(this.productionItems)) return [];

                // Filter logic: Exclude items that are currently used in an Installment (Transaction)
                // Note: Transactions are GLOBAL/SHARED. If an item in Pre-Prod has an installment, it's locked.
                const usedItemIds = new Set();
                const usedEmployeeIds = new Set();

                this.transactions.forEach(t => {
                    if (t.items && Array.isArray(t.items)) {
                        t.items.forEach(item => {
                            usedItemIds.add(item.id);
                            if(item.employee_id) usedEmployeeIds.add(item.employee_id);
                        });
                    }
                });

                // Lock employees already assigned to OTHER tiers so each employee
                // belongs to exactly one tier (prevents double-billing). Match BY employee
                // (not item.id) so it works across Pre-Prod ↔ Workflow where the same
                // employee may have different ProductionItem IDs. Active tier's
                // employees stay visible so the user can untick them.
                const employeesInOtherTiers = new Set();
                const employeesInActiveTier = new Set();
                const itemIdsInOtherTiers = new Set();
                const itemIdsInActiveTier = new Set();
                const itemIdToEmpId = new Map();
                this.productionItems.forEach(it => {
                    if (it.employee_id != null) itemIdToEmpId.set(it.id, it.employee_id);
                });
                this.pricingTiers.forEach((tier, idx) => {
                    if (!tier.item_ids || !Array.isArray(tier.item_ids)) return;
                    const empSet = (idx === this.activeTierIndex) ? employeesInActiveTier : employeesInOtherTiers;
                    const idSet = (idx === this.activeTierIndex) ? itemIdsInActiveTier : itemIdsInOtherTiers;
                    tier.item_ids.forEach(rawId => {
                        idSet.add(rawId);
                        let empId = null;
                        if (typeof rawId === 'string' && rawId.startsWith('emp_')) {
                            const parsed = parseInt(rawId.substring(4));
                            if (!isNaN(parsed)) empId = parsed;
                        } else {
                            empId = itemIdToEmpId.get(rawId);
                            if (empId == null) empId = itemIdToEmpId.get(parseInt(rawId));
                        }
                        if (empId != null) empSet.add(empId);
                    });
                });
                const list = [];
                const itemsByEmpId = {};

                // 1. Production Items
                this.productionItems.forEach(item => {
                    if (usedItemIds.has(item.id)) return; // Locked by installment
                    if (this.isWaiverHeld && this.isWaiverHeld(item.id, item.employee_id)) return; // on a "no charge" request (2026-11-30)
                    // Hide if in another tier (by item ID OR by employee match)
                    // UNLESS also in active tier (then keep visible so user can untick)
                    const inOther = itemIdsInOtherTiers.has(item.id) || (item.employee_id != null && employeesInOtherTiers.has(item.employee_id));
                    const inActive = itemIdsInActiveTier.has(item.id) || (item.employee_id != null && employeesInActiveTier.has(item.employee_id));
                    if (inOther && !inActive) return;

                    if (item.employee_id) itemsByEmpId[item.employee_id] = item.id;

                    if (this.isItemDeleted(item)) return;
                    const isCancelled = this.isItemCancelled(item);
                    if (this.tierEmployeeFilter === 'active' && isCancelled) return;
                    if (this.tierEmployeeFilter === 'cancelled' && !isCancelled) return;

                    list.push({ ...item, type: 'item', last_step_name: item.last_step_name, has_visa: item.has_visa });
                });

                // 2. Candidates
                this.employees.forEach(emp => {
                    if (itemsByEmpId[emp.id]) return; // Already exists as item
                    if (usedEmployeeIds.has(emp.id)) return; // Locked
                    if (this.isWaiverHeld && this.isWaiverHeld(null, emp.id)) return; // on a "no charge" request (2026-11-30)
                    const candidateId = 'emp_' + emp.id;
                    const inOther = itemIdsInOtherTiers.has(candidateId) || employeesInOtherTiers.has(emp.id);
                    const inActive = itemIdsInActiveTier.has(candidateId) || employeesInActiveTier.has(emp.id);
                    if (inOther && !inActive) return;

                    const isCancelled = this.isCancelledStatus(emp.status);
                    if (this.tierEmployeeFilter === 'active' && isCancelled) return;
                    if (this.tierEmployeeFilter === 'cancelled' && !isCancelled) return;

                    list.push({
                        id: 'emp_' + emp.id,
                        name: emp.name,
                        name_en: emp.name_en,
                        title_en: emp.title_en,
                        photo: emp.photo,
                        nationality: emp.nationality,
                        insurance_type: emp.insurance_type,
                        passport: emp.passport,
                        has_visa: emp.has_visa,
                        employee_id: emp.id,
                        last_step_name: emp.last_step_name,
                        status: emp.status,
                        work_permit: emp.work_permit,
                        id_number: emp.id_number,
                        ra_number: emp.ra_number,
                        reference_id: emp.reference_id,
                        type: 'employee'
                    });
                });

                // Apply search the same way as the active/cancelled filter
                // above (inside the getter, so x-for adds/removes matching
                // DOM nodes) rather than hiding rows afterward with x-show,
                // which Alpine wasn't reliably reacting to for this list.
                return list.filter(i => this.matchesEmployeeSearch(i, this.modalSearch));
            },

            get availableItems() {
                if (!this.activeGroupId) return [];

                // Build map of current-view productionItem.id -> employee_id so we can
                // resolve employee for items even when the transaction's items pivot
                // doesn't carry employee_id directly (Pre-Prod ↔ Workflow consistency).
                const itemIdToEmpId = new Map();
                this.productionItems.forEach(it => {
                    if (it.employee_id != null) itemIdToEmpId.set(it.id, it.employee_id);
                });

                const usedItemIds = new Set();
                const usedEmployeeIds = new Set();

                this.filteredTransactions.forEach(t => {
                    if (this.editingTransaction.id && t.id === this.editingTransaction.id) return;

                    if (t.items && Array.isArray(t.items)) {
                        t.items.forEach(item => {
                            usedItemIds.add(item.id);
                            // Resolve employee_id from the item itself OR from current view's items
                            let empId = item.employee_id;
                            if (empId == null) empId = itemIdToEmpId.get(item.id) || itemIdToEmpId.get(parseInt(item.id));
                            if (empId != null) usedEmployeeIds.add(empId);
                        });
                    }
                });

                const list = [];
                const itemsByEmpId = {};

                // 2. Add Existing Production Items
                this.productionItems.forEach(item => {
                    if (usedItemIds.has(item.id)) return;
                    if (this.isWaiverHeld && this.isWaiverHeld(item.id, item.employee_id)) return; // on a "no charge" request (2026-11-30)

                    if (item.employee_id) {
                        itemsByEmpId[item.employee_id] = item.id;
                    }

                    if (this.isItemDeleted(item)) return;
                    const isCancelled = this.isItemCancelled(item);
                    if (this.newTransactionEmployeeFilter === 'active' && isCancelled) return;
                    if (this.newTransactionEmployeeFilter === 'cancelled' && !isCancelled) return;

                    // (2026-11-30) no tier needed first — the price is picked on the installment
                    if (item.employee_id) {
                        if (usedEmployeeIds.has(item.employee_id)) return;
                    }

                    list.push({
                        id: item.id, // Value
                        name: item.name,
                        photo: item.photo,
                        name_en: item.name_en,
                        title_en: item.title_en,
                        nationality: item.nationality,
                        insurance_type: item.insurance_type,
                        passport: item.passport,
                        has_visa: item.has_visa,
                        last_step_name: item.last_step_name,
                        status: item.status,
                        work_permit: item.work_permit,
                        id_number: item.id_number,
                        ra_number: item.ra_number,
                        reference_id: item.reference_id,
                        type: 'item'
                    });
                });

                // 3. Add Candidates (Employees) — per-head too now (2026-11-30)
                {
                    this.employees.forEach(emp => {
                        if (itemsByEmpId[emp.id]) return;
                        if (usedEmployeeIds.has(emp.id)) return;
                        if (this.isWaiverHeld && this.isWaiverHeld(null, emp.id)) return; // on a "no charge" request (2026-11-30)

                        const isCancelled = this.isCancelledStatus(emp.status);
                        if (this.newTransactionEmployeeFilter === 'active' && isCancelled) return;
                        if (this.newTransactionEmployeeFilter === 'cancelled' && !isCancelled) return;

                        list.push({
                            id: 'emp_' + emp.id,
                            name: emp.name,
                            photo: emp.photo,
                            name_en: emp.name_en,
                            title_en: emp.title_en,
                            nationality: emp.nationality,
                            insurance_type: emp.insurance_type,
                            passport: emp.passport,
                            has_visa: emp.has_visa,
                            last_step_name: emp.last_step_name,
                            status: emp.status,
                            work_permit: emp.work_permit,
                            id_number: emp.id_number,
                            ra_number: emp.ra_number,
                            reference_id: emp.reference_id,
                            type: 'employee'
                        });
                    });
                }

                return list.filter(i => this.matchesEmployeeSearch(i, this.newTransactionSearch));
            },

            get editModalItems() {
                if (!this.activeGroupId) return [];

                // Build map of current-view productionItem.id -> employee_id (same robustness
                // as availableItems — handles cross-stage Pre-Prod/Workflow item ID drift).
                const itemIdToEmpId = new Map();
                this.productionItems.forEach(it => {
                    if (it.employee_id != null) itemIdToEmpId.set(it.id, it.employee_id);
                });

                const attachedItemIds = new Set();
                const attachedEmployeeIds = new Set();
                if (this.editingTransaction.items && Array.isArray(this.editingTransaction.items)) {
                    this.editingTransaction.items.forEach(item => {
                        attachedItemIds.add(item.id);
                        let empId = item.employee_id;
                        if (empId == null) empId = itemIdToEmpId.get(item.id) || itemIdToEmpId.get(parseInt(item.id));
                        if (empId != null) attachedEmployeeIds.add(empId);
                    });
                }

                const usedItemIds = new Set();
                const usedEmployeeIds = new Set();

                this.filteredTransactions.forEach(t => {
                    if (this.editingTransaction.id && t.id === this.editingTransaction.id) return;
                    if (t.items && Array.isArray(t.items)) {
                        t.items.forEach(item => {
                            usedItemIds.add(item.id);
                            let empId = item.employee_id;
                            if (empId == null) empId = itemIdToEmpId.get(item.id) || itemIdToEmpId.get(parseInt(item.id));
                            if (empId != null) usedEmployeeIds.add(empId);
                        });
                    }
                });

                const list = [];
                const itemsByEmpId = {};

                // 1. Production Items — show if attached to current tx OR (has tier AND not used elsewhere).
                // Per-head mode requires a tier to be set; attached items remain visible
                // even without a tier so the user can untick them.
                this.productionItems.forEach(item => {
                    if (item.employee_id) itemsByEmpId[item.employee_id] = item.id;

                    const isAttached = attachedItemIds.has(item.id) || (item.employee_id != null && attachedEmployeeIds.has(item.employee_id));
                    const isUsed = usedItemIds.has(item.id) || (item.employee_id != null && usedEmployeeIds.has(item.employee_id));

                    // Someone cancelled AFTER being put on this bill stays listed here (labelled
                    // cancelled, amount unchanged) — "Cancelled" narrows the list to them (2026-11-20).
                    const isCancelled = this.isItemCancelled(item);
                    const isPicked = this.selectedTransactionItems.some(v => v == item.id);
                    if (this.isItemDeleted(item) && !isAttached) return;
                    if (this.editTransactionEmployeeFilter === 'cancelled' && !isCancelled) return;
                    if (this.editTransactionEmployeeFilter === 'active' && isCancelled && !isAttached && !isPicked) return;

                    // The list shows the employees of THIS bill (and the ones just ticked in
                    // "+ Add employees"); employees not on it are offered in that add list
                    // instead (editAddableItems) (2026-11-20). No tier needed first (2026-11-30).
                    if (isAttached || (isPicked && !isUsed)) {
                         list.push({
                            id: item.id,
                            name: item.name,
                            photo: item.photo,
                            name_en: item.name_en,
                            title_en: item.title_en,
                            nationality: item.nationality,
                            insurance_type: item.insurance_type,
                            passport: item.passport,
                            has_visa: item.has_visa,
                            last_step_name: item.last_step_name,
                            status: item.status,
                            work_permit: item.work_permit,
                            id_number: item.id_number,
                            ra_number: item.ra_number,
                            reference_id: item.reference_id,
                            type: 'item',
                            attached: isAttached,
                            cancelled: isCancelled,
                            deleted: this.isItemDeleted(item)
                        });
                    }
                });

                // 2. Candidates — same: on the bill or just picked (per-head too, 2026-11-30)
                {
                    this.employees.forEach(emp => {
                        if (itemsByEmpId[emp.id]) return;
                        if (!attachedEmployeeIds.has(emp.id) && !this.selectedTransactionItems.includes('emp_' + emp.id)) return;
                        if (usedEmployeeIds.has(emp.id) && !attachedEmployeeIds.has(emp.id)) return;
                        const isCancelled = this.isCancelledStatus(emp.status);
                        if (this.editTransactionEmployeeFilter === 'active' && isCancelled) return;
                        if (this.editTransactionEmployeeFilter === 'cancelled' && !isCancelled) return;
                        list.push({ ...this._editRow(emp), id: 'emp_' + emp.id, type: 'employee', attached: attachedEmployeeIds.has(emp.id) });
                    });
                }

                return list.filter(i => this.matchesEmployeeSearch(i, this.editTransactionSearch));
            },

            _editRow(src) {
                return {
                    name: src.name, photo: src.photo, name_en: src.name_en, title_en: src.title_en,
                    nationality: src.nationality, insurance_type: src.insurance_type, passport: src.passport,
                    has_visa: src.has_visa, last_step_name: src.last_step_name, status: src.status,
                    work_permit: src.work_permit, id_number: src.id_number, ra_number: src.ra_number,
                    reference_id: src.reference_id,
                };
            },

            /**
             * "+ Add employees" in Edit Employees: employees who have a price (per-head:
             * a tier) and are on no other bill of this tab, not on this one yet and not
             * picked yet — tick one to put it on this bill (saved by Update) (2026-11-20).
             */
            get editAddableItems() {
                if (!this.activeGroupId) return [];
                const itemIdToEmpId = new Map();
                this.productionItems.forEach(it => { if (it.employee_id != null) itemIdToEmpId.set(it.id, it.employee_id); });
                const empOf = (item) => item.employee_id != null ? item.employee_id : (itemIdToEmpId.get(item.id) || itemIdToEmpId.get(parseInt(item.id)));
                const onThis = new Set(), onThisEmp = new Set(), used = new Set(), usedEmp = new Set();
                (this.editingTransaction.items || []).forEach(i => { onThis.add(i.id); const e = empOf(i); if (e != null) onThisEmp.add(e); });
                this.filteredTransactions.forEach(t => {
                    if (this.editingTransaction.id && t.id === this.editingTransaction.id) return;
                    (t.items || []).forEach(i => { used.add(i.id); const e = empOf(i); if (e != null) usedEmp.add(e); });
                });
                const picked = new Set(this.selectedTransactionItems.map(String));
                const list = [];
                const itemsByEmpId = {};
                this.productionItems.forEach(item => {
                    if (item.employee_id) itemsByEmpId[item.employee_id] = item.id;
                    if (this.isItemDeleted(item)) return;
                    if (onThis.has(item.id) || (item.employee_id != null && onThisEmp.has(item.employee_id))) return;
                    if (used.has(item.id) || (item.employee_id != null && usedEmp.has(item.employee_id))) return;
                    if (picked.has(String(item.id))) return;
                    list.push({ ...this._editRow(item), id: item.id, type: 'item', cancelled: this.isItemCancelled(item) });
                });
                {
                    this.employees.forEach(emp => {
                        if (itemsByEmpId[emp.id] || onThisEmp.has(emp.id) || usedEmp.has(emp.id)) return;
                        if (picked.has('emp_' + emp.id)) return;
                        list.push({ ...this._editRow(emp), id: 'emp_' + emp.id, type: 'employee', cancelled: this.isCancelledStatus(emp.status) });
                    });
                }
                return list.filter(i => this.matchesEmployeeSearch(i, this.editAddSearch));
            },

            addEmployeeToBill(id) {
                if (!this.selectedTransactionItems.some(v => v == id)) this.selectedTransactionItems.push(id);
                this.recalcEditAmount();
            },

            /** Money already collected for this person on this bill (individual collection). */
            itemHasCollected(itemId) {
                return (this.editingTransaction.itemPayments || this.editingTransaction.item_payments || [])
                    .some(p => p.production_item_id == itemId && !p.extra_charge_id);
            },

            /** Ticked off in Edit Employees → leaves this bill on Update. */
            isLeavingBill(item) {
                return !!item.attached && !this.selectedTransactionItems.some(v => v == item.id);
            },

            /** Pick another price tier for an employee of this bill (per-head). */
            chooseTierForItem(item) {
                const tiers = this.pricingTiers || [];
                if (!tiers.length) return;
                const inputOptions = { '': this.ftText('noPriceYet') };
                tiers.forEach(t => { inputOptions[t.id] = this.tierLabel(t); });
                const current = this.editTierOverrides[item.id] ? this.editTierOverrides[item.id].tier : this.billItemTierId(item.id, this.editingTransaction);
                this._safeFire({
                    title: this.ftText('pickTierTitle'),
                    text: (item.name_en ? ((item.title_en ? item.title_en + ' ' : '') + item.name_en) : item.name) || '',
                    input: 'select',
                    inputOptions,
                    inputValue: current ? String(current) : '',
                    showCancelButton: true,
                    confirmButtonText: this.ftText('pickTierOk'),
                    cancelButtonText: this.ftText('cancel'),
                }).then(r => {
                    if (!r.isConfirmed || r.value == null) return;
                    const t = this.tierById(r.value);
                    this.editTierOverrides = { ...this.editTierOverrides, [item.id]: { tier: t ? t.id : '', price: t ? parseFloat(t.price || 0) : 0 } };
                    this.addEmployeeToBill(item.id); // stays on the bill, at the new price
                });
            },

            /** Has one employee of the bill being edited a price (a newly picked tier wins)? */
            editItemPriced(itemId) {
                const o = this.editTierOverrides[itemId];
                if (o) return o.tier !== '';
                return this.billItemPriced(itemId, this.editingTransaction);
            },

            /** Price of one employee on the bill being edited — a newly picked tier wins. */
            editItemPrice(itemId) {
                const o = this.editTierOverrides[itemId];
                if (o) return o.price;
                return this.billItemPrice(itemId, this.editingTransaction);
            },

            ftText(key) {
                try { return JSON.parse(this.$refs.ftText.dataset.text)[key] || key; } catch (e) { return key; }
            },

            /** Other bills of this panel changed by the same save (money moved between bills). */
            applyOtherTransactions(list) {
                (list || []).forEach(o => {
                    const i = this.transactions.findIndex(t => t.id === o.id);
                    if (i !== -1) this.transactions[i] = o;
                });
            },

            /** Label of a payment row the system made when a price was lowered (2026-11-21). */
            paymentKindLabel(pay) {
                return pay && pay.kind ? this.ftText('kind_' + pay.kind) : '';
            },

            /** Money received minus what the bill is worth with the changes typed so far. */
            get editOverpaidBy() {
                const t = this.editingTransaction;
                const worth = (parseFloat(t.amount) || 0) - (parseFloat(t.discount_amount) || 0) - (parseFloat(t.credit_amount) || 0);
                const over = (parseFloat(t.paid_amount) || 0) - worth;
                return over > 0.005 ? Math.round(over * 100) / 100 : 0;
            },

            /** Work expenses recorded on this employee's job card ({total, n, grp, claimed}) — 2026-11-28. */
            itemExpense(itemId) {
                const it = this.productionItems.find(p => p.id == itemId);
                return it && it.expense ? it.expense : null;
            },
            /** Cost of a bill's people: total of their work expenses, how many have some, average per head. */
            billExpense(t) {
                const items = (t && Array.isArray(t.items)) ? t.items : [];
                let total = 0, people = 0;
                items.forEach(i => { const e = this.itemExpense(i.id); if (e && e.total > 0) { total += e.total; people++; } });
                return { total: Math.round(total * 100) / 100, people, heads: items.length, perHead: items.length ? total / items.length : 0 };
            },
            /** The employee's expense popup (employee-expenses.js), on top of this one. */
            openItemExpense(itemId) {
                const it = this.productionItems.find(p => p.id == itemId);
                if (!it || !it.expense_ctx || !window.EXPENSE_CFG) return;
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'js-expense-btn d-none';
                b.dataset.employeeId = it.employee_id;
                b.dataset.contextType = it.expense_ctx.type;
                b.dataset.contextId = it.expense_ctx.id;
                document.body.appendChild(b);
                b.click();
                setTimeout(() => b.remove(), 0);
            },

            /** Received for this person on this bill (individual collection). */
            itemCollectedAmount(itemId) {
                return (this.editingTransaction.itemPayments || this.editingTransaction.item_payments || [])
                    .filter(p => p.production_item_id == itemId && !p.extra_charge_id)
                    .reduce((sum, p) => sum + parseFloat(p.amount || 0), 0);
            },

            /**
             * The bill now holds more money than it is worth (a price was lowered):
             * the user picks keep as income / refund / move to another bill of this
             * employer / count toward others on this bill. Resolves to the extra
             * form fields for updateTransaction(), or null when cancelled.
             */
            askOverpayment(info) {
                const T = (k) => this.ftText(k);
                const esc = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
                const money = (v) => esc(this.formatCurrency(v));
                let banks = [];
                try { banks = JSON.parse(this.$refs.ftText.dataset.banks || '[]'); } catch (e) { banks = []; }
                const targets = info.targets || [];
                const okTargets = targets.filter(b => b.ok);
                const today = new Date().toISOString().slice(0, 10);
                const lines = (info.lines || []).map(l => `<li>${esc(l.name)} — <b>${money(l.excess)}</b></li>`).join('');
                const opt = (val, label, hint, disabled) => `
                    <label class="d-flex gap-2 align-items-start border rounded p-2 mb-2 text-start ${disabled ? 'opacity-50' : ''}" style="cursor:${disabled ? 'not-allowed' : 'pointer'}">
                        <input type="radio" name="ovpAction" value="${val}" class="form-check-input mt-1" ${disabled ? 'disabled' : ''}>
                        <span><span class="fw-bold">${esc(label)}</span><br><span class="small text-muted">${esc(hint)}</span></span>
                    </label>`;
                const html = `
                    <div class="text-start small">
                        <div class="alert alert-warning py-2 mb-2">${esc(info.message)}</div>
                        <div class="d-flex justify-content-between"><span>${esc(T('ovpReceived'))}</span><b>${money(info.received)}</b></div>
                        <div class="d-flex justify-content-between"><span>${esc(T('ovpNewTotal'))}</span><b>${money(info.new_total)}</b></div>
                        <div class="d-flex justify-content-between text-danger mb-2"><span>${esc(T('ovpExtra'))}</span><b>${money(info.excess)}</b></div>
                        ${lines ? `<div class="mb-2">${esc(T('ovpWho'))}<ul class="mb-0">${lines}</ul></div>` : ''}
                        ${opt('keep', T('ovpKeep'), T('ovpKeepHint'), false)}
                        ${opt('refund', T('ovpRefund'), T('ovpRefundHint'), false)}
                        ${opt('transfer', T('ovpTransfer'), okTargets.length ? T('ovpTransferHint') : T('ovpTransferNone'), !okTargets.length)}
                        ${info.can_reallocate ? opt('reallocate', T('ovpReallocate'), T('ovpReallocateHint'), false) : ''}
                        <div id="ovpRefundBox" class="border rounded p-2 mb-2 bg-light" style="display:none">
                            <label class="form-label small mb-0">${esc(T('ovpRefundDate'))}</label>
                            <input type="date" id="ovpDate" class="form-control form-control-sm mb-1" value="${today}">
                            <label class="form-label small mb-0">${esc(T('ovpRefundBank'))}</label>
                            <select id="ovpBank" class="form-select form-select-sm"><option value="">${esc(T('ovpNoBank'))}</option>${banks.map(b => `<option value="${b.id}">${esc(b.label)}</option>`).join('')}</select>
                        </div>
                        <div id="ovpTransferBox" class="border rounded p-2 mb-2 bg-light" style="display:none">
                            <label class="form-label small mb-0">${esc(T('ovpTarget'))}</label>
                            <select id="ovpTarget" class="form-select form-select-sm">${targets.map(b => `<option value="${b.id}" ${b.ok ? '' : 'disabled'}>${esc(b.label)} — ${esc(T('ovpOwes'))} ${money(b.outstanding)}</option>`).join('')}</select>
                        </div>
                        <label class="form-label small mb-0">${esc(T('ovpNote'))}</label>
                        <input type="text" id="ovpNote" maxlength="255" class="form-control form-control-sm">
                    </div>`;
                return this._safeFire({
                    title: T('ovpTitle'),
                    html,
                    width: 620,
                    showCancelButton: true,
                    confirmButtonText: T('ovpOk'),
                    cancelButtonText: T('cancel'),
                    didOpen: (popup) => {
                        popup.querySelectorAll('input[name="ovpAction"]').forEach(r => r.addEventListener('change', () => {
                            popup.querySelector('#ovpRefundBox').style.display = r.value === 'refund' && r.checked ? '' : 'none';
                            popup.querySelector('#ovpTransferBox').style.display = r.value === 'transfer' && r.checked ? '' : 'none';
                        }));
                        const first = okTargets[0];
                        if (first) popup.querySelector('#ovpTarget').value = String(first.id);
                    },
                    preConfirm: () => {
                        const popup = Swal.getPopup();
                        const picked = popup.querySelector('input[name="ovpAction"]:checked');
                        if (!picked) { Swal.showValidationMessage(T('ovpPick')); return false; }
                        const out = { overpayment_action: picked.value, overpayment_note: popup.querySelector('#ovpNote').value.trim() };
                        if (picked.value === 'refund') {
                            out.overpayment_date = popup.querySelector('#ovpDate').value;
                            out.overpayment_bank_account_id = popup.querySelector('#ovpBank').value;
                            if (!out.overpayment_date) { Swal.showValidationMessage(T('ovpRefundDate')); return false; }
                        }
                        if (picked.value === 'transfer') out.overpayment_target_id = popup.querySelector('#ovpTarget').value;
                        return out;
                    },
                }).then(r => (r.isConfirmed ? r.value : null));
            },

            /** ค่าใช้จ่ายเพิ่มเติม of the bill being edited. */
            get editExtraCharges() {
                return Array.isArray(this.editingTransaction.extra_charges) ? this.editingTransaction.extra_charges : [];
            },
            get editExtraTotal() {
                return this.editExtraCharges.reduce((sum, c) => sum + (parseFloat(c.amount) || 0), 0);
            },
            extraChargeCollected(chargeId) {
                return (this.editingTransaction.itemPayments || this.editingTransaction.item_payments || [])
                    .filter(p => p.extra_charge_id === chargeId).reduce((sum, p) => sum + parseFloat(p.amount || 0), 0);
            },
            removeExtraCharge(charge) {
                if (this.extraChargeCollected(charge.id) > 0) return;
                this.editingTransaction.extra_charges = this.editExtraCharges.filter(c => c.id !== charge.id);
                if (this.pricingMode === 'per_head') {
                    this.recalcEditAmount();
                } else {
                    this.editingTransaction.amount = Math.max(0, (parseFloat(this.editingTransaction.amount) || 0) - (parseFloat(charge.amount) || 0));
                }
            },

            isItemAttached(itemId) {
                if (!this.editingTransaction.items) return false;
                if (String(itemId).startsWith('emp_')) return false;
                return this.editingTransaction.items.some(i => i.id == itemId);
            },

            recalcAmount() {
                if (this.pricingMode === 'per_head') {
                    let total = 0;
                    this.selectedTransactionItems.forEach(val => {
                         total += this.newItemPrice(val) || 0; // no price yet = not in the amount (2026-11-30)
                    });
                    this.newTransaction.amount = Math.round(total * 100) / 100;
                }
            },

            selectAllAvailable() {
                // availableItems already reflects the search box (see its
                // getter) — union with existing selection so a search
                // doesn't silently drop previously-selected employees.
                const visibleIds = this.availableItems.map(i => i.id);
                this.selectedTransactionItems = [...new Set([...this.selectedTransactionItems, ...visibleIds])];
                this.recalcAmount();
            },

            deselectAllTransactionItems() {
                this.selectedTransactionItems = [];
                this.recalcAmount();
            },

            recalcEditAmount() {
                 if (this.pricingMode === 'per_head') {
                    let total = 0;
                    this.selectedTransactionItems.forEach(val => {
                         total += this.editItemPrice(val);
                    });
                    // employees + this bill's additional charges (they used to be dropped
                    // here as soon as anyone was ticked / unticked) (2026-11-20)
                    this.editingTransaction.amount = Math.round((total + this.editExtraTotal) * 100) / 100;
                }
            },

            // --- Transaction Actions ---
            openAddModal() {
                this.selectedTransactionItems = [];
                this.newItemTiers = {};
                this.newTransaction.amount = '';
                // Reset editingTransaction so availableItems treats every existing
                // transaction's items as "used" — without this, items from the last
                // transaction the user opened (Update Payment / Edit) would still
                // appear in the Select Employees list of the Add Installment modal.
                this.editingTransaction = { payments: [] };
                if(typeof bootstrap !== 'undefined') {
                    const modal = bootstrap.Modal.getOrCreateInstance(this.$refs.addModal);
                    modal.show();
                }
            },

            addTransaction(shouldClose = false) {
                if (!this.activeGroupId) {
                    Swal.fire('Error', 'Please select a financial tab first.', 'error');
                    return;
                }
                this.isSavingTransaction = true;

                // Split selected IDs
                const itemIds = [];
                const employeeIds = [];

                this.selectedTransactionItems.forEach(val => {
                    if (String(val).startsWith('emp_')) {
                        employeeIds.push(val.replace('emp_', ''));
                    } else {
                        itemIds.push(val);
                    }
                });

                const lineItems = this.selectedFixedItemIds
                    .map(id => this.fixedItems.find(x => x.id === id))
                    .filter(Boolean)
                    .map(fi => ({ description: fi.description || '', amount: parseFloat(fi.amount) || 0, fixed_item_id: fi.id }));

                // per-head: the tier picked for each employee ('' = no price yet — pick it later)
                const itemTiers = {};
                if (this.pricingMode === 'per_head') {
                    this.selectedTransactionItems.forEach(val => {
                        const tierId = this.newItemTier(val);
                        const t = this.tierById(tierId);
                        itemTiers[val] = { tier: t ? t.id : '', price: t ? parseFloat(t.price || 0) : 0 };
                    });
                }
                const payload = {
                    ...this.newTransaction,
                    financial_group_id: this.activeGroupId,
                    item_ids: itemIds,
                    employee_ids: employeeIds,
                    item_tiers: Object.keys(itemTiers).length ? itemTiers : undefined,
                    line_items: lineItems.length ? lineItems : undefined
                };

                fetch(`/production/${this.productionId}/transactions`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json' },
                    body: JSON.stringify(payload)
                })
                .then(res => { if (!res.ok) throw new Error('HTTP ' + res.status); return res.json(); })
                .then(data => {
                    if(data.success) {
                        this.transactions.push(data.transaction);

                        if (shouldClose) {
                            bootstrap.Modal.getOrCreateInstance(this.$refs.addModal).hide();
                        }

                        this.newTransaction = { type: 'installment', amount: '', due_date: '', notes: '', discount_amount: '', discount_description: '', payment_collection_mode: 'lump_sum' };
                        this.selectedTransactionItems = [];
                        this.newItemTiers = {};
                        this.selectedFixedItemIds = [];

                        if (data.transaction.items) {
                            data.transaction.items.forEach(newItem => {
                                const exists = this.productionItems.find(pi => pi.id === newItem.id);
                                if (!exists) {
                                    this.productionItems.push({
                                        id: newItem.id,
                                        name: newItem.employee ? (newItem.employee.name_th || newItem.employee.name_en) : 'New Item',
                                        employee_id: newItem.employee_id
                                    });
                                }
                            });
                        }

                        const Toast = Swal.mixin({
                            toast: true,
                            position: 'top',
                            showConfirmButton: false,
                            timer: 3000,
                            timerProgressBar: true
                        });
                        Toast.fire({
                            icon: 'success',
                            title: 'Transaction added successfully'
                        });
                    } else {
                         throw new Error(data.message || 'Unknown error');
                    }
                })
                .catch(err => Swal.fire('Error', err.message, 'error'))
                .finally(() => this.isSavingTransaction = false);
            },

            openPayModal(t) {
                this.editingTransaction = { ...t };
                this.editingTransaction.wht_status = t.wht_status || 'not_required';
                this.editingTransaction.withholding_tax_amount = t.withholding_tax_amount || '';
                // this installment's tax (2026-11-30) — none saved yet: the tab's settings
                const tx = this.billTax(t);
                this.editingTransaction.tax_vat_enabled = tx.vatEnabled;
                this.editingTransaction.tax_vat_included = tx.vatIncluded;
                this.editingTransaction.tax_vat_rate = tx.vatRate;
                this.editingTransaction.tax_wht_enabled = tx.whtEnabled;
                this.editingTransaction.tax_wht_rate = tx.whtRate;
                this.editingTransaction.bank_account_id = t.bank_account_id || '';
                this.editingTransaction.wht_file = null;
                this.editingTransaction.payment_collection_mode = t.payment_collection_mode || 'lump_sum';
                this.editingTransaction.itemPayments = t.item_payments || [];
                this.editStatusAsOpened = t.status;

                // Reset per-employee collection UI state for the newly opened bill.
                this.expandedRoundId = null;
                this.expandedItemHistoryId = null;
                this.individualSearch = '';
                this.finalizeBankAccountId = '';
                this.finalizeNotes = '';

                // Initialize default payment
                let effectiveAmount = t.amount - (parseFloat(t.discount_amount) || 0);
                let defaultAmount = (effectiveAmount - (t.paid_amount || 0)).toFixed(2);
                if (defaultAmount < 0) defaultAmount = 0;

                let today = new Date().toISOString().split('T')[0];
                this.editingPaymentId = null;
                this.newPayment = { amount: defaultAmount, paid_at: today, bank_account_id: '', notes: '', slip_path: null };
                this.paymentSlipFile = null;
                this.newExtraCharge = { description: '', amount: '' };
                this.editingTransaction.extra_charges = Array.isArray(t.extra_charges) ? t.extra_charges.map(c => ({ ...c })) : [];
                this.editAddOpen = false;
                this.editAddSearch = '';
                this.editTierOverrides = {};

                if (t.items) {
                    this.selectedTransactionItems = t.items.map(i => i.id);
                } else {
                    this.selectedTransactionItems = [];
                }
                this.selectedFile = null;
                bootstrap.Modal.getOrCreateInstance(this.$refs.payModal).show();
            },

            handleWhtFileSelect(e) {
                this.editingTransaction.wht_file = e.target.files[0];
            },

            handlePaymentSlipSelect(e) {
                this.paymentSlipFile = e.target.files[0];
            },

            addPayment() {
                if(!this.newPayment.amount || !this.newPayment.paid_at) {
                    Swal.fire('Warning', 'Amount and Date are required.', 'warning');
                    return;
                }

                if (!this.newPayment.bank_account_id) {
                    this._safeFire({
                        title: 'No bank account selected',
                        text: 'This payment will not be posted to any bank balance. Save it anyway?',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Save anyway',
                    }).then((result) => {
                        if (result.isConfirmed) this._submitAddPayment();
                    });
                    return;
                }

                this._submitAddPayment();
            },

            _submitAddPayment() {
                this.isSavingPayment = true;
                const formData = new FormData();
                formData.append('amount', this.newPayment.amount);
                formData.append('paid_at', this.newPayment.paid_at);
                formData.append('bank_account_id', this.newPayment.bank_account_id || '');
                formData.append('notes', this.newPayment.notes || '');
                if (this.paymentSlipFile) {
                    formData.append('slip_file', this.paymentSlipFile);
                }

                fetch(`/production/transactions/${this.editingTransaction.id}/payments`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json' },
                    body: formData
                })
                .then(res => { if (!res.ok) throw new Error('HTTP ' + res.status); return res.json(); })
                .then(data => {
                    if(data.success) {
                        const idx = this.transactions.findIndex(t => t.id === data.transaction.id);
                        if(idx !== -1) this.transactions[idx] = data.transaction;

                        this.editingTransaction = { ...data.transaction, itemPayments: data.transaction.item_payments || [] };

                        // Reset form
                        let effectiveAmt = data.transaction.amount - (parseFloat(data.transaction.discount_amount) || 0);
                        let defaultAmount = (effectiveAmt - (data.transaction.paid_amount || 0)).toFixed(2);
                        if (defaultAmount < 0) defaultAmount = 0;
                        this.editingPaymentId = null;
                        this.newPayment = { amount: defaultAmount, paid_at: new Date().toISOString().split('T')[0], bank_account_id: '', notes: '', slip_path: null };
                        this.paymentSlipFile = null;

                        Swal.fire({ toast: true, position: 'top', icon: 'success', title: 'Payment Added', showConfirmButton: false, timer: 3000 });
                    } else {
                        throw new Error(data.message || 'Error adding payment');
                    }
                })
                .catch(err => Swal.fire('Error', err.message, 'error'))
                .finally(() => {
                    this.isSavingPayment = false;
                    // Clear file input element เสมอ ทั้งใน success และ error path กัน file ค้าง
                    this.paymentSlipFile = null;
                    const fileInput = document.getElementById('paymentSlipInput-' + this.uid);
                    if (fileInput) fileInput.value = '';
                });
            },

            editPayment(payment) {
                this.editingPaymentId = payment.id;
                this.newPayment = {
                    amount: payment.amount,
                    paid_at: payment.paid_at ? payment.paid_at.split('T')[0] : '',
                    bank_account_id: payment.bank_account_id || '',
                    notes: payment.notes || '',
                    slip_path: payment.slip_path || null
                };
                this.paymentSlipFile = null;
                // clear file input if possible
                const fileInput = document.getElementById('paymentSlipInput-' + this.uid);
                if (fileInput) fileInput.value = '';
            },

            addExtraCharge() {
                const amt = Math.round((parseFloat(this.newExtraCharge.amount) || 0) * 100) / 100;
                if (amt <= 0) return;
                const label = (this.newExtraCharge.description || '').trim() || 'ค่าใช้จ่ายเพิ่มเติม';
                const id = 'x' + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
                this.editingTransaction.extra_charges = [...this.editExtraCharges, { id, description: label, amount: amt }];
                if (this.pricingMode === 'per_head') {
                    this.recalcEditAmount();
                } else {
                    this.editingTransaction.amount = Math.round(((parseFloat(this.editingTransaction.amount) || 0) + amt) * 100) / 100;
                }
                this.newExtraCharge = { description: '', amount: '' };
            },

            cancelEditPayment() {
                this.editingPaymentId = null;
                let effectiveAmt = this.editingTransaction.amount - (parseFloat(this.editingTransaction.discount_amount) || 0);
                let defaultAmount = (effectiveAmt - (this.editingTransaction.paid_amount || 0)).toFixed(2);
                if (defaultAmount < 0) defaultAmount = 0;
                this.newPayment = { amount: defaultAmount, paid_at: new Date().toISOString().split('T')[0], bank_account_id: '', notes: '', slip_path: null };
                this.paymentSlipFile = null;
                const fileInput = document.getElementById('paymentSlipInput-' + this.uid);
                if (fileInput) fileInput.value = '';
            },

            updatePayment() {
                if(!this.newPayment.amount || !this.newPayment.paid_at) {
                    Swal.fire('Warning', 'Amount and Date are required.', 'warning');
                    return;
                }

                if (!this.newPayment.bank_account_id) {
                    this._safeFire({
                        title: 'No bank account selected',
                        text: 'This payment will not be posted to any bank balance. Save it anyway?',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Save anyway',
                    }).then((result) => {
                        if (result.isConfirmed) this._submitUpdatePayment();
                    });
                    return;
                }

                this._submitUpdatePayment();
            },

            _submitUpdatePayment() {
                this.isSavingPayment = true;
                const formData = new FormData();
                formData.append('_method', 'PUT');
                formData.append('amount', this.newPayment.amount);
                formData.append('paid_at', this.newPayment.paid_at);
                formData.append('bank_account_id', this.newPayment.bank_account_id || '');
                formData.append('notes', this.newPayment.notes || '');
                if (this.paymentSlipFile) {
                    formData.append('slip_file', this.paymentSlipFile);
                }

                fetch(`/production/payments/${this.editingPaymentId}`, {
                    method: 'POST', // Use POST with _method=PUT
                    headers: { 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json' },
                    body: formData
                })
                .then(res => { if (!res.ok) throw new Error('HTTP ' + res.status); return res.json(); })
                .then(data => {
                    if(data.success) {
                        const idx = this.transactions.findIndex(t => t.id === data.transaction.id);
                        if(idx !== -1) this.transactions[idx] = data.transaction;

                        this.editingTransaction = { ...data.transaction, itemPayments: data.transaction.item_payments || [] };

                        this.cancelEditPayment();

                        Swal.fire({ toast: true, position: 'top', icon: 'success', title: 'Payment Updated', showConfirmButton: false, timer: 3000 });
                    } else {
                        throw new Error(data.message || 'Error updating payment');
                    }
                })
                .catch(err => Swal.fire('Error', err.message, 'error'))
                .finally(() => this.isSavingPayment = false);
            },

            deletePayment(paymentId) {
                const pay = (this.editingTransaction.payments || []).find(p => p.id == paymentId);
                this._safeFire({
                    title: pay && pay.kind ? this.ftText('undoKindTitle') : 'Delete this payment?',
                    text: pay && pay.kind ? this.ftText('undoKindText') : 'This will revert the paid amount and bank balances.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, delete it!'
                }).then((result) => {
                    if (result.isConfirmed) {
                        fetch(`/production/payments/${paymentId}`, {
                            method: 'DELETE',
                            headers: { 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json' }
                        })
                        .then(res => res.json().catch(() => ({})).then(data => { if (!res.ok) throw new Error(data.message || ('HTTP ' + res.status)); return data; }))
                        .then(data => {
                            if(data.success) {
                                const idx = this.transactions.findIndex(t => t.id === data.transaction.id);
                                if(idx !== -1) this.transactions[idx] = data.transaction;
                                this.applyOtherTransactions(data.other_transactions);
                                this.editingTransaction = { ...data.transaction, itemPayments: data.transaction.item_payments || [] };
                                this.editStatusAsOpened = data.transaction.status;
                                Swal.fire({ toast: true, position: 'top', icon: 'success', title: 'Payment Deleted', showConfirmButton: false, timer: 3000 });
                            } else {
                                throw new Error(data.message || 'Error deleting payment');
                            }
                        })
                        .catch(err => Swal.fire('Error', err.message, 'error'));
                    }
                });
            },

            // =====================================================================
            // Per-Employee Collection (payment_collection_mode === 'per_employee')
            // Only offered when this production's pricing is 'per_head' — a
            // lump-sum-priced bill has no per-person amount to collect against.
            // =====================================================================

            /**
             * A bill can't mix lump-sum and per-employee payments — once the
             * currently-stored mode has real recorded amounts (either a
             * lump-sum payment, or any per-employee entry, pending or
             * finalized), the Collection Mode toggle locks. The server
             * enforces this too (updateTransaction), this is just so the
             * user sees why before they try and gets rejected.
             */
            get paymentCollectionModeLocked() {
                const hasLumpSumPayments = (this.editingTransaction.payments || []).length > 0;
                const hasItemPayments = (this.editingTransaction.itemPayments || []).length > 0;
                return hasLumpSumPayments || hasItemPayments;
            },

            /**
             * Items attached to the transaction currently open in the Pay modal,
             * with display fields cross-referenced from productionItems (same
             * lookup robustness as editModalItems, for cross-stage ID drift) plus
             * this collection mode's own computed price/paid/remaining.
             */
            get individualCollectionItems() {
                return this.individualAllItems
                    .filter(i => this.matchesEmployeeSearch(i, this.individualSearch))
                    .filter(i => this.individualFilter === 'all'
                        || (this.individualFilter === 'due' ? !i.isFullyPaid : i.isFullyPaid));
            },

            get individualAllItems() {
                if (!this.editingTransaction.items || !Array.isArray(this.editingTransaction.items)) return [];

                const byId = new Map(this.productionItems.map(it => [it.id, it]));

                // ค่าใช้จ่ายเพิ่มเติม are collected like a person — one row each, after the
                // employees, keyed 'x:<id>' (entries carry extra_charge_id) (2026-11-20)
                const extraRows = (Array.isArray(this.editingTransaction.extra_charges) ? this.editingTransaction.extra_charges : []).map(c => {
                    const key = 'x:' + c.id;
                    const price = parseFloat(c.amount) || 0;
                    const paid = this.itemPaidSoFar(key);
                    return {
                        id: key, isExtra: true, extraChargeId: c.id,
                        name: c.description, displayName: c.description,
                        price, paid, remaining: Math.max(0, price - paid), isFullyPaid: price > 0 && paid >= price,
                    };
                });

                return this.editingTransaction.items
                    .map(att => {
                        const display = byId.get(att.id) || byId.get(parseInt(att.id)) || att;
                        const price = this.billItemPrice(att.id, this.editingTransaction);
                        const paid = this.itemPaidSoFar(att.id);
                        return {
                            id: att.id,
                            cancelled: this.isItemCancelled(display),
                            deleted: this.isItemDeleted(display),
                            name: display.name || display.employeeNameTh || '-',
                            name_en: display.name_en,
                            title_en: display.title_en,
                            photo: display.photo,
                            nationality: display.nationality,
                            insurance_type: display.insurance_type,
                            passport: display.passport,
                            has_visa: display.has_visa,
                            last_step_name: display.last_step_name,
                            price: price,
                            paid: paid,
                            remaining: Math.max(0, price - paid),
                            isFullyPaid: price > 0 && paid >= price,
                            displayName: display.name_en
                                ? ((display.title_en ? display.title_en + ' ' : '') + display.name_en)
                                : (display.name || display.employeeNameTh || '-'),
                        };
                    })
                    .concat(extraRows);
            },

            get individualEffectiveAmount() {
                const t = this.editingTransaction;
                return Math.max(0, parseFloat(t.amount || 0) - parseFloat(t.discount_amount || 0) - parseFloat(t.credit_amount || 0));
            },
            get individualCollectedTotal() {
                return (this.editingTransaction.itemPayments || []).reduce((sum, p) => sum + parseFloat(p.amount || 0), 0);
            },
            get individualBillRemaining() {
                return Math.max(0, this.individualEffectiveAmount - this.individualCollectedTotal);
            },
            get individualProgress() {
                const worth = this.individualEffectiveAmount;
                return worth > 0 ? Math.min(100, Math.round(this.individualCollectedTotal / worth * 100)) : 0;
            },
            get individualPeopleCount() { return this.individualAllItems.filter(i => !i.isExtra).length; },
            get individualPaidPeople() { return this.individualAllItems.filter(i => !i.isExtra && i.isFullyPaid).length; },

            draftFor(itemId) {
                if (!this.individualDrafts[itemId]) this.individualDrafts[itemId] = { amount: '', notes: '' };
                return this.individualDrafts[itemId];
            },
            draftAmount(itemId) {
                const d = this.individualDrafts[itemId];
                const n = d ? parseFloat(d.amount) : 0;
                return n > 0 ? n : 0;
            },
            /** Typed more than this person still owes (only when they have a set price). */
            draftOver(item) {
                return item.price > 0 && this.draftAmount(item.id) > item.remaining + 0.005;
            },
            get individualDraftRows() {
                return this.individualAllItems
                    .filter(i => !i.isFullyPaid && this.draftAmount(i.id) > 0)
                    .map(i => i.isExtra
                        ? { extra_charge_id: i.extraChargeId, amount: this.draftAmount(i.id), notes: this.individualDrafts[i.id].notes || '' }
                        : { production_item_id: i.id, amount: this.draftAmount(i.id), notes: this.individualDrafts[i.id].notes || '' });
            },
            get individualDraftCount() { return this.individualDraftRows.length; },
            get individualDraftTotal() { return this.individualDraftRows.reduce((sum, r) => sum + r.amount, 0); },
            /** This round's Payment: typed now + any earlier entries not combined yet. */
            get individualRoundTotal() { return this.individualDraftTotal + this.pendingCollectionTotal; },

            fillAllIndividual() {
                this.individualCollectionItems.filter(i => !i.isFullyPaid && i.remaining > 0)
                    .forEach(i => { this.draftFor(i.id).amount = i.remaining; });
            },
            clearIndividualDrafts() { this.individualDrafts = this.freshIndividualDrafts(); },
            // One entry per person up front (not created lazily while the row
            // renders) so the row colour reacts as soon as an amount is typed.
            freshIndividualDrafts() {
                const drafts = {};
                (this.editingTransaction.items || []).forEach(i => { drafts[i.id] = { amount: '', notes: '' }; });
                (this.editingTransaction.extra_charges || []).forEach(c => { drafts['x:' + c.id] = { amount: '', notes: '' }; });
                return drafts;
            },

            icText(key) {
                try { return JSON.parse(this.$refs.individualCollectionModal.dataset.text)[key] || key; } catch (e) { return key; }
            },
            roundEntries(paymentId) {
                return (this.editingTransaction.itemPayments || []).filter(p => p.financial_payment_id == paymentId);
            },
            /** Entry belongs to a Payment whose receipt / tax invoice was issued — final. */
            isEntryLocked(entry) {
                if (!entry.financial_payment_id) return false;
                const pay = (this.editingTransaction.payments || []).find(p => p.id == entry.financial_payment_id);
                return !!(pay && pay.receipt_generated_at);
            },
            /** Row key of an entry: the person's item id, or 'x:<id>' for an additional charge. */
            entryKey(entry) {
                return entry.extra_charge_id ? 'x:' + entry.extra_charge_id : entry.production_item_id;
            },
            entryPersonName(entry) {
                const key = this.entryKey(entry);
                const item = this.individualAllItems.find(i => i.id == key);
                return item ? item.displayName : '-';
            },

            /** Sum of every per-employee entry recorded for this item, this transaction. */
            itemPaidSoFar(itemId) {
                const entries = (this.editingTransaction.itemPayments || []).filter(p => this.entryKey(p) == itemId);
                return entries.reduce((sum, p) => sum + parseFloat(p.amount || 0), 0);
            },

            /** Past entries for one employee, newest first — for the expandable history row. */
            itemHistoryEntries(itemId) {
                return (this.editingTransaction.itemPayments || [])
                    .filter(p => this.entryKey(p) == itemId)
                    .slice()
                    .sort((a, b) => new Date(b.paid_at) - new Date(a.paid_at) || b.id - a.id);
            },

            /** Entries collected but not yet rolled into a receipt (financial_payment_id still null). */
            get pendingCollectionEntries() {
                return (this.editingTransaction.itemPayments || []).filter(p => !p.financial_payment_id);
            },

            get pendingCollectionTotal() {
                return this.pendingCollectionEntries.reduce((sum, p) => sum + parseFloat(p.amount || 0), 0);
            },

            toggleItemHistory(itemId) {
                this.expandedItemHistoryId = this.expandedItemHistoryId === itemId ? null : itemId;
            },

            openIndividualCollectionModal() {
                // Opened via a button *inside* the already-open Payment modal.
                // Bootstrap's declarative data-bs-toggle="modal" auto-hides
                // whatever modal is currently open before showing the target,
                // which raced with this modal's own show and made it look like
                // the whole thing just closed on the first click. Showing it
                // directly via the JS API (same pattern as openPayModal/
                // openSelectionModal below) avoids that auto-hide entirely, so
                // this modal correctly stacks on top of the Payment modal.
                this.individualDrafts = this.freshIndividualDrafts();
                this.individualSearch = '';
                this.individualFilter = 'all';
                this.expandedItemHistoryId = null;
                this.individualRoundDate = this.todayYmd();
                this.finalizeBankAccountId = '';
                this.finalizeNotes = '';
                bootstrap.Modal.getOrCreateInstance(this.$refs.individualCollectionModal).show();
            },

            /** Take the server's copy of the bill after anything that changes its totals. */
            _applyCollectionResult(transaction) {
                this.editingTransaction = { ...this.editingTransaction, ...transaction, itemPayments: transaction.item_payments || [] };
                const idx = this.transactions.findIndex(t => t.id === transaction.id);
                if (idx !== -1) this.transactions[idx] = { ...this.transactions[idx], ...transaction };
            },

            /** Correct one person's payment; a combined Payment's total follows on the server. */
            openEntryEdit(entry) {
                const esc = (v) => String(v == null ? '' : v).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;');
                const date = entry.paid_at ? this.localYmd(new Date(entry.paid_at)) : this.todayYmd();
                this._safeFire({
                    title: this.icText('editTitle'),
                    html: `<div class="text-start">
                        <div class="small fw-bold mb-3">${esc(this.entryPersonName(entry))}</div>
                        <label class="form-label small mb-1">${esc(this.icText('amount'))}</label>
                        <div class="input-group mb-3"><span class="input-group-text">฿</span><input id="icEditAmount" type="number" step="0.01" min="0.01" class="form-control" value="${esc(entry.amount)}"></div>
                        <label class="form-label small mb-1">${esc(this.icText('date'))}</label>
                        <input id="icEditDate" type="date" class="form-control mb-3" value="${esc(date)}">
                        <label class="form-label small mb-1">${esc(this.icText('notes'))}</label>
                        <input id="icEditNotes" type="text" class="form-control" value="${esc(entry.notes)}">
                    </div>`,
                    showCancelButton: true,
                    confirmButtonText: this.icText('save'),
                    cancelButtonText: this.icText('cancel'),
                    preConfirm: () => {
                        const amount = document.getElementById('icEditAmount').value;
                        const paid_at = document.getElementById('icEditDate').value;
                        if (!(parseFloat(amount) > 0) || !paid_at) {
                            Swal.showValidationMessage(this.icText('needDate'));
                            return false;
                        }
                        return { amount, paid_at, notes: document.getElementById('icEditNotes').value };
                    },
                }).then((result) => {
                    if (!result.isConfirmed) return;
                    fetch(`/production/item-payments/${entry.id}`, {
                        method: 'PUT',
                        headers: { 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                        body: JSON.stringify(result.value),
                    })
                    .then(res => res.json().then(data => ({ ok: res.ok, data })))
                    .then(({ ok, data }) => {
                        if (!ok || !data.success) throw new Error(data.message || 'Error');
                        const list = this.editingTransaction.itemPayments;
                        const idx = list.findIndex(p => p.id === data.entry.id);
                        if (idx !== -1) list[idx] = data.entry;
                        if (data.transaction) this._applyCollectionResult(data.transaction);
                        Swal.fire({ toast: true, position: 'top', icon: 'success', title: this.icText('updated'), showConfirmButton: false, timer: 2500 });
                    })
                    .catch(err => this._safeFire({ title: 'Error', text: err.message, icon: 'error' }));
                });
            },

            deleteItemPaymentEntry(entry) {
                this._safeFire({
                    title: this.icText('deleteTitle'),
                    text: this.icText('deleteText'),
                    icon: 'warning',
                    showCancelButton: true,
                    cancelButtonText: this.icText('cancel'),
                    confirmButtonText: this.icText('deleteTitle').replace(/\?$/, ''),
                }).then((result) => {
                    if (!result.isConfirmed) return;
                    fetch(`/production/item-payments/${entry.id}`, {
                        method: 'DELETE',
                        headers: { 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json' }
                    })
                    .then(res => res.json().then(data => ({ ok: res.ok, data })))
                    .then(({ ok, data }) => {
                        if (!ok || !data.success) throw new Error(data.message || 'Error deleting payment');
                        this.editingTransaction.itemPayments = this.editingTransaction.itemPayments.filter(p => p.id !== entry.id);
                        if (data.transaction) {
                            this.editingTransaction.paid_amount = data.transaction.paid_amount;
                            this.editingTransaction.status = data.transaction.status;
                            this.editingTransaction.payments = data.transaction.payments;
                            const idx2 = this.transactions.findIndex(t => t.id === data.transaction.id);
                            if (idx2 !== -1) this.transactions[idx2] = { ...this.transactions[idx2], ...data.transaction };
                        }
                        Swal.fire({ toast: true, position: 'top', icon: 'success', title: 'Payment Deleted', showConfirmButton: false, timer: 2500 });
                    })
                    .catch(err => Swal.fire('Error', err.message, 'error'));
                });
            },

            /**
             * Save the round typed in the popup in one go: each person's entry
             * plus ONE Payment for the total — same effect (paid_amount, status,
             * ledger) as typing one lump amount into "Add Payment".
             */
            saveIndividualRound() {
                if (this.individualRoundTotal <= 0) return;
                if (this.individualAllItems.some(i => this.draftOver(i))) {
                    this._safeFire({ title: this.icText('overPerson'), icon: 'warning' });
                    return;
                }
                if (this.individualCollectedTotal + this.individualDraftTotal > this.individualEffectiveAmount + 0.005) {
                    this._safeFire({ title: this.icText('overBill'), icon: 'warning' });
                    return;
                }
                if (!this.individualRoundDate) {
                    this._safeFire({ title: this.icText('needDate'), icon: 'warning' });
                    return;
                }
                if (!this.finalizeBankAccountId) {
                    this._safeFire({
                        title: this.icText('noAccountTitle'),
                        text: this.icText('noAccountText'),
                        icon: 'warning',
                        showCancelButton: true,
                        cancelButtonText: this.icText('cancel'),
                        confirmButtonText: this.icText('saveAnyway'),
                    }).then((result) => {
                        if (result.isConfirmed) this._submitIndividualRound();
                    });
                    return;
                }
                this._submitIndividualRound();
            },

            _submitIndividualRound() {
                this.isFinalizingCollection = true;
                fetch(`/production/transactions/${this.editingTransaction.id}/item-payments/round`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json', 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        paid_at: this.individualRoundDate,
                        bank_account_id: this.finalizeBankAccountId || '',
                        notes: this.finalizeNotes || '',
                        rows: this.individualDraftRows,
                    })
                })
                .then(res => res.json().then(data => ({ ok: res.ok, data })))
                .then(({ ok, data }) => {
                    if (!ok || !data.success) throw new Error(data.message || 'Error');

                    this._applyCollectionResult(data.transaction);
                    this.individualDrafts = this.freshIndividualDrafts();
                    this.finalizeBankAccountId = '';
                    this.finalizeNotes = '';
                    // Back to the bill: the new Payment is right there in its list.
                    bootstrap.Modal.getOrCreateInstance(this.$refs.individualCollectionModal).hide();

                    Swal.fire({ toast: true, position: 'top', icon: 'success', title: this.icText('saved') + ': ' + this.formatCurrency(data.payment_amount), showConfirmButton: false, timer: 3500 });
                })
                .catch(err => this._safeFire({ title: 'Error', text: err.message, icon: 'error' }))
                .finally(() => this.isFinalizingCollection = false);
            },

            updateTransaction(extra = null) {
                const formData = new FormData();
                formData.append('_method', 'PUT');
                if (this.editingTransaction.amount !== undefined) {
                    formData.append('amount', this.editingTransaction.amount);
                }
                // Status follows the money (server) unless it was changed here by hand (2026-11-21).
                if (this.editingTransaction.status !== this.editStatusAsOpened) {
                    formData.append('status', this.editingTransaction.status);
                }
                if (extra) Object.keys(extra).forEach(k => { if (extra[k] !== null && extra[k] !== undefined && extra[k] !== '') formData.append(k, extra[k]); });
                formData.append('notes', this.editingTransaction.notes || '');
                formData.append('bank_account_id', this.editingTransaction.bank_account_id || '');
                formData.append('wht_status', this.editingTransaction.wht_status || 'not_required');
                formData.append('withholding_tax_amount', this.editingTransaction.withholding_tax_amount || '');
                // this installment's own tax (2026-11-30)
                formData.append('tax_vat_enabled', this.editingTransaction.tax_vat_enabled ? '1' : '0');
                formData.append('tax_vat_included', this.editingTransaction.tax_vat_included ? '1' : '0');
                formData.append('tax_vat_rate', this.editingTransaction.tax_vat_rate === '' || this.editingTransaction.tax_vat_rate == null ? '' : String(this.editingTransaction.tax_vat_rate));
                formData.append('tax_wht_enabled', this.editingTransaction.tax_wht_enabled ? '1' : '0');
                formData.append('tax_wht_rate', this.editingTransaction.tax_wht_rate === '' || this.editingTransaction.tax_wht_rate == null ? '' : String(this.editingTransaction.tax_wht_rate));
                formData.append('discount_amount', this.editingTransaction.discount_amount || 0);
                formData.append('discount_description', this.editingTransaction.discount_description || '');
                formData.append('payment_collection_mode', this.editingTransaction.payment_collection_mode || 'lump_sum');

                if (this.selectedFile) formData.append('slip_file', this.selectedFile);
                if (this.editingTransaction.wht_file) formData.append('wht_document', this.editingTransaction.wht_file);

                // the whole list is sent, even when empty, so ticking everyone off is saved too
                formData.append('sync_items', '1');
                this.selectedTransactionItems.forEach(val => {
                    if (String(val).startsWith('emp_')) {
                        formData.append('employee_ids[]', val.replace('emp_', ''));
                    } else {
                        formData.append('item_ids[]', val);
                    }
                });
                formData.append('extra_charges_json', JSON.stringify(this.editExtraCharges));
                const tierChanges = {};
                Object.keys(this.editTierOverrides).forEach(id => {
                    if (this.selectedTransactionItems.some(v => v == id)) tierChanges[id] = this.editTierOverrides[id]; // emp_X too (just added)
                });
                if (Object.keys(tierChanges).length) formData.append('item_tiers_json', JSON.stringify(tierChanges));

                fetch(`/production/transactions/${this.editingTransaction.id}`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json' },
                    body: formData
                })
                .then(res => res.json().then(data => ({ ok: res.ok, data })))
                .then(({ ok, data }) => {
                    // more money received than the bill is now worth → ask what to do with it
                    if (!ok && data.code === 'overpaid') {
                        this.askOverpayment(data).then(choice => { if (choice) this.updateTransaction(choice); });
                        return null;
                    }
                    if (!ok) throw new Error(data.message || ('HTTP ' + (data.status || '')));
                    return data;
                })
                .then(data => {
                    if (!data) return;
                    if(data.success) {
                        const idx = this.transactions.findIndex(t => t.id === data.transaction.id);
                        if(idx !== -1) this.transactions[idx] = data.transaction;
                        this.applyOtherTransactions(data.other_transactions);

                        this.editingTransaction = { ...data.transaction, itemPayments: data.transaction.item_payments || [] };
                        this.editStatusAsOpened = data.transaction.status;

                        if (data.transaction.items) {
                            data.transaction.items.forEach(newItem => {
                                const exists = this.productionItems.find(pi => pi.id === newItem.id);
                                if (!exists) {
                                    this.productionItems.push({
                                        id: newItem.id,
                                        name: newItem.employee ? (newItem.employee.name_th || newItem.employee.name_en) : 'New Item',
                                        employee_id: newItem.employee_id
                                    });
                                }
                            });
                        }

                        const payModal = bootstrap.Modal.getInstance(this.$refs.payModal);
                        if (payModal) payModal.hide();

                        const Toast = Swal.mixin({
                            toast: true,
                            position: 'top',
                            showConfirmButton: false,
                            timer: 3000,
                            timerProgressBar: true
                        });
                        Toast.fire({
                            icon: 'success',
                            title: 'Updated successfully'
                        });
                    } else {
                        throw new Error(data.message || 'Unknown error');
                    }
                })
                .catch(err => Swal.fire('Error', err.message, 'error'));
            },

            // --- Groups Logic ---
            addNewGroup() {
                this._safeFire({
                    title: 'ตั้งชื่อแท็บการเงินใหม่',
                    text: 'แท็บใช้แยกประเภทการวางบิล เช่น ค่าบริการ MOU, ค่ามัดจำ, งวดเปลี่ยนนายจ้าง',
                    input: 'text',
                    inputValue: '',
                    inputPlaceholder: 'เช่น "ค่าบริการ MOU พม่า" หรือ "งวดเปลี่ยนนายจ้าง"',
                    inputAttributes: { maxlength: 100, autocapitalize: 'off', autocorrect: 'off' },
                    showCancelButton: true,
                    confirmButtonText: 'สร้างแท็บ',
                    cancelButtonText: 'ยกเลิก',
                    confirmButtonColor: '#3b82f6',
                    inputValidator: (value) => {
                        const v = (value || '').trim();
                        if (!v) return 'กรุณาตั้งชื่อแท็บ';
                        if (v.length < 2) return 'ชื่อแท็บต้องยาวอย่างน้อย 2 ตัวอักษร';
                        if (this.financialGroups.some(g => (g.name || '').trim().toLowerCase() === v.toLowerCase())) {
                            return 'ชื่อแท็บนี้มีอยู่แล้ว — กรุณาเลือกชื่ออื่น';
                        }
                        return null;
                    }
                }).then((result) => {
                    if (result.isConfirmed && result.value) {
                        const name = result.value.trim();
                        fetch(`/production/${this.productionId}/financial-groups`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json' },
                            body: JSON.stringify({ name: name })
                        })
                        .then(res => { if (!res.ok) throw new Error('HTTP ' + res.status); return res.json(); })
                        .then(data => {
                            if (data.success) {
                                // Ensure reactivity and defaults for empty arrays
                                const newGroup = { ...data.group, transactions: [] };
                                this.financialGroups = [...this.financialGroups, newGroup];
                                this.switchGroup(newGroup.id);
                                Swal.fire({ toast: true, position: 'top', icon: 'success', title: 'สร้างแท็บ "' + name + '" แล้ว', showConfirmButton: false, timer: 2000 });
                            }
                        })
                        .catch(err => Swal.fire('Error', err.message, 'error'));
                    }
                });
            },

            deleteGroup(groupId) {
                this._safeFire({
                    title: 'ลบแท็บนี้?',
                    text: 'จะลบได้เฉพาะแท็บที่ไม่มีรายการเรียกเก็บเงินค้างอยู่',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    confirmButtonText: 'ยืนยันลบแท็บ',
                    cancelButtonText: 'ยกเลิก'
                }).then((result) => {
                    if (!result.isConfirmed) return;

                    fetch(`/production/${this.productionId}/financial-groups/${groupId}`, {
                        method: 'DELETE',
                        headers: { 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json' }
                    })
                    .then(async res => {
                        const data = await res.json().catch(() => ({}));
                        // 422 = tab still holds transactions — backend guards
                        // against orphaning installment rows. Surface the
                        // count breakdown so the operator knows what to clear.
                        if (res.status === 422 && data && data.transaction_count) {
                            const paid = data.paid_count || 0;
                            const pending = data.pending_count || 0;
                            Swal.fire({
                                icon: 'error',
                                title: 'ลบแท็บนี้ไม่ได้',
                                html: `
                                    <div class="text-start">
                                        <p class="mb-2">แท็บนี้ยังมีรายการเรียกเก็บเงินค้างอยู่ <strong>${data.transaction_count}</strong> รายการ</p>
                                        <ul class="mb-3">
                                            <li>ชำระ/รับเงินแล้วบางส่วน: <strong>${paid}</strong></li>
                                            <li>ยังไม่ชำระ: <strong>${pending}</strong></li>
                                        </ul>
                                        <p class="mb-0 text-muted small">กรุณาลบรายการเรียกเก็บทั้งหมดในแท็บนี้ก่อน แล้วจึงจะลบแท็บได้</p>
                                    </div>`,
                                confirmButtonText: 'เข้าใจแล้ว'
                            });
                            return;
                        }
                        if (!res.ok) throw new Error(data.message || ('HTTP ' + res.status));
                        if (data.success) {
                            this.financialGroups = this.financialGroups.filter(g => g.id !== groupId);
                            if (this.activeGroupId === groupId) {
                                this.activeGroupId = this.financialGroups.length > 0 ? this.financialGroups[0].id : null;
                                if(this.activeGroupId) this.switchGroup(this.activeGroupId);
                            }
                            Swal.fire('ลบเรียบร้อย', 'แท็บถูกลบแล้ว', 'success');
                        }
                    })
                    .catch(err => Swal.fire('Error', err.message, 'error'));
                });
            },

            renameGroup(groupId, currentName) {
                this._safeFire({
                    title: 'เปลี่ยนชื่อแท็บ',
                    text: 'ชื่อปัจจุบัน: ' + (currentName || '(ยังไม่ตั้งชื่อ)'),
                    input: 'text',
                    inputValue: currentName || '',
                    inputPlaceholder: 'เช่น "ค่าบริการ MOU พม่า" หรือ "งวดเปลี่ยนนายจ้าง"',
                    inputAttributes: { maxlength: 100, autocapitalize: 'off', autocorrect: 'off' },
                    showCancelButton: true,
                    confirmButtonText: 'บันทึก',
                    cancelButtonText: 'ยกเลิก',
                    confirmButtonColor: '#3b82f6',
                    inputValidator: (value) => {
                        const v = (value || '').trim();
                        if (!v) return 'กรุณาตั้งชื่อแท็บ';
                        if (v.length < 2) return 'ชื่อแท็บต้องยาวอย่างน้อย 2 ตัวอักษร';
                        if (v === (currentName || '').trim()) return 'ชื่อเดิม — กรุณาเปลี่ยนเป็นชื่อใหม่หรือกดยกเลิก';
                        if (this.financialGroups.some(g => g.id !== groupId && (g.name || '').trim().toLowerCase() === v.toLowerCase())) {
                            return 'ชื่อแท็บนี้มีอยู่แล้ว — กรุณาเลือกชื่ออื่น';
                        }
                        return null;
                    }
                }).then((result) => {
                    if (result.isConfirmed && result.value) {
                        const newName = result.value.trim();
                        fetch(`/production/${this.productionId}/financial-groups/${groupId}`, {
                            method: 'PUT',
                            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json' },
                            body: JSON.stringify({ name: newName })
                        })
                        .then(res => { if (!res.ok) throw new Error('HTTP ' + res.status); return res.json(); })
                        .then(data => {
                            if (data.success) {
                                 const group = this.financialGroups.find(g => g.id === groupId);
                                 if (group) {
                                     group.name = newName;
                                     // Trigger reactivity
                                     this.financialGroups = [...this.financialGroups];
                                 }
                                 Swal.fire({ toast: true, position: 'top', icon: 'success', title: 'เปลี่ยนชื่อเป็น "' + newName + '" แล้ว', showConfirmButton: false, timer: 2000 });
                            } else {
                                throw new Error(data.message || 'ไม่สามารถเปลี่ยนชื่อแท็บได้');
                            }
                        })
                        .catch(err => Swal.fire('Error', err.message, 'error'));
                    }
                });
            },

            // --- Pricing Logic ---
            addTier() {
                this.pricingTiers.push({ id: this.makeTierId(), price: 0, count: 0, note: '', item_ids: [] });
            },
            makeTierId() {
                return 't' + Math.random().toString(16).slice(2, 12);
            },
            // Mount Swal inside any open Bootstrap modal so its focus trap doesn't
            // fight with the textarea/input — otherwise typing is impossible.
            _swalTarget() {
                const openModal = this._topOpenModal();
                return openModal || document.body;
            },

            // When modals are stacked (e.g. Payment History opened on top of the
            // workflow Finance modal), querySelector('.modal.show') returns the
            // bottom one and Swal renders underneath the top modal. Pick the
            // top-most open modal instead: highest z-index, later in DOM wins ties.
            _topOpenModal() {
                const modals = Array.from(document.querySelectorAll('.modal.show'));
                let top = null;
                let topZ = -Infinity;
                modals.forEach((m) => {
                    const z = parseInt(window.getComputedStyle(m).zIndex, 10) || 0;
                    if (z >= topZ) { topZ = z; top = m; }
                });
                return top;
            },

            // Open Swal with Bootstrap-modal-aware config.
            // Bootstrap 5 modals install a focus trap (focusin listener) that yanks focus
            // back to the modal whenever it moves outside — preventing typing in Swal
            // inputs. We deactivate it while Swal is open and reactivate on close.
            // We also force-focus the Swal input on open (a bit late) to defeat any
            // rogue focus event that fires between Swal's own auto-focus and our
            // trap-deactivation.
            _safeFire(config) {
                const openModal = this._topOpenModal();
                const modalInstance = openModal && window.bootstrap ? bootstrap.Modal.getInstance(openModal) : null;
                const focusTrap = modalInstance && modalInstance._focustrap ? modalInstance._focustrap : null;

                if (focusTrap) {
                    try { focusTrap.deactivate(); } catch (e) { /* ignore */ }
                }

                const originalWillClose = config.willClose;
                const originalDidOpen = config.didOpen;
                const merged = Object.assign({}, config, {
                    heightAuto: false,
                    target: this._swalTarget(),
                    didOpen: (popup) => {
                        // If this Swal has an input/textarea, force focus into it after a beat.
                        // Bootstrap modal's focus trap can grab focus back milliseconds after
                        // Swal's own auto-focus — this timer wins the race.
                        setTimeout(() => {
                            const input = popup.querySelector('.swal2-input, .swal2-textarea, .swal2-file, .swal2-select');
                            if (input && typeof input.focus === 'function') {
                                input.focus();
                                if (typeof input.setSelectionRange === 'function' && typeof input.value === 'string') {
                                    try { input.setSelectionRange(input.value.length, input.value.length); } catch (e) { /* ignore */ }
                                }
                            }
                        }, 60);
                        if (typeof originalDidOpen === 'function') originalDidOpen(popup);
                    },
                    willClose: (popup) => {
                        if (focusTrap) {
                            try { focusTrap.activate(); } catch (e) { /* ignore */ }
                        }
                        if (typeof originalWillClose === 'function') originalWillClose(popup);
                    }
                });
                return Swal.fire(merged);
            },

            removeTier(index) {
                const tier = this.pricingTiers[index];
                const tierLabel = 'งวด ' + (index + 1) + (tier && tier.price ? ' (' + Number(tier.price).toLocaleString() + ' ฿)' : '');
                const assigned = tier && tier.item_ids ? tier.item_ids.length : 0;
                let warnHtml = '<div class="text-start">คุณต้องการลบ <strong>' + tierLabel + '</strong> ออกจากการตั้งค่าราคา ใช่หรือไม่?</div>';
                if (assigned > 0) {
                    warnHtml += '<div class="alert alert-warning small mt-3 mb-0 py-2 text-start"><i class="bi bi-exclamation-triangle-fill me-1"></i><strong>' + assigned + ' คน</strong> จะถูกถอดออกจากงวดนี้ — ต้องไป assign ใหม่ภายหลัง</div>';
                }
                if (tier && tier.note && tier.note.trim()) {
                    warnHtml += '<div class="text-muted small mt-2 text-start"><i class="bi bi-chat-quote me-1"></i>หมายเหตุที่มีอยู่: <em>"' + tier.note.substring(0, 60) + (tier.note.length > 60 ? '...' : '') + '"</em></div>';
                }
                this._safeFire({
                    title: 'ลบงวดราคานี้?',
                    html: warnHtml,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc2626',
                    cancelButtonColor: '#6c757d',
                    confirmButtonText: '<i class="bi bi-trash me-1"></i> ลบงวด',
                    cancelButtonText: 'ยกเลิก',
                    reverseButtons: true
                }).then((result) => {
                    if (!result.isConfirmed) return;
                    this.pricingTiers.splice(index, 1);
                    this.updateTotal();
                    Swal.fire({ toast: true, position: 'top', icon: 'success', title: 'ลบ ' + tierLabel + ' แล้ว — อย่าลืมกด Save Pricing', showConfirmButton: false, timer: 2500 });
                });
            },
            editTierNote(index) {
                const tier = this.pricingTiers[index];
                if (!tier) return;
                const tierLabel = 'งวด ' + (index + 1) + (tier.price ? ' (' + Number(tier.price).toLocaleString() + ' ฿)' : '');
                const escapeHtml = (s) => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
                this._safeFire({
                    title: 'หมายเหตุ — ' + tierLabel,
                    html: `
                        <div class="text-muted small mb-3 text-start px-1">
                            <i class="bi bi-info-circle me-1"></i>
                            หมายเหตุนี้จะแสดงในใบแจ้งหนี้ / ใบเสร็จ ที่ออกตามงวดนี้ด้วย
                        </div>
                        <textarea id="swal-tier-note"
                            class="swal2-textarea"
                            placeholder='เช่น "งวดมัดจำ 50%", "งวดเปลี่ยนนายจ้าง - ค่าใช้จ่ายเฉพาะ"'
                            maxlength="500"
                            style="width: 100%; min-height: 180px; max-height: 360px; padding: 12px 14px; font-size: 0.95rem; line-height: 1.5; resize: vertical; box-sizing: border-box; margin: 0; display: block;">${escapeHtml(tier.note || '')}</textarea>
                        <div class="d-flex justify-content-between small text-muted mt-2 px-1">
                            <span><i class="bi bi-keyboard me-1"></i>กด Ctrl+Enter เพื่อบันทึก</span>
                            <span><span id="swal-tier-note-count">0</span> / 500</span>
                        </div>
                    `,
                    showCancelButton: true,
                    confirmButtonText: '<i class="bi bi-check-lg me-1"></i> บันทึก',
                    cancelButtonText: 'ยกเลิก',
                    confirmButtonColor: '#3b82f6',
                    cancelButtonColor: '#6c757d',
                    reverseButtons: true,
                    width: '600px',
                    focusConfirm: false,
                    didOpen: () => {
                        const ta = document.getElementById('swal-tier-note');
                        const counter = document.getElementById('swal-tier-note-count');
                        if (ta) {
                            // Force focus into textarea (defeats parent Bootstrap modal focus trap)
                            setTimeout(() => {
                                ta.focus();
                                // Move cursor to end of existing text
                                ta.setSelectionRange(ta.value.length, ta.value.length);
                            }, 50);
                            const setCount = () => { if (counter) counter.textContent = ta.value.length; };
                            setCount();
                            ta.addEventListener('input', setCount);
                            ta.addEventListener('keydown', (e) => {
                                if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
                                    e.preventDefault();
                                    Swal.clickConfirm();
                                }
                            });
                        }
                    },
                    preConfirm: () => {
                        const ta = document.getElementById('swal-tier-note');
                        return ta ? ta.value : '';
                    }
                }).then((result) => {
                    if (!result.isConfirmed) return;
                    const newNote = (result.value || '').trim();
                    tier.note = newNote;
                    // Trigger Alpine reactivity for in-place display refresh
                    this.pricingTiers = [...this.pricingTiers];
                    if (this.pricingTiers[index]) {
                        this.pricingTiers[index].note = newNote;
                    }
                    Swal.fire({ toast: true, position: 'top', icon: 'success', title: 'อัพเดตหมายเหตุแล้ว — อย่าลืมกด Save Pricing', showConfirmButton: false, timer: 2500 });
                });
            },
            get tierCountSum() {
                // Use item_ids.length for accurate count (including global invisible ones)
                return this.pricingTiers.reduce((sum, t) => sum + (t.item_ids ? t.item_ids.length : 0), 0);
            },

            // Manage Employees Modal Actions
            openManageEmployeesModal(index) {
                this.activeTierIndex = index;
                this.modalSearch = '';
                this.showDraftEmployeeForm = false;
                this.resetDraftEmployeeForm();

                // Initialize selection with CURRENT TIER items
                // But filtered by visibility (only select items that are in the modal)
                const currentTierIds = this.pricingTiers[index].item_ids || [];
                const visibleIds = this.allEmployeesForTier.map(e => e.id);

                // Pre-select items that are currently in the tier AND visible in the modal
                this.modalSelectedIds = currentTierIds.filter(id => {
                    // Check if id exists in visibleIds (handle string/int conversion)
                    return visibleIds.includes(id) || visibleIds.includes(parseInt(id));
                });

                const el = document.getElementById('manageEmployeesModal-' + this.productionId);
                if (el && typeof bootstrap !== 'undefined') {
                    const modal = bootstrap.Modal.getOrCreateInstance(el);
                    modal.show();
                }
            },

            saveTierSelection() {
                if (this.activeTierIndex === null) return;
                this.assignItemsToTier(this.activeTierIndex, this.modalSelectedIds);

                const el = document.getElementById('manageEmployeesModal-' + this.productionId);
                if (el && typeof bootstrap !== 'undefined') {
                    const inst = bootstrap.Modal.getInstance(el);
                    if (inst) inst.hide();
                }
            },

            resetDraftEmployeeForm() {
                this.draftEmployeeForm = { name_th: '', name_en: '', title_en: '', nationality: '', passport: '', id_number: '', work_permit: '', photo: null };
            },

            onDraftEmployeePhotoChange(event) {
                this.draftEmployeeForm.photo = event.target.files[0] || null;
            },

            // Adds a "draft" person (no real Employee record yet) to this order's
            // pool and pre-selects them in the modal — manual bills only. See
            // ProductionController::storeDraftEmployee() for the matching guard.
            submitDraftEmployee() {
                const f = this.draftEmployeeForm;
                if (!f.name_th.trim() && !f.name_en.trim()) {
                    if (typeof showToast === 'function') showToast('Please enter at least one name (Thai or English).', 'danger');
                    return;
                }
                if (!this.activeGroupId) return;

                this.draftEmployeeSaving = true;
                const formData = new FormData();
                formData.append('name_th', f.name_th.trim());
                formData.append('name_en', f.name_en.trim());
                formData.append('title_en', f.title_en.trim());
                formData.append('nationality', f.nationality.trim());
                formData.append('passport', f.passport.trim());
                formData.append('id_number', f.id_number.trim());
                formData.append('work_permit', f.work_permit.trim());
                if (f.photo) formData.append('photo', f.photo);

                fetch(`/production/${this.productionId}/financial-groups/${this.activeGroupId}/draft-employee`, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json' },
                    body: formData,
                })
                .then(res => res.json())
                .then(data => {
                    if (!data.success) throw new Error(data.message || 'Failed');
                    const item = data.item;
                    this.productionItems.push({
                        id: item.id,
                        name: item.name_th || item.name_en || 'Temporary Worker',
                        name_en: item.name_en,
                        title_en: item.title_en,
                        photo: item.photo_url || '',
                        nationality: item.nationality,
                        insurance_type: '',
                        passport: item.passport,
                        has_visa: false,
                        employee_id: null,
                        last_step_name: null,
                        status: 'pending',
                        work_permit: item.work_permit,
                        id_number: item.id_number,
                        ra_number: '',
                        reference_id: '',
                    });
                    // Pre-select the new person for the tier currently being edited.
                    this.modalSelectedIds.push(item.id);
                    this.resetDraftEmployeeForm();
                    this.showDraftEmployeeForm = false;
                })
                .catch(err => {
                    console.error(err);
                    if (typeof showToast === 'function') showToast('Failed to add the draft person.', 'danger');
                })
                .finally(() => { this.draftEmployeeSaving = false; });
            },

            // --- Advance Logic ---
            addAdvanceItem() {
                this.advanceItems.push({ description: '', quantity: 1, unit_price: 0 });
            },
            removeAdvanceItem(index) {
                this.advanceItems.splice(index, 1);
                this.updateTotal();
            },

            makeFixedItemId() {
                return 'fx_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 7);
            },
            addFixedItem() {
                this.fixedItems.push({ id: this.makeFixedItemId(), description: '', amount: 0 });
                this.updateTotal();
            },
            removeFixedItemById(id) {
                const idx = this.fixedItems.findIndex(it => it.id === id);
                if (idx !== -1) this.fixedItems.splice(idx, 1);
                this.updateTotal();
            },
            // A fixed item is "used" once it's part of an active (non-cancelled) installment's
            // line_items — mirrors billedItemIds for per-head employees: fully derived, no manual
            // flag to keep in sync, so deleting that installment makes the item available again automatically.
            get usedFixedItemIds() {
                const ids = new Set();
                this.transactions.forEach(t => {
                    if (t.status === 'cancelled') return;
                    if (Array.isArray(t.line_items)) {
                        t.line_items.forEach(li => { if (li.fixed_item_id) ids.add(li.fixed_item_id); });
                    }
                });
                return ids;
            },
            get availableFixedItems() {
                const used = this.usedFixedItemIds;
                return this.fixedItems.filter(it => !used.has(it.id));
            },
            // Checkbox toggle in "Add Installment" — picking/unpicking a saved fixed item
            // recomputes the installment's amount from the sum of what's currently picked.
            toggleFixedItemForNewTransaction(item) {
                const idx = this.selectedFixedItemIds.indexOf(item.id);
                if (idx === -1) {
                    this.selectedFixedItemIds.push(item.id);
                } else {
                    this.selectedFixedItemIds.splice(idx, 1);
                }
                const total = this.selectedFixedItemIds.reduce((sum, id) => {
                    const fi = this.fixedItems.find(x => x.id === id);
                    return sum + (fi ? (parseFloat(fi.amount) || 0) : 0);
                }, 0);
                this.newTransaction.amount = total;
            },

            /** An installment's tax (its own; none saved → the tab's settings). (2026-11-30) */
            billTax(t) {
                const own = t && t.tax_vat_enabled !== null && t.tax_vat_enabled !== undefined;
                const num = (v, d) => (v === null || v === undefined || v === '' || isNaN(parseFloat(v))) ? d : parseFloat(v);
                if (own) {
                    return {
                        vatEnabled: !!t.tax_vat_enabled && t.tax_vat_enabled !== '0', vatIncluded: !!t.tax_vat_included && t.tax_vat_included !== '0',
                        vatRate: num(t.tax_vat_rate, 7), whtEnabled: !!t.tax_wht_enabled && t.tax_wht_enabled !== '0', whtRate: num(t.tax_wht_rate, 3),
                    };
                }
                return { vatEnabled: !!this.vatEnabled, vatIncluded: !!this.vatIncluded, vatRate: num(this.vatRate, 7), whtEnabled: !!this.whtEnabled, whtRate: num(this.whtRate, 3) };
            },
            /** base / VAT / total / WHT / net of an amount — the same sums as the documents. */
            taxSplit(amount, tx) {
                amount = parseFloat(amount) || 0;
                let base, vat, total;
                if (!tx.vatEnabled || tx.vatRate <= 0) { base = amount; vat = 0; total = amount; }
                else if (tx.vatIncluded) { total = amount; base = amount / (1 + tx.vatRate / 100); vat = total - base; }
                else { base = amount; vat = amount * (tx.vatRate / 100); total = base + vat; }
                const wht = tx.whtEnabled ? base * (tx.whtRate / 100) : 0;
                return { base, vat, total, wht, net: total - wht };
            },
            get editTaxPreview() {
                const t = this.editingTransaction || {};
                const tx = this.billTax({ ...t, tax_vat_enabled: t.tax_vat_enabled === undefined ? null : t.tax_vat_enabled });
                return this.taxSplit((parseFloat(t.amount) || 0) - (parseFloat(t.discount_amount) || 0), tx);
            },

            updateTotal() {
                let gross = 0;
                if (this.pricingMode === 'per_head') {
                    // the employees ON the installments with a price — tiers are only price
                    // options now, nobody is counted in a tier before billing (2026-11-30)
                    gross = this.incomeTransactions.reduce((sum, t) => sum + (t.items || []).reduce((s, i) =>
                        s + (this.billItemPriced(i.id, t) ? this.billItemPrice(i.id, t) : 0), 0), 0);
                    gross = Math.round(gross * 100) / 100;
                } else {
                    gross = parseFloat(this.fixedTotal) || 0;
                }
                this.baseTotal = gross;

                // per-head: VAT / WHT of each installment's people at that installment's own tax
                // (2026-11-30) — installments made before carry the tab's settings, so the
                // figures are the same as before until someone changes an installment's tax
                if (this.pricingMode === 'per_head' && !(parseFloat(this.discount) > 0)) {
                    let sub = 0, vat = 0, tot = 0, wht = 0;
                    this.incomeTransactions.forEach(t => {
                        const g = (t.items || []).reduce((s, i) => s + (this.billItemPriced(i.id, t) ? this.billItemPrice(i.id, t) : 0), 0);
                        const x = this.taxSplit(g, this.billTax(t));
                        sub += x.base; vat += x.vat; tot += x.total; wht += x.wht;
                    });
                    this.subtotalAmount = sub;
                    this.vatAmount = vat;
                    this.totalAmount = tot;
                    this.whtAmount = wht;
                    this.netReceivable = tot - wht;
                    this.advanceTotal = this.advanceItems.reduce((sum, item) => sum + ((parseFloat(item.quantity) || 0) * (parseFloat(item.unit_price) || 0)), 0);
                    this.grandTotalReceivable = this.netReceivable + this.advanceTotal;
                    return;
                }

                let netBase = Math.max(0, gross - (parseFloat(this.discount) || 0));

                if (!this.vatEnabled) {
                    this.totalAmount = netBase;
                    this.subtotalAmount = netBase;
                    this.vatAmount = 0;
                } else if (this.vatIncluded) {
                    this.totalAmount = netBase;
                    this.subtotalAmount = netBase / (1 + (this.vatRate / 100));
                    this.vatAmount = this.totalAmount - this.subtotalAmount;
                } else {
                    this.subtotalAmount = netBase;
                    this.vatAmount = netBase * (this.vatRate / 100);
                    this.totalAmount = this.subtotalAmount + this.vatAmount;
                }

                if (this.whtEnabled) {
                    this.whtAmount = this.subtotalAmount * (this.whtRate / 100);
                } else {
                    this.whtAmount = 0;
                }

                this.netReceivable = this.totalAmount - this.whtAmount;

                this.advanceTotal = this.advanceItems.reduce((sum, item) => {
                    return sum + ((parseFloat(item.quantity) || 0) * (parseFloat(item.unit_price) || 0));
                }, 0);

                this.grandTotalReceivable = this.netReceivable + this.advanceTotal;
            },

            get filteredTransactions() {
                if (!this.activeGroupId) return [];
                return this.transactions.filter(t => t.production_financial_group_id == this.activeGroupId);
            },

            get modalFilteredTransactions() {
                if (this.documentTypeToGenerate === 'advance_receipt') {
                    return this.filteredTransactions.filter(t => t.type === 'advance_payment');
                }
                return this.filteredTransactions;
            },

            get incomeTransactions() {
                return this.filteredTransactions.filter(t => ['installment', 'down_payment', 'full_payment'].includes(t.type));
            },

            get advanceTransactions() {
                return this.filteredTransactions.filter(t => t.type === 'advance_payment');
            },

            // A fully paid installment stays in the list for 24 hours after it
            // became paid (fully_paid_at, kept by FinancialTransaction), then
            // moves under the "Fully paid" tab so the list doesn't keep growing.
            // Display only — totals still use every transaction.
            isArchivedPaid(t) {
                return t.status === 'paid' && !!t.fully_paid_at
                    && (Date.now() - new Date(t.fully_paid_at).getTime()) >= 24 * 3600 * 1000;
            },
            paidMoveHoursLeft(t) {
                if (t.status !== 'paid' || !t.fully_paid_at) return null;
                const left = 24 - (Date.now() - new Date(t.fully_paid_at).getTime()) / 3600000;
                return left > 0 ? Math.ceil(left) : null;
            },
            get shownIncomeTransactions() {
                return this.incomeTransactions.filter(t => this.isShownInView(t));
            },
            get shownAdvanceTransactions() {
                return this.advanceTransactions.filter(t => this.isShownInView(t));
            },
            isShownInView(t) {
                if (this.txnView !== 'paid') return !this.isArchivedPaid(t);
                if (!this.isArchivedPaid(t)) return false;
                const m = this.effectivePaidMonth;
                return m === 'all' || this.paidMonthKey(t) === m;
            },

            // "Fully paid" tab grouped by the month each installment became
            // fully paid — month picker (latest month first) + per-month totals,
            // so the tab doesn't turn into one endless list.
            paidMonthKey(t) {
                if (!t.fully_paid_at) return 'none';
                const d = new Date(t.fully_paid_at);
                return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0');
            },
            paidMonthLabel(key) {
                if (key === 'none') return this.paidNoDateLabel || '-';
                const [y, m] = key.split('-').map(Number);
                const lang = document.documentElement.lang || 'th';
                return new Date(y, m - 1, 1).toLocaleDateString(lang === 'th' ? 'th-TH' : lang, { month: 'long', year: 'numeric' });
            },
            get paidMonths() {
                const buckets = {};
                this.filteredTransactions.filter(t => this.isArchivedPaid(t)).forEach(t => {
                    const key = this.paidMonthKey(t);
                    const b = buckets[key] || (buckets[key] = { key, count: 0, net: 0, paid: 0 });
                    b.count++;
                    b.net += parseFloat(t.amount || 0) - parseFloat(t.discount_amount || 0) - parseFloat(t.credit_amount || 0);
                    b.paid += parseFloat(t.paid_amount || 0);
                });
                return Object.values(buckets)
                    .sort((a, b) => (a.key === 'none') - (b.key === 'none') || b.key.localeCompare(a.key))
                    .map(b => ({ ...b, label: this.paidMonthLabel(b.key) }));
            },
            get effectivePaidMonth() {
                const months = this.paidMonths;
                if (this.paidMonth === 'all') return 'all';
                if (this.paidMonth && months.some(m => m.key === this.paidMonth)) return this.paidMonth;
                return months.length ? months[0].key : 'all';
            },
            get paidMonthSummary() {
                const m = this.effectivePaidMonth;
                const rows = m === 'all' ? this.paidMonths : this.paidMonths.filter(x => x.key === m);
                return rows.reduce((a, r) => ({ count: a.count + r.count, net: a.net + r.net, paid: a.paid + r.paid }), { count: 0, net: 0, paid: 0 });
            },
            get archivedPaidCount() {
                return this.filteredTransactions.filter(t => this.isArchivedPaid(t)).length;
            },
            get activeTxnCount() {
                return this.filteredTransactions.length - this.archivedPaidCount;
            },

            // Grand total receivable is built from this — it must stay stable (sum of EVERY
            // configured item, used or not) so invoicing part of the project never shrinks the
            // total the client owes. Mirrors per-head: billed employees still count toward their tier.
            get fixedTotal() {
                return this.fixedItems.reduce((sum, it) => sum + (parseFloat(it.amount) || 0), 0);
            },
            // Display-only sum for the left panel's own footer — just the rows still visible
            // there (not yet pulled into an installment), so it reads 0 once everything's billed.
            get unusedFixedItemsTotal() {
                return this.availableFixedItems.reduce((sum, it) => sum + (parseFloat(it.amount) || 0), 0);
            },
            get totalPaidAmount() {
                return this.filteredTransactions.reduce((sum, t) => sum + parseFloat(t.paid_amount || 0), 0);
            },
            // Sum of issued credit notes against these transactions (see
            // CreditNoteService — credit_amount is recomputed server-side,
            // never edited directly here). Netted out of the balance due
            // exactly like a payment would be.
            get totalCreditAmount() {
                return this.filteredTransactions.reduce((sum, t) => sum + parseFloat(t.credit_amount || 0), 0);
            },
            get remainingBalance() {
                return Math.max(0, this.grandTotalReceivable - this.totalPaidAmount - this.totalCreditAmount);
            },
            get advancePaid() {
                return this.advanceTransactions.reduce((sum, t) => sum + parseFloat(t.paid_amount || 0), 0);
            },
            get advanceRemaining() {
                return Math.max(0, this.advanceTotal - this.advancePaid);
            },
            get scheduledAmount() {
                return this.filteredTransactions.reduce((sum, t) => sum + parseFloat(t.amount || 0), 0);
            },
            get remainingSchedule() {
                return Math.max(0, this.grandTotalReceivable - this.scheduledAmount);
            },
            get isFullyScheduled() {
                return Math.abs(this.grandTotalReceivable - this.scheduledAmount) < 1;
            },
            get headerNameDisplay() {
                if (this.useCustomHeader) return this.customHeader.name || 'Custom Header';
                if (this.customHeader.biller_profile_id) return 'Selected Profile';
                return this.selectedProfileId ? 'Selected System Profile' : 'Default Profile';
            },
            get customerNameDisplay() {
                 return this.useCustomCustomer ? (this.customCustomerData.name || 'Custom Client') : 'Default (Employer)';
            },
            get customCustomer() {
                 return this.useCustomCustomer;
            },

            saveFinancialData() {
                if (!this.activeGroupId) {
                    Swal.fire('Error', 'Please select a financial tab first.', 'error');
                    return;
                }
                this.isSavingSettings = true;
                const payload = {
                    pricing_mode: this.pricingMode,
                    fixed_base_amount: this.fixedTotal,
                    fixed_items: this.fixedItems,
                    pricing_tiers: this.pricingTiers,
                    discount: this.discount,
                    vat_enabled: this.vatEnabled,
                    vat_included: this.vatIncluded,
                    vat_rate: parseFloat(this.vatRate),
                    wht_enabled: this.whtEnabled,
                    wht_rate: this.whtRate,
                    advance_items: this.advanceItems,
                    custom_header: this.useCustomHeader ? this.customHeader : (this.customHeader.biller_profile_id || this.customHeader.customer_profile_id ? { biller_profile_id: this.customHeader.biller_profile_id, customer_profile_id: this.customHeader.customer_profile_id } : null),
                    profile_id: this.selectedProfileId,
                    customer_override: this.useCustomCustomer ? this.customCustomerData : null
                };

                fetch(`/production/${this.productionId}/financial-groups/${this.activeGroupId}`, {
                    method: 'PUT',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json' },
                    body: JSON.stringify(payload)
                })
                .then(res => { if (!res.ok) throw new Error('HTTP ' + res.status); return res.json(); })
                .then(data => {
                    if (data.success) {
                        if (data.group) {
                            const idx = this.financialGroups.findIndex(g => g.id === this.activeGroupId);
                            if (idx !== -1) {
                                this.financialGroups[idx] = data.group;
                                this.switchGroup(this.activeGroupId);
                            }
                        }

                        if (data.new_items && Array.isArray(data.new_items)) {
                            data.new_items.forEach(newItem => {
                                const exists = this.productionItems.find(pi => pi.id === newItem.id);
                                if (!exists) {
                                    this.productionItems.push({
                                        id: newItem.id,
                                        name: newItem.name,
                                        name_en: newItem.name_en,
                                        title_en: newItem.title_en,
                                        photo: newItem.photo,
                                        nationality: newItem.nationality,
                                        employee_id: newItem.employee_id
                                    });
                                }
                            });
                        }

                        const Toast = Swal.mixin({
                            toast: true,
                            position: 'top',
                            showConfirmButton: false,
                            timer: 3000,
                            timerProgressBar: true
                        });
                        Toast.fire({
                            icon: 'success',
                            title: 'Settings updated'
                        });
                    }
                })
                .catch(err => Swal.fire('Error', 'Failed to save settings', 'error'))
                .finally(() => this.isSavingSettings = false);
            },

            handleFileSelect(e) { this.selectedFile = e.target.files[0]; },
            deleteTransaction(id) {
                this._safeFire({
                    title: 'Are you sure?',
                    text: 'This transaction will be permanently deleted.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    confirmButtonText: 'Yes, delete it!'
                }).then((result) => {
                    if (result.isConfirmed) {
                        fetch(`/production/transactions/${id}`, {
                            method: 'DELETE',
                            headers: { 'X-CSRF-TOKEN': this.csrfToken, 'Accept': 'application/json' }
                        })
                        .then(res => res.json().catch(() => ({})).then(data => { if (!res.ok && !data.message) throw new Error('HTTP ' + res.status); return data; }))
                        .then(data => {
                            if(data.success) {
                                this.transactions = this.transactions.filter(t => t.id !== id);
                                Swal.fire('Deleted!', 'Transaction has been deleted.', 'success');
                            } else {
                                throw new Error(data.message || 'Failed to delete transaction');
                            }
                        })
                        .catch(err => Swal.fire('Error', err.message, 'error'));
                    }
                });
            },
            formatCurrency(val) {
                return new Intl.NumberFormat('th-TH', { style: 'currency', currency: 'THB' }).format(val);
            },
            formatDate(date) { return date ? new Date(date).toLocaleDateString('th-TH') : '-'; },
            formatType(type) {
                const map = {
                    installment: 'Installment (งวดงาน)',
                    down_payment: 'Down Payment (มัดจำ)',
                    full_payment: 'Full Payment (จ่ายเต็ม)',
                    advance_payment: 'Advance Payment (เงินสำรองจ่าย)'
                };
                return map[type] || type;
            },
            formatStatus(status) {
                const map = { pending: 'Pending', partial: 'Partial', paid: 'Paid', overdue: 'Overdue' };
                return map[status] || status;
            },
            statusClass(status) {
                const map = { pending: 'bg-secondary', partial: 'bg-warning text-dark', paid: 'bg-success', overdue: 'bg-danger' };
                return map[status] || 'bg-light text-dark';
            },
            // ── Quotation from the price tiers (2026-11-30) ──────────────────────
            openQuoteBuilder() {
                if (!this.quoteRows.length || this.quoteRows.some(r => !this.tierById(r.tier))) {
                    this.quoteRows = this.pricingTiers.map(t => ({ tier: t.id, qty: 0, employees: [] }));
                }
                this.quotePickOpen = null;
                this.quoteSearch = '';
                bootstrap.Modal.getOrCreateInstance(this.$refs.quoteBuilderModal).show();
            },
            /** Everyone of this job card, once (job items and the employer's people listed here). */
            get quoteEmployees() {
                const seen = new Map();
                const add = (empId, src) => {
                    if (!empId || seen.has(String(empId))) return;
                    seen.set(String(empId), { id: empId, name: src.name_en ? ((src.title_en ? src.title_en + ' ' : '') + src.name_en) : (src.name || ''), photo: src.photo, passport: src.passport, cancelled: this.isCancelledStatus ? this.isCancelledStatus(src.status) : false });
                };
                this.productionItems.forEach(i => add(i.employee_id, i));
                this.employees.forEach(e => add(e.id, e));
                return Array.from(seen.values());
            },
            quoteRowQty(row) {
                return Math.max(parseInt(row.qty, 10) || 0, row.employees.length);
            },
            quoteRowTotal(row) {
                const t = this.tierById(row.tier);
                return t ? this.quoteRowQty(row) * (parseFloat(t.price) || 0) : 0;
            },
            get quoteTotal() {
                return this.quoteRows.reduce((s, r) => s + this.quoteRowTotal(r), 0);
            },
            get quoteHeadcount() {
                return this.quoteRows.reduce((s, r) => s + this.quoteRowQty(r), 0);
            },
            /** Tick / untick someone for a row — a person is in one row only. */
            toggleQuoteEmployee(row, empId) {
                const has = row.employees.some(id => String(id) === String(empId));
                this.quoteRows.forEach(r => { r.employees = r.employees.filter(id => String(id) !== String(empId)); });
                if (!has) row.employees.push(empId);
            },
            quoteEmployeeRow(empId) {
                const i = this.quoteRows.findIndex(r => r.employees.some(id => String(id) === String(empId)));
                return i === -1 ? null : i;
            },
            generateQuote() {
                const lines = this.quoteRows
                    .filter(r => this.quoteRowQty(r) > 0 && this.tierById(r.tier))
                    .map(r => ({ tier: r.tier, qty: this.quoteRowQty(r), employees: r.employees }));
                if (!lines.length) {
                    this._safeFire({ icon: 'info', title: this.ftText('quoteEmpty'), confirmButtonText: 'OK' });
                    return;
                }
                const named = lines.some(l => l.employees.length);
                this.openDocument('quotation', null, this.quoteWithAdvance ? 'combined' : 'service_only', this.quoteIncludeList && named, false, null, this.quotationShowTotal, false, { lines });
                const inst = bootstrap.Modal.getInstance(this.$refs.quoteBuilderModal);
                if (inst) inst.hide();
            },

            openSelectionModal(type) {
                this.documentTypeToGenerate = type;
                this.selectedTransactionIds = [];
                this.includeEmployeeList = false;
                this.docVariant = 'invoice'; // reset เริ่มต้นเป็นเอกสารธรรมดา
                this.documentDate = this.todayYmd();
                this.$nextTick(() => this.syncDocDatePickers());
                bootstrap.Modal.getOrCreateInstance(this.$refs.docSelectionModal).show();
            },
            todayYmd() {
                return this.localYmd(new Date());
            },
            // Document-date inputs: same picker as the rest of the app, but the
            // calendar opens inside the dropdown (static) so picking a day
            // doesn't close the menu, and future dates can't be chosen.
            docDatePicker(el) {
                setTimeout(() => {
                    if (typeof flatpickr !== 'function' || el._docDatePicker) return;
                    if (el._flatpickr) el._flatpickr.destroy();
                    el._docDatePicker = flatpickr(el, {
                        locale: 'th', dateFormat: 'Y-m-d', altInput: true, altFormat: 'd/m/Y',
                        allowInput: true, disableMobile: true, static: true, maxDate: 'today',
                        onChange: (dates, str, inst) => {
                            inst.element.dispatchEvent(new Event('input', { bubbles: true }));
                            inst.element.dispatchEvent(new Event('change', { bubbles: true }));
                            this.$nextTick(() => this.syncDocDatePickers());
                        },
                    });
                    if (el.value) el._docDatePicker.setDate(el.value, false);
                }, 0);
            },
            // The tax-invoice / receipt menus and the selection window share
            // documentDate — show the same day in every one of them.
            syncDocDatePickers() {
                const v = this.documentDate || this.todayYmd();
                (this.$root || document).querySelectorAll('[data-doc-date-shared]').forEach(el => {
                    if (el._docDatePicker && el.value !== v) el._docDatePicker.setDate(v, false);
                });
            },
            localYmd(d) {
                return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
            },
            // Receipts and other paid-side documents can be back-dated; bills/quotations always use today.
            documentTypeTakesDate(type) {
                return !['invoice', 'quotation', 'reminder'].includes(type);
            },
            paymentDocDate(pay) {
                if (this.paymentDocDates[pay.id]) return this.paymentDocDates[pay.id];
                if (!pay.paid_at) return this.todayYmd();
                // paid_at arrives as UTC ("…T17:00:00Z" = next day in Thailand) — use the local date.
                const d = new Date(pay.paid_at);
                return isNaN(d) ? String(pay.paid_at).slice(0, 10) : this.localYmd(d);
            },
            openCreateInvoiceModal(t) {
                this.invoiceModalTransactionId = t.id;
                this.invoiceModalLabel = `${this.formatType(t.type)} — ${this.formatCurrency(t.amount)}`;
                this.invoiceModalIncludeList = false;
                this.invoiceModalVariant = 'invoice'; // reset เริ่มต้น

                // --- Reset payment-method state ---
                this.invoiceModalUsingCash = false;
                this.invoiceModalUsingTransfer = false;
                this.invoiceModalUsingPromptPay = false;
                this.invoiceModalPromptPayId = '';
                this.invoiceModalTransferList = [];
                this.invoiceModalBankPickerOpen = false;
                this.invoiceModalBankSearch = '';
                this.invoiceModalShowCustomBank = false;
                this.invoiceModalCustomBank = { bank_name:'', account_name:'', account_number:'' };
                this.invoiceModalProfileBanks = [];

                // Resolve which biller profile is in effect for this group so we
                // know whose bank accounts to offer in the picker.
                this.invoiceModalBillerProfileId = this.customHeader?.biller_profile_id || null;
                if (this.invoiceModalBillerProfileId) {
                    this.loadInvoiceProfileBanks();
                }
                // Lazy-load preset Thai banks once per session.
                if (this.invoiceModalThaiBanks.length === 0) {
                    this.loadInvoiceThaiBanks();
                }

                bootstrap.Modal.getOrCreateInstance(this.$refs.createInvoiceModal).show();
            },

            async loadInvoiceProfileBanks() {
                try {
                    const res = await fetch(`/finance/api/profiles/${this.invoiceModalBillerProfileId}/bank-accounts`, {
                        headers: { 'Accept': 'application/json' },
                    });
                    if (res.ok) {
                        this.invoiceModalProfileBanks = await res.json();
                    }
                } catch (e) { console.error('loadInvoiceProfileBanks failed', e); }
            },

            async loadInvoiceThaiBanks() {
                // We don't have a dedicated endpoint; reuse the profile builder's
                // config by hitting a tiny meta endpoint. Fallback to empty if
                // missing — picker still works using just profile accounts + custom.
                try {
                    const res = await fetch('/finance/api/thai-banks', {
                        headers: { 'Accept': 'application/json' },
                    });
                    if (res.ok) {
                        this.invoiceModalThaiBanks = await res.json();
                    }
                } catch (e) { /* optional resource — ignore */ }
            },

            // --- Picker getters ---
            get invoiceProfileTransferBanks() {
                return (this.invoiceModalProfileBanks || []).filter(a => a.bank_type !== 'promptpay');
            },
            get invoiceProfilePromptPays() {
                return (this.invoiceModalProfileBanks || []).filter(a => a.bank_type === 'promptpay');
            },
            get filteredInvoiceProfileBanks() {
                const q = (this.invoiceModalBankSearch || '').trim().toLowerCase();
                const list = this.invoiceProfileTransferBanks;
                if (!q) return list;
                return list.filter(a =>
                    (a.bank_name || '').toLowerCase().includes(q) ||
                    (a.account_name || '').toLowerCase().includes(q) ||
                    (a.account_number || '').toLowerCase().includes(q)
                );
            },
            get filteredInvoiceThaiBanks() {
                const q = (this.invoiceModalBankSearch || '').trim().toLowerCase();
                const list = this.invoiceModalThaiBanks || [];
                if (!q) return list;
                return list.filter(b =>
                    (b.name_th || '').toLowerCase().includes(q) ||
                    (b.name_en || '').toLowerCase().includes(q) ||
                    (b.code || '').toLowerCase().includes(q)
                );
            },

            invoiceBankBadge(item) {
                if (item.bank_code) {
                    const preset = (this.invoiceModalThaiBanks || []).find(b => b.code === item.bank_code);
                    if (preset) return { initial: preset.initial, color: preset.color };
                }
                if (item.bank_type === 'promptpay') return { initial: 'PP', color: '#1d4ed8' };
                const ch = (item.bank_name || '?').charAt(0).toUpperCase();
                return { initial: ch, color: '#6b7280' };
            },

            // --- Picker actions ---
            onInvoiceUsingTransferChange() {
                if (this.invoiceModalUsingTransfer && this.invoiceModalTransferList.length === 0) {
                    this.invoiceModalBankPickerOpen = true;
                    this.invoiceModalBankSearch = '';
                    this.invoiceModalShowCustomBank = false;
                } else if (!this.invoiceModalUsingTransfer) {
                    this.invoiceModalBankPickerOpen = false;
                    this.invoiceModalShowCustomBank = false;
                }
            },
            openInvoiceBankPicker() {
                this.invoiceModalBankPickerOpen = true;
                this.invoiceModalBankSearch = '';
                this.invoiceModalShowCustomBank = false;
            },
            closeInvoiceBankPicker() {
                this.invoiceModalBankPickerOpen = false;
                this.invoiceModalBankSearch = '';
            },
            addInvoiceProfileTransfer(acc) {
                this.invoiceModalTransferList.push({
                    bank_code: acc.bank_code || '',
                    bank_name: acc.bank_name || '',
                    account_name: acc.account_name || '',
                    account_number: acc.account_number || '',
                });
                this.invoiceModalBankPickerOpen = false;
                this.invoiceModalBankSearch = '';
            },
            addInvoicePresetTransfer(b) {
                this.invoiceModalTransferList.push({
                    bank_code: b.code,
                    bank_name: b.name_th,
                    account_name: '',
                    account_number: '',
                });
                this.invoiceModalBankPickerOpen = false;
                this.invoiceModalBankSearch = '';
            },
            openInvoiceCustomBank() {
                this.invoiceModalShowCustomBank = true;
                this.invoiceModalBankPickerOpen = false;
                this.invoiceModalCustomBank = { bank_name:'', account_name:'', account_number:'' };
            },
            addInvoiceCustomBank() {
                if (!this.invoiceModalCustomBank.bank_name.trim()) return;
                this.invoiceModalTransferList.push({
                    bank_code: '',
                    bank_name: this.invoiceModalCustomBank.bank_name.trim(),
                    account_name: this.invoiceModalCustomBank.account_name.trim(),
                    account_number: this.invoiceModalCustomBank.account_number.trim(),
                });
                this.invoiceModalShowCustomBank = false;
                this.invoiceModalCustomBank = { bank_name:'', account_name:'', account_number:'' };
            },
            removeInvoiceTransfer(idx) {
                this.invoiceModalTransferList.splice(idx, 1);
            },

            // --- Build payment_methods payload ---
            buildInvoicePaymentMethods() {
                const out = [];
                if (this.invoiceModalUsingCash) out.push({ type: 'cash' });
                if (this.invoiceModalUsingTransfer) {
                    this.invoiceModalTransferList.forEach(t => out.push({
                        type: 'transfer',
                        bank_code: t.bank_code || null,
                        bank_name: t.bank_name || null,
                        account_name: t.account_name || null,
                        account_number: t.account_number || null,
                    }));
                }
                if (this.invoiceModalUsingPromptPay && this.invoiceModalPromptPayId.trim()) {
                    out.push({ type: 'promptpay', promptpay_id: this.invoiceModalPromptPayId.trim() });
                }
                return out;
            },

            generateInvoiceFromButton() {
                if (!this.invoiceModalTransactionId) return;
                const includeList = this.invoiceModalVariant !== 'invoice';
                const listOnly = this.invoiceModalVariant === 'list_only';
                const paymentMethods = this.buildInvoicePaymentMethods();
                this.openDocument('invoice', String(this.invoiceModalTransactionId), null, includeList, listOnly, paymentMethods, true, true); // the installment's own tax
                const inst = bootstrap.Modal.getInstance(this.$refs.createInvoiceModal);
                if (inst) inst.hide();
            },
            generateSelectedDocument() {
                if (this.selectedTransactionIds.length === 0) return;
                const ids = this.selectedTransactionIds.join(',');
                let mode = null;
                if (this.documentTypeToGenerate === 'advance_receipt') {
                    mode = 'advance_only';
                }
                const includeList = this.docVariant !== 'invoice';
                const listOnly = this.docVariant === 'list_only';
                this.openDocument(this.documentTypeToGenerate, ids, mode, includeList, listOnly, null, this.quotationShowTotal);
                const inst = bootstrap.Modal.getInstance(this.$refs.docSelectionModal);
                if (inst) inst.hide();
            },
            openDocument(type, transactionIds = null, mode = null, includeEmployeeList = false, listOnly = false, paymentMethods = null, showTotal = true, taxFromBill = false, quote = null) {
                let url = `/production/${this.productionId}/documents/${type}?profile_id=${this.selectedProfileId}`;
                // made from an installment → its own VAT / WHT; the Document Center → the tab's (2026-11-30)
                if (taxFromBill && transactionIds) url += '&tax_from=bill';
                if (quote) url += '&quote=' + encodeURIComponent(btoa(unescape(encodeURIComponent(JSON.stringify(quote)))));
                if (this.activeGroupId) {
                    url += `&group_id=${this.activeGroupId}`;
                }
                if (transactionIds) {
                    url += `&transaction_ids=${transactionIds}`;
                }
                if (mode) {
                    url += `&mode=${mode}`;
                }
                if (type === 'quotation' && !showTotal) {
                    url += `&show_total=0`;
                }
                if (includeEmployeeList) {
                    url += `&include_employee_list=1`;
                }
                if (listOnly) {
                    url += `&list_only=1`;
                }
                if (this.documentTypeTakesDate(type) && /^\d{4}-\d{2}-\d{2}$/.test(this.documentDate || '')) {
                    url += `&doc_date=${this.documentDate}`;
                }
                if (Array.isArray(paymentMethods) && paymentMethods.length > 0) {
                    // Base64-encode the JSON so it survives URL transport even when
                    // bank names contain Thai chars / spaces / punctuation.
                    const json = JSON.stringify(paymentMethods);
                    const b64 = btoa(unescape(encodeURIComponent(json)));
                    url += `&payment_methods=${encodeURIComponent(b64)}`;
                }
                window.open(url, '_blank');
            },
            generatePaymentDocument(paymentId, type) {
                let url = `/production/${this.productionId}/documents/payment/${paymentId}/${type}?profile_id=${this.selectedProfileId}`;
                if (this.activeGroupId) {
                    url += `&group_id=${this.activeGroupId}`;
                }
                const pay = (this.editingTransaction && this.editingTransaction.payments || []).find(p => p.id === paymentId);
                const docDate = pay ? this.paymentDocDate(pay) : '';
                if (/^\d{4}-\d{2}-\d{2}$/.test(docDate)) {
                    url += `&doc_date=${docDate}`;
                }
                window.open(url, '_blank');

                // Optimistically update the UI to show it's generated
                const payment = this.editingTransaction.payments.find(p => p.id === paymentId);
                if (payment) {
                    payment.receipt_generated_at = new Date().toISOString();
                }
            },
            uploadLogo() {
                const input = this.$refs.logoInput;
                if (!input.files || input.files.length === 0) return;
                Swal.fire('Info', 'Please upload logo in Settings > Company Profiles first, then select it.', 'info');
            },
            saveAsNewProfile() {
                 Swal.fire('Info', 'Feature coming soon.', 'info');
            },

            get billedItemIds() {
                const ids = new Set();
                this.transactions.forEach(t => {
                    // Only count active transactions
                    if (t.status === 'cancelled') return;

                    if (t.items && Array.isArray(t.items)) {
                        t.items.forEach(i => ids.add(i.id));
                    }
                });
                // on a "no charge" request (waiting / approved) — not left to bill either (2026-11-30)
                if (this.waiverHeldItemIds) this.waiverHeldItemIds.forEach(id => ids.add(id));
                return ids;
            },

            getTierRemainingCount(index) {
                const tier = this.pricingTiers[index];
                if (!tier || !tier.item_ids) return 0;
                // item_ids can be integers (ProductionItem) or strings (Candidate emp_X)
                // billedItemIds are always integers (from transactions)
                // So any 'emp_X' is automatically NOT billed (remains available)
                // Any integer ID is checked against the set
                const billed = this.billedItemIds;
                return tier.item_ids.filter(id => {
                    if (String(id).startsWith('emp_')) return true;
                    return !billed.has(parseInt(id));
                }).length;
            },

            get unassignedEmployeeCount() {
                // Calculate Total Unique People Pool (Local View Only)
                // We only care about employees visible in THIS screen for the count logic here,
                // OR we want the global unassigned?
                // The "Unassigned" warning should probably reflect the *active* screen context.
                // If I am in Pre-Prod, I want to know how many Pre-Prod people have no price.

                const linkedEmployeeIds = new Set();
                this.productionItems.forEach(pi => {
                    if (pi.employee_id) linkedEmployeeIds.add(pi.employee_id);
                });

                const uniqueCandidates = this.employees.filter(e => !linkedEmployeeIds.has(e.id)).length;
                const totalLocalPool = this.productionItems.length + uniqueCandidates;

                // Assigned Count Calculation (Local View)
                // We need to count how many LOCAL items are assigned to tiers.
                let localAssignedCount = 0;
                const localItemIds = new Set(this.productionItems.map(i => i.id));

                this.pricingTiers.forEach(t => {
                    if (t.item_ids) {
                        t.item_ids.forEach(id => {
                            if (localItemIds.has(parseInt(id))) localAssignedCount++;
                            else if (typeof id === 'string' && id.startsWith('emp_')) {
                                // Candidates are local by definition
                                localAssignedCount++;
                            }
                        });
                    }
                });

                return Math.max(0, totalLocalPool - localAssignedCount);
            },

            loadEmployerData() {
                if(!this.selectedEmployerAddressId) return;
                const select = document.querySelector(`select[x-model="selectedEmployerAddressId"]`);
                if(select) {
                    const option = select.options[select.selectedIndex];
                    const nameTh = option.dataset.nameTh || '';
                    const nameEn = option.dataset.nameEn || '';
                    const nameParts = [nameTh, nameEn].filter(n => n);

                    const addressTh = option.dataset.addressTh || '';
                    const addressEn = option.dataset.addressEn || '';
                    const addressParts = [addressTh, addressEn].filter(a => a);

                    this.customCustomerData.name = nameParts.length > 0 ? nameParts.join(' / ') : 'N/A';
                    this.customCustomerData.address = addressParts.join('\n');
                    this.customCustomerData.tax_id = option.dataset.taxId || '';
                    this.customCustomerData.phone = option.dataset.phone || '';
                    this.useCustomCustomer = true; // Automatically check the override box
                }
            },

            loadAgentData() {
                if(!this.selectedAgentId) return;
                const select = document.querySelector(`select[x-model="selectedAgentId"]`);
                if(select) {
                    const option = select.options[select.selectedIndex];
                    this.customCustomerData.name = option.dataset.name || '';
                    this.customCustomerData.phone = option.dataset.phone || '';
                }
            }
        }
    }
}

/**
 * "ไม่คิดค่าใช้จ่าย" (2026-11-30) — added onto a finance panel's data:
 *   x-data="withFinanceWaivers(financialManager({...}), {...})"
 * Pick employees of the active finance tab who are on no bill there, say why
 * (the company bears it / charged on another bill), a reason, optionally the other
 * bill's number and files → sent for approval. Another person with the right
 * approves (or rejects); an approved one can be cancelled. Employees on a request
 * that is waiting or approved can't be put on an installment (the lists skip them).
 */
if (typeof window.withFinanceWaivers === 'undefined') {
    window.withFinanceWaivers = function (fm, w) {
        w = w || {};
        const csrf = () => (document.querySelector('meta[name="csrf-token"]') || {}).content || '';
        const mixin = {
            waivers: Array.isArray(w.waivers) ? w.waivers : [],
            canWaive: !!w.canWaive,
            waiverStoreUrl: w.storeUrl || '',
            waiverActionUrl: w.actionUrl || '', // …/finance/waivers/__ID__/__ACTION__
            waiverT: w.t || {},
            waiverForm: { ids: [], kind: 'company', reason: '', reference: '', search: '' },
            waiverSaving: false,

            get groupWaivers() {
                return this.waivers.filter(x => String(x.group_id) === String(this.activeGroupId));
            },
            get waiverPendingCount() {
                return this.groupWaivers.filter(x => x.status === 'pending').length;
            },
            // item / employee ids on a waiting or approved request in the active tab
            get waiverHeldItemIds() {
                const s = new Set();
                this.groupWaivers.forEach(x => { if (x.status === 'pending' || x.status === 'approved') (x.item_ids || []).forEach(id => s.add(Number(id))); });
                return s;
            },
            get waiverHeldEmployeeIds() {
                const s = new Set();
                this.groupWaivers.forEach(x => { if (x.status === 'pending' || x.status === 'approved') (x.employee_ids || []).forEach(id => s.add(Number(id))); });
                return s;
            },
            isWaiverHeld(itemId, employeeId) {
                return this.waiverHeldItemIds.has(Number(itemId)) || (employeeId != null && this.waiverHeldEmployeeIds.has(Number(employeeId)));
            },
            // who can be put on a request: not on a bill of this tab (not cancelled), not held already
            get waiverCandidates() {
                if (!this.activeGroupId) return [];
                const onBill = new Set(), onBillEmp = new Set();
                const itemEmp = new Map();
                (this.productionItems || []).forEach(it => { if (it.employee_id != null) itemEmp.set(Number(it.id), Number(it.employee_id)); });
                this.filteredTransactions.forEach(t => {
                    if (t.status === 'cancelled') return;
                    (t.items || []).forEach(i => {
                        onBill.add(Number(i.id));
                        const e = i.employee_id != null ? Number(i.employee_id) : itemEmp.get(Number(i.id));
                        if (e != null) onBillEmp.add(e);
                    });
                });
                const list = [], seenEmp = new Set();
                (this.productionItems || []).forEach(it => {
                    if (this.isItemDeleted && this.isItemDeleted(it)) return;
                    if (onBill.has(Number(it.id)) || (it.employee_id != null && onBillEmp.has(Number(it.employee_id)))) return;
                    if (this.isWaiverHeld(it.id, it.employee_id)) return;
                    if (it.employee_id != null) seenEmp.add(Number(it.employee_id));
                    list.push(Object.assign({}, it, { key: 'i' + it.id, cancelled: this.isItemCancelled ? this.isItemCancelled(it) : false }));
                });
                (this.employees || []).forEach(e => {
                    if (seenEmp.has(Number(e.id)) || onBillEmp.has(Number(e.id)) || this.waiverHeldEmployeeIds.has(Number(e.id))) return;
                    list.push(Object.assign({}, e, { employee_id: e.id, key: 'e' + e.id, cancelled: this.isCancelledStatus ? this.isCancelledStatus(e.status) : false }));
                });
                const q = (this.waiverForm.search || '').trim();
                return q && this.matchesEmployeeSearch ? list.filter(i => this.matchesEmployeeSearch(i, q)) : list;
            },
            waiverEmployeeNames(x) {
                const names = [];
                (x.item_ids || []).forEach(id => {
                    const it = (this.productionItems || []).find(p => Number(p.id) === Number(id));
                    if (it) names.push(it.name_en || it.name);
                });
                return names.length ? names.join(', ') : ((x.item_ids || []).length + ' ' + (this.waiverT.people || ''));
            },
            openWaiverForm() {
                if (!this.activeGroupId) { appAlert(this.waiverT.pickTab || 'Pick a finance tab first.'); return; }
                this.waiverForm = { ids: [], kind: 'company', reason: '', reference: '', search: '' };
                if (this.$refs.waiverFiles) this.$refs.waiverFiles.value = '';
                bootstrap.Modal.getOrCreateInstance(this.$refs.waiverModal).show();
            },
            toggleAllWaiverCandidates(on) {
                this.waiverForm.ids = on ? this.waiverCandidates.map(c => c.key) : [];
            },
            async submitWaiver() {
                if (!this.waiverForm.ids.length) { appAlert(this.waiverT.pickPeople || 'Pick at least one employee.'); return; }
                if ((this.waiverForm.reason || '').trim().length < 5) { appAlert(this.waiverT.needReason || 'Give the reason.'); return; }
                const ok = await appConfirm(this.waiverT.confirmSend || 'Send for approval?');
                if (!ok) return;
                const fd = new FormData();
                fd.append('financial_group_id', this.activeGroupId);
                this.waiverForm.ids.forEach(k => fd.append(k[0] === 'i' ? 'item_ids[]' : 'employee_ids[]', k.slice(1)));
                fd.append('kind', this.waiverForm.kind);
                fd.append('reason', this.waiverForm.reason.trim());
                fd.append('reference', (this.waiverForm.reference || '').trim());
                Array.from((this.$refs.waiverFiles && this.$refs.waiverFiles.files) || []).forEach(f => fd.append('files[]', f));
                this.waiverSaving = true;
                try {
                    const r = await fetch(this.waiverStoreUrl, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf() }, body: fd });
                    const data = await r.json().catch(() => ({}));
                    if (!r.ok || !data.success) {
                        appAlert(data.message || (data.errors ? Object.values(data.errors).flat().join('\n') : (this.waiverT.failed || 'Could not save.')), { icon: 'error' });
                        return;
                    }
                    this.waivers = data.waivers || this.waivers;
                    bootstrap.Modal.getOrCreateInstance(this.$refs.waiverModal).hide();
                    this.txnView = 'waivers';
                    appToast(data.message, 'success');
                } finally {
                    this.waiverSaving = false;
                }
            },
            // approve / reject / withdraw / cancel — reject & cancel ask for a reason
            async waiverAction(x, action) {
                let body = {};
                if (action === 'reject' || action === 'cancel') {
                    if (typeof Swal === 'undefined') return;
                    const r = await Swal.fire({
                        icon: 'warning',
                        title: action === 'reject' ? this.waiverT.rejectTitle : this.waiverT.cancelTitle,
                        input: 'textarea',
                        inputPlaceholder: this.waiverT.reasonPlaceholder,
                        inputValidator: v => (!v || v.trim().length < 3) ? this.waiverT.needReason : undefined,
                        showCancelButton: true,
                        confirmButtonText: this.waiverT.confirm,
                        cancelButtonText: this.waiverT.close,
                        reverseButtons: true,
                    });
                    if (!r.isConfirmed) return;
                    body = action === 'reject' ? { note: r.value.trim() } : { reason: r.value.trim() };
                } else {
                    const ok = await appConfirm(action === 'approve' ? this.waiverT.confirmApprove : this.waiverT.confirmWithdraw);
                    if (!ok) return;
                }
                const url = this.waiverActionUrl.replace('__ID__', x.id).replace('__ACTION__', action);
                const r = await fetch(url, { method: 'POST', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf() }, body: JSON.stringify(body) });
                const data = await r.json().catch(() => ({}));
                if (!r.ok || !data.success) {
                    appAlert(data.message || this.waiverT.failed, { icon: 'error' });
                    return;
                }
                this.waivers = data.waivers || this.waivers;
                appToast(data.message, 'success');
            },
            openWaiverFile(x, i) {
                const files = (x.files || []).map(f => ({ url: f.url, name: f.name, image: f.image }));
                if (window.openAttachViewer) window.openAttachViewer(files, i);
                else window.open(files[i].url, '_blank');
            },
        };
        Object.defineProperties(fm, Object.getOwnPropertyDescriptors(mixin));
        return fm;
    };
}
