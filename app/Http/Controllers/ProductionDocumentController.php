<?php

namespace App\Http\Controllers;

use App\Models\ProductionOrder;
use App\Models\CompanyProfile;
use App\Models\FinancialTransaction;
use Illuminate\Http\Request;

class ProductionDocumentController extends Controller
{
    public function show(Request $request, $id, $type)
    {
        // Eager load advanceItems for the active group
        $production = ProductionOrder::with(['employer', 'items.employee', 'items'])->findOrFail($id);

        // Basic Validation of type (Added 'tax_invoice', 'advance_receipt', and 'reminder')
        if (!in_array($type, ['quotation', 'invoice', 'receipt', 'credit_note', 'tax_invoice', 'advance_receipt', 'reminder'])) {
            abort(404);
        }

        // Handle Active Group & Advance Items
        $groupId = $request->query('group_id');
        $activeGroup = null;
        if ($groupId) {
            $activeGroup = $production->financialGroups()->with('advanceItems')->find($groupId);
        }
        // Fallback to first group if not specified
        if (!$activeGroup) {
            $activeGroup = $production->financialGroups()->with('advanceItems')->first();
        }

        $financialData = $activeGroup ? $activeGroup->financial_data : ($production->financial_data ?? []);
        $advanceItems = $activeGroup ? $activeGroup->advanceItems : collect();

        // --- Header Logic ---
        $profileId = $financialData['profile_id'] ?? $request->query('profile_id');
        $baseProfile = $profileId ? CompanyProfile::find($profileId) : CompanyProfile::where('is_default', true)->first();

        // Fallback Base
        if (!$baseProfile) {
            $baseProfile = CompanyProfile::first() ?? new CompanyProfile([
                'name' => 'Company Name (Default)',
                'address' => 'Please configure a company profile in settings.',
                'tax_id' => '0000000000000',
                'phone' => '-',
                'email' => '-',
            ]);
        }

        $customHeader = $financialData['custom_header'] ?? null;

        // If Custom Header exists, merge it with Base Profile
        if ($customHeader && !empty($customHeader['name'])) {
            $attributes = $baseProfile->toArray();

            // Merge Overrides
            $attributes['name'] = $customHeader['name'];
            $attributes['address'] = $customHeader['address'] ?? ($attributes['address'] ?? '');
            $attributes['tax_id'] = $customHeader['tax_id'] ?? ($attributes['tax_id'] ?? '');
            $attributes['phone'] = $customHeader['phone'] ?? ($attributes['phone'] ?? '');
            $attributes['email'] = $customHeader['email'] ?? ($attributes['email'] ?? '');

            // Only override logo if provided in custom header
            if (!empty($customHeader['logo'])) {
                $attributes['logo_path'] = $customHeader['logo'];
            }

            $companyProfile = new CompanyProfile($attributes);
        } else {
            $companyProfile = $baseProfile;
        }

        // --- Bill To Logic (Customer Override) ---
        $customCustomer = $financialData['customer_override'] ?? null;
        $billTo = $production->employer ?? (object) [
            'employerNameTh' => $production->project_name ?? 'ลูกค้า',
            'employerNameEn' => '', 'employerAddress' => '',
            'employerPhone' => '-', 'tax_id' => '-', 'employerTaxId' => '-',
        ];

        if ($customCustomer) {
            $billTo = (object) [
                'employerNameTh' => $customCustomer['name'] ?? 'Client Name',
                'employerAddress' => $customCustomer['address'] ?? '',
                'employerPhone' => $customCustomer['phone'] ?? '-',
                'tax_id' => $customCustomer['tax_id'] ?? '-'
            ];
        }

        // --- Transactions Logic ---
        // Reminder documents show past payments alongside the outstanding
        // balance, so eager-load the payments relation when we know that's
        // the type being requested — cheaper than N+1 in the view.
        $transactionsWith = $type === 'reminder'
            ? ['items', 'payments' => fn($q) => $q->orderBy('paid_at')]
            : ['items'];
        $transactionsQuery = FinancialTransaction::with($transactionsWith)->where('production_order_id', $production->id);
        if ($groupId) {
             $transactionsQuery->where('production_financial_group_id', $groupId);
        }

        if ($request->has('transaction_ids')) {
            $ids = explode(',', $request->query('transaction_ids'));
            $transactionsQuery->whereIn('id', $ids);
        }

        if ($type === 'receipt' && !$request->has('transaction_ids')) {
             $transactionsQuery->where('status', 'paid');
        }

        $transactions = $transactionsQuery->orderBy('due_date')->get();

        // Quotation built from the tab's price tiers (2026-11-30): the Document Center's
        // "choose price tiers / employees" — rows = tier × number of people (or the
        // people picked by name); a printed document only, nothing is saved. Uses the
        // tab's tax settings like every Document Center document.
        $quoteLines = null;
        $quoteEmployees = [];
        if ($type === 'quotation' && $request->filled('quote')) {
            [$quoteLines, $quoteEmployees] = $this->quoteFromRequest($request, $production, $financialData ?? []);
            $transactions = collect(); // the quote's rows, not the installments
        }

        // Tax (2026-11-30): a document made FROM an installment (Payment History / the
        // installment's invoice button — tax_from=bill) uses that installment's VAT / WHT;
        // the Document Center's documents use the tab's settings, as before.
        if ($request->query('tax_from') === 'bill' && $request->has('transaction_ids') && $transactions->isNotEmpty()) {
            $billForTax = $transactions->first(fn ($t) => in_array($t->type, ['installment', 'down_payment', 'full_payment'], true)) ?? $transactions->first();
            $financialData = array_merge($financialData ?? [], $billForTax->taxSettings());
        }

        // --- Mode Logic (Combined, Service Only, Advance Only) ---
        $mode = $request->query('mode', 'combined'); // Default to combined for legacy

        // --- Document Title Logic ---
        $titles = [
            'quotation' => 'ใบเสนอราคา / Quotation',
            'invoice' => 'ใบแจ้งหนี้ / Invoice',
            'tax_invoice' => 'ใบกำกับภาษี / Tax Invoice',
            'receipt' => 'ใบเสร็จรับเงิน / Receipt',
            'advance_receipt' => 'ใบเสร็จรับเงินสำรองจ่าย / Advance Receipt',
            'credit_note' => 'ใบลดหนี้ / Credit Note',
        ];

        $title = $titles[$type] ?? ucfirst($type);

        // Construct descriptive filename for browser "Save as PDF"
        // [Document Type]_[Employer Name]_[Production ID]
        $employerName = $production->employer
            ? ($production->employer->employerNameTh ?: ($production->employer->employerNameEn ?: 'Unknown_Employer'))
            : 'Sales_Quotation';
        $pageTitle = "{$title}_{$employerName}_PROD-{$production->id}";

        // Which document this is (2026-11-30): documents of different installments of the
        // same job used to share one name and "No. DRAFT" — now the bill numbers
        // (#job-bill, the same numbers the Finance hub shows and searches; unique, from the
        // database) are its No. and part of the file name, with the finance tab's name.
        $docNumber = null;
        $nameSuffix = '';
        if ($request->has('transaction_ids') && $transactions->isNotEmpty()) {
            $docNumber = $transactions->map(fn ($t) => '#' . $t->production_order_id . '-' . $t->id)->implode(', ');
            $nameSuffix .= '_' . $transactions->map(fn ($t) => $t->production_order_id . '-' . $t->id)->implode('+');
        }
        $tabName = trim((string) ($activeGroup->name ?? ''));
        if ($tabName !== '' && $production->financialGroups()->count() > 1) {
            $nameSuffix .= '_' . $tabName;
        }
        if (! empty($quoteLines)) {
            $nameSuffix .= '_' . now()->format('Ymd-His'); // each quotation made from the tiers: its own name
        }
        $nameSuffix = preg_replace('~[\\\\/:*?"<>|]+~u', '-', $nameSuffix); // characters a file name can't have

        // --- Employee List Data Logic ---
        // list_only = ออกเฉพาะตารางรายชื่อ ไม่มี header invoice (force include list)
        $listOnly = $request->query('list_only') == 1;
        $includeEmployeeList = $listOnly || $request->query('include_employee_list') == 1;
        $employeeList = [];

        // list-only mode: ปรับ title + filename ให้สื่อความหมายตรง
        if ($listOnly) {
            $title = 'ตารางรายชื่อพนักงาน / Employee List';
            $pageTitle = "EmployeeList_{$employerName}_PROD-{$production->id}";
        }
        $pageTitle .= $nameSuffix;

        if ($includeEmployeeList) {
            $pricingMode = $financialData['pricing_mode'] ?? 'per_head';
            $pricingTiers = collect($financialData['pricing_tiers'] ?? []);

            // Start with all items
            $items = $production->items;

            // If specific transactions were requested, filter items to only include
            // those attached to the selected transactions.
            if ($request->has('transaction_ids')) {
                // $transactions is already filtered by transaction_ids above
                $transactionItemIds = $transactions->flatMap(function($t) {
                    return $t->items->pluck('id');
                })->unique();

                $items = $items->filter(function($item) use ($transactionItemIds) {
                    return $transactionItemIds->contains($item->id);
                });
                // deleted (to the trash) after being billed: still on the bill (2026-11-20)
                $items = $items->concat(
                    \App\Models\ProductionItem::onlyTrashed()->whereIn('id', $transactionItemIds)->get()
                );
            }

            // Per-employee "paid so far" — only meaningful for bills collected
            // individually (payment_collection_mode === 'per_employee'); a
            // lump-sum bill has no per-person paid amount, so this stays
            // empty and the column is simply omitted for it (unchanged
            // document layout for every existing/lump-sum bill).
            $itemPaidSoFar = [];
            if ($transactions->contains(fn ($t) => $t->payment_collection_mode === 'per_employee')) {
                $itemPaidSoFar = \App\Models\FinancialTransactionItemPayment::whereIn('financial_transaction_id', $transactions->pluck('id'))
                    ->selectRaw('production_item_id, SUM(amount) as total')
                    ->groupBy('production_item_id')
                    ->pluck('total', 'production_item_id')
                    ->all();
            }

            // Price each employee was billed at (snapshot on the bill) — wins
            // over today's tier price, so editing/deleting a tier later does
            // not change documents of bills already issued.
            // (2026-11-30) the same rule as the bills (App\Support\PerHeadPricing): the
            // price / tier picked on the bill, else the tier they were put in before.
            $tierList = \App\Support\PerHeadPricing::tiers($financialData);
            $billedItems = [];
            foreach ($transactions as $t) {
                foreach ($t->items as $billedItem) {
                    $billedItems[$billedItem->id] = $billedItem;
                }
            }

            $index = 1;
            foreach ($items as $item) {
                $emp = $item->employee ?? ($item->employee_id ? $item->employeeWithTrashed : null);
                $deletedMark = ($item->trashed() || ($emp && $emp->trashed())) ? ' (ถูกลบ / Deleted)' : '';
                // A "draft" person — identity typed in directly for a
                // manual bill's quotation, no real Employee record. Same
                // ProductionItem row, same tier-matching below (keyed off
                // $item->id, not employee_id), just a different data source.
                $draft = $emp ? null : $item->new_employee_data;

                if ($emp || $draft) {
                    // Determine Price
                    $price = 0;
                    $isAssignedToTier = false;
                    $tierNote = null;

                    if ($pricingMode === 'per_head') {
                        if (isset($billedItems[$item->id])) {
                            $tier = \App\Support\PerHeadPricing::itemTier($tierList, $billedItems[$item->id]);
                            $price = \App\Support\PerHeadPricing::itemPrice($tierList, $billedItems[$item->id]) ?? 0;
                        } else {
                            $tier = \App\Support\PerHeadPricing::legacyTier($tierList, $item->id, $item->employee_id);
                            $price = $tier ? (float) ($tier['price'] ?? 0) : 0;
                        }
                        $isAssignedToTier = (bool) $tier;
                        $tierNote = $tier['note'] ?? null;
                    }

                    // For documents NOT filtered by transaction_ids, we only want to show employees
                    // who actually have a price set (or are assigned to a tier).
                    // This prevents printing all employees in the project when only a few have prices.
                    if (!$request->has('transaction_ids') && $pricingMode === 'per_head' && $price <= 0) {
                        continue; // Skip employees with 0 price in per-head full document lists
                    }

                    if ($emp) {
                        $employeeList[] = [
                            'index' => $index++,
                            'image' => $emp->employeePhoto,
                            'prefix' => $emp->employeeTitleEn ?: $emp->titleTh,
                            'name' => trim($emp->employeeNameEn ?: $emp->employeeNameTh) . $deletedMark,
                            'nationality' => $emp->employeeNationality,
                            'price' => $price,
                            'paid_so_far' => isset($itemPaidSoFar[$item->id]) ? (float) $itemPaidSoFar[$item->id] : null,
                            'employee_id' => 'EMP' . str_pad($emp->id, 5, '0', STR_PAD_LEFT),
                            'note' => $tierNote,
                            'passport' => $emp->employeePassport,
                            'id_number' => $emp->employee_id_number,
                            'work_permit' => $emp->employeeWorkPermit,
                        ];
                    } else {
                        $employeeList[] = [
                            'index' => $index++,
                            'image' => $draft['photo'] ?? null,
                            'prefix' => $draft['title_en'] ?? '',
                            'name' => trim(($draft['name_en'] ?? '') ?: ($draft['name_th'] ?? '')) . $deletedMark,
                            'nationality' => $draft['nationality'] ?? '',
                            'price' => $price,
                            'paid_so_far' => isset($itemPaidSoFar[$item->id]) ? (float) $itemPaidSoFar[$item->id] : null,
                            'employee_id' => '-', // no real Employee record
                            'note' => $tierNote,
                            'passport' => $draft['passport'] ?? '',
                            'id_number' => $draft['id_number'] ?? '',
                            'work_permit' => $draft['work_permit'] ?? '',
                        ];
                    }
                }
            }
        }

        if ($quoteLines !== null && $includeEmployeeList) {
            $employeeList = $quoteEmployees;
        }

        // Prepare data for the view
        // Load Selected Profiles if they exist in financial_data
        $billerProfile = null;
        $customerProfile = null;
        if (!empty($financialData['custom_header']['biller_profile_id'])) {
            $billerProfile = \App\Models\FinancialProfile::find($financialData['custom_header']['biller_profile_id']);
        }
        if (!empty($financialData['custom_header']['customer_profile_id'])) {
            $customerProfile = \App\Models\FinancialProfile::find($financialData['custom_header']['customer_profile_id']);
        }

        // Payment Methods — passed from the Create Invoice modal as a
        // base64-encoded JSON array. Quietly drop malformed payloads;
        // the view treats an empty array as "no payment block".
        $paymentMethods = [];
        if ($request->filled('payment_methods')) {
            $raw = base64_decode($request->query('payment_methods'), true);
            if ($raw !== false) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $paymentMethods = $decoded;
                }
            }
        }

        // A quotation can choose to hide the grand total (per-unit rate quote,
        // no committed headcount) — defaults to showing it, same as before,
        // for every other document type and whenever the caller doesn't pass
        // the flag at all (e.g. the Sales-module quotation flow).
        $showTotal = $type === 'quotation' ? $request->boolean('show_total', true) : true;

        $data = [
            'production' => $production,
            'showTotal' => $showTotal,
            'includeEmployeeList' => $includeEmployeeList,
            'listOnly' => $listOnly,
            'employeeList' => $employeeList,
            'profile' => $companyProfile, // Fix: layout expects 'profile'
            'company' => $companyProfile, // Keep for backward compat if any
            'billerProfile' => $billerProfile,
            'customerProfile' => $customerProfile,
            'billTo' => $billTo,
            'type' => $type,
            'title' => $title, // Explicitly pass the title
            'page_title' => $pageTitle, // For <title> tag
            'doc_number' => $docNumber,
            // Receipts and other paid-side documents can be dated back to when
            // the money actually arrived; quotations / invoices / reminders
            // always carry today's date.
            'date' => in_array($type, ['quotation', 'invoice', 'reminder'], true) ? now() : $this->documentDate($request, now()),
            'transactions' => $transactions,
            'financial' => $financialData,
            'advanceItems' => $advanceItems,
            'activeGroup' => $activeGroup,
            'mode' => $mode,
            'paymentMethods' => $paymentMethods,
            'quoteLines' => $quoteLines,
        ];

        // Determine View
        $view = 'documents.generic'; // Default

        // Check if a specific view exists for this type
        if (view()->exists('documents.' . $type)) {
            $view = 'documents.' . $type;
        } elseif (in_array($type, ['tax_invoice', 'invoice', 'receipt', 'quotation'])) {
             // Fallback to tax_invoice if specific file missing (legacy safety)
             $view = 'documents.tax_invoice';
        }

        return view($view, $data);
    }

    /**
     * Date printed on the document — ?doc_date=YYYY-MM-DD from the
     * "document date" field (financial-tab), not later than today; anything
     * missing / invalid falls back to $default. Display only: these documents
     * are generated on the fly and nothing is stored or numbered by date.
     */
    protected function documentDate(Request $request, $default): \Carbon\Carbon
    {
        $raw = (string) $request->query('doc_date', '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            try {
                $date = \Carbon\Carbon::createFromFormat('Y-m-d', $raw)->startOfDay();
                if ($date->format('Y-m-d') === $raw && $date->lte(now()->endOfDay())) {
                    return $date;
                }
            } catch (\Throwable $e) {
                // fall through to the default
            }
        }

        return \Carbon\Carbon::parse($default);
    }

    /**
     * The rows of a quotation made from the tab's price tiers (2026-11-30).
     * quote = base64(JSON {lines: [{tier, qty, employees: [ids]}]}): a tier that
     * is not the tab's is skipped; picking employees makes the number of people
     * at least that many. Only employees of this job's employer / this job.
     *
     * @return array{0: array, 1: array} [rows, employee list rows]
     */
    private function quoteFromRequest(Request $request, ProductionOrder $production, array $financialData): array
    {
        $raw = json_decode((string) base64_decode((string) $request->query('quote'), true), true);
        $lines = is_array($raw['lines'] ?? null) ? array_slice($raw['lines'], 0, 50) : [];
        $tiers = \App\Support\PerHeadPricing::tiers($financialData);

        $allowedIds = $production->items->pluck('employee_id')->filter()->all();
        $rows = [];
        $people = [];
        foreach ($lines as $line) {
            $tier = is_array($line) ? \App\Support\PerHeadPricing::tierById($tiers, $line['tier'] ?? null) : null;
            if (! $tier) {
                continue;
            }
            $ids = array_values(array_unique(array_map('intval', array_filter((array) ($line['employees'] ?? []), 'is_numeric'))));
            $emps = $ids
                ? \App\Models\Employee::whereIn('id', $ids)
                    ->where(fn ($q) => $q->where('employer_id', $production->employer_id)->orWhereIn('id', $allowedIds ?: [0]))
                    ->get()
                : collect();
            $qty = max((int) ($line['qty'] ?? 0), $emps->count());
            if ($qty <= 0) {
                continue;
            }
            $price = (float) ($tier['price'] ?? 0);
            $rows[] = ['note' => $tier['note'] ?? null, 'qty' => min($qty, 100000), 'price' => $price];
            foreach ($emps as $emp) {
                $people[] = [
                    'image' => $emp->employeePhoto,
                    'prefix' => $emp->employeeTitleEn ?: $emp->titleTh,
                    'name' => trim($emp->employeeNameEn ?: $emp->employeeNameTh),
                    'nationality' => $emp->employeeNationality,
                    'price' => $price,
                    'paid_so_far' => null,
                    'employee_id' => 'EMP' . str_pad($emp->id, 5, '0', STR_PAD_LEFT),
                    'note' => $tier['note'] ?? null,
                    'passport' => $emp->employeePassport,
                    'id_number' => $emp->employee_id_number,
                    'work_permit' => $emp->employeeWorkPermit,
                ];
            }
        }
        foreach ($people as $i => &$row) {
            $row['index'] = $i + 1;
        }
        unset($row);

        return [$rows, $people];
    }

    public function showPaymentDocument($id, $paymentId, $type, Request $request)
    {
        $production = ProductionOrder::with(['employer', 'items.employee', 'financialGroups'])->findOrFail($id);

        // Fetch the specific payment
        $payment = \App\Models\FinancialPayment::with('transaction')->findOrFail($paymentId);

        // A refund / transfer / adjustment is not money received — no receipt for it (2026-11-21).
        abort_if($payment->isAdjustment(), 422, __('No receipt for an entry made when a price was lowered.'));

        // Mark as generated
        if (!$payment->receipt_generated_at) {
            $payment->update(['receipt_generated_at' => now()]);
        }

        // Ensure the payment belongs to a transaction in this production order
        if ($payment->transaction->production_order_id !== $production->id) {
            abort(403, 'Unauthorized access to this payment document.');
        }

        // Fake a transaction object that holds only the payment amount for the document logic
        // This makes the existing generic document views work without massive rewrites
        $mockTransaction = clone $payment->transaction;
        $mockTransaction->amount = $payment->amount; // Override the transaction amount with the payment amount
        $mockTransaction->paid_amount = $payment->amount; // Override paid_amount to match this specific payment
        $mockTransaction->discount_amount = 0; // Discount already factored into transaction, don't double-subtract
        $mockTransaction->id = $payment->transaction->id; // Keep ID
        $mockTransaction->type = $payment->transaction->type;
        $mockTransaction->notes = "Payment: " . ($payment->notes ?? "Partial/Full Payment");

        // Clear items relationship so the layout uses fixed-amount display
        // instead of per_head breakdown (which would show original tier prices, not payment amount)
        $mockTransaction->setRelation('items', collect());

        $transactions = collect([$mockTransaction]);

        // Standard setup from show()
        $financialData = is_string($production->financial_data) ? json_decode($production->financial_data, true) : ($production->financial_data ?? []);

        $groupId = $request->query('group_id', $payment->transaction->production_financial_group_id);
        $activeGroup = null;
        if ($groupId) {
            $activeGroup = $production->financialGroups->where('id', $groupId)->first();
            if ($activeGroup) {
                $groupData = is_string($activeGroup->financial_data) ? json_decode($activeGroup->financial_data, true) : ($activeGroup->financial_data ?? []);
                $financialData = array_merge($financialData, $groupData);
            }
        }

        // Advance Items specific to group
        $advanceItems = collect();

        // a receipt of one payment is a document of that installment: its own VAT / WHT (2026-11-30)
        $financialData = array_merge($financialData ?? [], $payment->transaction->taxSettings());

        // --- Header Logic ---
        $profileId = $financialData['profile_id'] ?? $request->query('profile_id');
        $baseProfile = $profileId ? CompanyProfile::find($profileId) : CompanyProfile::where('is_default', true)->first();

        // Fallback Base
        if (!$baseProfile) {
            $baseProfile = CompanyProfile::first() ?? new CompanyProfile([
                'name' => 'Company Name (Default)',
                'address' => 'Please configure a company profile in settings.',
                'tax_id' => '0000000000000',
                'phone' => '-',
                'email' => '-',
            ]);
        }

        $customHeader = $financialData['custom_header'] ?? null;

        // If Custom Header exists, merge it with Base Profile
        if ($customHeader && !empty($customHeader['name'])) {
            $attributes = $baseProfile->toArray();

            // Merge Overrides
            $attributes['name'] = $customHeader['name'];
            $attributes['address'] = $customHeader['address'] ?? ($attributes['address'] ?? '');
            $attributes['tax_id'] = $customHeader['tax_id'] ?? ($attributes['tax_id'] ?? '');
            $attributes['phone'] = $customHeader['phone'] ?? ($attributes['phone'] ?? '');
            $attributes['email'] = $customHeader['email'] ?? ($attributes['email'] ?? '');

            // Only override logo if provided in custom header
            if (!empty($customHeader['logo'])) {
                $attributes['logo_path'] = $customHeader['logo'];
            }

            $companyProfile = new CompanyProfile($attributes);
        } else {
            $companyProfile = $baseProfile;
        }

        // --- Bill To Logic (Customer Override) ---
        $customCustomer = $financialData['customer_override'] ?? null;
        $billTo = $production->employer ?? (object) [
            'employerNameTh' => $production->project_name ?? 'ลูกค้า',
            'employerNameEn' => '', 'employerAddress' => '',
            'employerPhone' => '-', 'tax_id' => '-', 'employerTaxId' => '-',
        ];

        if ($customCustomer) {
            $billTo = (object) [
                'employerNameTh' => $customCustomer['name'] ?? 'Client Name',
                'employerAddress' => $customCustomer['address'] ?? '',
                'employerPhone' => $customCustomer['phone'] ?? '-',
                'tax_id' => $customCustomer['tax_id'] ?? '-'
            ];
        }

        // --- Mode Logic (Combined, Service Only, Advance Only) ---
        $mode = $request->query('mode', 'combined');

        // --- Document Title Logic ---
        $titles = [
            'tax_invoice' => 'ใบกำกับภาษี / Tax Invoice',
            'receipt' => 'ใบเสร็จรับเงิน / Receipt',
        ];

        $title = $titles[$type] ?? ucfirst($type);

        $employerName = $production->employer
            ? ($production->employer->employerNameTh ?: ($production->employer->employerNameEn ?: 'Unknown_Employer'))
            : 'Sales_Quotation';
        $pageTitle = "{$title}_{$employerName}_PAY-{$payment->id}";
        // the bill it belongs to + this payment (2026-11-30) — never two documents with one name
        $billNo = $payment->transaction->production_order_id . '-' . $payment->transaction->id;
        $pageTitle = preg_replace('~[\\\\/:*?"<>|]+~u', '-', "{$title}_{$employerName}_{$billNo}_PAY-{$payment->id}");
        $docNumber = '#' . $billNo . ' / P' . $payment->id;

        // Prepare data for the view
        $billerProfile = null;
        $customerProfile = null;
        if (!empty($financialData['custom_header']['biller_profile_id'])) {
            $billerProfile = \App\Models\FinancialProfile::find($financialData['custom_header']['biller_profile_id']);
        }
        if (!empty($financialData['custom_header']['customer_profile_id'])) {
            $customerProfile = \App\Models\FinancialProfile::find($financialData['custom_header']['customer_profile_id']);
        }

        $data = [
            'production' => $production,
            // This path never generates a 'quotation' (payments only apply to
            // invoices/receipts/tax invoices) — always show the total, same as before.
            'showTotal' => true,
            'includeEmployeeList' => false,
            'employeeList' => [],
            'profile' => $companyProfile,
            'company' => $companyProfile,
            'billerProfile' => $billerProfile,
            'customerProfile' => $customerProfile,
            'billTo' => $billTo,
            'type' => $type,
            'title' => $title,
            'doc_number' => $docNumber,
            'page_title' => $pageTitle,
            // Chosen date, else the day the payment was received
            'date' => $this->documentDate($request, $payment->paid_at ?? now()),
            'transactions' => $transactions,
            'financial' => $financialData,
            'advanceItems' => collect(), // usually no advances in direct payment doc unless specified
            'activeGroup' => $activeGroup,
            'mode' => $mode
        ];

        $view = 'documents.generic';

        if (view()->exists('documents.' . $type)) {
            $view = 'documents.' . $type;
        } elseif (in_array($type, ['tax_invoice', 'receipt'])) {
             $view = 'documents.tax_invoice';
        }

        return view($view, $data);
    }
}
