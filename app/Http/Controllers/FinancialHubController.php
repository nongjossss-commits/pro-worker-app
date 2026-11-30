<?php

namespace App\Http\Controllers;

use App\Helpers\ActivityLogHelper;
use App\Models\FinancialPayment;
use App\Models\FinancialTransaction;
use App\Models\ProductionOrder;
use App\Models\ProductionFinancialGroup;
use App\Models\Employer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class FinancialHubController extends Controller
{
    /**
     * Document types the "Create Manual Bill" flow can start from. Kept as
     * one array (not duplicated between the dropdown and the validation
     * rule) so adding a type later — Tax Invoice, Receipt — is a one-line
     * change here rather than a hunt across the controller and view.
     */
    protected const MANUAL_BILL_DOCUMENT_TYPES = [
        'quotation' => 'ใบเสนอราคา (Quotation)',
        'invoice' => 'ใบแจ้งหนี้ (Invoice)',
    ];

    /**
     * Display the financial dashboard and transaction list.
     */
    public function index(Request $request)
    {
        $tab = $request->input('tab', 'overview');
        // Must run before any branch below reads employer_filter_id directly.
        \App\Services\TwoStageSearch::resolveExactEmployerPick($request);

        // Prepare variables that might be used across views
        $stats = [
            'income_today' => 0,
            'income_month' => 0,
            'pending_amount' => 0,
            'overdue_amount' => 0,
        ];
        $transactions = null;
        $orders = null;
        $filteredStats = null;

        if ($tab === 'overview') {
            // 1. Calculate Stats (Efficiently)
            $today = Carbon::today();
            $startOfMonth = Carbon::now()->startOfMonth();

            // Quotation-stage bills (ProductionOrder.manual_bill_type ===
            // 'quotation' — the same flag the "Manual Bills"/"Quotations"
            // tabs below already filter on) must never count toward the
            // real outstanding/income totals here: a quotation is often
            // used once and revised, so mixing it into Overview corrupted
            // "ยอดคงค้าง"/pending totals. Applied via a closure so every
            // query below (stats, list, filtered aggregate) stays in sync.
            $excludeQuotations = function ($q) {
                $q->whereDoesntHave('productionOrder', function ($po) {
                    $po->where('manual_bill_type', 'quotation');
                });
            };

            $stats = [
                // Cash received per payment date — see cashReceived().
                'income_today' => $this->cashReceived($today, $today, $excludeQuotations),
                'income_month' => $this->cashReceived($startOfMonth, $today->copy()->endOfMonth(), $excludeQuotations),
                'pending_amount' => FinancialTransaction::whereIn('status', ['pending', 'partial'])->where($excludeQuotations)->sum(DB::raw('amount - paid_amount - credit_amount')),
                'overdue_amount' => FinancialTransaction::where('status', 'overdue')->where($excludeQuotations)->sum(DB::raw('amount - paid_amount - credit_amount')),
            ];

            // 2. Query Transactions
            $query = FinancialTransaction::query()->where($excludeQuotations)->latest('created_at');

            // Two-stage filter — box 1 locks one exact employer; box 2's
            // free-text search then skips re-matching the employer by name.
            $employerFilterId = $request->input('employer_filter_id');
            if ($employerFilterId) {
                $query->whereHas('productionOrder', function ($po) use ($employerFilterId) {
                    $po->where('employer_id', $employerFilterId);
                });
            } elseif ($request->filled('employer_filter_name') && !$request->filled('search')) {
                // Box 1 hasn't locked onto one exact employer yet — let its
                // typed text search with the same full power as box 2 below.
                $request->merge(['search' => $request->input('employer_filter_name')]);
            }

            // Search — id, notes, project, employer (Th/En/suffix), job owner
            if ($request->filled('search')) {
                $search = trim((string) $request->search);
                $query->where(function($q) use ($search, $employerFilterId) {
                    $q->where(fn ($b) => $this->whereBillNumber($b, $search))
                      ->orWhere('notes', 'like', "%{$search}%")
                      ->orWhereHas('productionOrder', function($po) use ($search, $employerFilterId) {
                          $po->where('project_name', 'like', "%{$search}%");
                          if (!$employerFilterId) {
                              $po->orWhereHas('employer', function($e) use ($search) {
                                  $e->where('employerNameTh', 'like', "%{$search}%")
                                    ->orWhere('employerNameEn', 'like', "%{$search}%")
                                    ->orWhere('name_suffix', 'like', "%{$search}%")
                                    ->orWhere('employerId', 'like', "%{$search}%")
                                    ->orWhere('employerTaxId', 'like', "%{$search}%")
                                    ->orWhere('outsource_re_code', 'like', "%{$search}%")
                                    ->orWhereHas('jobOwner', function($jo) use ($search) {
                                        $jo->where('name', 'like', "%{$search}%");
                                    });
                              });
                          }
                      });
                });
            }

            // Filters
            if ($request->filled('status')) {
                // "outstanding" is a virtual status — the operator wants to see
                // every bill the customer still owes money on (unpaid + partial +
                // overdue) so they can total up the receivable in one view.
                if ($request->status === 'outstanding') {
                    $query->whereIn('status', ['pending', 'partial', 'overdue']);
                } else {
                    $query->where('status', $request->status);
                }
            }

            if ($request->filled('date_from')) {
                $query->whereDate('created_at', '>=', $request->date_from);
            }
            if ($request->filled('date_to')) {
                $query->whereDate('created_at', '<=', $request->date_to);
            }

            // Stat-card filter — clicking a card lists exactly the bills that
            // make up its number (same conditions as $stats above), so the
            // list's "Received"/"Outstanding" summary matches the card.
            // Income cards sort by latest payment first so today's
            // collections sit on top regardless of when the bill was issued.
            $card = $request->input('card');
            $cardPeriod = null;
            if ($card === 'income_today') {
                $cardPeriod = [$today, $today];
            } elseif ($card === 'income_month') {
                $cardPeriod = [$startOfMonth, $today->copy()->endOfMonth()];
            }
            if ($cardPeriod) {
                $this->scopeReceivedBetween($query, $cardPeriod[0], $cardPeriod[1]);
                $query->reorder()->latest('paid_at');
            } elseif ($card === 'pending') {
                $query->whereIn('status', ['pending', 'partial']);
            } elseif ($card === 'overdue') {
                $query->where('status', 'overdue');
            }

            // Bills whose source tab (Resolution tab / Workflow WorkType) has
            // been deleted. They stay in every total above on purpose — they
            // are still real receivables/income — but get flagged so Finance
            // can decide per bill: keep collecting, or credit-note the rest.
            $fromDeletedTab = function ($q) {
                $q->whereHas('productionOrder', function ($po) {
                    $po->where(function ($w) {
                        $w->whereIn('status', ['registration_resolution', 'registration_resolution_cancelled', 'renewal_resolution', 'renewal_resolution_cancelled'])
                          ->where(function ($t) {
                              $t->whereNull('resolution_tab_id')
                                ->orWhereHas('resolutionTab', fn ($r) => $r->onlyTrashed());
                          });
                    })->orWhere(function ($w) {
                        $w->whereNotNull('work_type_id')
                          ->whereHas('workType', fn ($wt) => $wt->onlyTrashed());
                    });
                });
            };

            if ($request->input('source') === 'deleted_tab') {
                $query->where($fromDeletedTab);
            } elseif ($request->input('source') === 'active_tab') {
                $query->whereNot($fromDeletedTab);
            }

            $deletedTabAgg = FinancialTransaction::where($excludeQuotations)
                ->where($fromDeletedTab)
                ->selectRaw("
                    COUNT(*) as total_count,
                    SUM(CASE WHEN status IN ('pending', 'partial', 'overdue') THEN 1 ELSE 0 END) as open_count,
                    COALESCE(SUM(CASE WHEN status IN ('pending', 'partial', 'overdue') THEN amount - paid_amount - credit_amount ELSE 0 END), 0) as open_outstanding
                ")->first();
            $stats['deleted_tab_count'] = (int) ($deletedTabAgg->total_count ?? 0);
            $stats['deleted_tab_open_count'] = (int) ($deletedTabAgg->open_count ?? 0);
            $stats['deleted_tab_outstanding'] = (float) ($deletedTabAgg->open_outstanding ?? 0);

            // Filtered Summary — aggregate ของผลลัพธ์ทั้งหมด (ก่อน paginate) แสดงเฉพาะตอนมี filter
            $filteredStats = null;
            $hasFilter = $request->filled('search')
                || $request->filled('status')
                || $request->filled('source')
                || in_array($card, ['income_today', 'income_month', 'pending', 'overdue'], true)
                || $request->filled('date_from')
                || $request->filled('date_to');

            if ($hasFilter) {
                $agg = (clone $query)->reorder()->selectRaw("
                    COUNT(*) as total_count,
                    COALESCE(SUM(amount), 0) as total_amount,
                    COALESCE(SUM(paid_amount), 0) as total_paid,
                    COALESCE(SUM(amount - paid_amount - credit_amount), 0) as total_outstanding,
                    SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid_count,
                    SUM(CASE WHEN status IN ('pending', 'partial') THEN 1 ELSE 0 END) as unpaid_count,
                    SUM(CASE WHEN status = 'overdue' THEN 1 ELSE 0 END) as overdue_count
                ")->first();

                $filteredStats = [
                    'total_count' => (int) ($agg->total_count ?? 0),
                    'total_amount' => (float) ($agg->total_amount ?? 0),
                    'total_paid' => (float) ($agg->total_paid ?? 0),
                    'total_outstanding' => (float) ($agg->total_outstanding ?? 0),
                    'paid_count' => (int) ($agg->paid_count ?? 0),
                    'unpaid_count' => (int) ($agg->unpaid_count ?? 0),
                    'overdue_count' => (int) ($agg->overdue_count ?? 0),
                ];

                // Income card: "Received" = cash that came in during the card's
                // period only (not each bill's lifetime paid_amount), so it
                // equals the card's own number.
                if ($cardPeriod) {
                    $filteredIds = (clone $query)->reorder()->select('financial_transactions.id');
                    $filteredStats['total_paid'] = $this->cashReceived(
                        $cardPeriod[0],
                        $cardPeriod[1],
                        fn ($t) => $t->whereIn('financial_transactions.id', $filteredIds)
                    );
                    $filteredStats['period_from'] = $cardPeriod[0]->toDateString();
                    $filteredStats['period_to'] = $cardPeriod[1]->toDateString();
                }
            }

            $transactions = $query->with([
                    'productionOrder.employer.jobOwner',
                    'productionOrder.resolutionTab',
                    'productionOrder.workType' => fn ($q) => $q->withTrashed(),
                    'financialGroup',
                    // Payment breakdown shown under "Paid" when an income card is active.
                    'payments' => fn ($q) => $q->with('bankAccount')->orderBy('paid_at'),
                ])
                ->paginate(20)->withQueryString();
        }
        elseif ($tab === 'workflow') {
            $baseQuery = ProductionOrder::whereNotIn('status', ['registration_resolution', 'registration_resolution_cancelled', 'renewal_resolution', 'renewal_resolution_cancelled'])
                ->whereNotNull('work_type_id');

            // Search box doubles as an employer picker — picking a suggestion
            // submits its exact id (precise), typing free text and pressing
            // Enter still does the old fuzzy project/employer-name match.
            if ($request->filled('employer_filter_id')) {
                $baseQuery->where('employer_id', $request->input('employer_filter_id'));
            }

            $stats = $this->getStatsForOrders($baseQuery);

            $query = (clone $baseQuery)->with(['employer', 'workType' => fn ($q) => $q->withTrashed(), 'financialGroups.transactions', 'financialGroups.transactions.payments'])
                ->latest('created_at')
                ->withCount('items');
            $waiversReady = \Illuminate\Support\Facades\Schema::hasTable('finance_waivers');
            if ($waiversReady) {
                // closed with "ไม่คิดค่าใช้จ่าย" (approved) — counts as dealt with (2026-11-30)
                $query->withCount(['financeWaivers as approved_waivers_count' => fn ($w) => $w->where('status', 'approved')]);
            }

            if (!$request->filled('employer_filter_id') && $request->filled('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('project_name', 'like', "%{$search}%")
                      ->orWhereHas('employer', function($e) use ($search) {
                          $e->where('employerNameTh', 'like', "%{$search}%")
                            ->orWhere('employerNameEn', 'like', "%{$search}%")
                            ->orWhere('name_suffix', 'like', "%{$search}%");
                      });
                });
            }

            // Billing-status filter: "not_billed" = no transactions on any group yet;
            // "billed" = at least one transaction exists. Uses whereHas /
            // whereDoesntHave so pagination totals stay accurate at the DB layer.
            $billingStatus = $request->input('billing_status');
            if ($billingStatus === 'not_billed') {
                $query->whereDoesntHave('financialGroups.transactions');
                if ($waiversReady) {
                    $query->whereDoesntHave('financeWaivers', fn ($w) => $w->where('status', 'approved'));
                }
            } elseif ($billingStatus === 'billed') {
                $query->where(function ($q) use ($waiversReady) {
                    $q->whereHas('financialGroups.transactions');
                    if ($waiversReady) {
                        $q->orWhereHas('financeWaivers', fn ($w) => $w->where('status', 'approved'));
                    }
                });
            }

            $orders = $query->paginate(20)->withQueryString();
        }
        elseif ($tab === 'registration') {
            $baseQuery = ProductionOrder::where('status', 'registration_resolution');

            // Search box doubles as an employer picker — see the workflow tab above.
            if ($request->filled('employer_filter_id')) {
                $baseQuery->where('employer_id', $request->input('employer_filter_id'));
            }

            $stats = $this->getStatsForOrders($baseQuery);

            $query = (clone $baseQuery)->with(['employer', 'resolutionTab'])
                ->latest('created_at');

            if (!$request->filled('employer_filter_id') && $request->filled('search')) {
                $search = $request->search;
                $query->whereHas('employer', function($e) use ($search) {
                    $e->where('employerNameTh', 'like', "%{$search}%")
                      ->orWhere('employerNameEn', 'like', "%{$search}%")
                      ->orWhere('name_suffix', 'like', "%{$search}%");
                });
            }

            // Batch fetch employee counts to avoid N+1
            $employerIds = (clone $baseQuery)->pluck('employer_id')->unique();
            $employeeCounts = \App\Models\Employee::whereIn('employer_id', $employerIds)
                ->whereIn('status', ['registration_pending', 'registration_completed'])
                ->select('employer_id', DB::raw('count(*) as count'))
                ->groupBy('employer_id')
                ->pluck('count', 'employer_id');

            // Optimize loading for stats
            $ordersForStats = (clone $baseQuery)->select('id', 'employer_id', 'status')
                ->with(['financialGroups' => function($q) {
                    $q->select('id', 'production_order_id', 'financial_data');
                }])
                ->get();

            $totalUnpriced = 0;
            foreach ($ordersForStats as $order) {
                $this->calculateOrderFinancials($order, $employeeCounts[$order->employer_id] ?? 0);
                $totalUnpriced += $order->unpriced_employees_count;
            }
            $stats['total_unpriced'] = $totalUnpriced;

            // Apply unpriced + billing-status filters. Both need the full
            // matching set with computed financials because "partial vs full
            // billed" depends on billed_amount / total_amount ratio that only
            // exists after calculateOrderFinancials() runs. Filtering before
            // pagination keeps the page totals honest.
            $billingStatus = $request->input('billing_status');
            $needsCollectionFilter = ($request->input('unpriced') == 1) || $billingStatus;

            if ($needsCollectionFilter) {
                $allMatching = $query->with([
                        'financialGroups' => function($q) {
                            $q->select('id', 'production_order_id', 'financial_data');
                        },
                        'financialGroups.transactions',
                        'financialGroups.transactions.payments',
                    ])->get();

                foreach($allMatching as $order) {
                    $this->calculateOrderFinancials($order, $employeeCounts[$order->employer_id] ?? 0);
                }

                $filtered = $allMatching;
                if ($request->input('unpriced') == 1) {
                    $filtered = $filtered->filter(fn($o) => $o->unpriced_employees_count > 0);
                }
                // (2026-11-30) employees closed with "ไม่คิดค่าใช้จ่าย" count as dealt with: see billingState()
                if (in_array($billingStatus, ['not_billed', 'partial_billed', 'fully_billed'], true)) {
                    $filtered = $filtered->filter(fn($o) => self::billingState($o) === $billingStatus);
                }

                $page = $request->input('page', 1);
                $perPage = 20;
                $orders = new \Illuminate\Pagination\LengthAwarePaginator(
                    $filtered->forPage($page, $perPage),
                    $filtered->count(),
                    $perPage,
                    $page,
                    ['path' => $request->url(), 'query' => $request->query()]
                );
            } else {
                $orders = $query->paginate(20)->withQueryString();
                $orders->load(['financialGroups.transactions', 'financialGroups.transactions.payments', 'financialGroups.advanceItems']);
                foreach ($orders as $order) {
                    $this->calculateOrderFinancials($order, $employeeCounts[$order->employer_id] ?? 0);
                }
            }
        }
        elseif ($tab === 'renewal') {
            $baseQuery = ProductionOrder::where('status', 'renewal_resolution');

            // Search box doubles as an employer picker — see the workflow tab above.
            if ($request->filled('employer_filter_id')) {
                $baseQuery->where('employer_id', $request->input('employer_filter_id'));
            }

            $stats = $this->getStatsForOrders($baseQuery);

            $query = (clone $baseQuery)->with(['employer', 'resolutionTab'])
                ->latest('created_at');

            if (!$request->filled('employer_filter_id') && $request->filled('search')) {
                $search = $request->search;
                $query->whereHas('employer', function($e) use ($search) {
                    $e->where('employerNameTh', 'like', "%{$search}%")
                      ->orWhere('employerNameEn', 'like', "%{$search}%")
                      ->orWhere('name_suffix', 'like', "%{$search}%");
                });
            }

            // Batch fetch employee counts
            $employerIds = (clone $baseQuery)->pluck('employer_id')->unique();
            $employeeCounts = \App\Models\Employee::whereIn('employer_id', $employerIds)
                ->whereIn('status', ['renewal_pending', 'renewal_completed'])
                ->select('employer_id', DB::raw('count(*) as count'))
                ->groupBy('employer_id')
                ->pluck('count', 'employer_id');

            // Optimize loading for stats
            $ordersForStats = (clone $baseQuery)->select('id', 'employer_id', 'status')
                ->with(['financialGroups' => function($q) {
                    $q->select('id', 'production_order_id', 'financial_data');
                }])
                ->get();

            $totalUnpriced = 0;
            foreach ($ordersForStats as $order) {
                $this->calculateOrderFinancials($order, $employeeCounts[$order->employer_id] ?? 0);
                $totalUnpriced += $order->unpriced_employees_count;
            }
            $stats['total_unpriced'] = $totalUnpriced;

            // Apply unpriced + billing-status filters — same collection-level
            // pattern as the registration tab.
            $billingStatus = $request->input('billing_status');
            $needsCollectionFilter = ($request->input('unpriced') == 1) || $billingStatus;

            if ($needsCollectionFilter) {
                $allMatching = $query->with([
                        'financialGroups' => function($q) {
                            $q->select('id', 'production_order_id', 'financial_data');
                        },
                        'financialGroups.transactions',
                        'financialGroups.transactions.payments',
                    ])->get();

                foreach($allMatching as $order) {
                    $this->calculateOrderFinancials($order, $employeeCounts[$order->employer_id] ?? 0);
                }

                $filtered = $allMatching;
                if ($request->input('unpriced') == 1) {
                    $filtered = $filtered->filter(fn($o) => $o->unpriced_employees_count > 0);
                }
                // (2026-11-30) employees closed with "ไม่คิดค่าใช้จ่าย" count as dealt with: see billingState()
                if (in_array($billingStatus, ['not_billed', 'partial_billed', 'fully_billed'], true)) {
                    $filtered = $filtered->filter(fn($o) => self::billingState($o) === $billingStatus);
                }

                $page = $request->input('page', 1);
                $perPage = 20;
                $orders = new \Illuminate\Pagination\LengthAwarePaginator(
                    $filtered->forPage($page, $perPage),
                    $filtered->count(),
                    $perPage,
                    $page,
                    ['path' => $request->url(), 'query' => $request->query()]
                );
            } else {
                $orders = $query->paginate(20)->withQueryString();
                $orders->load(['financialGroups.transactions', 'financialGroups.transactions.payments', 'financialGroups.advanceItems']);
                foreach ($orders as $order) {
                    $this->calculateOrderFinancials($order, $employeeCounts[$order->employer_id] ?? 0);
                }
            }
        }
        elseif ($tab === 'manual' || $tab === 'quotations') {
            // Both tabs share the same "manual bill" pool (work_type_id =
            // null); manual_bill_type is what separates a real invoice from
            // a quotation so their history never mixes. Rows created before
            // this distinction existed were backfilled to 'invoice'.
            $manualBillType = $tab === 'quotations' ? 'quotation' : 'invoice';
            $baseQuery = ProductionOrder::whereNull('work_type_id')->where('manual_bill_type', $manualBillType);

            // Search box doubles as an employer picker — see the workflow tab above.
            if ($request->filled('employer_filter_id')) {
                $baseQuery->where('employer_id', $request->input('employer_filter_id'));
            }

            $stats = $this->getStatsForOrders($baseQuery);

            $query = (clone $baseQuery)->with(['employer', 'financialGroups.transactions', 'financialGroups.transactions.payments'])
                ->latest('created_at')
                ->withCount('items');

            if (!$request->filled('employer_filter_id') && $request->filled('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('project_name', 'like', "%{$search}%")
                      ->orWhereHas('employer', function($e) use ($search) {
                          $e->where('employerNameTh', 'like', "%{$search}%")
                            ->orWhere('employerNameEn', 'like', "%{$search}%")
                            ->orWhere('name_suffix', 'like', "%{$search}%");
                      });
                });
            }
            $orders = $query->paginate(20)->withQueryString();
        }

        $expenses = null;

        if ($tab === 'wht') {
            // WHT Tab: transactions with pending WHT documents
            $query = FinancialTransaction::with(['productionOrder.employer', 'financialGroup'])
                ->where(function($q) {
                    $q->where('wht_status', 'pending')
                      ->orWhere(function($q2) {
                          $q2->whereIn('wht_status', ['pending', 'received'])
                             ->whereNull('wht_document_path');
                      });
                })
                ->latest('created_at');

            if ($request->filled('search')) {
                $search = trim((string) $request->search);
                $query->where(function($q) use ($search) {
                    $q->where(fn ($b) => $this->whereBillNumber($b, $search))
                      ->orWhereHas('productionOrder', function($po) use ($search) {
                          $po->whereHas('employer', function($e) use ($search) {
                              $e->where('employerNameTh', 'like', "%{$search}%")
                                ->orWhere('employerNameEn', 'like', "%{$search}%")
                                ->orWhere('name_suffix', 'like', "%{$search}%");
                          });
                      });
                });
            }

            $transactions = $query->paginate(20)->withQueryString();

            // WHT stats
            $stats['pending_wht_count'] = FinancialTransaction::where('wht_status', 'pending')->count();
            $stats['pending_wht_amount'] = FinancialTransaction::where('wht_status', 'pending')->sum('withholding_tax_amount');
        }

        if ($tab === 'expenses') {
            $query = \App\Models\Expense::with(['category', 'bankAccount'])
                ->latest('expense_date');

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function($q) use ($search) {
                    $q->where('description', 'like', "%{$search}%")
                      ->orWhereHas('category', function($c) use ($search) {
                          $c->where('name', 'like', "%{$search}%");
                      });
                });
            }

            if ($request->filled('date_from')) {
                $query->whereDate('expense_date', '>=', $request->date_from);
            }
            if ($request->filled('date_to')) {
                $query->whereDate('expense_date', '<=', $request->date_to);
            }

            $expenses = $query->paginate(20)->withQueryString();
        }

        return view('financial.index', compact('tab', 'stats', 'transactions', 'orders', 'expenses', 'filteredStats'));
    }

    /**
     * Live-search preview for each tab's search box. "overview" searches
     * FinancialTransaction directly (bill #, employer); every ProductionOrder
     * tab (workflow/registration/renewal/manual/quotations) reuses that same
     * tab's base query from index() so suggestions never drift from what the
     * real search would actually find, then collapses the matching orders
     * down to their distinct employers for display. "expenses" has no search
     * box in its view, so it isn't handled here.
     */
    public function previewSearch(Request $request)
    {
        $q = trim($request->input('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $tab = $request->input('tab', 'overview');
        $like = "%{$q}%";

        if ($tab === 'overview') {
            $excludeQuotations = function ($qq) {
                $qq->whereDoesntHave('productionOrder', function ($po) {
                    $po->where('manual_bill_type', 'quotation');
                });
            };

            $transactions = FinancialTransaction::where($excludeQuotations)
                ->where(function ($tq) use ($like, $q) {
                    $tq->where(fn ($b) => $this->whereBillNumber($b, $q))
                       ->orWhere('notes', 'like', $like)
                       ->orWhereHas('productionOrder', function ($po) use ($like) {
                           $po->where('project_name', 'like', $like)
                              ->orWhereHas('employer', function ($e) use ($like) {
                                  $e->where('employerNameTh', 'like', $like)
                                    ->orWhere('employerNameEn', 'like', $like)
                                    ->orWhere('name_suffix', 'like', $like)
                                    ->orWhereHas('jobOwner', function ($jo) use ($like) {
                                        $jo->where('name', 'like', $like);
                                    });
                              });
                       });
                })
                ->with('productionOrder.employer:id,employerNameTh,employerNameEn')
                ->limit(10)
                ->get(['id', 'notes', 'production_order_id']);

            $results = [];
            foreach ($transactions as $t) {
                $employer = optional(optional($t->productionOrder)->employer);
                $results[] = [
                    'label' => $employer->employerNameTh ?? $employer->employerNameEn ?? ('บิล #' . $t->production_order_id . '-' . $t->id),
                    'sub_label' => trim(implode(' | ', array_filter([
                        optional($t->productionOrder)->project_name,
                        "เลขที่บิล: #{$t->production_order_id}-{$t->id}",
                    ]))),
                    'value' => '#' . $t->production_order_id . '-' . $t->id,
                    'group' => __('บิล'),
                ];
            }
            return response()->json($results);
        }

        $baseQuery = ProductionOrder::query();
        if ($tab === 'workflow') {
            $baseQuery->whereNotIn('status', ['registration_resolution', 'registration_resolution_cancelled', 'renewal_resolution', 'renewal_resolution_cancelled'])
                ->whereNotNull('work_type_id');
        } elseif ($tab === 'registration') {
            $baseQuery->where('status', 'registration_resolution');
        } elseif ($tab === 'renewal') {
            $baseQuery->where('status', 'renewal_resolution');
        } elseif ($tab === 'manual' || $tab === 'quotations') {
            $manualBillType = $tab === 'quotations' ? 'quotation' : 'invoice';
            $baseQuery->whereNull('work_type_id')->where('manual_bill_type', $manualBillType);
        } else {
            // Unknown tab (e.g. "wht"/"expenses" have no search box) — no suggestions.
            return response()->json([]);
        }

        $orders = $baseQuery->with('employer:id,employerNameTh,employerNameEn')
            ->where(function ($oq) use ($like) {
                $oq->where('project_name', 'like', $like)
                   ->orWhereHas('employer', function ($e) use ($like) {
                       $e->where('employerNameTh', 'like', $like)
                         ->orWhere('employerNameEn', 'like', $like)
                         ->orWhere('name_suffix', 'like', $like);
                   });
            })
            ->limit(20)
            ->get(['id', 'project_name', 'employer_id']);

        $results = [];
        $seenEmployerIds = [];
        foreach ($orders as $order) {
            if (!$order->employer || isset($seenEmployerIds[$order->employer->id])) {
                continue;
            }
            $seenEmployerIds[$order->employer->id] = true;
            $results[] = [
                'id' => $order->employer->id,
                'label' => $order->employer->employerNameTh ?: $order->employer->employerNameEn ?: '-',
                'sub_label' => ($order->employer->employerNameEn && $order->employer->employerNameEn !== $order->employer->employerNameTh) ? $order->employer->employerNameEn : '',
                'group' => __('นายจ้าง'),
            ];
            if (count($results) >= 10) {
                break;
            }
        }

        return response()->json($results);
    }

    /**
     * Live-search preview for box 1 of the Overview tab — employer matches
     * (tagged with 'id', so picking one locks box 1 to that exact employer
     * and unlocks box 2) merged with bill matches (picking one filters
     * straight to that record, same as the single search box before this
     * two-stage filter existed).
     */
    public function previewSearchCombined(Request $request)
    {
        $q = trim($request->input('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $like = "%{$q}%";
        $results = [];

        $employers = Employer::where(function ($eq) use ($like) {
                $eq->where('employerNameTh', 'like', $like)
                   ->orWhere('employerNameEn', 'like', $like)
                   ->orWhere('name_suffix', 'like', $like)
                   ->orWhere('businessType', 'like', $like)
                   ->orWhere('employerId', 'like', $like)
                   ->orWhere('employerTaxId', 'like', $like)
                   ->orWhere('outsource_re_code', 'like', $like);
            })
            ->limit(5)
            ->get(['id', 'employerNameTh', 'employerNameEn']);

        foreach ($employers as $er) {
            $results[] = [
                'id' => $er->id,
                'label' => $er->employerNameTh ?: $er->employerNameEn ?: '-',
                'sub_label' => ($er->employerNameEn && $er->employerNameEn !== $er->employerNameTh) ? $er->employerNameEn : '',
                'group' => __('นายจ้าง'),
            ];
        }

        $excludeQuotations = function ($qq) {
            $qq->whereDoesntHave('productionOrder', function ($po) {
                $po->where('manual_bill_type', 'quotation');
            });
        };

        $transactions = FinancialTransaction::where($excludeQuotations)
            ->where(function ($tq) use ($like, $q) {
                $tq->where(fn ($b) => $this->whereBillNumber($b, $q))
                   ->orWhere('notes', 'like', $like)
                   ->orWhereHas('productionOrder', function ($po) use ($like) {
                       $po->where('project_name', 'like', $like)
                          ->orWhereHas('employer', function ($e) use ($like) {
                              $e->where('employerNameTh', 'like', $like)
                                ->orWhere('employerNameEn', 'like', $like)
                                ->orWhere('name_suffix', 'like', $like)
                                ->orWhereHas('jobOwner', function ($jo) use ($like) {
                                    $jo->where('name', 'like', $like);
                                });
                          });
                   });
            })
            ->with('productionOrder.employer:id,employerNameTh,employerNameEn')
            ->limit(5)
            ->get(['id', 'notes', 'production_order_id']);

        foreach ($transactions as $t) {
            $employer = optional(optional($t->productionOrder)->employer);
            $results[] = [
                'label' => $employer->employerNameTh ?? $employer->employerNameEn ?? ('บิล #' . $t->production_order_id . '-' . $t->id),
                'sub_label' => trim(implode(' | ', array_filter([
                    optional($t->productionOrder)->project_name,
                    "เลขที่บิล: #{$t->production_order_id}-{$t->id}",
                ]))),
                'value' => '#' . $t->production_order_id . '-' . $t->id,
                'group' => __('บิล'),
            ];
        }

        return response()->json($results);
    }

    /**
     * Not billed / partly / fully (registration + renewal tabs) — the filter and the badge
     * use the same rule. Employees closed with "ไม่คิดค่าใช้จ่าย" count as dealt with
     * (2026-11-30): a job where everyone is billed or waived is "fully", one with only
     * waivers and nobody left is "fully" too.
     */
    public static function billingState($o): string
    {
        $billed = (float) ($o->billed_amount ?? 0);
        $total = (float) ($o->total_amount ?? 0);
        $waived = (int) ($o->waived_employees_count ?? 0);
        if ($billed <= 0.005 && $waived === 0) {
            return 'not_billed';
        }
        if (! empty($o->has_per_head) || $billed <= 0.005) { // per-head, or only waivers so far
            return (int) ($o->unpriced_employees_count ?? 0) === 0 ? 'fully_billed' : 'partial_billed';
        }
        if ($total > 0.005 && $billed >= $total - 0.005) {
            return 'fully_billed';
        }

        return $billed < $total - 0.005 ? 'partial_billed' : 'other'; // (billed with no total: neither, as before)
    }

    /**
     * Bill-number match (2026-11-30). A bill shows everywhere as "#job-bill" (#60-38 =
     * job 60, bill 38 — both database ids, so never two alike). The old LIKE on id never
     * matched "#60-38" / "60-38", and "38" also hit 138, 380…
     *   "#60-38" / "60-38" / "60 - 38" → exactly that bill
     *   "38" / "#38"                    → bill 38, or the bills of job 38
     *   anything else                   → nothing here (callers OR their text matches on)
     */
    protected function whereBillNumber($q, string $search): void
    {
        $search = trim($search);
        if (preg_match('/^#?\s*(\d+)\s*-\s*(\d+)$/', $search, $m)) {
            $q->where('production_order_id', (int) $m[1])->where('id', (int) $m[2]);
        } elseif (preg_match('/^#?\s*(\d+)$/', $search, $m)) {
            $q->where('id', (int) $m[1])->orWhere('production_order_id', (int) $m[1]);
        } else {
            $q->whereRaw('1 = 0');
        }
    }

    /**
     * Cash actually received between $from and $to (inclusive dates), for the
     * "Income Today / This Month" cards. Cash-basis, as in the ledger: every
     * payment counts once, on the date it was received
     * (financial_payments.paid_at) — so a bill part-paid last month and
     * settled this month splits correctly across the two months instead of
     * its whole paid_amount jumping to the month of the last payment.
     *
     * Legacy bills that carry paid_amount but no payment rows (pre-dating
     * financial_payments — see RecoverLegacyPayments) are counted on the
     * bill's own paid_at, so their money is neither lost nor double-counted.
     *
     * $txnScope optionally narrows the bills (e.g. exclude quotations).
     */
    protected function cashReceived(Carbon $from, Carbon $to, ?\Closure $txnScope = null): float
    {
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();

        $payments = FinancialPayment::whereDate('paid_at', '>=', $fromDate)
            ->whereDate('paid_at', '<=', $toDate)
            ->whereHas('transaction', function ($t) use ($txnScope) {
                if ($txnScope) {
                    $txnScope($t);
                }
            })
            ->sum('amount');

        $legacy = FinancialTransaction::whereDoesntHave('payments')
            ->where('paid_amount', '>', 0)
            ->whereDate('paid_at', '>=', $fromDate)
            ->whereDate('paid_at', '<=', $toDate)
            ->when($txnScope, fn ($q) => $txnScope($q))
            ->sum('paid_amount');

        return (float) $payments + (float) $legacy;
    }

    /**
     * Restrict a FinancialTransaction query to bills that received cash in
     * [$from, $to] — the same rule as cashReceived(), used by the income
     * card filters so the listed bills are exactly the ones behind the card.
     */
    protected function scopeReceivedBetween($query, Carbon $from, Carbon $to): void
    {
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();

        $query->where(function ($q) use ($fromDate, $toDate) {
            $q->whereHas('payments', function ($p) use ($fromDate, $toDate) {
                $p->whereDate('paid_at', '>=', $fromDate)->whereDate('paid_at', '<=', $toDate);
            })->orWhere(function ($legacy) use ($fromDate, $toDate) {
                $legacy->whereDoesntHave('payments')
                    ->where('paid_amount', '>', 0)
                    ->whereDate('paid_at', '>=', $fromDate)
                    ->whereDate('paid_at', '<=', $toDate);
            });
        });
    }

    /**
     * Helper method to calculate stats for a given order query scope.
     */
    protected function getStatsForOrders($orderQuery)
    {
        $today = Carbon::today();
        $startOfMonth = Carbon::now()->startOfMonth();

        // Use a clone of the query to not affect the original listing query
        $orderIdsSubQuery = (clone $orderQuery)->select('id');

        $stats = FinancialTransaction::whereIn('production_order_id', $orderIdsSubQuery)
            ->select([
                DB::raw("SUM(CASE WHEN status IN ('pending', 'partial') THEN amount - paid_amount - credit_amount ELSE 0 END) as pending_amount"),
                DB::raw("SUM(CASE WHEN status = 'overdue' THEN amount - paid_amount - credit_amount ELSE 0 END) as overdue_amount"),
            ])
            ->first();

        // Income = cash received per payment date (see cashReceived()).
        $inOrders = fn ($t) => $t->whereIn('production_order_id', (clone $orderQuery)->select('id'));

        return [
            'income_today' => $this->cashReceived($today, $today, $inOrders),
            'income_month' => $this->cashReceived($startOfMonth, $today->copy()->endOfMonth(), $inOrders),
            'pending_amount' => $stats->pending_amount ?? 0,
            'overdue_amount' => $stats->overdue_amount ?? 0,
        ];
    }

    /**
     * Helper method to calculate financial stats for a given order
     */
    protected function calculateOrderFinancials($order, $preCalculatedCount = null)
    {
        if ($preCalculatedCount !== null) {
            $order->total_employees = $preCalculatedCount;
        } else {
            $order->total_employees = \App\Models\Employee::where('employer_id', $order->employer_id)
                ->when($order->status === 'registration_resolution', function ($q) {
                    $q->whereIn('status', ['registration_pending', 'registration_completed']);
                })
                ->when($order->status === 'renewal_resolution', function ($q) {
                    $q->whereIn('status', ['renewal_pending', 'renewal_completed']);
                })
                ->count();
        }

        $pricedItemIds = [];
        $totalAmount = 0;

        $order->loadMissing(['financialGroups.transactions', 'financialGroups.transactions.payments', 'financialGroups.transactions.items']);

        foreach ($order->financialGroups as $group) {
            $financialData = $group->financial_data ?? [];
            // Per-head (2026-11-30): the employees ON a bill with a price (picked on the
            // bill, or the tier they were put in before) — tiers are only price options now.
            if (($financialData['pricing_mode'] ?? 'per_head') === 'per_head' && ! empty($financialData['pricing_tiers'])) {
                $order->has_per_head = true;
                $tiers = \App\Support\PerHeadPricing::tiers($financialData);
                foreach ($group->transactions as $txn) {
                    foreach ($txn->items as $item) {
                        $price = \App\Support\PerHeadPricing::itemPrice($tiers, $item);
                        if ($price !== null && ! in_array($item->id, $pricedItemIds, true)) {
                            $pricedItemIds[] = $item->id;
                            $totalAmount += $price;
                        }
                    }
                }
            }
            if (isset($financialData['advance_payments']) && is_array($financialData['advance_payments'])) {
                foreach ($financialData['advance_payments'] as $adv) {
                    $totalAmount += ($adv['amount'] ?? 0);
                }
            }
            // Add overall advance items
            foreach ($group->advanceItems ?? [] as $advItem) {
                $totalAmount += ($advItem->amount ?? 0);
            }
        }

        // Remove duplicates if any
        $pricedItemIds = array_unique($pricedItemIds);

        // "ไม่คิดค่าใช้จ่าย" approved (2026-11-30): those employees are dealt with — no bill, no money
        $order->waived_employees_count = 0;
        if (\Illuminate\Support\Facades\Schema::hasTable('finance_waivers')) {
            $waivedItemIds = \App\Models\FinanceWaiverItem::whereHas('waiver', fn ($w) => $w->where('status', 'approved')->where('production_order_id', $order->id))
                ->pluck('production_item_id')->map(fn ($v) => (int) $v)->unique()->all();
            $order->waived_employees_count = count(array_diff($waivedItemIds, $pricedItemIds));
            $pricedItemIds = array_values(array_unique(array_merge($pricedItemIds, $waivedItemIds)));
        }

        $order->priced_employees_count = count($pricedItemIds);
        $order->unpriced_employees_count = max(0, $order->total_employees - $order->priced_employees_count);
        $order->total_amount = $totalAmount;

        $billedAmount = 0;
        $paidAmount = 0;
        $creditedAmount = 0;
        foreach ($order->financialGroups as $group) {
            foreach ($group->transactions as $txn) {
                $billedAmount += $txn->amount;
                $paidAmount += $txn->paid_amount;
                $creditedAmount += $txn->credit_amount;
            }
        }
        $order->billed_amount = $billedAmount;
        $order->paid_amount = $paidAmount;
        $order->credited_amount = $creditedAmount;
        $order->pending_amount = max(0, $billedAmount - $paidAmount - $creditedAmount);

        // Custom total logic to handle cases where there are fixed amounts instead of per head
        // In reality, actual transaction amounts generated rule over expected calculations.
    }

    /**
     * Export the monthly report to a Zip file containing an Excel/CSV and attachments.
     */
    public function exportMonthly(Request $request)
    {
        $month = $request->input('month', now()->format('Y-m'));
        $billerId = $request->input('biller_id', 'all');
        $exportType = $request->input('export_type', 'all'); // 'all' or 'tax_only'

        ActivityLogHelper::logAction('export', 'ส่งออกรายงานการเงินรายเดือน (' . $month . ', ' . $exportType . ')', null, null, [
            'month' => $month,
            'biller_id' => $billerId,
            'export_type' => $exportType,
        ]);

        $startDate = \Carbon\Carbon::parse($month . '-01')->startOfMonth();
        $endDate = $startDate->copy()->endOfMonth();

        // Incomes — cash basis, one row per payment received in this month
        // (same rule as the Income cards, see cashReceived()). Previously a
        // bill's whole cumulative paid_amount was reported in the month of
        // its LAST payment, so a bill paid across two months vanished from
        // the earlier month's report and was over-stated in the later one.
        // 'tax_only' affects expenses only; all incomes are included.
        $fromDate = $startDate->toDateString();
        $toDate = $endDate->toDateString();
        $byBiller = function ($t) use ($billerId) {
            if ($billerId !== 'all') {
                $t->where('financial_profile_id', $billerId);
            }
            // Quotation-stage bills are never real income — same exclusion as the Overview cards.
            $t->whereDoesntHave('productionOrder', fn ($po) => $po->where('manual_bill_type', 'quotation'));
        };

        $incomePayments = FinancialPayment::with(['bankAccount', 'transaction.productionOrder'])
            ->whereDate('paid_at', '>=', $fromDate)
            ->whereDate('paid_at', '<=', $toDate)
            ->whereHas('transaction', $byBiller)
            ->orderBy('paid_at')
            ->get();

        // Legacy bills with paid_amount but no payment rows — counted once on the bill's paid_at.
        $legacyIncomes = FinancialTransaction::with(['bankAccount', 'productionOrder'])
            ->whereDoesntHave('payments')
            ->where('paid_amount', '>', 0)
            ->whereDate('paid_at', '>=', $fromDate)
            ->whereDate('paid_at', '<=', $toDate)
            ->where($byBiller)
            ->get();

        // WHT belongs to the bill, not to each instalment: report it once, on
        // the row of the bill's final (settling) payment.
        $lastPaymentIdByTxn = [];
        foreach ($incomePayments->pluck('financial_transaction_id')->unique() as $txnId) {
            $lastPaymentIdByTxn[$txnId] = FinancialPayment::where('financial_transaction_id', $txnId)
                ->orderByDesc('paid_at')->orderByDesc('id')->value('id');
        }

        // Query Expenses
        $expensesQuery = \App\Models\Expense::with(['category', 'bankAccount'])
            ->whereBetween('expense_date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')]);

        if ($billerId !== 'all') {
            $expensesQuery->where('financial_profile_id', $billerId);
        }

        if ($exportType === 'tax_only') {
            $expensesQuery->where('is_tax_deductible', true);
        }

        $expenses = $expensesQuery->get();

        // Generate CSV data manually since phpspreadsheet may have conflicts
        $csvData = [];
        $csvData[] = ['Type', 'Date', 'Description/Order', 'Category', 'Bank Account', 'WHT Status', 'WHT Amount', 'Amount'];

        foreach ($incomePayments as $pay) {
            $txn = $pay->transaction;
            $isSettling = ($lastPaymentIdByTxn[$pay->financial_transaction_id] ?? null) === $pay->id;
            $csvData[] = [
                'Income',
                \Carbon\Carbon::parse($pay->paid_at)->format('Y-m-d'),
                ($txn && $txn->productionOrder ? $txn->productionOrder->project_name : 'Income') . ' (#' . ($txn->production_order_id ?? '') . '-' . $pay->financial_transaction_id . ')',
                'Income',
                $pay->bankAccount ? $pay->bankAccount->bank_name : '',
                $txn->wht_status ?? '',
                $isSettling ? ($txn->withholding_tax_amount ?? 0) : 0,
                $pay->amount,
            ];
        }

        foreach ($legacyIncomes as $inc) {
            $csvData[] = [
                'Income',
                $inc->paid_at->format('Y-m-d'),
                ($inc->productionOrder ? $inc->productionOrder->project_name : 'Income') . ' (#' . $inc->production_order_id . '-' . $inc->id . ')',
                'Income',
                $inc->bankAccount ? $inc->bankAccount->bank_name : '',
                $inc->wht_status,
                $inc->withholding_tax_amount,
                $inc->paid_amount,
            ];
        }

        foreach ($expenses as $exp) {
            $csvData[] = [
                'Expense',
                $exp->expense_date->format('Y-m-d'),
                $exp->description ?? 'Expense',
                $exp->category ? $exp->category->name : '',
                $exp->bankAccount ? $exp->bankAccount->bank_name : '',
                'N/A', // wht for expense not tracked same way yet
                '0.00',
                -$exp->amount,
            ];
        }

        // Create temporary directory for Zip
        $tempDir = storage_path('app/temp_export_' . uniqid());
        \Illuminate\Support\Facades\File::makeDirectory($tempDir);

        // Save CSV
        $csvFilePath = $tempDir . '/financial_report_' . $month . '.csv';
        $fp = fopen($csvFilePath, 'w');
        // Add BOM for Excel UTF-8
        fputs($fp, chr(0xEF) . chr(0xBB) . chr(0xBF));
        foreach ($csvData as $row) {
            fputcsv($fp, $row);
        }
        fclose($fp);

        // Copy attachments
        $attachmentsDir = $tempDir . '/attachments';
        \Illuminate\Support\Facades\File::makeDirectory($attachmentsDir);

        foreach ($incomePayments as $pay) {
            if ($pay->slip_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($pay->slip_path)) {
                $ext = pathinfo($pay->slip_path, PATHINFO_EXTENSION);
                \Illuminate\Support\Facades\File::copy(storage_path('app/public/' . $pay->slip_path), $attachmentsDir . '/income_slip_' . $pay->financial_transaction_id . '_' . $pay->id . '.' . $ext);
            }
            $txn = $pay->transaction;
            $isSettling = ($lastPaymentIdByTxn[$pay->financial_transaction_id] ?? null) === $pay->id;
            if ($isSettling && $txn && $txn->wht_document_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($txn->wht_document_path)) {
                $ext = pathinfo($txn->wht_document_path, PATHINFO_EXTENSION);
                \Illuminate\Support\Facades\File::copy(storage_path('app/public/' . $txn->wht_document_path), $attachmentsDir . '/income_wht_' . $txn->id . '.' . $ext);
            }
        }

        foreach ($legacyIncomes as $inc) {
            if ($inc->slip_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($inc->slip_path)) {
                $ext = pathinfo($inc->slip_path, PATHINFO_EXTENSION);
                \Illuminate\Support\Facades\File::copy(storage_path('app/public/' . $inc->slip_path), $attachmentsDir . '/income_slip_' . $inc->id . '.' . $ext);
            }
            if ($inc->wht_document_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($inc->wht_document_path)) {
                $ext = pathinfo($inc->wht_document_path, PATHINFO_EXTENSION);
                \Illuminate\Support\Facades\File::copy(storage_path('app/public/' . $inc->wht_document_path), $attachmentsDir . '/income_wht_' . $inc->id . '.' . $ext);
            }
        }

        foreach ($expenses as $exp) {
            if ($exp->receipt_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($exp->receipt_path)) {
                $ext = pathinfo($exp->receipt_path, PATHINFO_EXTENSION);
                \Illuminate\Support\Facades\File::copy(storage_path('app/public/' . $exp->receipt_path), $attachmentsDir . '/expense_receipt_' . $exp->id . '.' . $ext);
            }
            if ($exp->wht_document_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($exp->wht_document_path)) {
                $ext = pathinfo($exp->wht_document_path, PATHINFO_EXTENSION);
                \Illuminate\Support\Facades\File::copy(storage_path('app/public/' . $exp->wht_document_path), $attachmentsDir . '/expense_wht_' . $exp->id . '.' . $ext);
            }
        }

        // Create Zip
        $zipFileName = 'financial_export_' . $month . '_' . ($exportType === 'tax_only' ? 'tax' : 'full') . '.zip';
        $zipFilePath = storage_path('app/' . $zipFileName);

        $zip = new \ZipArchive();
        if ($zip->open($zipFilePath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === TRUE) {
            $zip->addFile($csvFilePath, basename($csvFilePath));

            $files = \Illuminate\Support\Facades\File::allFiles($attachmentsDir);
            foreach ($files as $file) {
                $zip->addFile($file->getRealPath(), 'attachments/' . $file->getFilename());
            }
            $zip->close();
        }

        // Cleanup Temp Dir
        \Illuminate\Support\Facades\File::deleteDirectory($tempDir);

        return response()->download($zipFilePath)->deleteFileAfterSend(true);
    }

    /**
     * Show the form for creating a manual bill.
     */
    public function createManual(Request $request)
    {
        // For the employer dropdown. In a real scenario with thousands of employers,
        // we should use an AJAX search (like select2).
        // For now, I'll pass basic data or use the existing "searchable-select" component if available.
        // Assuming we can pass a few recent employers or rely on the frontend component to fetch.
        // I'll pass all for now as per ProductionController pattern, but lighter.
        // Employer box is a search-as-you-type picker (manualEmployerOptions) —
        // only the pre-selected one is needed here (was a 500-row dropdown, so
        // employers past the first 500 couldn't be picked at all).
        $selectedEmployerId = old('employer_id', $request->input('employer_id'));
        $selectedEmployer = $selectedEmployerId
            ? Employer::select('id', 'employerNameTh', 'employerNameEn', 'name_suffix')->find($selectedEmployerId)
            : null;

        $selectedEmployees = collect();
        $employeeIds = $request->input('employee_ids', old('employee_ids'));
        if ($employeeIds && is_array($employeeIds)) {
            $selectedEmployees = \App\Models\Employee::whereIn('id', $employeeIds)
                ->select('id', 'employeeNameTh', 'employeeNameEn', 'name_suffix', 'employer_employee_id')
                ->get();
        }

        // Data-driven so a new document type (e.g. Tax Invoice) is a
        // one-line addition here — no other file needs to know the list.
        $documentTypes = self::MANUAL_BILL_DOCUMENT_TYPES;

        return view('financial.create_manual', compact('selectedEmployer', 'selectedEmployees', 'documentTypes'));
    }

    /**
     * Employer picker of "Create Manual Bill": matches like the program-wide
     * search boxes (name Th/En/suffix, employer ID, tax ID, RE code, job owner,
     * address — TwoStageSearch::whereEmployer); empty query = A–Z list to
     * browse. Paged by 30 (`page`).
     */
    public function manualEmployerOptions(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        $page = max(1, (int) $request->input('page', 1));
        $perPage = 30;

        $query = Employer::query()->with('jobOwner:id,name');
        if ($q !== '') {
            \App\Services\TwoStageSearch::whereEmployer($query, $q);
        }
        $rows = $query->orderBy('employerNameTh')->orderBy('id')
            ->skip(($page - 1) * $perPage)->take($perPage + 1)
            ->get(['id', 'employerNameTh', 'employerNameEn', 'name_suffix', 'employerId', 'job_owner_id']);

        return response()->json([
            'items' => $rows->take($perPage)->map(fn ($er) => [
                'id' => $er->id,
                'label' => trim(($er->employerNameTh ?: $er->employerNameEn ?: '-') . ($er->name_suffix ? ' ' . $er->name_suffix : '')),
                'sub' => collect([
                    $er->employerNameEn && $er->employerNameEn !== $er->employerNameTh ? $er->employerNameEn : null,
                    $er->employerId ? __('ID') . ' ' . $er->employerId : null,
                    $er->jobOwner?->name ? __('Job owner') . ': ' . $er->jobOwner->name : null,
                ])->filter()->implode(' · '),
            ])->values(),
            'more' => $rows->count() > $perPage,
        ]);
    }

    /**
     * Store a manual bill (ProductionOrder) and redirect to its financial tab.
     */
    public function storeManual(Request $request)
    {
        $request->validate([
            'document_type' => 'required|in:' . implode(',', array_keys(self::MANUAL_BILL_DOCUMENT_TYPES)),
            // Employer stays required for an Invoice (unchanged from before);
            // a Quotation can be left blank — e.g. a per-unit rate quote with
            // no committed headcount yet.
            'employer_id' => 'required_if:document_type,invoice|nullable|exists:employers,id',
            'description' => 'nullable|string|max:255',
            'amount' => 'nullable|numeric|min:0',
            'bill_date' => 'nullable|date',
            'employee_ids' => 'nullable|array',
            'employee_ids.*' => 'exists:employees,id',
        ]);

        DB::beginTransaction();
        try {
            $employer = $request->employer_id ? Employer::find($request->employer_id) : null;
            $date = $request->bill_date ? Carbon::parse($request->bill_date) : now();

            // 1. Create Production Order (Type: Manual/General)
            // We use work_type_id = null to signify a generic/manual order.
            $order = ProductionOrder::create([
                'employer_id' => $employer?->id,
                'work_type_id' => null,
                'manual_bill_type' => $request->document_type,
                'type' => 'employer', // Standard type
                // Show exactly what the user typed, nothing else — an empty
                // description stays blank instead of falling back to an
                // auto-generated "Manual Bill - date" label (that used to
                // leak onto the printed document's line-item description).
                'project_name' => $request->description ?: '',
                'description' => 'Generated via Finance Hub',
                'status' => 'active', // Active so it appears in lists if needed, or 'completed'
                'created_by' => auth()->id(),
                'financial_data' => [], // Empty init
            ]);

            // 2. Create Financial Group
            $group = $order->financialGroups()->create([
                'name' => 'General',
                'financial_data' => [],
                'production_order_id' => $order->id,
            ]);

            // 3. Attach Employees to the Order
            if ($request->has('employee_ids') && is_array($request->employee_ids)) {
                $employeeIds = $request->employee_ids;
                $itemsToInsert = [];
                foreach ($employeeIds as $empId) {
                    $itemsToInsert[] = [
                        'production_order_id' => $order->id,
                        'employee_id' => $empId,
                        'status' => 'pending',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }

                if (!empty($itemsToInsert)) {
                    \App\Models\ProductionItem::insert($itemsToInsert);

                    // Fetch the newly created items to get their IDs
                    $insertedItems = \App\Models\ProductionItem::where('production_order_id', $order->id)->pluck('id')->toArray();

                    // Update the group and order's financial_data to include these items in the default pricing tier
                    if (!empty($insertedItems)) {
                        $financialData = [
                            'pricing_mode' => 'per_head', // Default to per head if there are employees
                            'pricing_tiers' => [
                                [
                                    'id' => 'tier_' . time(),
                                    'name' => 'Default Tier',
                                    'price' => 0,
                                    'item_ids' => $insertedItems
                                ]
                            ]
                        ];

                        $group->update(['financial_data' => $financialData]);
                        $order->update(['financial_data' => $financialData]);
                    }
                }
            }

            // 4. (Optional) Create Initial Transaction
            if ($request->filled('amount') && $request->amount > 0) {
                FinancialTransaction::create([
                    'production_order_id' => $order->id,
                    'production_financial_group_id' => $group->id,
                    'type' => 'installment', // Default generic type
                    'amount' => $request->amount,
                    'due_date' => $date, // Due immediately or on date
                    'status' => 'pending',
                    'notes' => 'Initial amount',
                    'created_at' => $date,
                ]);
            }

            DB::commit();

            // Redirect to the Financial Tab of this Order
            // The route for editing production is usually production.index with query param or a specific edit route.
            // Wait, standard CRUD is production.edit?
            // Let's check routes again.
            // Route::resource('production', \App\Http\Controllers\ProductionController::class)
            // So 'production.edit' exists.
            // I'll redirect there with ?tab=financial to open the right tab (assuming frontend supports it).

            return redirect()->route('production.edit', ['production' => $order->id, 'tab' => 'financial'])
                             ->with('success', 'Manual bill created successfully.');

        } catch (\Exception $e) {
            DB::rollBack();
            return back()->with('error', 'Failed to create bill: ' . $e->getMessage())->withInput();
        }
    }
}
