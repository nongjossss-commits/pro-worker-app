<?php

namespace App\Http\Controllers;

use App\Models\ProductionOrder;
use App\Helpers\ActivityLogHelper;
use App\Models\ProductionItem;
use App\Models\WorkflowStep;
use App\Models\WorkType;
use App\Models\WorkTypeStep;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Traits\AddressFilterTrait;

class WorkflowController extends Controller
{
    use AddressFilterTrait;

    public function __construct()
    {
        // Matches the 'role:super-admin|admin|staff' gate already used on the
        // Read and Sale route group — employer/labor-* accounts have no
        // business in this menu at all. Caretaker is included because they
        // do the day-to-day step-ticking/employee work here.
        $this->middleware('role:admin|super-admin|staff|caretaker');

        // Structural/config-level actions — matches how 'manage-own-workflow'
        // is already scoped (admin+staff only) on updateOrderRemarks,
        // updateMouImportType, restoreTrash, forceDeleteTrash, updateTrashSettings.
        $this->middleware('permission:manage-own-workflow', ['only' => [
            'store', 'sendOrderBackToPreProduction', 'sendBackToPreProduction',
            'storeStep', 'updateStep', 'destroyStep', 'reorderSteps',
            'updateNotificationSettings', 'exportAppointments',
            'searchGlobalEmployees', 'toggleOperator',
        ]]);

        // Routine per-employee/per-item actions — matches how 'edit-employees'
        // already gates toggleStep (step-ticking) and the equivalent
        // Pre-Production actions.
        $this->middleware('permission:edit-employees', ['only' => [
            'updateRemarks', 'updateAppointmentDate', 'updateCredentials',
            'toggleAppointmentComplete', 'updateItemTeam', 'updateGroup',
            'updateNotifyOutFields', 'finalizeItem', 'cancelItem',
            'restoreItem', 'destroyItem',
            // Card-level equivalents (allow_multiple_orders tabs only —
            // see each method's own docblock) — same gate as their
            // per-item counterparts above.
            'finalizeOrder', 'restoreOrder', 'cancelOrder', 'destroyOrder',
        ]]);
    }

    /**
     * Display the main Workflow Dashboard with Tabs.
     */
    public function index(Request $request)
    {
        // 1. Get Tabs (Work Types)
        $tabs = WorkType::withCount(['orders' => function($q){
             $q->where('status', '!=', 'pre_production');
        }])->orderBy('order')->get();

        if ($tabs->isEmpty()) {
            $this->seedDefaultWorkTypes();
            $tabs = WorkType::orderBy('order')->get();
        }

        // 2. Determine Active Tab
        // If no tab is specified, show the Dashboard Landing Page
        $activeTabSlug = $request->query('tab');

        if (!$activeTabSlug) {
             return $this->dashboard($tabs);
        }

        $activeTab = $tabs->where('slug', $activeTabSlug)->first();

        // 3. Query Orders for this Tab
        // "งานที่เสร็จสิ้นแล้ว" — completed whole-card jobs (allow_multiple_orders
        // tabs only, see finalizeOrder()) are hidden from the normal view by
        // default, same as pre_production ones, and only ever surfaced via
        // this separate toggle — there is no other filter/tab that shows them.
        $showCompletedJobs = $request->boolean('view_completed');

        $query = ProductionOrder::with(['employer.jobOwner', 'workType', 'creator', 'updater'])
            ->whereHas('employer')
            ->where('status', '!=', 'pre_production'); // Active workflows

        if ($showCompletedJobs) {
            $query->where('status', 'completed');
        } else {
            $query->where('status', '!=', 'completed');
        }

        if ($activeTab) {
            $query->where('work_type_id', $activeTab->id);
        }

        // NEW: Address options (before address filtering)
        // ProductionOrder has employer_id
        $addressOptions = $this->getAddressOptions($query, 'employer_id');

        // NEW: Apply address filters
        $query = $this->applyAddressFilters($query, $request, 'employer');

        // Two-stage filter — box 1 locks one exact employer; box 2's
        // free-text search then skips re-matching the employer by name.
        \App\Services\TwoStageSearch::resolveExactEmployerPick($request);
        $employerAlreadyFiltered = $request->filled('employer_filter_id');
        if ($employerAlreadyFiltered) {
            $query->where('employer_id', $request->input('employer_filter_id'));
        }
        // Exact picks from box 1 / box 2 suggestions (TwoStageSearch).
        if ($request->filled('employee_pick_id')) {
            $pickedEmployee = (int) $request->input('employee_pick_id');
            $query->whereHas('items', fn ($i) => $i->where('employee_id', $pickedEmployee));
        }
        if ($request->filled('job_owner_pick_id')) {
            $pickedOwner = (int) $request->input('job_owner_pick_id');
            $query->whereHas('employer', fn ($e) => $e->where('job_owner_id', $pickedOwner));
        }

        // Search — box 1's typed text (when it isn't a pick) and box 2's text;
        // every term must match (TwoStageSearch::terms).
        foreach (\App\Services\TwoStageSearch::terms($request) as $search) {

            // Support ID:123 format for direct employee ID lookup
            if (preg_match('/^ID:\s*(\d+)$/i', $search, $matches)) {
                $targetId = (int) $matches[1];
                $query->where(function($q) use ($targetId) {
                    $q->whereHas('items', function($itemQuery) use ($targetId) {
                        $itemQuery->whereHas('employee', function($emp) use ($targetId) {
                            $emp->where('id', $targetId);
                        });
                    })
                    ->orWhereHas('employer', function($e) use ($targetId) {
                        $e->where('id', $targetId);
                    });
                });
            } else {
                $cleanedSearch = str_replace(' ', '', $search);
                $query->where(function($q) use ($search, $cleanedSearch, $employerAlreadyFiltered) {
                    $q->where('project_name', 'like', "%{$search}%")
                      ->orWhereRaw("REPLACE(project_name, ' ', '') LIKE ?", ["%{$cleanedSearch}%"]);
                    if (!$employerAlreadyFiltered) {
                        $q->orWhereHas('employer', function($e) use ($search, $cleanedSearch) {
                            $e->where('employerNameTh', 'like', "%{$search}%")
                              ->orWhere('employerNameEn', 'like', "%{$search}%")
                              ->orWhere('name_suffix', 'like', "%{$search}%")
                              ->orWhere('employerId', 'like', "%{$search}%")
                              ->orWhere('employerTaxId', 'like', "%{$search}%")
                              ->orWhere('outsource_re_code', 'like', "%{$search}%")
                              ->orWhereRaw("REPLACE(employerNameTh, ' ', '') LIKE ?", ["%{$cleanedSearch}%"])
                              ->orWhereRaw("REPLACE(employerNameEn, ' ', '') LIKE ?", ["%{$cleanedSearch}%"])
                              ->orWhere(function($addrQ) use ($search) {
                                  $addrQ->filterByAddress($search);
                              });
                        })->orWhereHas('employer.jobOwner', function($owner) use ($search) {
                            $owner->where('name', 'like', "%{$search}%");
                        });
                    }
                    $q->orWhereHas('items', function($itemQuery) use ($search, $cleanedSearch) {
                          $itemQuery->where(function($q) use ($search, $cleanedSearch) {
                              $q->where('request_number', 'like', "%{$search}%")
                                ->orWhereHas('employee', function($emp) use ($search, $cleanedSearch) {
                                    $emp->where('employeeNameTh', 'like', "%{$search}%")
                                        ->orWhere('employeeNameEn', 'like', "%{$search}%")
                                        ->orWhere('name_suffix', 'like', "%{$search}%")
                                        ->orWhere('employeePassport', 'like', "%{$search}%")
                                        ->orWhere('employeeWorkPermit', 'like', "%{$search}%")
                                        ->orWhere('employee_id_number', 'like', "%{$search}%")
                                        ->orWhere('name_list_number', 'like', "%{$search}%")
                                        ->orWhere('pinkCardNo', 'like', "%{$search}%")
                                        ->orWhere('request_number', 'like', "%{$search}%")
                                        ->orWhere('employer_employee_id', 'like', "%{$search}%")
                                        ->orWhereRaw("REPLACE(employeeNameTh, ' ', '') LIKE ?", ["%{$cleanedSearch}%"])
                                        ->orWhereRaw("REPLACE(employeeNameEn, ' ', '') LIKE ?", ["%{$cleanedSearch}%"]);
                                });
                          });
                      })
                      ->orWhereHas('creator', function($creator) use ($search) {
                          $creator->where('name', 'like', "%{$search}%");
                      })
                      ->orWhereHas('updater', function($updater) use ($search) {
                          $updater->where('name', 'like', "%{$search}%");
                      });
                });
            }
        }

        // Filter (Status/Step)
        if ($request->has('filter') && $request->filter) {
            $filter = $request->filter;
            $query->whereHas('items', function($q) use ($filter) {
                $q->shownOnCard();
                if ($filter === 'not_started') {
                    // "ยังไม่เริ่ม" = not finished, step 1 not ticked, and its order
                    // isn't cancelled — same rule as every scoreboard count
                    // (finished employees are never "not started", 2026-11-19).
                    // The order-cancelled part was missing here (only added to the
                    // stats query below), so clicking the badge still surfaced
                    // cancelled-order stragglers the badge itself didn't count
                    // (2026-12-04).
                    $q->where('status', 'pending')
                      ->whereHas('order', fn ($o) => $o->where('status', '!=', 'cancelled'))
                      ->whereDoesntHave('completedWorkTypeSteps', fn ($s) => $s->where('order', 1));
                } elseif ($filter === 'cancelled') {
                    // Same definition as the scoreboard count: an item counts as
                    // cancelled if it is itself cancelled, OR its whole order was
                    // (cancelOrder() never cascades to items — see its own
                    // docblock — so an order can be cancelled while its items
                    // keep whatever status they already had). The click-filter
                    // only checked the item's own status, so clicking "ยกเลิกแล้ว"
                    // undercounted versus the badge (2026-12-04).
                    $q->where(fn ($w) => $w->where('status', 'cancelled')
                        ->orWhereHas('order', fn ($o) => $o->where('status', 'cancelled')));
                } elseif ($filter === 'completed') {
                    $q->where('status', 'completed');
                } elseif (is_numeric($filter)) {
                    // Match the same semantics as the step pill: the item's
                    // HIGHEST completed step must equal $filter. A plain
                    // whereHas would also match items that passed this step
                    // and moved on to a later one, which is why employers
                    // with a "step X = 0" pill were still leaking in.
                    // Same cancelled-order exclusion as "not started" and the
                    // step_stats count below, for the same reason (2026-12-04).
                    // People finished < 24h ago still sit in the card and
                    // count in the badge, so they bring their card in too
                    // (was: every finished person left out — 2026-12-08).
                    $q->where('status', '!=', 'cancelled')
                      ->where(fn ($w) => $w->where('status', '!=', 'completed')
                          ->orWhere('completed_at', '>=', now()->subHours(24)))
                      ->whereHas('order', fn ($o) => $o->where('status', '!=', 'cancelled'))
                      ->whereRaw("(
                          SELECT work_type_step_id
                          FROM production_item_step
                          JOIN work_type_steps ON production_item_step.work_type_step_id = work_type_steps.id
                          WHERE production_item_step.production_item_id = production_items.id
                          ORDER BY work_type_steps.`order` DESC
                          LIMIT 1
                      ) = ?", [$filter]);
                }
            });
        }

        // Operator Filter
        if ($request->has('operator_filter') && $request->operator_filter) {
            $opFilter = $request->operator_filter;
            $query->whereHas('items', function($q) use ($opFilter) {
                $q->where('operator_id', $opFilter);
            });
        }

        // SORTING: Active items (not cancelled/completed) first, then updated_at
        // Only items the card can show (ProductionItem::shownOnCard — not an
        // employee in the trash), else an empty card counted as active (2026-11-21).
        $query->withCount([
            'items as active_items_count' => function ($q) {
                $q->whereNotIn('status', ['cancelled', 'completed'])->shownOnCard();
            },
            'items as cancelled_items_count' => function ($q) {
                $q->where('status', 'cancelled')->shownOnCard();
            }
        ]);

        $perPage = $request->input('per_page', 20);
        if (!in_array($perPage, [20, 50, 100])) {
            $perPage = 20;
        }

        // Sort priority:
        //   1. Orders with zero active employees → bottom (empty cards go last, greyed)
        //   2. Cancelled orders → bottom
        //   3. Employer code (รหัสนายจ้าง, employers.employerId) A→Z, then the card's
        //      own id — a FIXED order (2026-11-19). It used to be "most recently
        //      touched first", so editing an employee made the card jump to the top
        //      and staff lost track of which employers they had already worked
        //      through. A card that gets active employees again simply moves back
        //      up into its place in this order.
        $query->orderByRaw("CASE WHEN active_items_count = 0 THEN 1 ELSE 0 END ASC")
              ->orderByRaw("CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END ASC")
              ->orderByRaw("CASE WHEN COALESCE((SELECT employers.employerId FROM employers WHERE employers.id = production_orders.employer_id), '') = '' THEN 1 ELSE 0 END ASC")
              ->orderByRaw("(SELECT employers.employerId FROM employers WHERE employers.id = production_orders.employer_id) ASC")
              ->orderBy('production_orders.id');

        // A link to one card (status badge on an employee card, notification …)
        // whose card is on a later page: open that page (2026-11-28). It used to
        // open page 1, so the card was never found.
        if ($redirect = \App\Support\CardPageLocator::redirectToOrderPage($request, $query, $perPage)) {
            return $redirect;
        }

        $orders = $query->paginate($perPage)->withQueryString();

        // Calculate Stats PER ORDER for the view (Accordion Header)
        // We defer loading items directly and calculate minimal per-order stats instead to save memory
        $orders->load(['employer.addresses', 'customFields']);

        // Employers for Dropdown
        $employers = Employer::orderBy('employerNameTh')->get();

        // Users for Operator Filter
        $users = User::orderBy('name')->get(['id', 'name', 'status']); // Assuming status exists from recent migrations

        $steps = $activeTab ? $activeTab->workflowSteps : collect();
        $stepOneId = $steps->sortBy('order')->first()?->id;

        // Team names (group_name) per order (for the team-filter "flaps"
        // hanging off the bottom of each order's card) — one batched query
        // for the whole page instead of one per order.
        // Only teams of employees still shown in the card (in progress, or
        // finished < 24h): finished employees keep their team in the history
        // popup, and those names can no longer be renamed / deleted here.
        $orderTeamNamesMap = ProductionItem::whereIn('production_order_id', $orders->pluck('id'))
            ->where(fn ($q) => $q->where('status', '!=', 'completed')->orWhere('completed_at', '>=', now()->subHours(24)))
            ->whereNotNull('group_name')
            ->where('group_name', '!=', '')
            ->select('production_order_id', 'group_name')
            ->distinct()
            ->orderBy('group_name')
            ->get()
            ->groupBy('production_order_id')
            ->map(fn($rows) => $rows->pluck('group_name')->all());

        foreach ($orders as $order) {
            $activeCount = $order->active_items_count ?? 0;
            $order->computedStats = [
                'total' => $activeCount, // Temporary placeholder until AJAX
                'not_started' => 0,
                'cancelled' => $order->cancelled_items_count ?? 0,
                'completed' => 0,
                'step_stats' => $steps->pluck('id')->mapWithKeys(fn($id) => [$id => 0])->toArray(),
                'active_items_count' => $activeCount
            ];
            $order->teamNames = $orderTeamNamesMap->get($order->id, []);
        }

        // "แจ้งเข้า บต.52/55/56": one employer can have several cards (employees
        // arrive at different times) — the team chips list every team across all
        // of that employer's cards in this tab, finished ones included, and
        // filtering by a team gathers those employees from every card
        // (see fetchOrderItems()) (2026-11-19).
        if ($activeTab && $activeTab->isNotifyInReport() && $orders->count()) {
            $teamsByEmployer = ProductionItem::query()
                ->join('production_orders', 'production_orders.id', '=', 'production_items.production_order_id')
                ->where('production_orders.work_type_id', $activeTab->id)
                ->where('production_orders.status', '!=', 'cancelled')
                ->whereNull('production_orders.deleted_at')
                ->whereIn('production_orders.employer_id', $orders->pluck('employer_id')->unique())
                ->where('production_items.status', '!=', 'cancelled')
                ->whereNotNull('production_items.group_name')
                ->where('production_items.group_name', '!=', '')
                ->select('production_orders.employer_id', 'production_items.group_name')
                ->distinct()
                ->orderBy('production_items.group_name')
                ->get()
                ->groupBy('employer_id')
                ->map(fn ($rows) => $rows->pluck('group_name')->unique()->values()->all());
            foreach ($orders as $order) {
                $order->teamNames = $teamsByEmployer->get($order->employer_id, []);
            }
        }

        // 4. Calculate Scoreboard Stats (For the Active Tab)
        $stats = [
            'total_projects' => $orders->total(),
            'total_employees' => 0,
            'not_started' => 0,
            'cancelled' => 0,
            'completed' => 0,
            'step_stats' => $steps->pluck('id')->mapWithKeys(fn($id) => [$id => 0])->toArray(),
        ];

        if ($activeTab) {
            // Stats should reflect search but NOT the state filter
            $statsQuery = ProductionOrder::where('status', '!=', 'pre_production')
                ->where('work_type_id', $activeTab->id)
                ->whereHas('employer', function ($q) {
                    $q->whereNull('deleted_at');
                });

            if ($employerAlreadyFiltered) {
                $statsQuery->where('employer_id', $request->input('employer_filter_id'));
            }
            if ($request->filled('employee_pick_id')) {
                $statsQuery->whereHas('items', fn ($i) => $i->where('employee_id', (int) $request->input('employee_pick_id')));
            }
            if ($request->filled('job_owner_pick_id')) {
                $statsQuery->whereHas('employer', fn ($e) => $e->where('job_owner_id', (int) $request->input('job_owner_pick_id')));
            }

            foreach (\App\Services\TwoStageSearch::terms($request) as $search) {
                $cleanedSearch = str_replace(' ', '', $search);
                $statsQuery->where(function($q) use ($search, $cleanedSearch, $employerAlreadyFiltered) {
                    $q->where('project_name', 'like', "%{$search}%")
                      ->orWhereRaw("REPLACE(project_name, ' ', '') LIKE ?", ["%{$cleanedSearch}%"]);
                    if (!$employerAlreadyFiltered) {
                        $q->orWhereHas('employer', function($e) use ($search, $cleanedSearch) {
                            $e->where('employerNameTh', 'like', "%{$search}%")
                              ->orWhere('employerNameEn', 'like', "%{$search}%")
                              ->orWhere('name_suffix', 'like', "%{$search}%")
                              ->orWhereRaw("REPLACE(employerNameTh, ' ', '') LIKE ?", ["%{$cleanedSearch}%"])
                              ->orWhereRaw("REPLACE(employerNameEn, ' ', '') LIKE ?", ["%{$cleanedSearch}%"])
                              ->orWhere(function($addrQ) use ($search) { $addrQ->filterByAddress($search); });
                        })->orWhereHas('employer.jobOwner', function($owner) use ($search) {
                            $owner->where('name', 'like', "%{$search}%");
                        });
                    }
                    $q->orWhereHas('items', function($itemQuery) use ($search, $cleanedSearch) {
                          $itemQuery->where(function($q) use ($search, $cleanedSearch) {
                              $q->where('request_number', 'like', "%{$search}%")
                                ->orWhereHas('employee', function($emp) use ($search, $cleanedSearch) {
                                    $emp->where('employeeNameTh', 'like', "%{$search}%")
                                        ->orWhere('employeeNameEn', 'like', "%{$search}%")
                                        ->orWhere('name_suffix', 'like', "%{$search}%")
                                        ->orWhere('employeePassport', 'like', "%{$search}%")
                                        ->orWhere('employeeWorkPermit', 'like', "%{$search}%")
                                        ->orWhere('employee_id_number', 'like', "%{$search}%")
                                        ->orWhere('name_list_number', 'like', "%{$search}%")
                                        ->orWhere('pinkCardNo', 'like', "%{$search}%")
                                        ->orWhere('request_number', 'like', "%{$search}%")
                                        ->orWhere('employer_employee_id', 'like', "%{$search}%")
                                        ->orWhereRaw("REPLACE(employeeNameTh, ' ', '') LIKE ?", ["%{$cleanedSearch}%"])
                                        ->orWhereRaw("REPLACE(employeeNameEn, ' ', '') LIKE ?", ["%{$cleanedSearch}%"]);
                                });
                          });
                      });
                });
            }

            if ($request->has('operator_filter') && $request->operator_filter) {
                $opFilter = $request->operator_filter;
                $statsQuery->whereHas('items', fn($q) => $q->where('operator_id', $opFilter));
            }

            $stats['total_projects'] = $statsQuery->count();
            $matchingOrderIds = $statsQuery->pluck('id');

            if ($matchingOrderIds->isNotEmpty()) {
                // $matchingOrderIds (above) already reflects search —
                // matched at whichever level applies (project/employer/
                // job-owner/item), so every item within those orders
                // belongs in the count. Re-applying the search as an
                // item-level condition here used to require the ITEM
                // itself to also match (request_number/employee fields) —
                // an order correctly matched by employer name (e.g.
                // searching an office/branch) has no items whose own
                // fields match that text, so this silently zeroed out
                // every stat below despite the order list showing correct
                // results. Operator filter is different: it's a genuine
                // per-item drill-down (narrow to items an operator
                // actually handles), not a re-check of criteria already
                // used to pick the orders, so it stays.
                $baseItemQuery = ProductionItem::whereIn('production_order_id', $matchingOrderIds)->shownOnCard();

                // Apply operator filter to items
                if ($request->has('operator_filter') && $request->operator_filter) {
                    $baseItemQuery->where('operator_id', $request->operator_filter);
                }

                // total_employees must stay the TRUE total (reflecting only
                // search/operator, same as every other stat here) — it must
                // NOT also apply the active state/step filter, or it just
                // ends up equal to whichever pill is selected instead of the
                // real total. See $baseItemQuery above, already scoped to
                // search+operator only.
                $stats['total_employees'] = (clone $baseItemQuery)->count();

                // If the order is cancelled, we need to count all its items as cancelled
                $stats['cancelled'] = (clone $baseItemQuery)
                    ->where(function($q) {
                        $q->where('status', 'cancelled')
                          ->orWhereHas('order', fn($o) => $o->where('status', 'cancelled'));
                    })->count();

                $stats['completed'] = (clone $baseItemQuery)->where('status', 'completed')->count();
                $stats['not_started'] = (clone $baseItemQuery)
                    ->where('status', 'pending')
                    ->whereHas('order', fn($o) => $o->where('status', '!=', 'cancelled'))
                    ->whereDoesntHave('completedWorkTypeSteps', function($q) {
                        $q->where('order', 1);
                    })->count();

                // Step Stats — 24h grace rule: cancelled items always drop,
                // completed items keep counting until 24h after Finish (same
                // grace window the item card enjoys in the visible list).
                // Was previously `whereNotIn(['cancelled','completed'])`,
                // which decremented the badge the instant Finish was pressed
                // even though the card itself was still on screen — the two
                // views disagreed for 24 hours.
                // Also excludes cancelled-order stragglers, same as "not
                // started" above and the numeric step filter in index() —
                // these step badges are a breakdown of the same "not started
                // / in progress" population, so a pending item whose whole
                // order got cancelled shouldn't count toward either (2026-12-04).
                $itemsWithSteps = (clone $baseItemQuery)
                    ->where('status', '!=', 'cancelled')
                    ->whereHas('order', fn ($o) => $o->where('status', '!=', 'cancelled'))
                    ->where(function ($q) {
                        $q->where('status', '!=', 'completed')
                          ->orWhere('completed_at', '>=', now()->subHours(24));
                    })
                    ->with(['completedWorkTypeSteps' => function($q) {
                        $q->orderByDesc('order');
                    }])
                    ->get();

                foreach ($itemsWithSteps as $item) {
                    $highestStep = $item->completedWorkTypeSteps->first();
                    if ($highestStep && isset($stats['step_stats'][$highestStep->id])) {
                        $stats['step_stats'][$highestStep->id]++;
                    }
                }
            }
        }

        $workflowAutoSettings = $this->loadWorkflowAutoSettings();
        $mouGroupOptions = \App\Models\WorkPermitType::ordered()->pluck('name')->push('อื่นๆ')->all();

        // employees sent here from other tabs, waiting to be added to a card
        $handoffCounts = auth()->user()->can('manage-own-workflow') ? \App\Models\WorkflowHandoff::pendingCounts() : [];

        return view('workflow.index', compact('orders', 'tabs', 'activeTab', 'stats', 'steps', 'addressOptions', 'employers', 'users', 'workflowAutoSettings', 'mouGroupOptions', 'showCompletedJobs', 'handoffCounts'));
    }

    /**
     * Update Remarks for a ProductionItem via AJAX.
     */
    public function updateOrderRemarks(Request $request, ProductionOrder $order)
    {
        if (!auth()->user()->can('manage-own-workflow')) {
            abort(403);
        }

        $validated = $request->validate([
            'remarks' => 'nullable|string',
        ]);

        $order->update(['remarks' => $validated['remarks']]);

        return response()->json(['success' => true]);
    }

    public function updateMouImportType(Request $request, ProductionOrder $order)
    {
        if (!auth()->user()->can('manage-own-workflow')) {
            abort(403);
        }

        $validated = $request->validate([
            'mou_import_type' => 'nullable|in:return,new',
        ]);

        $order->update(['mou_import_type' => $validated['mou_import_type'] ?: null]);

        return response()->json([
            'success' => true,
            'mou_import_type' => $order->mou_import_type,
        ]);
    }

    public function updateRemarks(Request $request, $itemId)
    {
        $request->validate(['remarks' => 'nullable|string']);

        $item = ProductionItem::query()->visibleToUser()->findOrFail($itemId);
        $item->update(['remarks' => $request->remarks]);

        return response()->json(['success' => true]);
    }

    /**
     * Dashboard Landing Page Logic
     */
    private function dashboard($tabs)
    {
        // 1. Get Valid WorkType IDs (to match the displayed tabs)
        $validWorkTypeIds = $tabs->pluck('id');

        // 2. Base Query for Items that should be counted
        // Must belong to a valid WorkType (Tab) AND have a valid Employer (same as index query)
        $itemsQuery = ProductionItem::whereHas('order', function($q) use ($validWorkTypeIds) {
            $q->where('status', '!=', 'pre_production')
              ->whereIn('work_type_id', $validWorkTypeIds)
              ->whereHas('employer');
        })->shownOnCard();

        // 3. Global Scoreboard Stats
        $stats = [
            'total_projects' => ProductionOrder::where('status', '!=', 'pre_production')
                                    ->whereIn('work_type_id', $validWorkTypeIds)
                                    ->whereHas('employer')
                                    ->count(),
            'total_employees' => (clone $itemsQuery)->count(),
            // "ยังไม่เริ่ม" counts only employees still in progress — it used to
            // include FINISHED ones who never ticked step 1 (every one, ever),
            // so the number never matched the list the filter shows (2026-11-19).
            'not_started' => (clone $itemsQuery)->where('status', 'pending')
                                           ->whereHas('order', fn($q) => $q->where('status', '!=', 'cancelled'))
                                           ->whereDoesntHave('completedWorkTypeSteps', function($q) {
                                               $q->where('order', 1);
                                           })
                                           ->count(),
            'cancelled' => (clone $itemsQuery)
                                ->where(function($q) {
                                    $q->where('status', 'cancelled')
                                      ->orWhereHas('order', fn($o) => $o->where('status', 'cancelled'));
                                })->count(),
            'completed' => (clone $itemsQuery)->where('status', 'completed')->count(),
        ];

        // 2. Upcoming Appointments
        // Filter by each work type's notification setting
        $upcomingAppointments = collect();
        $workTypes = $tabs;

        foreach ($workTypes as $wt) {
            $days = $wt->notify_days_advance ?? 3;
            // Range: Today 00:00 to Today+Days 23:59
            $start = Carbon::now()->startOfDay();
            $end = Carbon::now()->addDays($days)->endOfDay();

            $items = ProductionItem::whereHas('order', fn($q) => $q->where('work_type_id', $wt->id))
                ->where('status', '!=', 'cancelled')
                ->where('status', '!=', 'completed')
                ->whereNull('appointment_completed_at') // Exclude completed appointments
                ->whereNotNull('appointment_date')
                ->whereBetween('appointment_date', [$start, $end])
                ->with(['employee', 'order.employer', 'order.workType'])
                ->get();

            $upcomingAppointments = $upcomingAppointments->merge($items);
        }

        // Sort by date soonest
        $upcomingAppointments = $upcomingAppointments->sortBy('appointment_date');

        $handoffCounts = auth()->user()->can('manage-own-workflow') ? \App\Models\WorkflowHandoff::pendingCounts() : [];

        return view('workflow.dashboard', compact('tabs', 'stats', 'upcomingAppointments', 'handoffCounts'));
    }

    /**
     * API: Update Appointment Date & Location
     */
    public function updateAppointmentDate(Request $request, $itemId)
    {
        $request->validate([
            'appointment_date' => 'nullable|date',
            'appointment_location' => 'nullable|string|max:255',
        ]);

        // visibleToUser() scopes this to the caller's own employer(s) for
        // employer/caretaker roles (mirrors Employee's employerTenancy
        // scope, which ProductionItem has no automatic equivalent of —
        // see ProductionItem::scopeVisibleToUser()) — an out-of-scope
        // item 404s here instead of being silently updatable.
        $item = ProductionItem::query()->visibleToUser()->findOrFail($itemId);

        $data = [];
        $isUpdated = false;

        if ($request->has('appointment_date')) {
            $data['appointment_date'] = $request->appointment_date;
            if ($item->appointment_date != $request->appointment_date) {
                $isUpdated = true;
            }
        }
        if ($request->has('appointment_location')) {
            $data['appointment_location'] = $request->appointment_location;
            if ($item->appointment_location != $request->appointment_location) {
                $isUpdated = true;
            }
        }

        if ($isUpdated) {
            $data['appointment_updated_by'] = auth()->id();
            $data['appointment_updated_at'] = now();
        }

        $item->update($data);

        return response()->json([
            'success' => true,
            'appointment_updated_by_name' => auth()->user()->name,
            'appointment_updated_at_human' => now()->diffForHumans()
        ]);
    }

    /**
     * Update Employee Credentials (Email/Password) from Item Card.
     */
    public function updateCredentials(Request $request, $itemId)
    {
        $item = ProductionItem::with('employee')->visibleToUser()->findOrFail($itemId);
        $employeeId = $item->employee->id ?? null;

        $request->validate([
            'email' => [
                'nullable',
                'string',
                'max:255',
                $employeeId ? \Illuminate\Validation\Rule::unique('employees', 'email')->ignore($employeeId) : 'unique:employees,email'
            ],
            'password' => 'nullable|string|max:255',
            'outsource_code' => 'nullable|string|max:255',
        ]);

        if ($item->employee) {
            try {
                $data = [];
                if ($request->has('email')) $data['email'] = $request->email;
                if ($request->has('password')) $data['password'] = $request->password;
                if ($request->has('outsource_code')) $data['outsource_code'] = $request->outsource_code;

                $item->employee->update($data);
            } catch (\Exception $e) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to save: ' . $e->getMessage()
                ], 500);
            }
        }

        return response()->json(['success' => true]);
    }

    /**
     * API: Toggle Appointment Complete
     */
    public function toggleAppointmentComplete(Request $request, $itemId)
    {
        // See updateAppointmentDate()'s comment above — same scoping.
        $item = ProductionItem::query()->visibleToUser()->findOrFail($itemId);

        // If completed, un-complete it (toggle), or user request implies specific action.
        // Usually buttons are "Finish". If already finished, maybe nothing.
        // But for robust toggle:
        if ($item->appointment_completed_at) {
            $item->update(['appointment_completed_at' => null]);
        } else {
            $item->update(['appointment_completed_at' => now()]);
        }

        return response()->json(['success' => true, 'completed_at' => $item->appointment_completed_at]);
    }

    /**
     * API: Get Calendar Data (Counts per day)
     */
    public function getCalendarData(Request $request)
    {
        $month = $request->input('month', now()->month);
        $year = $request->input('year', now()->year);

        $start = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $end = Carbon::createFromDate($year, $month, 1)->endOfMonth();

        $query = ProductionItem::select(DB::raw('DATE(appointment_date) as date'), DB::raw('count(*) as count'))
            ->whereBetween('appointment_date', [$start, $end])
            ->where('status', '!=', 'cancelled')
            ->where('status', '!=', 'completed')
            ->whereNull('appointment_completed_at'); // Exclude completed appointments

        // Mirrors RegistrationController/RenewalController's identical
        // manage-tickets bypass for Employee's employerTenancy scope — see
        // ProductionItem::scopeVisibleToUser().
        if (!auth()->user()->can('manage-tickets')) {
            $query->visibleToUser();
        }

        $counts = $query
            ->groupBy('date')
            ->get()
            ->mapWithKeys(function ($item) {
                return [$item->date => $item->count];
            });

        return response()->json($counts);
    }

    /**
     * API: Get Appointments for a specific Date (Modal list -> Rendered HTML)
     */
    public function getAppointmentsByDate(Request $request)
    {
        $request->validate(['date' => 'required|date']);
        $date = Carbon::parse($request->date);

        $query = ProductionItem::whereDate('appointment_date', $date)
            ->where('status', '!=', 'cancelled')
            ->whereNull('appointment_completed_at'); // Exclude completed

        if (!auth()->user()->can('manage-tickets')) {
            $query->visibleToUser();
        }

        $items = $query
            ->with(['employee', 'order.employer', 'order.workType', 'completedWorkTypeSteps'])
            ->get();

        // We need to group them by order for better display, or just list them as cards.
        // Using a partial view for the list of cards.

        $html = view('workflow.partials.day_appointments_list', compact('items'))->render();

        return response()->json(['html' => $html]);
    }

    /**
     * Search Workflow appointments across every upcoming date (not just one
     * day) by employer/employee name, passport, ID no., etc. — same
     * matching fields as the board's own search. Groups matches by date.
     * Renders each match with search_appointment_card.blade.php rather than
     * the normal day_appointments_list partial — that one's bulk-select
     * toolbar and inline search bar use fixed element ids, which would
     * collide if the partial were repeated once per matching date.
     */
    public function searchAppointments(Request $request)
    {
        $search = trim((string) $request->input('q', ''));
        if ($search === '') {
            return response()->json(['html' => '', 'count' => 0]);
        }
        $cleaned = str_replace(' ', '', $search);

        $base = ProductionItem::where('status', '!=', 'cancelled')
            ->where('status', '!=', 'completed')
            ->whereNull('appointment_completed_at')
            ->whereNotNull('appointment_date');

        if (!auth()->user()->can('manage-tickets')) {
            $base->visibleToUser();
        }

        $base->where(function ($q) use ($search, $cleaned) {
            $q->where('request_number', 'like', "%{$search}%")
              ->orWhereHas('employee', function ($emp) use ($search, $cleaned) {
                  $emp->where('employeeNameTh', 'like', "%{$search}%")
                      ->orWhere('employeeNameEn', 'like', "%{$search}%")
                      ->orWhere('employeePassport', 'like', "%{$search}%")
                      ->orWhere('employee_id_number', 'like', "%{$search}%")
                      ->orWhereRaw("REPLACE(employeeNameTh, ' ', '') LIKE ?", ["%{$cleaned}%"])
                      ->orWhereRaw("REPLACE(employeeNameEn, ' ', '') LIKE ?", ["%{$cleaned}%"]);
              })
              ->orWhereHas('order.employer', function ($emp) use ($search, $cleaned) {
                  $emp->where('employerNameTh', 'like', "%{$search}%")
                      ->orWhere('employerNameEn', 'like', "%{$search}%")
                      ->orWhere('employerId', 'like', "%{$search}%")
                      ->orWhere('employerTaxId', 'like', "%{$search}%")
                      ->orWhereRaw("REPLACE(employerNameTh, ' ', '') LIKE ?", ["%{$cleaned}%"])
                      ->orWhereRaw("REPLACE(employerNameEn, ' ', '') LIKE ?", ["%{$cleaned}%"]);
              });
        });

        // a date clicked on this tab's own calendar first (2026-12-02): search narrows to
        // that one day instead of every date — cleared on the client to search the whole tab again.
        $date = $request->filled('date') ? $request->input('date') : null;

        $dates = (clone $base)
            ->selectRaw('DATE(appointment_date) as d')
            ->when($date, fn ($q) => $q->whereDate('appointment_date', $date))
            ->distinct()
            ->orderBy('d')
            ->pluck('d');

        $html = '';
        $totalCount = 0;
        foreach ($dates as $date) {
            $items = (clone $base)
                ->whereDate('appointment_date', $date)
                ->with(['employee', 'order.employer', 'order.workType'])
                ->orderBy('appointment_date')
                ->get();

            $totalCount += $items->count();

            $html .= view('partials.appointment_reminder._date_header', [
                'dateLabel' => Carbon::parse($date)->translatedFormat('j F Y'),
                'count' => $items->count(),
            ])->render();
            $html .= '<div class="px-3">';
            foreach ($items as $item) {
                $html .= view('workflow.partials.search_appointment_card', compact('item'))->render();
            }
            $html .= '</div>';
        }

        if ($dates->isEmpty()) {
            $html = view('partials.appointment_reminder._no_results')->render();
        }

        return response()->json(['html' => $html, 'count' => $totalCount]);
    }

    /**
     * API: Export Selected Appointments
     */
    public function exportAppointments(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:production_items,id'
        ]);

        $ids = $request->ids;
        $items = ProductionItem::whereIn('id', $ids)
            ->with(['employee', 'order.employer', 'order.workType'])
            ->get();

        // Simple CSV Export
        $fileName = 'appointments export ' . date('Y-m-d H-i') . '.csv';
        $headers = [
            "Content-type" => "text/csv",
            "Content-Disposition" => "attachment; filename=\"$fileName\"",
            "Pragma" => "no-cache",
            "Cache-Control" => "must-revalidate, post-check=0, pre-check=0",
            "Expires" => "0"
        ];

        $columns = ['Date', 'Time', 'Employee Name', 'Passport', 'Employer', 'Project', 'Work Type', 'Location', 'Status'];

        $callback = function() use($items, $columns) {
            $file = fopen('php://output', 'w');
            fputcsv($file, $columns);

            foreach ($items as $item) {
                $row = [
                    $item->appointment_date ? $item->appointment_date->format('Y-m-d') : '',
                    $item->appointment_date ? $item->appointment_date->format('H:i') : '',
                    $item->employee->employeeNameEn ?? $item->new_employee_data['name_en'] ?? 'New Employee',
                    $item->employee->employeePassport ?? '-',
                    $item->order->employer->employerNameTh ?? '-',
                    $item->order->project_name ?? '-',
                    $item->order->workType->name ?? '-',
                    $item->appointment_location ?? '-',
                    $item->status
                ];
                fputcsv($file, $row);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * API: Update Notification Settings for WorkType
     */
    public function updateNotificationSettings(Request $request, $workTypeId)
    {
        $request->validate([
            'notify_days_advance' => 'required|integer|min:0|max:365'
        ]);

        $wt = WorkType::findOrFail($workTypeId);
        $wt->update(['notify_days_advance' => $request->notify_days_advance]);

        return response()->json(['success' => true]);
    }

    /**
     * API: Save per-WorkType "auto MOU after 24h" settings.
     *
     * Stored under SystemSetting group='workflow' with keys suffixed by
     * the work-type id so each Workflow tab can have its own MOU group
     * (e.g. tab "MOU Renewal" → "MOU 2 ปีหลัง"). The hourly cron
     * `app:apply-workflow-settings` reads these.
     *
     * Expiry is intentionally optional — MOU border-crossing dates vary
     * per worker so admins usually leave it blank.
     */
    public function updateAutoSettings(Request $request)
    {
        if (!auth()->user()->can('manage-settings')) {
            abort(403);
        }

        $data = $request->validate([
            'work_type_id'             => 'required|exists:work_types,id',
            'auto_mou_group'           => 'nullable|string|max:255',
            'auto_work_permit_expiry'  => 'nullable|date',
        ]);

        $workTypeId = (int) $data['work_type_id'];

        SystemSetting::updateOrCreate(
            ['key' => "workflow_auto_mou_group_{$workTypeId}"],
            ['value' => $data['auto_mou_group'] ?: null, 'group' => 'workflow']
        );

        SystemSetting::updateOrCreate(
            ['key' => "workflow_auto_work_permit_expiry_{$workTypeId}"],
            ['value' => $data['auto_work_permit_expiry'] ?: null, 'group' => 'workflow']
        );

        return response()->json(['success' => true]);
    }

    /**
     * Pull the per-WorkType workflow settings into a map keyed by
     * work_type_id, so the Auto Settings modal can pre-fill its
     * dropdown the moment the admin opens it.
     *
     *   [ workTypeId => ['mou_group' => 'MOU 2 ปีหลัง', 'wp_expiry' => '2027-05-01'], ... ]
     */
    protected function loadWorkflowAutoSettings(): array
    {
        $map = [];
        $rows = SystemSetting::where('group', 'workflow')->get();
        foreach ($rows as $row) {
            if (preg_match('/^workflow_auto_(mou_group|work_permit_expiry)_(\d+)$/', $row->key, $m)) {
                $field = $m[1] === 'mou_group' ? 'mou_group' : 'wp_expiry';
                $map[(int) $m[2]][$field] = $row->value;
            }
        }
        return $map;
    }

    /**
     * Fetch Employer Teams for "Manage Team" Modal.
     */
    public function getEmployerTeams($employerId)
    {
        $groups = \App\Models\EmployeeGroup::where('employer_id', $employerId)
            ->with('teams')
            ->get();

        return response()->json($groups);
    }

    /**
     * Update/Assign Team for an Item (Employee).
     */
    public function updateItemTeam(Request $request, $itemId)
    {
        $request->validate([
            'team_ids' => 'array', // Allow multiple teams or empty (to clear)
            'team_ids.*' => 'exists:employee_teams,id'
        ]);

        $item = ProductionItem::with('employee')->visibleToUser()->findOrFail($itemId);

        if (!$item->employee) {
            return response()->json(['success' => false, 'message' => 'Cannot assign team to draft employee.']);
        }

        $item->employee->teams()->sync($request->input('team_ids', []));

        return response()->json(['success' => true]);
    }

    /**
     * Live-search preview for the index() search box — mirrors
     * ProductionController::previewSearch() but scoped to active workflow
     * orders (status != pre_production) instead of pre-production ones.
     */
    public function previewSearch(Request $request)
    {
        $q = trim($request->input('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $activeTabSlug = $request->query('tab');
        $workTypeId = $activeTabSlug ? WorkType::where('slug', $activeTabSlug)->value('id') : null;

        // Box 1: employers / job owners / employees; box 2: employees inside box 1's
        // result (App\Services\TwoStageSearch). Employees = those with a workflow item
        // (not pre-production) in this tab.
        return response()->json(\App\Services\TwoStageSearch::preview($request, $q, function () use ($workTypeId) {
            return Employee::whereHas('productionItems', function ($iq) use ($workTypeId) {
                $iq->whereHas('order', function ($oq) use ($workTypeId) {
                    $oq->where('status', '!=', 'pre_production');
                    if ($workTypeId) {
                        $oq->where('work_type_id', $workTypeId);
                    }
                });
            });
        }));
    }

    /**
     * Live-search preview for box 1 (pick one exact employer) — scoped to
     * employers who actually have an active workflow order (status !=
     * pre_production), and the active tab, if any.
     */
    public function previewSearchEmployer(Request $request)
    {
        $q = trim($request->input('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $activeTabSlug = $request->query('tab');
        $workTypeId = $activeTabSlug ? WorkType::where('slug', $activeTabSlug)->value('id') : null;
        $like = "%{$q}%";

        $employers = Employer::whereHas('productionOrders', function ($oq) use ($workTypeId) {
                $oq->where('status', '!=', 'pre_production');
                if ($workTypeId) {
                    $oq->where('work_type_id', $workTypeId);
                }
            })
            ->where(function ($eq) use ($like) {
                $eq->where('employerNameTh', 'like', $like)
                   ->orWhere('employerNameEn', 'like', $like)
                   ->orWhere('name_suffix', 'like', $like);
            })
            ->limit(10)
            ->get(['id', 'employerNameTh', 'employerNameEn']);

        $results = [];
        foreach ($employers as $er) {
            $results[] = [
                'id' => $er->id,
                'label' => $er->display_name ?: '-',
                'sub_label' => ($er->employerNameEn && $er->employerNameEn !== $er->employerNameTh) ? $er->employerNameEn : '',
                'group' => __('นายจ้าง'),
            ];
        }

        return response()->json($results);
    }

    /**
     * Fetch Items (Employees) for a specific Order (Card).
     * AJAX for Accordion/Drawer content.
     */
    public function fetchOrderItems(Request $request, $orderId)
    {
        $order = ProductionOrder::with('workType')->findOrFail($orderId);

        if ($order->status === 'pre_production') {
            $steps = $order->workType->preparationSteps;
        } else {
            $steps = $order->workType->workflowSteps;
        }

        // Query Items
        $query = ProductionItem::with(['employee', 'completedWorkTypeSteps', 'sourceItem:id,group_name'])
            ->where('production_order_id', $orderId)
            ->shownOnCard(); // not someone whose employee record is in the trash (2026-11-21)

        // "แจ้งเข้า บต.52/55/56" + team filter: gather the selected team(s) from
        // EVERY card of this employer in the tab (in progress or finished) — staff
        // follow a team even though its people arrived on different cards.
        $acrossCards = $order->workType && $order->workType->isNotifyInReport()
            && is_array($request->team_filter) && count(array_filter($request->team_filter));
        if ($acrossCards) {
            $cardIds = ProductionOrder::where('employer_id', $order->employer_id)
                ->where('work_type_id', $order->work_type_id)
                ->where('status', '!=', 'cancelled')
                ->pluck('id');
            $query = ProductionItem::with(['employee', 'completedWorkTypeSteps', 'sourceItem:id,group_name', 'order'])
                ->whereIn('production_order_id', $cardIds)
                ->shownOnCard();
        }

        // We fetch all items including cancelled ones, and use CSS classes (e.g. .status-cancelled)
        // to hide them on the frontend unless toggled.

        // Searching for a person (an exact pick, or text that is not the card's own
        // employer): show the match even if finished long ago (green card) or
        // cancelled (grey card), labelled as found by the search — otherwise the
        // card opened empty and staff couldn't tell why (2026-11-19). Without a
        // person search the card shows exactly what it always did.
        $searchEmployerId = (int) $order->employer_id;
        $searchingPeople = $request->filled('employee_pick_id')
            || collect(\App\Services\TwoStageSearch::terms($request))
                ->contains(fn ($t) => ! \App\Services\TwoStageSearch::employerMatches($searchEmployerId, $t));

        // 1. History Filter (Default: Hide completed > 24h)
        // Unless we are filtering specifically for "Completed", we keep this rule.
        // But if user clicks "Completed" pill, they might expect ALL completed?
        // Usually history is separate. Let's stick to standard rule: Active List shows recent completions only.
        if (! $searchingPeople && ! $acrossCards) {
            $query->where(function($q) {
                $q->where('status', '!=', 'completed')
                  ->orWhere(function($sub) {
                      $sub->where('status', 'completed')
                          ->where('completed_at', '>=', now()->subHours(24));
                  });
            });
        }

        // 2. Apply Dashboard Filters (from Request)
        if ($request->has('filter') && $request->filter) {
            $filter = $request->filter;
            if ($filter === 'not_started') {
                 $query->where('status', 'pending')
                       ->whereDoesntHave('completedWorkTypeSteps', function($q) {
                           $q->where('order', 1);
                       });
            } elseif ($filter === 'cancelled') {
                 $query->where('status', 'cancelled');
            } elseif ($filter === 'completed') {
                 $query->where('status', 'completed');
            } elseif (is_numeric($filter)) {
                 // We will filter by exact highest step in PHP collection
                 // But apply rough SQL filter first
                 $query->where('status', '!=', 'cancelled');
            }
        }

        // 2.1 Apply Operator Filter
        if ($request->has('operator_filter') && $request->operator_filter) {
            $query->where('operator_id', $request->operator_filter);
        }

        // 3. Two-stage search (box 1 + box 2 — TwoStageSearch): a term that matches
        // the order itself (project, employer, job owner, address) keeps all its
        // items; otherwise only the items whose employee matches the term.
        $orderEmployerId = ProductionOrder::whereKey($orderId)->value('employer_id');
        \App\Services\TwoStageSearch::applyInsideEmployer($query, $orderEmployerId, $request, 'employee', function ($q, $term) use ($orderId) {
            $clean = str_replace(' ', '', $term);
            $q->where('request_number', 'like', "%{$term}%")
              ->orWhereExists(fn ($o) => $o->selectRaw('1')->from('production_orders')->where('production_orders.id', $orderId)
                  ->where(fn ($p) => $p->where('project_name', 'like', "%{$term}%")->orWhereRaw("REPLACE(project_name, ' ', '') LIKE ?", ["%{$clean}%"])));
        });

        // Team filter (the "flaps" hanging off the order card) —
        // multi-select OR: show items in ANY of the selected teams.
        if ($request->has('team_filter') && is_array($request->team_filter) && count($request->team_filter)) {
            $query->whereIn('group_name', $request->team_filter);
        }

        $items = $query->orderBy('group_name')
                       ->orderBy('id')
                       ->get();

        // 3. Precise Step Filtering (PHP)
        if ($request->has('filter') && is_numeric($request->filter)) {
            $stepId = $request->filter;
            $items = $items->filter(function($item) use ($stepId) {
                if ($item->status === 'cancelled') return false;
                $highest = $item->completedWorkTypeSteps->sortByDesc('order')->first();
                return $highest && $highest->id == $stepId;
            });
        }

        // คำนวณสถานะทางการเงินของลูกจ้างทุกคน เพื่อให้ blade แสดง financial badge ได้
        // (Workflow ใช้ FinancialGroup แบบ shared ผ่าน employer+work_type ที่ผูกกับ Pre-Prod's order
        //  → ต้อง load shared groups + merge items ของทุก order ที่เกี่ยวข้องก่อนเรียก service)
        $empIds = $items->pluck('employee_id')->filter()->unique();
        $sharedGroups = $order->financialGroups;
        if ($order->work_type_id !== null) {
            $sharedGroups = \App\Models\ProductionFinancialGroup::where('employer_id', $order->employer_id)
                ->where('work_type_id', $order->work_type_id)
                ->with(['transactions.items', 'transactions.payments', 'advanceItems'])
                ->get();
            if ($sharedGroups->isEmpty()) {
                $sharedGroups = $order->financialGroups;
            }
        }
        $order->setRelation('financialGroups', $sharedGroups);

        $relevantOrderIds = $sharedGroups->pluck('production_order_id')->filter()->push($order->id)->unique();
        $mergedItems = \App\Models\ProductionItem::whereIn('production_order_id', $relevantOrderIds)
            ->whereIn('employee_id', $empIds)
            ->get();
        $order->setRelation('items', $mergedItems);

        $employeeFinancialStatus = \App\Services\FinancialStatusService::calculateStatusForEmployees($order, $empIds);

        foreach ($items as $item) {
            if ($item->employee) {
                $item->employee->financialStatus = $employeeFinancialStatus[$item->employee->id] ?? null;
            }
        }

        // Group the items collection by group_name for easier view rendering
        $groupedItems = $items->groupBy('group_name');

        // Check if there are history items (for the button)
        $hasHistory = ProductionItem::where('production_order_id', $orderId)
            ->where('status', 'completed')
            ->where(function($q) {
                $q->whereNull('completed_at')
                  ->orWhere('completed_at', '<', now()->subHours(24));
            })
            ->exists();

        // "แจ้งออก" ⇄ "แจ้งเข้า / เปลี่ยนนายจ้าง" notes on the cards — one query for the batch
        \App\Support\ChangeEmployerLinks::flush();
        if (in_array($order->workType?->slug, ['notify_in', 'notify_out'], true)) {
            \App\Support\ChangeEmployerLinks::prime(collect($groupedItems)->flatten()->pluck('employee_id'));
        }

        return view('workflow.partials.order_items', compact('order', 'groupedItems', 'hasHistory', 'steps', 'searchingPeople'));
    }

    /**
     * Fetch Historic Items (Completed > 24h).
     */
    public function fetchOrderHistory(Request $request, $orderId)
    {
        $order = ProductionOrder::findOrFail($orderId);

        // Finished more than 24h ago (the 24h before that they stay in the card, with Undo).
        $base = fn () => ProductionItem::query()
            ->where('production_order_id', $orderId)
            ->where('status', 'completed')
            ->where(function($q) {
                $q->whereNull('completed_at')
                  ->orWhere('completed_at', '<', now()->subHours(24));
            });

        // By month / date range + search boxes (employee, team) — App\Support\HistoryFilter.
        $params = \App\Support\HistoryFilter::params($request);
        $months = \App\Support\HistoryFilter::months($base()->pluck('completed_at'));
        $month = \App\Support\HistoryFilter::selectedMonth($params, $months);
        $query = $base()->with(['employee']);
        \App\Support\HistoryFilter::apply($query, $params, $month, 'completed_at',
            fn ($q, $term) => $q->where(fn ($w) => $w
                ->where('request_number', 'like', "%{$term}%")
                ->orWhereHas('employee', fn ($e) => \App\Services\TwoStageSearch::whereEmployee($e, $term))),
            fn ($q, $team) => $q->where('group_name', 'like', "%{$team}%"));
        $items = $query->orderByDesc('completed_at')->get()->filter(fn ($item) => $item->employee);

        // Finished work: Employees-menu tiles grouped by team, no steps
        // (partials/_history_employee_tiles), inside the filter panel.
        $employees = new \Illuminate\Database\Eloquent\Collection($items->pluck('employee')->unique('id')->values()->all());
        $employees->loadMissing(['employer', 'teams.group']);
        Employee::preloadForCards($employees);
        // newest item per person (the list is ordered newest first)
        $itemOf = $items->unique('employee_id')->keyBy('employee_id');
        // Grouped by team across days / months, newest first; no team = by finish day (2026-12-21)
        $blocks = \App\Support\HistoryFilter::timeline($employees,
            fn ($e) => (string) ($itemOf[$e->id]->group_name ?? ''), fn ($e) => $itemOf[$e->id]->completed_at ?? null);

        return view('partials._history_panel', [
            'historyMonths' => $months,
            'historyMonth' => $month,
            'historyParams' => $params,
            'historyCount' => $employees->count(),
            'listView' => 'partials._history_employee_tiles',
            'listData' => ['blocks' => $blocks, 'historyEmployerId' => $order->employer_id],
        ]);
    }

    /**
     * Toggle a WorkTypeStep for a ProductionItem.
     */
    public function toggleStep(Request $request, $itemId)
    {
        if (!auth()->user()->can('update-progress-steps')) {
            abort(403);
        }

        $request->validate([
            'step_id' => 'required|exists:work_type_steps,id',
            'completed' => 'required|boolean'
        ]);

        $item = ProductionItem::with('order.workType')->visibleToUser()->findOrFail($itemId);

        // Tab 5 (notify_in_report): steps are ticked on the employer card for
        // everyone at once (toggleCardStep()), never per employee.
        if ($item->order?->workType?->isNotifyInReport()) {
            return response()->json(['success' => false, 'message' => __('In this tab, tick the step on the employer card.')], 422);
        }

        $stepName = \App\Models\WorkTypeStep::find($request->step_id)?->name ?? 'ขั้นตอน #' . $request->step_id;

        if ($request->completed) {
            $item->completedWorkTypeSteps()->syncWithoutDetaching([
                $request->step_id => [
                    'completed_at' => now(),
                    'completed_by' => auth()->id()
                ]
            ]);
        } else {
            $item->completedWorkTypeSteps()->detach($request->step_id);
        }

        // Bump the item so $touches cascades to bump the parent order's updated_at —
        // this is what surfaces the employer card to the top of Pre-Prod / Workflow
        // on the next page load. Sync/detach on a pivot doesn't trigger it by default.
        $item->touch();

        // Log step change - reference the employee via production item
        $employeeId = $item->employee_id;
        $employeeName = $item->employee?->employeeNameTh ?: ($item->employee?->employeeNameEn ?: 'ID:' . $employeeId);
        ActivityLogHelper::logAction('update', ($request->completed ? 'ติ๊กขั้นตอน' : 'ยกเลิกติ๊กขั้นตอน') . ' "' . $stepName . '" (Workflow) ลูกจ้าง ' . $employeeName, Employee::class, $employeeId, [
            'step_id' => $request->step_id,
            'step_name' => $stepName,
            'completed' => $request->completed,
            'production_item_id' => $itemId,
        ]);

        // Return stats for UI update (Recalculate Order Stats)
        $order = $item->order;
        $orderStats = $this->calculateOrderStats($order);

        // Calculate Global/Tab Stats
        $isPreProduction = $order->status === 'pre_production';
        $tabStats = $this->calculateTabStats($order->workType, $isPreProduction);

        return response()->json([
            'success' => true,
            'order_stats' => $orderStats,
            'tab_stats' => $tabStats
        ]);
    }

    // ------------------------------------------------------------------
    // Tab 5 "แจ้งเข้า บต.52 / บต.55 / บต.56" (WorkType::SLUG_NOTIFY_IN_REPORT)
    // ------------------------------------------------------------------

    /**
     * Change-employer (notify_in) items that can go into tab 5: finished
     * (including those still inside the 24h transfer countdown), finished
     * after tab 5 was created, card not cancelled, and not already on a live
     * tab-5 card. Grouped by the card's employer = the employee's NEW employer.
     */
    private function notifyInReportCandidateQuery(WorkType $reportTab)
    {
        $notifyInId = WorkType::where('slug', 'notify_in')->value('id');

        return ProductionItem::query()
            ->visibleToUser()
            ->whereNotNull('employee_id')
            ->where('status', 'completed')
            ->where('completed_at', '>=', $reportTab->created_at)
            ->whereHas('order', fn ($o) => $o->where('work_type_id', $notifyInId)->where('status', '!=', 'cancelled'))
            ->whereDoesntHave('derivedItems', function ($d) use ($reportTab) {
                $d->where('status', '!=', 'cancelled')
                  ->whereHas('order', fn ($o) => $o->where('work_type_id', $reportTab->id)->where('status', '!=', 'cancelled'));
            });
    }

    private function notifyInReportTab(): WorkType
    {
        return WorkType::where('slug', WorkType::SLUG_NOTIFY_IN_REPORT)->firstOrFail();
    }

    /** JSON for the "Add Employees" window of tab 5. */
    public function notifyInReportCandidates(Request $request)
    {
        $tab = $this->notifyInReportTab();
        $items = $this->notifyInReportCandidateQuery($tab)
            ->with([
                'order:id,employer_id',
                'order.employer:id,employerNameTh,employerNameEn',
                'employee:id,employeeTitleEn,employeeNameEn,employeeTitleTh,employeeNameTh,employeePassport,employeePhoto,employer_id',
            ])
            ->orderByDesc('completed_at')
            ->get();

        $groups = $items->groupBy(fn ($i) => $i->order->employer_id)->map(function ($rows, $employerId) {
            $er = $rows->first()->order->employer;
            return [
                'employer_id' => (int) $employerId,
                'employer_name' => $er->employerNameTh ?? $er->employerNameEn ?? '-',
                'employer_name_en' => ($er && $er->employerNameEn && $er->employerNameEn !== $er->employerNameTh) ? $er->employerNameEn : '',
                'employees' => $rows->map(function ($i) {
                    $e = $i->employee;
                    $transferAt = $i->completed_at->copy()->addDay();
                    return [
                        'source_item_id' => $i->id,
                        'employee_id' => $e->id,
                        'name' => trim(($e->employeeTitleEn ? $e->employeeTitleEn . ' ' : '') . ($e->employeeNameEn ?: $e->employeeNameTh ?: '-')),
                        'name_th' => trim(($e->employeeTitleTh ? $e->employeeTitleTh . ' ' : '') . ($e->employeeNameTh ?? '')),
                        'passport' => $e->employeePassport,
                        'photo' => $e->photo_url,
                        'completed_at' => $i->completed_at->format('d/m/Y H:i'),
                        // still inside the 24h window before the scheduled employer move
                        'transfer_pending' => $transferAt->isFuture(),
                        'transfer_at' => $transferAt->format('d/m/Y H:i'),
                    ];
                })->values(),
            ];
        })->sortBy('employer_name')->values();

        return response()->json(['groups' => $groups]);
    }

    /**
     * Build tab-5 cards from the ticked change-employer items: one NEW card
     * per employer per round (earlier cards of the same employer are left
     * alone), one pending item per employee, linked to its source item.
     */
    public function notifyInReportStore(Request $request)
    {
        $request->validate([
            'source_item_ids' => 'required|array|min:1',
            'source_item_ids.*' => 'integer',
            // set = add to this existing card (same employer) instead of making new cards
            'order_id' => 'nullable|integer',
        ]);

        $tab = $this->notifyInReportTab();
        $sources = $this->notifyInReportCandidateQuery($tab)
            ->whereIn('id', $request->input('source_item_ids'))
            ->with('order:id,employer_id', 'order.employer:id,employerNameTh,employerNameEn')
            ->get();

        if ($request->filled('order_id')) {
            $order = ProductionOrder::where('work_type_id', $tab->id)->findOrFail($request->integer('order_id'));
            if ($order->status !== 'active') {
                return response()->json(['success' => false, 'message' => __('This card is no longer in progress.')], 422);
            }
            // only this card's employer (the employee's new employer)
            $sources = $sources->filter(fn ($i) => (int) $i->order->employer_id === (int) $order->employer_id);
            if ($sources->isEmpty()) {
                return response()->json(['success' => false, 'message' => __('These employees are no longer available — reload the list.')], 422);
            }

            DB::transaction(function () use ($sources, $order) {
                foreach ($sources as $src) {
                    ProductionItem::create([
                        'production_order_id' => $order->id,
                        'employee_id' => $src->employee_id,
                        'source_item_id' => $src->id,
                        // the team set in "แจ้งเข้า / เปลี่ยนนายจ้าง" comes along (2026-11-19)
                        'group_name' => $src->group_name ?: null,
                        'status' => 'pending',
                    ]);
                }
                $order->touch();
            });

            $names = $sources->map(fn ($i) => Employee::find($i->employee_id))->filter()
                ->map(fn ($e) => $e->employeeNameTh ?: ($e->employeeNameEn ?: 'ID:' . $e->id))->implode(', ');
            ActivityLogHelper::logAction('update', 'เพิ่มลูกจ้าง ' . $sources->count() . ' ราย เข้าการ์ดงาน "' . $tab->name . '" เดิม (จากแท็บเปลี่ยนนายจ้าง): ' . $names, ProductionOrder::class, $order->id, [
                'work_type_id' => $tab->id,
                'source_item_ids' => $sources->pluck('id')->values()->all(),
                'employee_ids' => $sources->pluck('employee_id')->values()->all(),
            ]);

            return response()->json([
                'success' => true,
                'cards' => 0,
                'employees' => $sources->count(),
                'message' => __('Added :employees employee(s) to this card.', ['employees' => $sources->count()]),
            ]);
        }

        if ($sources->isEmpty()) {
            return response()->json(['success' => false, 'message' => __('These employees are no longer available — reload the list.')], 422);
        }

        $created = DB::transaction(function () use ($sources, $tab) {
            $orders = collect();
            foreach ($sources->groupBy(fn ($i) => $i->order->employer_id) as $employerId => $rows) {
                $order = ProductionOrder::create([
                    'employer_id' => $employerId,
                    'work_type_id' => $tab->id,
                    'type' => 'employer',
                    'status' => 'active',
                    'project_name' => $tab->name . ' - ' . now()->format('d/m/Y'),
                    'created_by' => auth()->id(),
                ]);
                foreach ($rows as $src) {
                    ProductionItem::create([
                        'production_order_id' => $order->id,
                        'employee_id' => $src->employee_id,
                        'source_item_id' => $src->id,
                        // the team set in "แจ้งเข้า / เปลี่ยนนายจ้าง" comes along (2026-11-19)
                        'group_name' => $src->group_name ?: null,
                        'status' => 'pending',
                    ]);
                }
                $orders->push(['order' => $order, 'count' => $rows->count(), 'employer' => $rows->first()->order->employer]);
            }
            return $orders;
        });

        foreach ($created as $c) {
            ActivityLogHelper::logAction('create', 'สร้างการ์ดงาน "' . $tab->name . '" นายจ้าง ' . ($c['employer']->employerNameTh ?? $c['employer']->employerNameEn ?? '-') . ' ลูกจ้าง ' . $c['count'] . ' ราย (จากแท็บเปลี่ยนนายจ้าง)', ProductionOrder::class, $c['order']->id, [
                'work_type_id' => $tab->id,
                'employee_count' => $c['count'],
            ]);
        }

        return response()->json([
            'success' => true,
            'cards' => $created->count(),
            'employees' => $created->sum('count'),
            'message' => __('Created :cards card(s) for :employees employee(s).', ['cards' => $created->count(), 'employees' => $created->sum('count')]),
        ]);
    }

    /**
     * Tab 5: take an employee off the card (picked by mistake / to put them
     * on another card). Not a "cancel": the card item is removed (soft
     * delete, kept in the database) so the finished change-employer job is
     * offered again in "Add Employees" — on a new card or added to an
     * existing one. The employee record itself is never touched.
     */
    public function notifyInReportReturnItem(Request $request, $itemId)
    {
        $item = ProductionItem::with(['order.workType', 'employee'])->visibleToUser()->findOrFail($itemId);
        $order = $item->order;
        abort_unless($order && $order->workType && $order->workType->isNotifyInReport(), 403);

        if ($order->status !== 'active' || $item->status !== 'pending') {
            return response()->json(['success' => false, 'message' => __('Only employees still in progress on an open card can be returned to the list.')], 422);
        }

        $item->delete();
        $order->touch();

        $e = $item->employee;
        $name = $e ? ($e->employeeNameTh ?: ($e->employeeNameEn ?: 'ID:' . $e->id)) : 'ID:' . $item->employee_id;
        ActivityLogHelper::logAction('update', 'นำลูกจ้าง ' . $name . ' ออกจากการ์ดงาน "' . $order->workType->name . '" กลับไปเป็นรายชื่อรอเลือก', ProductionOrder::class, $order->id, [
            'production_item_id' => $item->id,
            'employee_id' => $item->employee_id,
            'source_item_id' => $item->source_item_id,
        ]);

        return response()->json([
            'success' => true,
            'message' => __('Returned to the list — it can be added again from "Add Employees".'),
            'order_stats' => $this->calculateOrderStats($order->fresh()),
        ]);
    }

    /**
     * Tab 5: tick / untick a step on the employer card — applied to every
     * employee on the card that is still in progress, so they always share
     * the same step.
     */
    public function toggleCardStep(Request $request, ProductionOrder $order)
    {
        abort_unless(auth()->user()->can('update-progress-steps'), 403);
        $order->loadMissing('workType');
        abort_unless($order->workType && $order->workType->isNotifyInReport(), 403);

        $request->validate([
            'step_id' => 'required|exists:work_type_steps,id',
            'completed' => 'required|boolean',
        ]);
        $step = WorkTypeStep::where('work_type_id', $order->work_type_id)->findOrFail($request->step_id);

        if ($order->status !== 'active') {
            return response()->json(['success' => false, 'message' => __('This card is no longer in progress.')], 422);
        }

        $items = $order->items()->where('status', 'pending')->get();
        DB::transaction(function () use ($items, $step, $request) {
            foreach ($items as $item) {
                if ($request->completed) {
                    $item->completedWorkTypeSteps()->syncWithoutDetaching([
                        $step->id => ['completed_at' => now(), 'completed_by' => auth()->id()],
                    ]);
                } else {
                    $item->completedWorkTypeSteps()->detach($step->id);
                }
            }
        });
        $order->touch();

        ActivityLogHelper::logAction('update', ($request->completed ? 'ติ๊กขั้นตอน' : 'ยกเลิกติ๊กขั้นตอน') . ' "' . $step->name . '" ทั้งการ์ด (' . $items->count() . ' ราย)', ProductionOrder::class, $order->id, [
            'step_id' => $step->id,
            'step_name' => $step->name,
            'completed' => (bool) $request->completed,
            'item_ids' => $items->pluck('id')->all(),
        ]);

        return response()->json([
            'success' => true,
            'item_ids' => $items->pluck('id')->all(),
            'order_stats' => $this->calculateOrderStats($order->fresh()),
            'tab_stats' => $this->calculateTabStats($order->workType, false),
        ]);
    }

    /**
     * Helper to calculate Global Stats for a Tab context.
     */
    private function calculateTabStats($workType, $isPreProduction)
    {
        $query = ProductionOrder::where('work_type_id', $workType->id)
            ->whereHas('employer', function ($q) {
                // Ensure employer is not deleted
                $q->whereNull('deleted_at');
            });

        if ($isPreProduction) {
            $query->where('status', 'pre_production');
            $steps = WorkTypeStep::where('work_type_id', $workType->id)
                        ->where('stage', 'preparation')
                        ->orderBy('order')
                        ->get();
        } else {
            $query->where('status', '!=', 'pre_production');
            $steps = $workType->workflowSteps;
        }

        // Optimize query by only selecting needed fields
        // We need items and their completed steps
        // This could be heavy if many orders, but we rely on eager loading.
        $allOrders = $query->with(['items.completedWorkTypeSteps'])->get();

        $stats = [
            'total_projects' => $allOrders->count(),
            'total_employees' => 0,
            'not_started' => 0,
            'cancelled' => 0,
            'completed' => 0,
            'step_stats' => $steps->pluck('id')->mapWithKeys(fn($id) => [$id => 0])->toArray(),
        ];

        $stepOneId = $steps->sortBy('order')->first()?->id;
        $graceCutoff = now()->subHours(24);

        foreach ($allOrders as $order) {
            if ($order->status === 'cancelled') {
                foreach ($order->items as $item) {
                    $stats['total_employees']++;
                    $stats['cancelled']++;
                }
                continue;
            }

            foreach ($order->items as $item) {
                $stats['total_employees']++;

                if ($item->status === 'cancelled') {
                    $stats['cancelled']++;
                    continue;
                }

                if ($item->status === 'completed') {
                    $stats['completed']++;
                }

                // Not Started: Pending + No Step 1
                if ($item->status === 'pending' && $stepOneId && !$item->completedWorkTypeSteps->contains('id', $stepOneId)) {
                    $stats['not_started']++;
                }

                // Step Stats — 24h grace: completed items keep counting until
                // 24h after Finish (same window the card enjoys in the list).
                $completedAt = $item->completed_at;
                $countTowardsSteps = !($item->status === 'completed'
                    && (! $completedAt || $completedAt->lt($graceCutoff))); // no finish date = already in the history popup (2026-12-08)

                if ($countTowardsSteps) {
                    $highestStep = $item->completedWorkTypeSteps->sortByDesc('order')->first();
                    if ($highestStep && isset($stats['step_stats'][$highestStep->id])) {
                        $stats['step_stats'][$highestStep->id]++;
                    }
                }
            }
        }

        return $stats;
    }

    /**
     * Helper to calculate stats for a single order.
     */
    private function calculateOrderStats(ProductionOrder $order)
    {
        // Ensure relations are loaded
        // Use filtered relationship if available, or load it
        $order->load(['items.completedWorkTypeSteps', 'workType.workflowSteps']);
        $items = $order->items;

        // Determine Steps based on Stage
        if ($order->status === 'pre_production') {
             $steps = WorkTypeStep::where('work_type_id', $order->work_type_id)
                        ->where('stage', 'preparation')
                        ->orderBy('order')
                        ->get();
        } else {
             // Use filtered steps (Main Workflow)
             $steps = $order->workType->workflowSteps ?? collect();
        }

        $stepOneId = $steps->sortBy('order')->first()?->id;

        $total = 0;
        $notStarted = 0;
        $cancelled = 0;
        $completed = 0;
        $stepStats = $steps->pluck('id')->mapWithKeys(fn($id) => [$id => 0])->toArray();
        $graceCutoff = now()->subHours(24);

        foreach ($items as $item) {
            if ($item->status === 'cancelled') {
                $cancelled++;
                continue;
            }

            $total++;

            if ($item->status === 'completed') {
                $completed++;
            }

            if ($item->status === 'pending' && $stepOneId && !$item->completedWorkTypeSteps->contains('id', $stepOneId)) {
                $notStarted++;
            }

            // Step badge — 24h grace: completed items keep counting until 24h
            // after Finish (same window the card enjoys in the visible list).
            $completedAt = $item->completed_at;
            $countTowardsSteps = !($item->status === 'completed'
                && (! $completedAt || $completedAt->lt($graceCutoff))); // no finish date = already in the history popup (2026-12-08)

            if ($countTowardsSteps) {
                $highestStep = $item->completedWorkTypeSteps->sortByDesc('order')->first();
                if ($highestStep && isset($stepStats[$highestStep->id])) {
                    $stepStats[$highestStep->id]++;
                }
            }
        }

        return [
            'total' => $total,
            'not_started' => $notStarted,
            'cancelled' => $cancelled,
            'completed' => $completed,
            'step_stats' => $stepStats
        ];
    }

    /**
     * Update Group Name (Batch) for an Item.
     */
    public function updateGroup(Request $request, $itemId)
    {
        $request->validate(['group_name' => 'nullable|string|max:255']);

        $item = ProductionItem::query()->visibleToUser()->findOrFail($itemId);
        // A finished employee keeps the team they finished under (searchable in the history popup).
        if ($item->status === 'completed') {
            return response()->json(['success' => false, 'message' => __('Finished employees keep the team they finished in.')], 422);
        }
        $item->update(['group_name' => $request->group_name]);

        return response()->json(['success' => true]);
    }

    /**
     * Rename a team/batch (group_name) across every item that shares it
     * within one order — used by the "Manage Team" modal's pill rename
     * action in both Workflow and Pre-Production (same underlying
     * ProductionItem.group_name, see updateGroup() above).
     */
    public function renameGroup(Request $request, $orderId)
    {
        $data = $request->validate([
            'old_name' => 'required|string|max:255',
            'new_name' => 'required|string|max:255',
        ]);

        // Finished employees keep the team name they finished under.
        ProductionItem::query()->visibleToUser()
            ->where('production_order_id', $orderId)
            ->where('status', '!=', 'completed')
            ->where('group_name', $data['old_name'])
            ->update(['group_name' => $data['new_name']]);

        return response()->json(['success' => true]);
    }

    /**
     * Delete a team/batch label (group_name) across every item that shares
     * it within one order — only clears the label, never touches the
     * employees/items themselves. Used by the "Manage Team" modal's pill
     * delete action in both Workflow and Pre-Production.
     */
    public function deleteGroup(Request $request, $orderId)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        // Finished employees keep the team name they finished under.
        ProductionItem::query()->visibleToUser()
            ->where('production_order_id', $orderId)
            ->where('status', '!=', 'completed')
            ->where('group_name', $data['name'])
            ->update(['group_name' => null]);

        return response()->json(['success' => true]);
    }

    /**
     * API: Search Employees for "Notify In" (Resigned Status / Terminated).
     */
    public function searchResignedEmployees(Request $request)
    {
        $search = $request->query('q');
        $employerId = $request->query('employer_id');

        $query = Employee::query()
             ->where(function ($q) use ($employerId) {
                 // Condition 1: Employees who have been terminated (resigned) from any employer
                 $q->whereNotNull('terminated_at');

                 // Condition 2: Active employees belonging to the target employer
                 if ($employerId) {
                     $q->orWhere(function ($subQ) use ($employerId) {
                         $subQ->whereNull('terminated_at')
                              ->where('employer_id', $employerId);
                     });
                 }
             })
             ->with('employer');

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('employeeNameTh', 'like', "%{$search}%")
                  ->orWhere('employeeNameEn', 'like', "%{$search}%")
                  ->orWhere('name_suffix', 'like', "%{$search}%")
                  ->orWhere('employeePassport', 'like', "%{$search}%")
                  ->orWhere('employeeWorkPermit', 'like', "%{$search}%")
                  ->orWhere('employee_id_number', 'like', "%{$search}%")
                  ->orWhere('name_list_number', 'like', "%{$search}%")
                  ->orWhere('pinkCardNo', 'like', "%{$search}%")
                  ->orWhere('request_number', 'like', "%{$search}%")
                  ->orWhere('employer_employee_id', 'like', "%{$search}%")
                  ->orWhereHas('employer', function($e) use ($search) {
                      $e->filterByAddress($search);
                  });
            });
        }

        $employees = $query->limit(20)->get();
        $employees->append('photo_url');

        return response()->json($employees);
    }

    /**
     * API: Search Global Active Employees (Any Employer).
     */
    public function searchGlobalEmployees(Request $request)
    {
        $search = $request->query('q');
        $query = Employee::query()
             ->whereNull('terminated_at')
             ->with('employer');

        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('employeeNameTh', 'like', "%{$search}%")
                  ->orWhere('employeeNameEn', 'like', "%{$search}%")
                  ->orWhere('name_suffix', 'like', "%{$search}%")
                  ->orWhere('employeePassport', 'like', "%{$search}%")
                  ->orWhere('employeeWorkPermit', 'like', "%{$search}%")
                  ->orWhere('employee_id_number', 'like', "%{$search}%")
                  ->orWhere('name_list_number', 'like', "%{$search}%")
                  ->orWhere('pinkCardNo', 'like', "%{$search}%")
                  ->orWhere('request_number', 'like', "%{$search}%")
                  ->orWhere('employer_employee_id', 'like', "%{$search}%")
                  ->orWhereHas('employer', function($e) use ($search) {
                      $e->filterByAddress($search);
                  });
            });
        }

        $employees = $query->limit(20)->get();
        $employees->append('photo_url');

        return response()->json($employees);
    }

    /**
     * API: Fetch Active Employees for an Employer (Notify Out).
     */
    public function fetchEmployerActiveEmployees($employerId)
    {
        $employees = Employee::where('employer_id', $employerId)
            ->whereNull('terminated_at')
            ->limit(100)
            ->get(['id', 'employeeNameTh', 'employeeNameEn', 'employeePassport']);

        return response()->json($employees);
    }

    /**
     * Store (Create) a new Workflow Job / Add Employees.
     */
    public function store(Request $request)
    {
        $isPreProduction = $request->boolean('is_pre_production');
        $targetStatus = $isPreProduction ? 'pre_production' : 'active';

        // Resolve WorkType first
        $workTypeId = null;
        if ($request->filled('production_order_id')) {
            $existingOrder = ProductionOrder::findOrFail($request->production_order_id);
            $workTypeId = $existingOrder->work_type_id;
        } elseif ($request->filled('work_type_id')) {
            $workTypeId = $request->work_type_id;
        }

        // --- Special Logic: Notify Out (Resignation) ---
        // If adding existing employees to 'Notify Out', automatically group them by their CURRENT employer.
        // This overrides the selected employer in the form (if any).
        if ($workTypeId && $request->has('employee_ids') && is_array($request->employee_ids)) {
            $workType = WorkType::find($workTypeId);

            if ($workType && $workType->slug === 'notify_out') {
                $employees = Employee::whereIn('id', $request->employee_ids)->with('employer')->get();
                $grouped = $employees->groupBy('employer_id');
                $updatedOrderIds = [];

                $duplicateMessages = [];

                // Pre-validate all employees for duplicates BEFORE making any database changes
                foreach ($employees as $emp) {
                     $hasActiveWorkflow = ProductionItem::where('employee_id', $emp->id)
                        ->whereHas('order', function($q) use ($workTypeId) {
                             $q->where('work_type_id', $workTypeId)
                               ->where('status', '!=', 'cancelled');
                        })
                        ->whereNotIn('status', ['completed', 'cancelled'])
                        ->with('order')
                        ->first();

                     if ($hasActiveWorkflow) {
                         $name = $emp->employeeNameEn ?? $emp->employeeNameTh ?? 'Unknown';
                         $statusStr = $hasActiveWorkflow->order->status === 'pre_production' ? 'Pre-Production' : 'Workflow';
                         $duplicateMessages[] = "$name is already in $statusStr";
                     }
                }

                if (!empty($duplicateMessages)) {
                    $errorMsg = implode(', ', $duplicateMessages) . ". Please complete or cancel the existing process first.";

                    if ($request->ajax() || $request->wantsJson()) {
                        return response()->json([
                            'success' => false,
                            'message' => $errorMsg
                        ]);
                    }
                    return back()->with('error', $errorMsg);
                }

                DB::beginTransaction();
                try {
                    foreach ($grouped as $employerId => $emps) {
                        if (!$employerId) continue;

                        // Find or Create Order for this Employer
                        $employer = $emps->first()->employer; // Optimization: use relation from first item

                        $order = ProductionOrder::firstOrCreate(
                            [
                                'employer_id' => $employerId,
                                'work_type_id' => $workTypeId,
                                'status' => $targetStatus
                            ],
                            [
                                'type' => 'employer',
                                'project_name' => $workType->name . ' - ' . ($employer->employerNameTh ?? 'Unknown') . ($isPreProduction ? ' (Prep)' : ''),
                                'created_by' => auth()->id()
                            ]
                        );

                        $updatedOrderIds[] = $order->id;

                        foreach ($emps as $emp) {
                             $exists = ProductionItem::where('production_order_id', $order->id)
                                ->where('employee_id', $emp->id)->exists();

                             if (!$exists) {
                                 ProductionItem::create([
                                    'production_order_id' => $order->id,
                                    'employee_id' => $emp->id,
                                    'group_name' => $request->group_name ?? null,
                                    'status' => 'pending'
                                 ]);
                             }
                        }
                    }
                    DB::commit();
                } catch (\Exception $e) {
                    DB::rollBack();
                    throw $e;
                }

                if ($request->ajax() || $request->wantsJson()) {
                    $redirectRoute = $isPreProduction
                        ? route('production.index', ['tab' => 'notify_out'])
                        : route('workflow.index', ['tab' => 'notify_out']);

                    return response()->json([
                        'success' => true,
                        'message' => 'Employees processed into resignation lists.',
                        'order_ids' => $updatedOrderIds,
                        'redirect_url' => $redirectRoute
                    ]);
                }

                if ($isPreProduction) {
                    return redirect()->route('production.index', ['tab' => 'notify_out'])->with('success', 'Employees processed.');
                }
                return redirect()->route('workflow.index', ['tab' => 'notify_out'])->with('success', 'Employees processed.');
            }
        }

        // --- Original Logic for Other Types ---

        // 1. Validation: Check for duplicates (Existing Employees)
        // Ensure an employee cannot be in the same WorkType workflow (Active or Pre-Production) twice.
        // User Requirement: Strict One-to-One. Employee cannot be in Pre-Prod OR Active Workflow for the same Process.
        if ($request->has('employee_ids') && is_array($request->employee_ids)) {
            if ($workTypeId) {
                // Find any items for these employees in this WorkType that are NOT cancelled or completed.
                $duplicates = ProductionItem::whereIn('employee_id', $request->employee_ids)
                    ->whereHas('order', function($q) use ($workTypeId) {
                        $q->where('work_type_id', $workTypeId)
                          ->where('status', '!=', 'cancelled'); // Ensure order is not cancelled
                    })
                    ->whereNotIn('status', ['cancelled', 'completed'])
                    ->with(['employee', 'order'])
                    ->get();

                if ($duplicates->isNotEmpty()) {
                    // Generate specific error messages
                    $messages = [];
                    foreach ($duplicates as $item) {
                        $name = $item->employee->employeeNameEn ?? $item->employee->employeeNameTh ?? 'Unknown';
                        $status = $item->order->status === 'pre_production' ? 'Pre-Production' : 'Workflow';
                        $messages[] = "$name is already in $status";
                    }
                    $errorMsg = implode(', ', $messages) . ". Please complete or cancel the existing process first.";

                    if ($request->ajax() || $request->wantsJson()) {
                        return response()->json([
                            'success' => false,
                            'message' => $errorMsg
                        ]);
                    }

                    return back()->with('duplicate_error', $errorMsg);
                }
            }
        }

        $order = null;

        if ($request->filled('production_order_id')) {
            $order = ProductionOrder::findOrFail($request->production_order_id);
        } else {
            $request->validate([
                'work_type_id' => 'required|exists:work_types,id',
                'employer_id' => 'required|exists:employers,id',
                'mou_nationality' => 'nullable|in:myanmar,laos,cambodia,vietnam',
                'mou_male_count' => 'nullable|integer|min:0|max:9999',
                'mou_female_count' => 'nullable|integer|min:0|max:9999',
                'mou_import_type' => 'nullable|in:return,new',
            ]);

            $workType = WorkType::findOrFail($request->work_type_id);
            // `allow_multiple_orders`/`show_mou_fields` replace what used to be a
            // hardcoded in_array($workType->slug, ['mou','mou_import']) check —
            // see WorkType's docblock. Deliberately 2 separate reads: a custom
            // tab a Super Admin sets to "multiple cards" does NOT automatically
            // get the MOU-specific fields too.
            $allowMultipleOrders = (bool) $workType->allow_multiple_orders;
            $showMouFields = (bool) $workType->show_mou_fields;

            // Bucket Logic (Merge into existing if applicable)
            // Note: notify_out is handled above for existing employees, but if "New Employee" is created,
            // it falls through here. For New Employee, we use the selected employer (request->employer_id).
            // MOU Import (and any custom tab set to "allow multiple cards") จะไม่ bucket —
            // สร้าง demand card ใหม่ทุกครั้ง (1 employer = หลาย demands ได้)
            // Every OTHER tab buckets by employer — including any custom tab a
            // Super Admin adds later (see WorkTypeController), so a new tab
            // behaves like notify_in/notify_out/mou_renewal by default: one
            // ongoing order per employer that employees get added to over
            // time, rather than a fresh order every single add.
            if (!$allowMultipleOrders) {
                $order = ProductionOrder::firstOrCreate(
                    [
                        'employer_id' => $request->employer_id,
                        'work_type_id' => $workType->id,
                        'status' => $targetStatus // Separate buckets for Active vs Pre-Production
                    ],
                    [
                        'type' => 'employer',
                        'project_name' => $workType->name . ' - ' . Employer::find($request->employer_id)->employerNameTh . ($isPreProduction ? ' (Prep)' : ''),
                        'created_by' => auth()->id()
                    ]
                );
            } else {
                $orderData = [
                    'employer_id' => $request->employer_id,
                    'work_type_id' => $workType->id,
                    'type' => 'employer',
                    'project_name' => $request->project_name ?? ($workType->name . ' - ' . now()->format('d/m/Y')),
                    'status' => $targetStatus,
                    'created_by' => auth()->id()
                ];

                // MOU Import — บันทึก nationality + เป้าหมายจำนวนชาย/หญิง + ประเภท (return/new) ของ demand card
                if ($showMouFields) {
                    $orderData['mou_nationality'] = $request->mou_nationality;
                    $orderData['mou_male_count'] = (int) ($request->mou_male_count ?? 0);
                    $orderData['mou_female_count'] = (int) ($request->mou_female_count ?? 0);
                    $orderData['mou_import_type'] = $request->filled('mou_import_type') ? $request->mou_import_type : null;
                }

                $order = ProductionOrder::create($orderData);
            }
        }

        if ($request->has('employee_ids')) {
            $ids = $request->employee_ids;
            $groupName = $request->group_name ?? null;
            $orderWorkTypeSlug = $order->workType->slug ?? null;

            foreach ($ids as $empId) {
                // Locking: Check if employee is already in an active workflow (Scoped to WorkType)
                // We allow employees to be in different workflows (e.g. Visa Renewal AND Change Employer) concurrently if needed,
                // but strictly ONE per WorkType.
                $hasActiveWorkflow = ProductionItem::where('employee_id', $empId)
                    ->whereHas('order', function($q) use ($workTypeId) {
                         if ($workTypeId) $q->where('work_type_id', $workTypeId);
                         $q->where('status', '!=', 'cancelled');
                    })
                    ->whereNotIn('status', ['completed', 'cancelled'])
                    ->exists();

                if ($hasActiveWorkflow) {
                    continue;
                }

                $exists = ProductionItem::where('production_order_id', $order->id)
                            ->where('employee_id', $empId)
                            ->exists();

                if (!$exists) {
                    ProductionItem::create([
                        'production_order_id' => $order->id,
                        'employee_id' => $empId,
                        'group_name' => $groupName,
                        'status' => 'pending'
                    ]);

                    // "แจ้งเข้า / เปลี่ยนนายจ้าง" — if this employee was
                    // previously notified out (terminated_at set) from
                    // another employer, being picked up here means they're
                    // actively rejoining under this new employer right
                    // now, not still "notified out". Move them immediately
                    // — same field update as the manual bulk-transfer
                    // action on the Notified-Out Employees page — rather
                    // than waiting for this item to be finalized, so they
                    // don't stay stuck in that list while genuinely back
                    // to work. Employees who are NOT currently notified
                    // out are untouched here.
                    if ($orderWorkTypeSlug === 'notify_in') {
                        self::rejoinNotifiedOutEmployee($empId, $order);
                    }
                }
            }
        }

        // Handle Full Employee Creation (Replaces old Draft logic)
        // Check if we have core fields for a new employee
        if ($request->filled('employeeNameEn') || $request->filled('employeeNameTh')) {
             // Validate
             $validated = $request->validate([
                'employer_id' => 'required|exists:employers,id',
                'employeeNameTh' => 'nullable|string|max:255',
                'employeeNameEn' => 'required|string|max:255',
                'employeePassport' => 'nullable|string|max:255',
                'employeeNationality' => 'nullable|string|max:255',
                // Add strict validation for other fields as needed, mirroring EmployeeController
             ]);

             // Capture all potential fields from request that match Employee model
             $employeeData = $request->only([
                'employer_id', 'employeeTitleTh', 'employeeNameTh', 'employeeTitleEn', 'employeeNameEn',
                'father_name', 'mother_name', 'employeeGender', 'employeeDob', 'employeeAge', 'employeePhone',
                'employeeNationality', 'passportType', 'passport_type_cambodia', 'employeePassport',
                'passport_issue_date', 'passportExpiryDate', 'pinkCardNo', 'visaExpiryDate',
                'job_title', 'job_description', 'startDate', 'employeeWorkPermit', 'workPermitExpiryDate',
                'workPermitType', 'workPermitMOUGroup', 'workPermitMOUGroupOther', 'ninetyDayReportDate',
                'name_list_number', 'request_number', 'employee_id_number', 'tax_id_number',
                'employer_employee_id', 'employee_reference_id', 'insurance_type', 'insurance_detail',
                'insurance_expiry_date', 'social_security_number', 'insurance_detail_hospital',
                'insurance_detail_private', 'insurance_expiry_date_private', 'insurance_expiry_date_hospital',
                'insurance_detail_social', 'medical_hospital_name', 'outsource_code', 'bank_name',
                'bank_account_number', 'other_doc_1_desc', 'other_doc_2_desc', 'other_doc_3_desc',
                'other_doc_4_desc', 'other_doc_5_desc', 'other_doc_6_desc', 'other_doc_7_desc',
                'other_doc_8_desc', 'other_doc_9_desc', 'other_doc_10_desc',
                // On the same form but were never saved from here (2026-11-03):
                'name_suffix', 'height', 'weight', 'department', 'passport_issue_place',
                'visaType', 'visa_issue_place', 'visaEndorsementDate', 'visaEndorsementNo',
                'workPermitIssueDate', 'sso_issue_date', 'sso_expiry_date',
             ]);

             // Social security: "hospital right" is the insurance_detail column
             // (the form's insurance_detail_social is not a column and was lost);
             // the social-security dates only apply to that insurance type.
             if (($employeeData['insurance_type'] ?? null) === 'ประกันสังคม') {
                 $employeeData['insurance_detail'] = $request->insurance_detail_social;
             } else {
                 $employeeData['sso_issue_date'] = null;
                 $employeeData['sso_expiry_date'] = null;
             }

             // Insurance Mapping
            $employeeData['insuranceType'] = $request->insurance_type ?? null;
            if ($employeeData['insuranceType'] === 'ประกันสังคม') {
                $employeeData['socialSecurityNumber'] = $request->social_security_number ?? null;
                $employeeData['hospitalName'] = $request->insurance_detail_social ?? null;
            } elseif ($employeeData['insuranceType'] === 'ประกันเอกชน') {
                $employeeData['insuranceCompany'] = $request->insurance_detail_private ?? null;
                $employeeData['insuranceExpiryDate'] = $request->insurance_expiry_date_private ?? null;
            } elseif ($employeeData['insuranceType'] === 'ประกันโรงพยาบาล') {
                $employeeData['hospitalName'] = $request->insurance_detail_hospital ?? null;
                $employeeData['insuranceExpiryDate'] = $request->insurance_expiry_date_hospital ?? null;
            }

            // Email & Password
            $employeeData['email'] = $request->employeeEmail ?? null;
            if ($request->filled('employeePassword')) {
                $employeeData['password'] = $request->employeePassword;
            }

            $employeeData['status'] = 'onboarding';

            // Create Employee + files + job card as ONE unit (2026-12-22): before, the row was saved first
            // and the files / card afterwards — a failure in between left a half-saved employee, the
            // screen said "error", staff pressed again → a 2nd / 3rd copy (owner's report, SEIN MYNT ×3).
            $storedFiles = [];
            try {
                $employee = \Illuminate\Support\Facades\DB::transaction(function () use ($employeeData, $request, $order, &$storedFiles) {
                    // Create Employee
                    $employee = Employee::create($employeeData);

                    // File Uploads
                    $fileFields = [
                        'employeePhoto', 'insurance_document_path','insurance_document_path_private', 'medical_certificate_path',
                        'employee_doc_1', 'employee_doc_2', 'employee_doc_3', 'employee_doc_4',
                        'employee_doc_5', 'employee_doc_6', 'employee_doc_7', 'employee_doc_8',
                        'employee_doc_9', 'employee_doc_10', 'employee_doc_11', 'employee_doc_12',
                        'employee_doc_13', 'employee_doc_14', 'employee_doc_15', 'employee_doc_16',
                        'employee_doc_17', 'employee_doc_18'
                    ];

                    $filesToUpdate = [];
                    foreach ($fileFields as $field) {
                        if ($request->hasFile($field)) {
                            $file = $request->file($field);
                            $filename = \Illuminate\Support\Str::random(20) . '.' . $file->getClientOriginalExtension();
                            $path = $file->storeAs("employee_files/{$employee->employer_id}", $filename, 'public');
                            $filesToUpdate[$field] = $path;
                        }
                    }

                    // Social-security / hospital document slots of the same form → the
                    // insurance_document_path column (never saved before, 2026-11-03).
                    $insuranceSlot = \App\Http\Controllers\EmployeeController::newEmployeeInsuranceSlot($request);
                    if ($insuranceSlot && empty($filesToUpdate['insurance_document_path'])) {
                        $file = $request->file($insuranceSlot);
                        $filesToUpdate['insurance_document_path'] = $file->storeAs("employee_files/{$employee->employer_id}", \Illuminate\Support\Str::random(20) . '.' . $file->getClientOriginalExtension(), 'public');
                    }

                    $storedFiles = array_values($filesToUpdate);   // removed again if anything below fails
                    if (!empty($filesToUpdate)) {
                        $employee->update($filesToUpdate);
                    }

                    // Add to ProductionItem
                    ProductionItem::create([
                        'production_order_id' => $order->id,
                        'employee_id' => $employee->id,
                        'group_name' => $request->group_name ?? null,
                        'status' => 'pending'
                    ]);

                    return $employee;
                });
            } catch (\Throwable $e) {
                foreach ($storedFiles as $p) {
                    \Illuminate\Support\Facades\Storage::disk('public')->delete($p);
                }
                throw $e;
            }
        }

        $slug = $order->workType->slug ?? ($request->work_type_id ? WorkType::find($request->work_type_id)->slug : 'notify_in');

        // Redirect based on status/context
        if ($request->ajax() || $request->wantsJson()) {
            // Calculate stats for the order to update UI
            $orderStats = $this->calculateOrderStats($order);
            return response()->json([
                'success' => true,
                'message' => 'Employee added successfully.',
                'order_id' => $order->id,
                'order_stats' => $orderStats,
                'redirect_url' => $isPreProduction || $order->status === 'pre_production'
                    ? route('production.index', ['tab' => $slug])
                    : route('workflow.index', ['tab' => $slug])
            ]);
        }

        if ($isPreProduction || $order->status === 'pre_production') {
             return redirect()->route('production.index', ['tab' => $slug])
                         ->with('success', 'Preparation Job updated successfully.');
        }

        return redirect()->route('workflow.index', ['tab' => $slug])
                         ->with('success', 'Job updated successfully.');
    }

    /**
     * Inline-update notify_out fields (date + reason) on a single production_item.
     * Used from the workflow card so the user can record these without leaving the page.
     */
    public function updateNotifyOutFields(Request $request, $itemId)
    {
        $request->validate([
            'notify_out_date'   => 'nullable|date',
            'notify_out_reason' => 'nullable|string|max:500',
        ]);

        $item = ProductionItem::with('order.workType')->visibleToUser()->findOrFail($itemId);
        $slug = $item->order->workType->slug ?? '';
        if ($slug !== 'notify_out') {
            return response()->json(['success' => false, 'message' => 'Item is not part of a notify_out workflow.'], 422);
        }

        $item->update([
            'notify_out_date'   => $request->notify_out_date ?: null,
            'notify_out_reason' => trim((string) $request->notify_out_reason) ?: null,
        ]);

        return response()->json([
            'success' => true,
            'notify_out_date'   => optional($item->notify_out_date)->format('Y-m-d'),
            'notify_out_reason' => $item->notify_out_reason,
        ]);
    }

    /**
     * Core per-item finalize logic (the slug-specific employee-record side
     * effects — mou_import/mou_renewal's immediate employer reassignment,
     * notify_out's date-required guard + termination stamp — plus the
     * status/completed_at/workflow_settings_applied write itself). Shared
     * by finalizeItem() (the per-employee "Finish" button) and
     * finalizeOrder()'s cascade (the per-CARD "Finish this job" button, for
     * allow_multiple_orders tabs — see its docblock) so both entry points
     * can never diverge on what "finishing an item" actually does.
     *
     * @throws \Exception with message 'NOTIFY_OUT_DATE_REQUIRED' if a
     *         notify_out item is missing its date — in practice this can
     *         only ever be thrown from finalizeItem() itself, since
     *         notify_out tabs never have allow_multiple_orders=true and so
     *         never reach finalizeOrder()'s cascade.
     */
    private function finalizeOneItem(ProductionItem $item, string $slug): void
    {
        // For 'notify_in' (Change Employer), we DELAY the update by 24 hours.
        // So we DO NOT update the employee record here. The Scheduled Job will handle it.
        if (in_array($slug, ['mou_import', 'mou_renewal'])) {
            // A renewal job kept open at the OLD employer after the employee was
            // notified out and is already working for another employer must not
            // pull them back (2026-11-15 — jobs are no longer auto-cancelled on a move).
            $movedAway = $slug === 'mou_renewal' && $item->employee
                && !$item->employee->terminated_at
                && $item->employee->employer_id
                && (int) $item->employee->employer_id !== (int) $item->order->employer_id;
            if ($item->employee && !$movedAway) {
                $item->employee->update([
                    'employer_id' => $item->order->employer_id,
                    'status' => 'active',
                    'terminated_at' => null,
                    'termination_reason' => null
                ]);
            }
        } elseif ($slug === 'notify_out') {
            // Block completion if the per-item notify_out_date wasn't set yet —
            // the user must explicitly record WHEN the employee was notified out.
            if (!$item->notify_out_date) {
                throw new \Exception('NOTIFY_OUT_DATE_REQUIRED');
            }
            // Only while the employee is still with THIS card's employer. If they were
            // already notified out by hand and moved to a new employer while this job
            // was still open (it is kept open on purpose — see EmployeeObserver), the
            // job just completes; the employee stays active at the new employer.
            if ($item->employee && (int) $item->employee->employer_id === (int) $item->order->employer_id) {
                $item->employee->update([
                    'terminated_at' => $item->notify_out_date,
                    'termination_reason' => $item->notify_out_reason ?: null,
                    'status' => 'resigned',
                ]);
            }
        }

        $item->update([
            'status' => 'completed',
            'completed_at' => now(),
            // Reset the 24h MOU auto-apply flag so a re-finalize re-applies
            // the latest admin-configured settings (see ApplyWorkflowSettings).
            'workflow_settings_applied' => false,
        ]);

        // แจ้งเข้า / เปลี่ยนนายจ้าง finished for someone still on the Employment History
        // list (notified out) at another employer → they belong to this employer now,
        // no 24-hour wait (2026-11-30). Not notified out: the 24-hour move as before.
        if ($slug === 'notify_in' && $item->employee && $item->employee->terminated_at) {
            self::catchUpChangeEmployerMove($item->employee->fresh(), 'งานแจ้งเข้า/เปลี่ยนนายจ้างเสร็จสิ้น');
        }
    }

    /**
     * Finalize/Complete an Item (Logic depends on WorkType).
     */
    public function finalizeItem(Request $request, $itemId)
    {
        $item = ProductionItem::with(['order.workType', 'employee'])->visibleToUser()->findOrFail($itemId);
        $slug = $item->order->workType->slug ?? '';

        try {
            DB::transaction(function () use ($item, $slug) {
                $this->finalizeOneItem($item, $slug);
            });
        } catch (\Throwable $e) {
            if ($e->getMessage() === 'NOTIFY_OUT_DATE_REQUIRED') {
                return response()->json([
                    'success' => false,
                    'code' => 'NOTIFY_OUT_DATE_REQUIRED',
                    'message' => 'กรุณาระบุวันแจ้งออกก่อนกดเสร็จสิ้น',
                ], 422);
            }
            throw $e;
        }

        // Recalculate Stats
        $orderStats = $this->calculateOrderStats($item->order);

        return response()->json(['success' => true, 'order_stats' => $orderStats]);
    }

    /**
     * Cancel an Item.
     */
    public function cancelItem(Request $request, $itemId)
    {
        $item = ProductionItem::query()->visibleToUser()->findOrFail($itemId);
        $item->update(['status' => 'cancelled']);

        // Recalculate Stats
        $orderStats = $this->calculateOrderStats($item->order);

        return response()->json(['success' => true, 'order_stats' => $orderStats]);
    }

    /**
     * Restore an Item (Pending).
     */
    public function restoreItem(Request $request, $itemId)
    {
        $item = ProductionItem::with(['order.workType', 'employee'])->visibleToUser()->findOrFail($itemId);
        // Reset completed_at so if finalized again, timer restarts.
        // Also clear the MOU-applied flag so the next finalize gets a fresh
        // 24h window and re-evaluates the admin settings.
        $item->update([
            'status' => 'pending',
            'completed_at' => null,
            'workflow_settings_applied' => false,
        ]);

        // Undo finalizeItem()'s notify_out side effect: it marks the
        // employee terminated_at/status='resigned' when that item is
        // finalized. Restoring the item back to pending must also lift
        // that mark, or the employee is left permanently invisible in the
        // main Employees list (its index hides anyone with terminated_at
        // set) even though they're clearly still active in Workflow.
        // Only revert if terminated_at still matches THIS item's
        // notify_out_date — i.e. it really was this finalize that set it,
        // not an unrelated, legitimate termination recorded some other way
        // (e.g. the direct "Terminate Employee" form). Status is only
        // reset if nothing since has moved it off 'resigned', so a later
        // legitimate status change (e.g. a new renewal starting) isn't
        // clobbered.
        $slug = $item->order->workType->slug ?? null;
        if ($slug === 'notify_out' && $item->employee && $item->notify_out_date
            && $item->employee->terminated_at
            && $item->employee->terminated_at->equalTo($item->notify_out_date)) {
            $item->employee->update([
                'terminated_at' => null,
                'termination_reason' => null,
                'status' => $item->employee->status === 'resigned' ? 'active' : $item->employee->status,
            ]);
        }

        // Recalculate Stats
        $orderStats = $this->calculateOrderStats($item->order);

        return response()->json(['success' => true, 'order_stats' => $orderStats]);
    }

    /**
     * ส่ง ProductionOrder ทั้งใบกลับไป Pre-Production (เปลี่ยน status: active → pre_production)
     * ใช้กับ MOU demand card ที่ต้องการแก้ไขก่อนส่งใหม่
     */
    public function sendOrderBackToPreProduction(Request $request, ProductionOrder $order)
    {
        if ($order->status === 'pre_production') {
            return response()->json(['success' => false, 'message' => 'Order is already in Pre-Production stage.'], 400);
        }

        if ($order->status === 'cancelled') {
            return response()->json(['success' => false, 'message' => 'Cannot send a cancelled order back.'], 400);
        }

        try {
            \DB::transaction(function () use ($order) {
                $order->status = 'pre_production';
                $order->save();
            });

            return response()->json(['success' => true, 'message' => 'Order returned to Pre-Production successfully.']);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => 'Error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * "เสร็จสิ้นงานนี้" — finish the WHOLE employer card at once, for
     * multi-card (allow_multiple_orders) tabs like MOU Import, where each
     * card is its own one-off job/case rather than an ongoing shared bucket
     * (see WorkType's docblock). Cascades the exact same per-item finalize
     * logic finalizeItem() itself uses (via finalizeOneItem()) to every
     * still-pending item in the card, using the SAME completed_at moment as
     * the order's own — so every item's own pre-existing 24h Undo countdown
     * (_item_card.blade.php) starts ticking in sync with the card's,
     * without that Blade/JS needing to change at all. Only reachable for
     * allow_multiple_orders tabs — every other tab keeps finishing
     * per-employee exactly as before (see _item_card.blade.php's
     * @unless(...) hiding the per-item Finish button only for these tabs).
     */
    public function finalizeOrder(Request $request, ProductionOrder $order)
    {
        $order->loadMissing('workType');
        abort_unless($order->workType && $order->workType->allow_multiple_orders, 403, 'This action is only available for tabs that allow multiple cards per employer.');

        if ($order->status === 'completed') {
            return response()->json(['success' => false, 'message' => 'Job is already completed.'], 400);
        }
        if ($order->status === 'cancelled') {
            return response()->json(['success' => false, 'message' => 'Cannot finish a cancelled job.'], 400);
        }

        $slug = $order->workType->slug ?? '';

        DB::transaction(function () use ($order, $slug) {
            $order->update(['status' => 'completed', 'completed_at' => now()]);

            $items = $order->items()->where('status', 'pending')->with('employee')->get();
            foreach ($items as $item) {
                try {
                    $this->finalizeOneItem($item, $slug);
                } catch (\Throwable $e) {
                    // A notify_out-only guard (missing notify_out_date) can
                    // never actually fire here — notify_out tabs never have
                    // allow_multiple_orders=true — but stay defensive: skip
                    // rather than abort finishing the whole card over one
                    // unexpectedly-invalid item.
                    continue;
                }
            }
        });

        $orderStats = $this->calculateOrderStats($order->fresh());

        return response()->json(['success' => true, 'order_stats' => $orderStats]);
    }

    /**
     * "Undo" the whole-card finish, within the same 24h window
     * finalizeOrder() started — mirrors restoreItem()'s per-item Undo.
     * Since a multi-card tab's items are never finalized individually (the
     * per-item Finish button is hidden for these tabs — see
     * _item_card.blade.php), any item still 'completed' in this order can
     * only have gotten there via finalizeOrder()'s own cascade, so it's
     * safe to restore ALL of them back to pending here unconditionally.
     */
    public function restoreOrder(Request $request, ProductionOrder $order)
    {
        $order->loadMissing('workType');
        abort_unless($order->workType && $order->workType->allow_multiple_orders, 403, 'This action is only available for tabs that allow multiple cards per employer.');

        if ($order->status !== 'completed' || !$order->completed_at) {
            return response()->json(['success' => false, 'message' => 'Job is not in a completed state.'], 400);
        }
        if ($order->completed_at->copy()->addHours(24)->isPast()) {
            return response()->json(['success' => false, 'message' => 'The 24-hour undo window has expired.'], 400);
        }

        DB::transaction(function () use ($order) {
            $order->update(['status' => 'active', 'completed_at' => null]);

            foreach ($order->items()->where('status', 'completed')->get() as $item) {
                $item->update([
                    'status' => 'pending',
                    'completed_at' => null,
                    'workflow_settings_applied' => false,
                ]);
            }
        });

        $orderStats = $this->calculateOrderStats($order->fresh());

        return response()->json(['success' => true, 'order_stats' => $orderStats]);
    }

    /**
     * "ยกเลิก" the whole employer card — a plain status flip, exactly like
     * cancelItem() at the item level (no cascade to the items inside; they
     * keep whatever state they were already in). index()'s existing sort
     * already sinks 'cancelled' orders to the bottom of the list, so no
     * further view changes are needed for this to take effect.
     */
    public function cancelOrder(Request $request, ProductionOrder $order)
    {
        $order->loadMissing('workType');
        abort_unless($order->workType && $order->workType->allow_multiple_orders, 403, 'This action is only available for tabs that allow multiple cards per employer.');

        $order->update(['status' => 'cancelled']);

        $orderStats = $this->calculateOrderStats($order->fresh());

        return response()->json(['success' => true, 'order_stats' => $orderStats]);
    }

    /**
     * "ลบ" the whole employer card — soft-delete, mirroring destroyItem()'s
     * per-item behavior applied to every item inside first (including its
     * "delete the employee too if they only existed for this onboarding"
     * rule), since the DB's own FK cascade on production_items only fires
     * on a real SQL DELETE, never on Eloquent's soft delete — so without
     * this loop, soft-deleting the order alone would silently leave its
     * items behind, still fully intact and undeleted.
     */
    public function destroyOrder(Request $request, ProductionOrder $order)
    {
        $order->loadMissing('workType');
        abort_unless($order->workType && $order->workType->allow_multiple_orders, 403, 'This action is only available for tabs that allow multiple cards per employer.');

        DB::transaction(function () use ($order) {
            $items = $order->items()->with('employee')->get();
            foreach ($items as $item) {
                $employee = $item->employee;
                $item->delete();
                if ($employee && $employee->status === 'onboarding') {
                    $employee->delete();
                }
            }

            $order->delete();
        });

        return response()->json(['success' => true, 'message' => 'Job card deleted.']);
    }

    /**
     * Send an item back to Pre-Production (Preparation).
     */
    public function sendBackToPreProduction(Request $request, $itemId)
    {
        $item = ProductionItem::with(['order', 'employee'])->findOrFail($itemId);
        $currentOrder = $item->order;

        if ($currentOrder->status === 'pre_production') {
            return response()->json(['success' => false, 'message' => 'Item is already in Pre-Production.'], 400);
        }

        // Check if employee is already in Pre-Production for this process
        $hasDuplicate = ProductionItem::where('employee_id', $item->employee_id)
            ->whereHas('order', function($q) use ($currentOrder) {
                $q->where('work_type_id', $currentOrder->work_type_id)
                  ->where('status', 'pre_production');
            })
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->exists();

        if ($hasDuplicate) {
             return response()->json([
                 'success' => false,
                 'message' => 'This employee is already in Pre-Production for this process.'
             ], 400);
        }

        DB::beginTransaction();
        try {
            // Find a Pre-Production Order for this Employer + WorkType
            $preProdOrder = ProductionOrder::where('employer_id', $currentOrder->employer_id)
                                ->where('work_type_id', $currentOrder->work_type_id)
                                ->where('status', 'pre_production')
                                ->latest()
                                ->first();

            if (!$preProdOrder) {
                // Create new Pre-Production Order
                $workTypeName = $currentOrder->workType->name ?? 'Job';
                $employerName = $currentOrder->employer->employerNameTh ?? 'Unknown';

                $preProdOrder = ProductionOrder::create([
                    'employer_id' => $currentOrder->employer_id,
                    'work_type_id' => $currentOrder->work_type_id,
                    'type' => $currentOrder->type,
                    'project_name' => "$workTypeName - $employerName (Prep)",
                    'description' => $currentOrder->description,
                    'status' => 'pre_production',
                    'created_by' => auth()->id(),
                ]);
            }

            // Move Item
            $item->update([
                'production_order_id' => $preProdOrder->id,
                'status' => 'pending',
                'appointment_date' => null,
                'appointment_location' => null,
                'appointment_completed_at' => null,
            ]);

            // Clear Completed Steps (Workflow steps do not map to Preparation steps 1:1)
            $item->completedWorkTypeSteps()->detach();

            DB::commit();

            // Calculate Stats for the OLD order (Workflow) to update UI
            $orderStats = $this->calculateOrderStats($currentOrder);

            return response()->json(['success' => true, 'order_stats' => $orderStats]);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }

    /**
     * Soft Delete an Item.
     */
    public function destroyItem(Request $request, $itemId)
    {
        $item = ProductionItem::with(['employee', 'order'])->visibleToUser()->findOrFail($itemId);
        $order = $item->order; // Capture order before delete

        // Capture employee before deleting the item
        $employee = $item->employee;

        $item->delete();

        // Check if employee should also be deleted
        // Logic: If employee was created specifically for this workflow (status 'onboarding')
        if ($employee && $employee->status === 'onboarding') {
            $employee->delete();
        }

        // Recalculate Stats
        $orderStats = $this->calculateOrderStats($order);

        return response()->json(['success' => true, 'order_stats' => $orderStats]);
    }

    private function seedDefaultWorkTypes()
    {
        $types = [
            [
                'name' => 'แจ้งเข้า / เปลี่ยนนายจ้าง',
                'slug' => 'notify_in',
                'is_system' => true,
                'order' => 1,
                'steps' => ['รับเอกสาร', 'ยื่นเรื่อง', 'รออนุมัติ', 'รับเล่มคืน', 'แจ้งผล']
            ],
            [
                'name' => 'แจ้งออก',
                'slug' => 'notify_out',
                'is_system' => true,
                'order' => 2,
                'steps' => ['รับเอกสาร', 'แจ้งออกระบบ', 'คืนนายจ้าง']
            ],
            [
                'name' => 'MOU นำเข้า',
                'slug' => 'mou_import',
                'is_system' => true,
                'order' => 3,
                // Only this system tab allows multiple cards per employer AND
                // shows the MOU nationality/gender-count/import-type fields —
                // mirrors the data migration that sets these same 2 columns
                // for installs that already had this row before it existed.
                'allow_multiple_orders' => true,
                'show_mou_fields' => true,
                'steps' => ['Name List', 'Calling Visa', 'Stamp Visa', 'Work Permit', 'Card']
            ],
            [
                'name' => 'ต่ออายุ MOU',
                'slug' => 'mou_renewal',
                'is_system' => true,
                'order' => 4,
                'steps' => ['ยื่นเอกสาร', 'รอผล', 'รับเล่ม']
            ],
            [
                // Tab 5 — see the add_notify_in_report_work_type migration.
                'name' => 'แจ้งเข้า บต.52 / บต.55 / บต.56',
                'slug' => WorkType::SLUG_NOTIFY_IN_REPORT,
                'is_system' => true,
                'allow_multiple_orders' => true,
                'order' => 5,
                'steps' => []
            ]
        ];

        foreach ($types as $typeData) {
            $steps = $typeData['steps'];
            unset($typeData['steps']);

            $workType = WorkType::create($typeData);

            foreach ($steps as $index => $stepName) {
                WorkTypeStep::create([
                    'work_type_id' => $workType->id,
                    'name' => $stepName,
                    'order' => $index + 1
                ]);
            }
        }
    }

    public function show($id)
    {
        $order = ProductionOrder::with('workType')->findOrFail($id);
        // The order's WorkType tab may since have been soft-deleted by a Super
        // Admin (see WorkTypeController::destroy()) — the order/employee data
        // itself is untouched, but there's no tab left to deep-link into, so
        // fall back to the default Workflow view instead of crashing.
        if (!$order->workType) {
            return redirect()->route('workflow.index')->with('warning', __('This job\'s tab has been removed. The job itself is unaffected.'));
        }
        return redirect()->route('workflow.index', ['tab' => $order->workType->slug]);
    }

    // --- Step Configuration Methods ---

    public function storeStep(Request $request)
    {
        $request->validate([
            'work_type_id' => 'required|exists:work_types,id',
            'name' => 'required|string|max:255',
        ]);

        $maxOrder = WorkTypeStep::where('work_type_id', $request->work_type_id)->max('order') ?? 0;

        $step = WorkTypeStep::create([
            'work_type_id' => $request->work_type_id,
            'name' => $request->name,
            'order' => $maxOrder + 1
        ]);

        return response()->json(['success' => true, 'step' => ['id' => $step->id, 'name' => $step->name, 'order' => $step->order]]);
    }

    public function updateStep(Request $request, $id)
    {
        $request->validate(['name' => 'required|string|max:255']);
        WorkTypeStep::findOrFail($id)->update(['name' => $request->name]);
        return response()->json(['success' => true]);
    }

    public function destroyStep($id)
    {
        WorkTypeStep::findOrFail($id)->delete();
        return response()->json(['success' => true]);
    }

    public function reorderSteps(Request $request)
    {
        $request->validate(['order' => 'required|array']);

        foreach ($request->order as $index => $id) {
            WorkTypeStep::where('id', $id)->update(['order' => $index + 1]);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Get HTML for a single Item Card (for AJAX refresh).
     */
    public function getItemHtml($itemId)
    {
        // Load filtered workflowSteps
        $item = ProductionItem::with(['employee', 'order.employer', 'order.workType', 'completedWorkTypeSteps'])
            ->visibleToUser()
            ->findOrFail($itemId);

        $order = $item->order;

        if ($order->status === 'pre_production') {
            $steps = $order->workType->preparationSteps ?? collect();
        } else {
            $steps = $order->workType->workflowSteps ?? collect();
        }

        // Render just the card partial
        \App\Support\ChangeEmployerLinks::flush();
        $html = view('workflow.partials._item_card', compact('item', 'steps', 'order'))->render();

        return response()->json(['html' => $html]);
    }

    /**
     * Fetch Trashed Items (Soft Deleted)
     */
    public function fetchTrash(Request $request)
    {
        $isPreProduction = $request->boolean('is_pre_production');

        $query = ProductionItem::onlyTrashed()
            ->visibleToUser()
            ->with(['order' => fn($q) => $q->withTrashed(), 'order.employer' => fn($q) => $q->withTrashed(), 'employee' => fn($q) => $q->withTrashed()])
            ->whereHas('order', function($q) use ($isPreProduction) {
                // We must use withTrashed() for the whereHas query if the order itself is deleted
                $q->withTrashed();
                if ($isPreProduction) {
                    $q->where('status', 'pre_production');
                } else {
                    $q->where('status', '!=', 'pre_production');
                }
            })
            ->latest('deleted_at');

        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->whereHas('employee', function($e) use ($search) {
                    $e->withTrashed()
                      ->where('employeeNameTh', 'like', "%{$search}%")
                      ->orWhere('employeeNameEn', 'like', "%{$search}%")
                      ->orWhere('name_suffix', 'like', "%{$search}%")
                      ->orWhere('employeePassport', 'like', "%{$search}%")
                      ->orWhere('employeeWorkPermit', 'like', "%{$search}%")
                      ->orWhere('employee_id_number', 'like', "%{$search}%")
                      ->orWhere('name_list_number', 'like', "%{$search}%")
                      ->orWhere('pinkCardNo', 'like', "%{$search}%")
                      ->orWhere('request_number', 'like', "%{$search}%")
                      ->orWhere('employer_employee_id', 'like', "%{$search}%");
                })
                ->orWhereHas('order', function($o) use ($search) {
                    $o->withTrashed()
                      ->where('project_name', 'like', "%{$search}%")
                      ->orWhereHas('employer', function($emp) use ($search) {
                          $emp->withTrashed()->where('employerNameTh', 'like', "%{$search}%");
                      });
                });
            });
        }

        $items = $query->paginate(10);

        // Get Retention Setting
        $retentionSetting = SystemSetting::where('key', 'trash_retention_days')->first();
        $retentionDays = $retentionSetting ? $retentionSetting->value : '30'; // Default 30

        return view('workflow.partials.trash_list', compact('items', 'retentionDays'));
    }

    /**
     * Restore Trashed Item
     */
    public function restoreTrash(Request $request, $id)
    {
        // Permission check
        // Assuming 'edit-employees' or 'manage-own-workflow' is appropriate
        if (!auth()->user()->can('edit-employees') && !auth()->user()->can('manage-own-workflow')) {
            abort(403);
        }

        $item = ProductionItem::onlyTrashed()->visibleToUser()->with(['employee' => fn($q) => $q->withTrashed(), 'order' => fn($q) => $q->withTrashed()])->findOrFail($id);

        $item->restore();

        if ($item->employee && $item->employee->trashed()) {
            $item->employee->restore();
        }

        if ($item->order && $item->order->trashed()) {
            $item->order->restore();
        }

        return response()->json(['success' => true]);
    }

    /**
     * Permanently Delete Item (Force Delete)
     */
    public function forceDeleteTrash(Request $request, $id)
    {
        if (!auth()->user()->can('edit-employees') && !auth()->user()->can('manage-own-workflow')) {
            abort(403);
        }

        $item = ProductionItem::onlyTrashed()->visibleToUser()->findOrFail($id);
        $item->forceDelete();

        return response()->json(['success' => true]);
    }

    /**
     * Update Trash Retention Settings
     */
    public function updateTrashSettings(Request $request)
    {
        if (!auth()->user()->can('manage-own-workflow')) { // Or admin check
             abort(403);
        }

        $request->validate([
            'retention_days' => 'required|string', // 'forever' or numeric
        ]);

        SystemSetting::updateOrCreate(
            ['key' => 'trash_retention_days'],
            ['value' => $request->retention_days, 'group' => 'workflow']
        );

        return response()->json(['success' => true]);
    }

    /**
     * Toggle Operator Assignment for a Production Item.
     */
    public function toggleOperator(Request $request, $itemId)
    {
        $item = ProductionItem::findOrFail($itemId);

        // Explicit assignment from the shared operator picker
        // (partials/_operator_picker): a user, a typed outside name, or none —
        // same rules as Registration / Renewal Resolution.
        if ($request->has('operator_id') || $request->has('custom_operator_name')) {
            $userId = $request->input('operator_id');
            $customOperatorName = trim((string) $request->input('custom_operator_name', ''));

            if ($customOperatorName !== '') {
                $item->update(['operator_id' => null, 'custom_operator_name' => mb_substr($customOperatorName, 0, 255)]);
                $message = 'Operator assigned to external: ' . $customOperatorName;
            } elseif (empty($userId)) {
                $item->update(['operator_id' => null, 'custom_operator_name' => null]);
                $message = 'Operator unassigned.';
            } else {
                $user = User::find($userId);
                if ($user) {
                    $item->update(['operator_id' => $user->id, 'custom_operator_name' => null]);
                    $message = 'Operator assigned to ' . $user->name;
                } else {
                     return response()->json(['success' => false, 'message' => 'User not found'], 404);
                }
            }
        } else {
            // Legacy Toggle Behavior
            $userId = auth()->id();
            if ($item->operator_id === $userId && empty($item->custom_operator_name)) {
                $item->update(['operator_id' => null, 'custom_operator_name' => null]);
                $message = 'Operator unassigned.';
            } else {
                $item->update(['operator_id' => $userId, 'custom_operator_name' => null]);
                $message = 'Operator assigned to ' . auth()->user()->name;
            }
        }

        $item->load('operator');

        return response()->json([
            'success' => true,
            'message' => $message,
            'operator' => [
                'id' => $item->operator_id,
                'name' => $item->operator?->name,
                'custom' => $item->custom_operator_name,
                'is_me' => $item->operator_id === auth()->id(),
            ],
        ]);
    }

    /**
     * Fetch Employees for a specific Order (Lazy Load)
     */
    public function fetchEmployees(Request $request, $orderId)
    {
        $order = ProductionOrder::with('workType')->findOrFail($orderId);
        $activeTab = $order->workType;

        $query = ProductionItem::with(['employee', 'completedWorkTypeSteps'])
            ->where('production_order_id', $orderId);

        // We fetch all items including cancelled ones, and use CSS classes (e.g. .status-cancelled)
        // to hide them on the frontend unless toggled.

        // Status/Step Filter
        if ($request->has('filter') && $request->filter) {
            $filter = $request->filter;
            if ($filter === 'not_started') {
                $query->where('status', 'pending')
                      ->whereDoesntHave('completedWorkTypeSteps', function($q) {
                          $q->where('order', 1);
                      });
            } elseif ($filter === 'cancelled') {
                $query->where('status', 'cancelled');
            } elseif ($filter === 'completed') {
                $query->where('status', 'completed');
            } elseif (is_numeric($filter)) {
                $query->whereHas('completedWorkTypeSteps', function($s) use ($filter) {
                    $s->where('work_type_steps.id', $filter);
                });
            }
        }

        // Search Filter
        // Two-stage search (box 1 + box 2): see fetchOrderItems().
        \App\Services\TwoStageSearch::applyInsideEmployer($query, ProductionOrder::whereKey($orderId)->value('employer_id'), $request, 'employee',
            fn ($q, $term) => $q->where('request_number', 'like', "%{$term}%"));

        // Operator Filter
        if ($request->has('operator_filter') && $request->operator_filter) {
            $query->where('operator_id', $request->operator_filter);
        }

        // Team filter (the "flaps" hanging off the order card) —
        // multi-select OR: show items in ANY of the selected teams.
        // group_name is a plain column on this same table, unlike
        // Registration/Renewal's separate employee_team_assignments table.
        if ($request->has('team_filter') && is_array($request->team_filter) && count($request->team_filter)) {
            $query->whereIn('group_name', $request->team_filter);
        }

        $items = $query->get();

        // Setup financial status locally
        $empIds = $items->pluck('employee_id')->filter()->unique();

        // Determine shared groups
        $sharedGroups = $order->financialGroups;
        if ($order->work_type_id !== null) {
            $sharedGroups = \App\Models\ProductionFinancialGroup::where('employer_id', $order->employer_id)
                ->where('work_type_id', $order->work_type_id)
                ->with(['transactions.items', 'transactions.payments', 'advanceItems'])
                ->get();
            if ($sharedGroups->isEmpty()) {
                $sharedGroups = $order->financialGroups;
            }
        }
        $order->setRelation('financialGroups', $sharedGroups);

        // Workflow ใช้ FinancialGroup แบบ shared ผ่าน employer+work_type ซึ่ง groups เหล่านั้นมัก
        // ผูกกับ Pre-Prod's order (production_order_id ต่างจาก Workflow's order)
        // tier['item_ids'] จึงเก็บ ProductionItem.id ของ Pre-Prod's items ไม่ใช่ของ Workflow
        // → load items ของทุก order ที่เกี่ยวข้อง เพื่อให้ FinancialStatusService map empId ↔ item.id ได้ครบ
        $relevantOrderIds = $sharedGroups->pluck('production_order_id')->filter()->push($order->id)->unique();
        $mergedItems = \App\Models\ProductionItem::whereIn('production_order_id', $relevantOrderIds)
            ->whereIn('employee_id', $empIds)
            ->with('employee')
            ->get();
        $order->setRelation('items', $mergedItems);

        $employeeFinancialStatus = \App\Services\FinancialStatusService::calculateStatusForEmployees($order, $empIds);

        foreach ($items as $item) {
            if ($item->employee) {
                $item->employee->financialStatus = $employeeFinancialStatus[$item->employee->id] ?? null;
            }
        }

        $steps = $activeTab ? $activeTab->workflowSteps : collect();
        $users = User::orderBy('name')->get(['id', 'name']);

        // Since items are `ProductionItem` models but the expected blade uses `$employees`, we map them.
        $employees = $items->map(function ($item) {
            $employee = $item->employee;
            if ($employee) {
                $employee->production_item = $item;
            }
            return $employee;
        })->filter();

        if (view()->exists('workflow._employee_list_content')) {
            return view('workflow._employee_list_content', [
                'employees' => $employees,
                'employer' => $order->employer,
                'steps' => $steps,
                'order' => $order,
                'users' => $users,
                'activeTab' => $activeTab
            ]);
        }

        // Fallback to the production registration view since they share the same base employee card partial
        return view('production.registration._employee_list_content', [
            'employees' => $employees,
            'employer' => $order->employer,
            'steps' => $steps,
            'order' => $order,
            'users' => $users,
            'activeTab' => $activeTab
        ]);
    }

    /**
     * Lightweight JSON list of every employee under this order that is
     * eligible for the "Select All" bulk-selection checkbox — used so
     * "Select All" can pick up every eligible employee even if the card was
     * never expanded, without the heavy financial-status computation or
     * HTML rendering that fetchEmployees() does for the full card view.
     */
    public function selectAllOrderEmployeeIds(Request $request, $orderId)
    {
        $order = ProductionOrder::findOrFail($orderId);

        $query = ProductionItem::where('production_order_id', $orderId)
            ->where('status', 'pending')
            ->whereHas('employee', function ($q) {
                $q->whereNull('terminated_at');
            });

        if ($request->has('filter') && $request->filter) {
            $filter = $request->filter;
            if ($filter === 'not_started') {
                $query->whereDoesntHave('completedWorkTypeSteps', function ($q) {
                    $q->where('order', 1);
                });
            } elseif (is_numeric($filter)) {
                $query->whereHas('completedWorkTypeSteps', function ($s) use ($filter) {
                    $s->where('work_type_steps.id', $filter);
                });
            }
            // 'cancelled' / 'completed' filters naturally yield nothing here
            // since this query is always scoped to status = 'pending'.
        }

        // Two-stage search (box 1 + box 2): see fetchOrderItems().
        \App\Services\TwoStageSearch::applyInsideEmployer($query, ProductionOrder::whereKey($orderId)->value('employer_id'), $request, 'employee',
            fn ($q, $term) => $q->where('request_number', 'like', "%{$term}%"));

        if ($request->has('operator_filter') && $request->operator_filter) {
            $query->where('operator_id', $request->operator_filter);
        }

        // Team filter flaps: "select all" takes only the teams being shown
        // (same rule as the card's list) — before, it took everyone on the
        // card while a team was filtered (2026-11-03).
        if ($request->has('team_filter') && is_array($request->team_filter) && count($request->team_filter)) {
            $query->whereIn('group_name', $request->team_filter);
        }

        $items = $query->with(['employee:id,employer_id,employeeNameTh,employeeNameEn,employeeTitleTh,employeeTitleEn,employeeNationality,employeePhoto,insurance_type,employeePassport'])
            ->get(['id', 'employee_id']);

        $employerName = $order->employer->employerNameTh ?? $order->employer->employerNameEn ?? 'N/A';

        $result = $items->filter(fn($item) => $item->employee)->map(function ($item) use ($employerName) {
            $emp = $item->employee;
            return [
                'id' => $emp->id,
                'employer_id' => $emp->employer_id,
                'name_th' => $emp->employeeNameTh,
                'name_en' => $emp->employeeNameEn,
                'title_th' => $emp->employeeTitleTh,
                'title_en' => $emp->employeeTitleEn,
                'nationality' => $emp->employeeNationality,
                'photo' => $emp->employeePhoto ? \Illuminate\Support\Facades\Storage::disk('public')->url($emp->employeePhoto) : '',
                'employer_name' => $employerName,
                'insurance_type' => $emp->insurance_type,
                'passport' => $emp->employeePassport,
                'production_item_id' => $item->id,
                'locked_completed' => false,
            ];
        })->values();

        return response()->json(['success' => true, 'items' => $result]);
    }

    /**
     * Calculate Stats per Order via AJAX
     */
    public function batchStats(Request $request)
    {
        $request->validate([
            'order_ids' => 'required|array',
            'order_ids.*' => 'exists:production_orders,id',
            'search' => 'nullable|string',
            'filter' => 'nullable|string',
            'operator_filter' => 'nullable|integer'
        ]);

        $orderIds = $request->input('order_ids');
        $search = $request->input('search');
        $filter = $request->input('filter');
        $operatorFilter = $request->input('operator_filter');

        $orders = ProductionOrder::whereIn('id', $orderIds)->with('workType.workflowSteps')->get();
        $results = [];

        foreach ($orders as $order) {
            $query = ProductionItem::with(['completedWorkTypeSteps' => function($q) {
                $q->orderByDesc('order');
            }])->where('production_order_id', $order->id)->shownOnCard();

            // Apply Search Filter Logic for items
            if ($search) {
                $cleanedSearch = str_replace(' ', '', $search);
                $query->where(function($q) use ($search, $cleanedSearch) {
                    $q->where('request_number', 'like', "%{$search}%")
                      ->orWhereHas('employee', function($emp) use ($search, $cleanedSearch) {
                          $emp->where('employeeNameTh', 'like', "%{$search}%")
                              ->orWhere('employeeNameEn', 'like', "%{$search}%")
                              ->orWhere('name_suffix', 'like', "%{$search}%")
                              ->orWhere('employeePassport', 'like', "%{$search}%")
                              ->orWhere('employeeWorkPermit', 'like', "%{$search}%")
                              ->orWhere('employee_id_number', 'like', "%{$search}%")
                              ->orWhere('name_list_number', 'like', "%{$search}%")
                              ->orWhere('pinkCardNo', 'like', "%{$search}%")
                              ->orWhere('request_number', 'like', "%{$search}%")
                              ->orWhere('employer_employee_id', 'like', "%{$search}%")
                              ->orWhereRaw("REPLACE(employeeNameTh, ' ', '') LIKE ?", ["%{$cleanedSearch}%"])
                              ->orWhereRaw("REPLACE(employeeNameEn, ' ', '') LIKE ?", ["%{$cleanedSearch}%"]);
                      });
                });
            }

            if ($operatorFilter) {
                $query->where('operator_id', $operatorFilter);
            }

            $items = $query->get();

            $total = 0;

            $notStarted = 0;
            $cancelled = 0;
            $completed = 0;
            $stepStats = [];

            $steps = $order->workType ? $order->workType->workflowSteps : collect();
            $stepOneId = $steps->sortBy('order')->first()?->id;

            foreach ($steps as $step) {
                $stepStats[$step->id] = 0;
            }

            $graceCutoff = now()->subHours(24);

            foreach ($items as $item) {
                if ($item->status === 'cancelled') {
                    $cancelled++;
                    continue;
                }

                $total++;

                if ($item->status === 'completed') {
                    $completed++;
                }

                if ($item->status === 'pending' && $stepOneId && !$item->completedWorkTypeSteps->contains('id', $stepOneId)) {
                    $notStarted++;
                }

                // Per-order step badge — 24h grace matches the global stats:
                // completed items whose 24h countdown finished no longer
                // count toward the per-order badge either.
                $completedAt = $item->completed_at;
                $countTowardsSteps = !($item->status === 'completed'
                    && (! $completedAt || $completedAt->lt($graceCutoff))); // no finish date = already in the history popup (2026-12-08)

                if ($countTowardsSteps) {
                    $highestStep = $item->completedWorkTypeSteps->first(); // Ordered by desc
                    if ($highestStep && isset($stepStats[$highestStep->id])) {
                        $stepStats[$highestStep->id]++;
                    }
                }
            }

            $results[$order->id] = [
                'total' => $total,
                'not_started' => $notStarted,
                'cancelled' => $cancelled,
                'completed' => $completed,
                'step_stats' => $stepStats,
                'active_items_count' => $total
            ];
        }

        return response()->json([
            'success' => true,
            'stats' => $results
        ]);
    }

    /**
     * "แจ้งเข้า / เปลี่ยนนายจ้าง": an employee who was notified out (terminated_at
     * set) and is now put on a notify_in card is moved to that card's employer
     * right away. Moved out of store() unchanged so the Workflow "send to
     * another tab" receive (WorkflowHandoffController) applies the same rule.
     */
    public static function rejoinNotifiedOutEmployee($empId, ProductionOrder $order): void
    {
        $emp = Employee::find($empId);
        // Also when the employee is not notified out YET but is being notified out:
        // an open "แจ้งออก" job at another employer. The employee record moves now
        // (so the Employees menu finds them under the new employer); that notify-out
        // job stays on its card until someone finishes it (it no longer marks them
        // resigned once they have moved — finalizeOneItem()) (2026-11-19).
        $beingNotifiedOut = $emp && ! $emp->terminated_at
            && (int) $emp->employer_id !== (int) $order->employer_id
            && self::openChangeEmployerJob($emp->id, 'notify_out', $order->employer_id);
        if ($emp && ($emp->terminated_at || $beingNotifiedOut)) {
            $oldEmployerId = $emp->employer_id;
            $oldEmployerName = optional($emp->employer)->getRawOriginal('employerNameTh') ?? 'N/A';
            $newEmployerName = optional($order->employer)->getRawOriginal('employerNameTh') ?? 'N/A';

            $emp->update([
                'employer_id' => $order->employer_id,
                'terminated_at' => null,
                'termination_reason' => null,
                // Keep a Registration / Renewal Resolution status (registration_pending,
                // renewal_pending, …) — resetting it to 'active' dropped the employee out
                // of those menus instead of moving their card to the new employer
                // (2026-11-15). Only a "resigned" (or empty) status becomes active.
                'status' => in_array($emp->status, [null, '', 'resigned'], true) ? 'active' : $emp->status,
            ]);

            ActivityLogHelper::logAction('transfer', 'ย้ายลูกจ้าง ' . $emp->getRawOriginal('employeeNameEn') . ' จาก ' . $oldEmployerName . ' ไป ' . $newEmployerName . ' (แจ้งเข้า/เปลี่ยนนายจ้างใน Workflow)', Employee::class, $emp->id, [
                'old_employer_id' => $oldEmployerId,
                'old_employer_name' => $oldEmployerName,
                'new_employer_id' => $order->employer_id,
                'new_employer_name' => $newEmployerName,
            ]);
        }
    }

    /**
     * The employee's open (not finished / cancelled) job of this kind on a
     * card that is not cancelled — Workflow or Pre-Production — optionally
     * only on cards of employers other than $notEmployerId. Latest first.
     */
    public static function openChangeEmployerJob($empId, string $slug, $notEmployerId = null): ?ProductionItem
    {
        return ProductionItem::query()
            ->where('employee_id', $empId)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereHas('order', function ($o) use ($slug, $notEmployerId) {
                $o->withoutGlobalScope('employerTenancy')
                  ->where('status', '!=', 'cancelled')
                  ->whereHas('workType', fn ($w) => $w->where('slug', $slug));
                if ($notEmployerId) {
                    $o->where('employer_id', '!=', $notEmployerId);
                }
            })
            ->with(['order' => fn ($o) => $o->withoutGlobalScope('employerTenancy')->with('employer')])
            ->latest('id')
            ->first();
    }

    /**
     * The "แจ้งเข้า / เปลี่ยนนายจ้าง" job an employee who is notified out should
     * already have been moved to, but wasn't (2026-11-30) — null when there is none,
     * or when it isn't clear-cut. The rule: an employee on the Employment History
     * list (notified out) who is on a change-employer card of another employer
     * belongs to that employer. Cases that slipped through before: put on the new
     * card while still working at the old employer, then the old employer's
     * notify-out finished AFTER the new job was finished (only open jobs were
     * checked), or the 24-hour mover never ran / only looks back 7 days.
     *
     * Clear-cut means all of:
     *   - the employee is notified out (terminated_at set)
     *   - their LATEST change-employer job (not cancelled, card not cancelled) is
     *     on a card of another employer
     *   - that job hasn't already moved them (finished jobs: not yet processed by
     *     the 24-hour mover)
     *   - their employer hasn't changed since they were put on that card (Activity
     *     Log) — so nobody who has since moved on is ever sent back.
     */
    public static function pendingChangeEmployerMove(Employee $emp): ?ProductionItem
    {
        if (! $emp->terminated_at) {
            return null;
        }
        $item = ProductionItem::query()
            ->where('employee_id', $emp->id)
            ->where('status', '!=', 'cancelled')
            ->whereHas('order', fn ($o) => $o->withoutGlobalScope('employerTenancy')
                ->where('status', '!=', 'cancelled')
                ->whereHas('workType', fn ($w) => $w->where('slug', 'notify_in')))
            ->with(['order' => fn ($o) => $o->withoutGlobalScope('employerTenancy')->with('employer')])
            ->latest('id')
            ->first();
        if (! $item || ! $item->order || (int) $item->order->employer_id === (int) $emp->employer_id) {
            return null;
        }
        if ($item->status === 'completed' && $item->is_transfer_processed) {
            return null;
        }
        $employerChangedSince = \App\Models\ActivityLog::query()
            ->where('subject_type', Employee::class)
            ->where('subject_id', $emp->id)
            ->where('created_at', '>=', $item->created_at)
            ->whereIn('action', ['update', 'transfer'])
            ->get(['action', 'properties'])
            ->contains(fn ($log) => $log->action === 'transfer'
                || array_key_exists('employer_id', (array) (($log->properties ?? [])['attributes'] ?? [])));

        return $employerChangedSince ? null : $item;
    }

    /**
     * Move the employee now if pendingChangeEmployerMove() finds the job. A finished
     * job is then marked processed, so the 24-hour mover leaves it alone. Returns the
     * job it moved them to.
     */
    public static function catchUpChangeEmployerMove(Employee $emp, string $why = 'แจ้งเข้า/เปลี่ยนนายจ้างใน Workflow'): ?ProductionItem
    {
        $item = self::pendingChangeEmployerMove($emp);
        if (! $item) {
            return null;
        }
        DB::transaction(function () use ($emp, $item, $why) {
            $oldEmployerId = $emp->employer_id;
            $oldEmployerName = optional($emp->employer)->getRawOriginal('employerNameTh') ?? 'N/A';
            $newEmployerName = optional($item->order->employer)->getRawOriginal('employerNameTh') ?? 'N/A';
            $emp->update([
                'employer_id' => $item->order->employer_id,
                'terminated_at' => null,
                'termination_reason' => null,
                // keep a Registration / Renewal Resolution status (see rejoinNotifiedOutEmployee)
                'status' => in_array($emp->status, [null, '', 'resigned'], true) ? 'active' : $emp->status,
            ]);
            if ($item->status === 'completed') {
                $item->update(['is_transfer_processed' => true]);
            }
            ActivityLogHelper::logAction('transfer', 'ย้ายลูกจ้าง ' . $emp->getRawOriginal('employeeNameEn') . ' จาก ' . $oldEmployerName . ' ไป ' . $newEmployerName . ' (' . $why . ')', Employee::class, $emp->id, [
                'old_employer_id' => $oldEmployerId,
                'old_employer_name' => $oldEmployerName,
                'new_employer_id' => $item->order->employer_id,
                'new_employer_name' => $newEmployerName,
                'production_item_id' => $item->id,
            ]);
        });

        return $item;
    }
}
