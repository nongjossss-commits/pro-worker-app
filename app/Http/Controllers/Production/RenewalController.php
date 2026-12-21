<?php

namespace App\Http\Controllers\Production;

use App\Http\Controllers\Controller;
use App\Helpers\ActivityLogHelper;
use App\Models\Employee;
use App\Models\EmployeeAppointment;
use App\Models\Employer;
use App\Models\ProductionOrder;
use App\Models\SystemConfig;
use App\Models\RegistrationStep;
use App\Models\User;
use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Traits\AddressFilterTrait;
use App\Traits\HasResolutionTab;

class RenewalController extends Controller
{
    use AddressFilterTrait, HasResolutionTab;

    public function __construct()
    {
        $this->middleware('auth');
        // Matches WorkflowController/ProductionController's role gate —
        // employer/labor-* accounts have no business in this menu; caretaker
        // keeps access for their routine step-tick/employee work.
        $this->middleware('role:admin|super-admin|staff|caretaker');
    }

    /**
     * Display the main dashboard for Renewal Resolution.
     */
    /**
     * Update employer renewal resolution note (inline).
     */
    public function updateResolutionNote(Request $request, $resolutionTab, Employer $employer)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) {
            abort(403);
        }

        $validated = $request->validate([
            'note' => 'nullable|string',
        ]);

        $employer->update(['renewal_resolution_note' => $validated['note']]);

        return response()->json(['success' => true]);
    }

    public function dashboard(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $days = \App\Models\NotificationSetting::where('notification_type', 'renewal_appointment')->first()->days_before_expiry ?? 3;
        $start = \Carbon\Carbon::now()->startOfDay();
        $end = \Carbon\Carbon::now()->addDays($days)->endOfDay();

        $tabId = $this->currentTab->id;
        $query = Employee::query()
            ->where('resolution_tab_id', $tabId)
            ->whereIn('status', ['renewal_pending', 'renewal_completed'])
            ->whereHas('appointments', function ($q) use ($tabId, $start, $end) {
                $q->where('resolution_tab_id', $tabId)
                    ->whereNotNull('appointment_date')
                    ->whereBetween('appointment_date', [$start, $end])
                    ->whereNull('appointment_completed_at');
            })
            ->with(['employer']);

        if (auth()->user()->can('manage-tickets')) {
            $query->withoutGlobalScope('employerTenancy');
        }

        $upcomingAppointments = $query->get();
        $this->applyTabAppointments($upcomingAppointments, $tabId);
        $upcomingAppointments = $upcomingAppointments->sortBy('appointment_date')->values();

        return view('production.renewal.dashboard', array_merge(compact('upcomingAppointments'), $this->getTabViewData('renewal')));
    }

    public function index(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $steps = RegistrationStep::renewal()->where('resolution_tab_id', $this->currentTab->id)->orderBy('order')->get();
        $stepOneId = $steps->sortBy('order')->first()?->id;
        $lastStepId = $steps->sortByDesc('order')->first()?->id;

        // --- 1. Global Stats Query (No Fetching All Models) ---
        $statsQuery = Employee::query()
            ->where('resolution_tab_id', $this->currentTab->id)
            ->whereIn('status', ['renewal_pending', 'renewal_completed', 'renewal_cancelled']);

        if (auth()->user()->can('manage-tickets')) {
            $statsQuery->withoutGlobalScope('employerTenancy');
        }

        // Two-stage filter — box 1 locks one exact employer; applied as a
        // hard filter on top of the existing search logic.
        \App\Services\TwoStageSearch::resolveExactEmployerPick($request);
        $employerFilterId = $request->input('employer_filter_id');
        if ($employerFilterId) {
            $statsQuery->where('employer_id', $employerFilterId);
        }

        foreach (\App\Services\TwoStageSearch::terms($request) as $searchTerm) {
            $this->applySearchToQuery($statsQuery, $searchTerm);
        }
        \App\Services\TwoStageSearch::applyEmployeePicks($statsQuery, $request);

        // Apply operator filter
        if ($request->has('operator_filter') && $request->operator_filter) {
            $opFilter = $request->operator_filter;
            if ($opFilter === 'external') {
                $statsQuery->whereNotNull('custom_operator_name')->where('custom_operator_name', '!=', '');
            } else {
                $statsQuery->where('operator_id', $opFilter);
            }
        }

        // Apply insurance filter
        if ($request->has('insurance_filter') && $request->insurance_filter) {
            if ($request->insurance_filter === 'none') {
                 $statsQuery->where(function($q) {
                     $q->whereNull('insurance_type')->orWhere('insurance_type', '');
                 });
            } else {
                 $statsQuery->where('insurance_type', $request->insurance_filter);
            }
        }

        // Dual-listed employees (Registration-Resolution employees also
        // usable in this tab via EmployeeRenewalLink) — folded into every
        // top-of-page count below so the badges aren't undercounted. Same
        // search/operator/insurance filters as $statsQuery; status-based
        // logic uses the LINK's own status, never the employee's real
        // (registration_*) status.
        $dualTabId = $this->currentTab->id;
        $dualLinkedQuery = Employee::whereNull('terminated_at') // see fetchEmployees()'s matching guard for the full rationale
            ->whereHas('renewalLinks', function ($q) use ($dualTabId) {
                $q->where('resolution_tab_id', $dualTabId);
            })->with(['renewalLinks' => function ($q) use ($dualTabId) {
                $q->where('resolution_tab_id', $dualTabId);
            }, 'registrationSteps']);
        if (auth()->user()->can('manage-tickets')) {
            $dualLinkedQuery->withoutGlobalScope('employerTenancy');
        }
        foreach (\App\Services\TwoStageSearch::terms($request) as $searchTerm) {
            $this->applySearchToQuery($dualLinkedQuery, $searchTerm);
        }
        \App\Services\TwoStageSearch::applyEmployeePicks($dualLinkedQuery, $request);
        if ($request->has('operator_filter') && $request->operator_filter) {
            if ($request->operator_filter === 'external') {
                $dualLinkedQuery->whereNotNull('custom_operator_name')->where('custom_operator_name', '!=', '');
            } else {
                $dualLinkedQuery->where('operator_id', $request->operator_filter);
            }
        }
        if ($request->has('insurance_filter') && $request->insurance_filter) {
            if ($request->insurance_filter === 'none') {
                $dualLinkedQuery->where(function ($q) {
                    $q->whereNull('insurance_type')->orWhere('insurance_type', '');
                });
            } else {
                $dualLinkedQuery->where('insurance_type', $request->insurance_filter);
            }
        }
        $dualLinked = $dualLinkedQuery->get()
            ->filter(fn($e) => $e->renewalLinks->first() !== null)
            ->each(fn($e) => $e->setRelation('activeRenewalLink', $e->renewalLinks->first()));

        // Every $e->appointment_date/appointment_completed_at check below
        // must reflect THIS renewal tab's own appointment, not the
        // employee's real (registration) tab's — dual-listed employees are
        // visible from both places. See applyTabAppointments().
        $this->applyTabAppointments($dualLinked, $dualTabId);

        $dualActiveOnly = $dualLinked->filter(fn($e) => in_array($e->activeRenewalLink->status, ['renewal_pending', 'renewal_completed'], true));
        $dualTotalCancelled = $dualLinked->filter(fn($e) => $e->activeRenewalLink->status === 'renewal_cancelled')->count();
        $dualTotalSaved = $dualLinked->filter(fn($e) => $e->activeRenewalLink->status === 'renewal_completed')->count();
        // "Not started" is its OWN (narrower) population than $dualActiveOnly
        // above (2026-12-04): a completed employee is finished in every step,
        // full stop — never "not started", even without step 1 ticked. Kept
        // separate from $dualActiveOnly, which stays pending+completed for
        // $dualTotalNotScheduled below (an unrelated "appointment not
        // scheduled yet" stat that still applies to completed employees).
        $dualNotStartedOnly = $dualLinked->filter(fn($e) => $e->activeRenewalLink->status === 'renewal_pending');
        $dualNotStarted = $stepOneId ? $dualNotStartedOnly->filter(fn($e) => !$e->registrationSteps->contains('id', $stepOneId))->count() : 0;
        $dualTotalNotScheduled = $dualActiveOnly->filter(fn($e) => is_null($e->appointment_date))->count();
        $dualAppointmentsPending = $dualLinked->filter(fn($e) => !is_null($e->appointment_date) && is_null($e->appointment_completed_at))->count();
        $dualAppointmentsCompleted = $dualLinked->filter(fn($e) => !is_null($e->appointment_date) && !is_null($e->appointment_completed_at))->count();
        $dualEmployerIds = $dualLinked->pluck('employer_id')->unique();

        // Load resolution settings + targets up front so the filter cases
        // below (and the count subqueries / view) can reuse them.
        // Per-tab keys ({key}__tab_{id}) take precedence over legacy global keys.
        $resolutionSettingsRaw = SystemSetting::where('group', 'renewal')->get();
        $resolutionSettings = $this->resolvePerTabSettings($resolutionSettingsRaw, 'renewal', $this->currentTab->id);
        $renewalTargets = [
            'visa' => $resolutionSettings['renewal_auto_visa_expiry'] ?? null,
            'wp'   => $resolutionSettings['renewal_auto_work_permit_expiry'] ?? null,
        ];
        $renewalStatuses = [
            'pending'   => 'renewal_pending',
            'completed' => 'renewal_completed',
            'cancelled' => 'renewal_cancelled',
        ];

        // total_employees must stay the TRUE total (reflecting only
        // search/operator/insurance via $statsQuery, same as every other
        // stat here) — it must NOT also apply the active state/step
        // filter, or it just ends up equal to whichever pill is selected
        // instead of the real total. Folds in the dual-listed contribution
        // computed above (see $dualLinked and friends), same as the other
        // counts below.
        $totalEmployees = (clone $statsQuery)->count() + $dualLinked->count();
        $totalCancelled = (clone $statsQuery)->where('status', 'renewal_cancelled')->count() + $dualTotalCancelled;
        $totalSaved = (clone $statsQuery)->where('status', 'renewal_completed')->count() + $dualTotalSaved;

        $notStartedCount = 0;
        if ($stepOneId) {
            // Completed is never "not started" (2026-12-04) — a renewal_completed
            // employee finished every step, so it no longer matters whether step 1
            // specifically was ever ticked. Matches WorkflowController's rule.
            $notStartedCount = (clone $statsQuery)
                ->where('status', 'renewal_pending')
                ->whereDoesntHave('registrationSteps', function ($q) use ($stepOneId) {
                    $q->where('registration_steps.id', $stepOneId);
                })->count() + $dualNotStarted;
        }

        // Step Stats (Optimized via SQL) — 24h grace rule: drop cancelled
        // outright, drop renewal_completed rows whose finalize is older
        // than 24h so the top-of-page step badges decrement once the
        // countdown ends. Green cards stay in the list by design; only
        // the aggregate counters trim. Same grace rule applied to the
        // dual-listed contribution below, using the LINK's own status/
        // resolution_completed_at.
        $stepStatsQuery = (clone $statsQuery)
            ->where('status', '!=', 'renewal_cancelled')
            ->where(function ($q) {
                $q->where('status', '!=', 'renewal_completed')
                  ->orWhere('resolution_completed_at', '>=', now()->subHours(24));
            });
        $stepStats = $this->getGlobalStepStats($stepStatsQuery, $steps);

        $dualStepStatsBase = $dualLinked->filter(function ($e) {
            $link = $e->activeRenewalLink;
            if ($link->status === 'renewal_cancelled') return false;
            if ($link->status === 'renewal_completed' && (! $link->resolution_completed_at || $link->resolution_completed_at->lt(now()->subHours(24)))) return false;
            return true;
        });
        foreach ($dualStepStatsBase as $dualEmp) {
            $highest = $this->highestStepInTab($dualEmp, $steps);
            if ($highest && isset($stepStats[$highest->id])) {
                $stepStats[$highest->id]++;
            }
        }

        // Total Appointments (use same base query with search/operator filters)
        $appointmentsBaseQuery = clone $statsQuery;
        $tabIdForAppointments = $this->currentTab->id;

        $totalNotScheduled = (clone $appointmentsBaseQuery)
            ->whereIn('status', ['renewal_pending', 'renewal_completed'])
            ->whereDoesntHave('appointments', function ($aq) use ($tabIdForAppointments) {
                $aq->where('resolution_tab_id', $tabIdForAppointments)->whereNotNull('appointment_date');
            })
            ->count() + $dualTotalNotScheduled;

        $totalAppointmentsPending = (clone $appointmentsBaseQuery)
            ->whereHas('appointments', function ($aq) use ($tabIdForAppointments) {
                $aq->where('resolution_tab_id', $tabIdForAppointments)
                   ->whereNotNull('appointment_date')
                   ->whereNull('appointment_completed_at');
            })
            ->count() + $dualAppointmentsPending;

        $totalAppointmentsCompleted = (clone $appointmentsBaseQuery)
            ->whereHas('appointments', function ($aq) use ($tabIdForAppointments) {
                $aq->where('resolution_tab_id', $tabIdForAppointments)
                   ->whereNotNull('appointment_date')
                   ->whereNotNull('appointment_completed_at');
            })
            ->count() + $dualAppointmentsCompleted;

        // Total Employers (Global, relevant to search) — union of employers
        // with a primary-scope employee and employers whose only presence
        // here is a dual-listed employee, deduped so an employer with both
        // isn't counted twice.
        $primaryEmployerIds = (clone $statsQuery)
            ->whereIn('status', ['renewal_pending', 'renewal_completed', 'renewal_cancelled'])
            ->pluck('employer_id');
        $totalEmployers = $primaryEmployerIds->merge($dualEmployerIds)->unique()->count();

        // Resolution settings already loaded above — reused here (per-tab resolved).
        $resolutionSettingsRaw = $resolutionSettingsRaw ?? SystemSetting::where('group', 'renewal')->get();
        $resolutionSettings = $this->resolvePerTabSettings($resolutionSettingsRaw, 'renewal', $this->currentTab->id);

        // --- 2. Employer List Query (Pagination) ---
        $employerQuery = Employer::withTrashed()->with(['jobOwner', 'customFields', 'addresses']);
        if (auth()->user()->can('manage-tickets')) {
            $employerQuery->withoutGlobalScope('employerTenancy');
        }

        // Always scope to employers who have relevant employees for this menu
        // — including employers whose ONLY presence here is a Registration
        // employee dual-listed via EmployeeRenewalLink (see that model's
        // docblock). The employer's "active employees" count/sort below is
        // NOT extended to count dual-linked employees yet (documented,
        // deferred scope) — such an employer's card may render slightly
        // greyed-out even though it's fully clickable and functional.
        $tabIdForScope = $this->currentTab->id;
        $employerQuery->where(function ($q) use ($tabIdForScope) {
            $q->whereHas('employees', function ($qq) use ($tabIdForScope) {
                $qq->where('resolution_tab_id', $tabIdForScope)
                   ->whereIn('status', ['renewal_pending', 'renewal_completed', 'renewal_cancelled']);
            })->orWhereHas('employees.renewalLinks', function ($qq) use ($tabIdForScope) {
                $qq->where('resolution_tab_id', $tabIdForScope);
            });
        });

        if ($employerFilterId) {
            $employerQuery->where('id', $employerFilterId);
        }

        // Apply Search to Employer Query
        foreach (\App\Services\TwoStageSearch::terms($request) as $searchTerm) {
            $this->applyEmployerLevelSearch($employerQuery, $searchTerm);
        }
        \App\Services\TwoStageSearch::applyEmployerPicks($employerQuery, $request);

        // Apply Address Filters
        $addressOptions = $this->getAddressOptions($employerQuery);
        $employerQuery = $this->applyAddressFilters($employerQuery, $request);

        // Apply "Filter" pills (Server-Side)
        if ($request->has('filter') && $request->filter) {
            $this->applyFilterToEmployerQuery($employerQuery, $request->filter, $stepOneId, $renewalTargets, $renewalStatuses);
        }

        // Renewal-progress multi-select filter (independent of the primary
        // filter pill so users can combine renewal status with any other
        // filter). Scope to the current tab so we don't pull in employers
        // who only match because of an employee under a different tab.
        $renewalFilters = $this->parseRenewalFilters($request);
        if (!empty($renewalFilters)) {
            $tabId = $this->currentTab->id;
            $employerQuery->whereHas('employees', function ($q) use ($renewalFilters, $renewalTargets, $renewalStatuses, $tabId) {
                $q->where('resolution_tab_id', $tabId);
                $this->applyRenewalProgressMultiScope($q, $renewalFilters, $renewalTargets['visa'], $renewalTargets['wp'], $renewalStatuses);
            });
        }

        // Operator Filter (Server-Side) — resolution_tab_id required inside this
        // closure too (see applyFilterToEmployerQuery()'s docblock for the full
        // rationale): without it, an employer can match on an employee sitting in
        // a completely different resolution tab who happens to share the operator.
        // Also matches via a dual-listed employee's renewalLinks — same gap/fix
        // as applyFilterToEmployerQuery(), since $dualLinkedQuery above already
        // applies this same operator_filter when folding dual-listed employees
        // into the stats tiles.
        if ($request->has('operator_filter') && $request->operator_filter) {
            $opFilter = $request->operator_filter;
            $tabIdForOperator = $this->currentTab->id;
            $applyOperatorCondition = function ($q) use ($opFilter) {
                if ($opFilter === 'external') {
                    $q->whereNotNull('custom_operator_name')->where('custom_operator_name', '!=', '');
                } else {
                    $q->where('operator_id', $opFilter);
                }
            };
            $employerQuery->where(function ($outer) use ($applyOperatorCondition, $tabIdForOperator) {
                $outer->whereHas('employees', function($q) use ($applyOperatorCondition, $tabIdForOperator) {
                    $q->where('resolution_tab_id', $tabIdForOperator);
                    $applyOperatorCondition($q);
                })->orWhereHas('employees', function($q) use ($applyOperatorCondition, $tabIdForOperator) {
                    $q->whereHas('renewalLinks', function ($linkQ) use ($tabIdForOperator) {
                        $linkQ->where('resolution_tab_id', $tabIdForOperator);
                    });
                    $applyOperatorCondition($q);
                });
            });
        }

        // Insurance Filter (Server-Side) — same resolution_tab_id requirement and
        // dual-listed-employee coverage as the operator filter above.
        if ($request->has('insurance_filter') && $request->insurance_filter) {
            $insFilter = $request->insurance_filter;
            $tabIdForInsurance = $this->currentTab->id;
            $applyInsuranceCondition = function ($q) use ($insFilter) {
                if ($insFilter === 'none') {
                    $q->where(function($sub) {
                        $sub->whereNull('insurance_type')->orWhere('insurance_type', '');
                    });
                } else {
                    $q->where('insurance_type', $insFilter);
                }
            };
            $employerQuery->where(function ($outer) use ($applyInsuranceCondition, $tabIdForInsurance) {
                $outer->whereHas('employees', function($q) use ($applyInsuranceCondition, $tabIdForInsurance) {
                    $q->where('resolution_tab_id', $tabIdForInsurance);
                    $applyInsuranceCondition($q);
                })->orWhereHas('employees', function($q) use ($applyInsuranceCondition, $tabIdForInsurance) {
                    $q->whereHas('renewalLinks', function ($linkQ) use ($tabIdForInsurance) {
                        $linkQ->where('resolution_tab_id', $tabIdForInsurance);
                    });
                    $applyInsuranceCondition($q);
                });
            });
        }

        // Eager load Production Orders to avoid N+1 (scoped to current tab)
        $tabId = $this->currentTab->id;
        $employerQuery->with(['productionOrders' => function($q) use ($tabId) {
             $q->whereIn('status', ['renewal_resolution', 'renewal_resolution_cancelled'])
               ->where('resolution_tab_id', $tabId);
        }]);

        // Counts the employees that are still actively under this tab —
        // excludes terminated and only counts the renewal statuses. Used by
        // the view to grey out the card when this drops to zero. Combines
        // real resolution_tab_id-scoped employees WITH dual-listed ones
        // (EmployeeRenewalLink, pending/completed) — without the second half,
        // an employer whose only presence here is dual-linked employees
        // shows "0 active" and greys out even though it has real, actionable
        // people inside (this was reported as "employees not pulled in
        // correctly" — they WERE linked, this count just didn't see them).
        $employerQuery->selectRaw('employers.*, (
            (SELECT COUNT(*) FROM employees
                WHERE employees.employer_id = employers.id
                AND employees.resolution_tab_id = ?
                AND employees.status IN (\'renewal_pending\', \'renewal_completed\')
                AND employees.terminated_at IS NULL)
            +
            (SELECT COUNT(*) FROM employee_renewal_links
                INNER JOIN employees ON employees.id = employee_renewal_links.employee_id
                WHERE employees.employer_id = employers.id
                AND employee_renewal_links.resolution_tab_id = ?
                AND employee_renewal_links.status IN (\'renewal_pending\', \'renewal_completed\')
                AND employees.terminated_at IS NULL)
        ) as active_employees_in_tab', [$tabId, $tabId]);

        // Sort and Paginate — applied in priority order:
        //   1. Employer cards with zero active employees go to the bottom.
        //   2. Cancelled production orders go below active ones.
        //   3. Most recently touched orders come first. ProductionItem::$touches
        //      bumps the parent ProductionOrder's updated_at on every change.
        $employerQuery->orderByRaw("(
            SELECT CASE WHEN (
                (SELECT COUNT(*) FROM employees
                    WHERE employees.employer_id = employers.id
                    AND employees.resolution_tab_id = ?
                    AND employees.status IN ('renewal_pending', 'renewal_completed')
                    AND employees.terminated_at IS NULL)
                +
                (SELECT COUNT(*) FROM employee_renewal_links
                    INNER JOIN employees ON employees.id = employee_renewal_links.employee_id
                    WHERE employees.employer_id = employers.id
                    AND employee_renewal_links.resolution_tab_id = ?
                    AND employee_renewal_links.status IN ('renewal_pending', 'renewal_completed')
                    AND employees.terminated_at IS NULL)
            ) = 0 THEN 1 ELSE 0 END
        ) ASC", [$tabId, $tabId]);

        $employerQuery->orderByRaw("(
            SELECT CASE WHEN status = 'renewal_resolution_cancelled' THEN 1 ELSE 0 END
            FROM production_orders
            WHERE production_orders.employer_id = employers.id
            AND production_orders.status IN ('renewal_resolution', 'renewal_resolution_cancelled')
            AND production_orders.resolution_tab_id = ?
            LIMIT 1
        ) ASC", [$tabId]);

        // Then a FIXED order: employer code (รหัสนายจ้าง) A→Z, then the employer's
        // id (2026-11-19). It used to be "most recently touched first", so editing
        // an employee made the card jump to the top and staff lost track of which
        // employers were done. Empty cards still go last (greyed, rule 1 above) and
        // move back into their place once they get active employees again.
        $employerQuery->orderByRaw("CASE WHEN COALESCE(employers.employerId, '') = '' THEN 1 ELSE 0 END ASC")
            ->orderBy('employers.employerId')
            ->orderBy('employers.id');

        $perPage = $request->input('per_page', 20);
        $perPage = in_array((int)$perPage, [20, 25, 50, 100]) ? (int)$perPage : 20;

        // Auto-navigate: redirect ไปยังหน้าที่ถูกต้องเมื่อ highlight_employer_id อยู่คนละหน้า
        if ($request->filled('highlight_employer_id') && !$request->filled('page')) {
            $highlightId = (int) $request->input('highlight_employer_id');
            // ใช้ get()->pluck() แทน pluck() เพื่อให้ลำดับตรงกับ paginate()
            $allIds = (clone $employerQuery)->get()->pluck('id')->toArray();
            $position = array_search($highlightId, $allIds);
            if ($position !== false) {
                $targetPage = (int) ceil(($position + 1) / $perPage);
                if ($targetPage > 1) {
                    return redirect()->to($request->fullUrlWithQuery(['page' => $targetPage]));
                }
            }
        }

        $employers = $employerQuery->paginate($perPage)->withQueryString();
        Employer::preloadLastEdited($employers); // one query for every row's "last edited" badge

        // Employer-presence check mirrors $employerQuery's own base scope below
        // (L314-321) — including the dual-listed OR-branch. Without it, an
        // employer whose only presence in this tab is a dual-listed employee
        // (via EmployeeRenewalLink) could have its order cancelled but never
        // get counted here, even though clicking "Cancelled Employers" (which
        // reuses that same base scope) would still show its card — badge and
        // filter disagreeing, the same bug class fixed elsewhere (2026-12-04).
        $cancelledEmployersQuery = Employer::whereHas('productionOrders', function($q) {
                $q->where('status', 'renewal_resolution_cancelled')
                  ->where('resolution_tab_id', $this->currentTab->id);
            })->where(function ($q) {
                $q->whereHas('employees', function($qq) {
                    $qq->where('resolution_tab_id', $this->currentTab->id);
                })->orWhereHas('employees.renewalLinks', function ($qq) {
                    $qq->where('resolution_tab_id', $this->currentTab->id);
                });
            });
        if (auth()->user()->can('manage-tickets')) {
            $cancelledEmployersQuery->withoutGlobalScope('employerTenancy');
        }
        foreach (\App\Services\TwoStageSearch::terms($request) as $searchTerm) {
            $this->applyEmployerLevelSearch($cancelledEmployersQuery, $searchTerm);
        }
        \App\Services\TwoStageSearch::applyEmployerPicks($cancelledEmployersQuery, $request);
        $cancelledEmployersCount = $cancelledEmployersQuery->count();

        // Active Operators for Filter
        $operatorIds = (clone $statsQuery)

            ->whereNotNull('operator_id')
            ->distinct()
            ->pluck('operator_id');

        $activeOperators = User::whereIn('id', $operatorIds)->orderBy('name')->get(['id', 'name']);

        // All Users for Assignment
        $allUsers = User::orderBy('name')->get(['id', 'name']);

        // Team names per employer (for the team-filter "flaps" hanging off
        // the bottom of each employer card) — one batched query for the
        // whole page instead of one query per employer, since team names
        // are a per-employer vocabulary (see getTabTeamNames()'s docblock).
        // Teams used only by employees already in the history popup aren't offered.
        $employerTeamNamesMap = \App\Models\EmployeeTeamAssignment::where('resolution_tab_id', $this->currentTab->id)
            ->whereIn('employer_id', $employers->pluck('id'))
            ->whereNotIn('employee_id', fn ($sub) => $this->whereInHistory(
                $sub->select('id')->from('employees')->where('resolution_tab_id', $this->currentTab->id)))
            ->whereNotIn('employee_id', fn ($sub) => $sub->select('employee_id')->from('employee_renewal_links')
                ->where('resolution_tab_id', $this->currentTab->id)->where('status', 'renewal_completed')
                ->where(fn ($w) => $w->whereNull('resolution_completed_at')->orWhere('resolution_completed_at', '<', now()->subHours(24))))
            ->select('employer_id', 'team_name')
            ->distinct()
            ->orderBy('team_name')
            ->get()
            ->groupBy('employer_id')
            ->map(fn($rows) => $rows->pluck('team_name')->all());

        foreach ($employers as $employer) {
            $financeOrder = $employer->productionOrders->first();
            $employer->financeOrder = $financeOrder;

            // Placeholders for view (will be updated via AJAX)
            $employer->stepStats = [];
            $employer->notStartedCount = 0;
            $employer->activeEmployeesCount = 0;
            $employer->cancelledCount = 0;
            $employer->savedCount = 0;
            $employer->teamNames = $employerTeamNamesMap->get($employer->id, []);
        }

        // Per-tab target expiry config (fallback to legacy global key)
        $currentExpiryConfig = SystemConfig::where('key', 'renewal_target_expiry_date_' . $this->currentTab->id)->value('value')
            ?? SystemConfig::where('key', 'renewal_target_expiry_date')->value('value');

        // Renewal-progress pill counts
        $progressCounts = [];
        foreach (['none', 'visa_only', 'work_permit_only', 'both', 'completed'] as $state) {
            $progressCounts[$state] = (clone $statsQuery)
                ->tap(fn($q) => $this->applyRenewalProgressScope($q, $state, $renewalTargets['visa'], $renewalTargets['wp'], $renewalStatuses))
                ->count();
        }

        return view('production.renewal.index', array_merge(compact(
            'totalEmployees',
            'totalCancelled',
            'totalSaved',
            'totalEmployers',
            'cancelledEmployersCount',
            'notStartedCount',
            'totalNotScheduled',
            'totalAppointmentsPending',
            'totalAppointmentsCompleted',
            'steps',
            'stepStats',
            'employers',
            'lastStepId',
            'addressOptions',
            'currentExpiryConfig',
            'resolutionSettings',
            'renewalTargets',
            'progressCounts',
            'activeOperators',
            'allUsers'
        ), $this->getTabViewData('renewal')));
    }

    private function getGlobalStepStats($baseQuery, $steps)
    {
        // resolution_tab_id filter is essential, not just tidy: without it a
        // pivot row from a DIFFERENT tab (registration_steps.order restarts
        // at 1 per tab) can outrank this tab's actual highest step in the
        // sortByDesc('order') pick below, silently dropping that employee
        // from every count. See HasResolutionTab::highestStepInTab().
        $pivotQuery = DB::table('employee_registration_status')
            ->join('registration_steps', 'employee_registration_status.registration_step_id', '=', 'registration_steps.id')
            ->joinSub($baseQuery->select('id'), 'filtered_employees', 'employee_registration_status.employee_id', '=', 'filtered_employees.id')
            ->where('registration_steps.resolution_tab_id', $this->currentTab->id)
            ->select('employee_registration_status.employee_id', 'registration_steps.id as step_id', 'registration_steps.order');

        $records = $pivotQuery->get();

        $stats = $steps->pluck('id')->mapWithKeys(fn($id) => [$id => 0])->toArray();

        $grouped = $records->groupBy('employee_id');
        foreach ($grouped as $empId => $stepsData) {
            $highest = $stepsData->sortByDesc('order')->first();
            if ($highest && isset($stats[$highest->step_id])) {
                $stats[$highest->step_id]++;
            }
        }

        return $stats;
    }

    /**
     * Live-search preview for the index() search box — reuses the exact same
     * applySearchToQuery()/applyEmployerLevelSearch() filters as the real
     * search, so a suggestion clicked here always yields the same results
     * the main filter would. Dual-listed employees (via EmployeeRenewalLink)
     * are left to the real filter on submit, not surfaced as a separate
     * preview suggestion — kept simple since this is just a typing aid.
     */
    public function previewSearch(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $q = trim($request->input('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        // Box 1: employers / job owners / employees; box 2: employees inside box 1's
        // result (App\Services\TwoStageSearch). Employees = this renewal tab's own
        // plus Registration employees dual-listed here (EmployeeRenewalLink).
        $tabId = $this->currentTab->id;
        return response()->json(\App\Services\TwoStageSearch::preview($request, $q, fn () => Employee::where(function ($w) use ($tabId) {
            $w->where(fn ($own) => $own->where('resolution_tab_id', $tabId)
                    ->whereIn('status', ['renewal_pending', 'renewal_completed', 'renewal_cancelled']))
              ->orWhereHas('renewalLinks', fn ($l) => $l->where('resolution_tab_id', $tabId));
        })));
    }

    /**
     * Live-search preview for box 1 (pick one exact employer) — scoped to
     * employers who actually have an employee (direct or dual-listed via
     * EmployeeRenewalLink) in this renewal tab.
     */
    public function previewSearchEmployer(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $q = trim($request->input('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $tabId = $this->currentTab->id;
        $employerQuery = Employer::where(function ($eq) use ($tabId) {
            $eq->whereHas('employees', function ($qq) use ($tabId) {
                $qq->where('resolution_tab_id', $tabId)
                   ->whereIn('status', ['renewal_pending', 'renewal_completed', 'renewal_cancelled']);
            })->orWhereHas('employees.renewalLinks', function ($qq) use ($tabId) {
                $qq->where('resolution_tab_id', $tabId);
            });
        });
        $this->applyEmployerLevelSearch($employerQuery, $q);
        $employers = $employerQuery->limit(10)->get(['id', 'employerNameTh', 'employerNameEn']);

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

    private function applyEmployerLevelSearch($query, $search)
    {
        $search = trim($search);
        $tabId = $this->currentTab->id;

        // Support ID:123 format for direct employee/employer ID lookup —
        // resolution_tab_id required on the direct branch (a different
        // renewal tab's employee ID must not match), and a dual-listed
        // employee (real Employee row lives under Registration, only
        // usable here via EmployeeRenewalLink) must match too — same gap
        // as applyFilterToEmployerQuery()'s docblock explains in full.
        if (preg_match('/^ID:\s*(\d+)$/i', $search, $matches)) {
            $targetId = (int) $matches[1];
            $query->where(function($q) use ($targetId, $tabId) {
                $q->where('id', $targetId)
                  ->orWhereHas('employees', function($qEmp) use ($targetId, $tabId) {
                      $qEmp->where('id', $targetId)->where('resolution_tab_id', $tabId);
                  })
                  ->orWhereHas('employees', function($qEmp) use ($targetId, $tabId) {
                      $qEmp->where('id', $targetId)->whereHas('renewalLinks', function ($linkQ) use ($tabId) {
                          $linkQ->where('resolution_tab_id', $tabId);
                      });
                  });
            });
            return;
        }

        $cleanedSearch = str_replace(' ', '', $search);

        // The employee-matching condition itself (passport/name/etc.) is
        // identical whether the employee is a direct renewal-tab employee or
        // a dual-listed one — only the "does this employee actually belong
        // to this tab" check differs (own resolution_tab_id vs. a
        // renewalLinks row). Built once, reused for both whereHas() branches
        // below so they can never drift apart.
        $employeeMatch = function ($qEmp) use ($search, $cleanedSearch) {
            $qEmp->where(function($sub) use ($search, $cleanedSearch) {
                $sub->where('employeeNameTh', 'like', "%{$search}%")
                    ->orWhere('employeeNameEn', 'like', "%{$search}%")
                    ->orWhere('name_suffix', 'like', "%{$search}%")
                    ->orWhere('employeePassport', 'like', "%{$search}%")
                    ->orWhere('employeeWorkPermit', 'like', "%{$search}%")
                    ->orWhere('employee_id_number', 'like', "%{$search}%")
                    ->orWhere('name_list_number', 'like', "%{$search}%")
                    ->orWhere('pinkCardNo', 'like', "%{$search}%")
                    ->orWhere('request_number', 'like', "%{$search}%")
                    ->orWhere('renewal_request_number', 'like', "%{$search}%")
                    ->orWhereHas('requestNumbers', fn ($rn) => $rn->where('request_number', 'like', "%{$search}%")) // card request no. (per resolution tab)
                    ->orWhere('employer_employee_id', 'like', "%{$search}%")
                    ->orWhereRaw("REPLACE(employeeNameTh, ' ', '') LIKE ?", ["%{$cleanedSearch}%"])
                    ->orWhereRaw("REPLACE(employeeNameEn, ' ', '') LIKE ?", ["%{$cleanedSearch}%"]);
            });
        };

        $query->where(function($q) use ($search, $cleanedSearch, $tabId, $employeeMatch) {
            // Employer Fields
            $q->where('employerNameTh', 'like', "%{$search}%")
              ->orWhere('employerNameEn', 'like', "%{$search}%")
              ->orWhere('employerId', 'like', "%{$search}%")
              ->orWhere('employerTaxId', 'like', "%{$search}%")
              ->orWhere('outsource_re_code', 'like', "%{$search}%")
              ->orWhereRaw("REPLACE(employerNameTh, ' ', '') LIKE ?", ["%{$cleanedSearch}%"])
              ->orWhereRaw("REPLACE(employerNameEn, ' ', '') LIKE ?", ["%{$cleanedSearch}%"])
              // Job Owner
              ->orWhereHas('jobOwner', function($q2) use ($search, $cleanedSearch) {
                  $q2->where('name', 'like', "%{$search}%")
                     ->orWhereRaw("REPLACE(name, ' ', '') LIKE ?", ["%{$cleanedSearch}%"]);
              })
              // Address
              ->orWhere(function($addrQ) use ($search) {
                  $addrQ->filterByAddress($search);
              })
              // Direct renewal-tab employees (Robust Search) — resolution_tab_id
              // required here too: without it, this whereHas() is its own
              // independent EXISTS subquery uncorrelated to the outer
              // tab-scoping whereHas() in index(), so an employee matching the
              // search text in a DIFFERENT renewal tab would surface this
              // employer here too.
              ->orWhereHas('employees', function($qEmp) use ($tabId, $employeeMatch) {
                  $qEmp->where('resolution_tab_id', $tabId)
                       ->whereIn('status', ['renewal_pending', 'renewal_completed', 'renewal_cancelled']);
                  $employeeMatch($qEmp);
              })
              // Dual-listed Registration employees also usable in this tab via
              // EmployeeRenewalLink (their own Employee.resolution_tab_id/
              // status stay registration_*, see that model's docblock) — the
              // top-of-page stats already fold these into the search-filtered
              // totalEmployees count ($dualLinkedQuery above), so the employer
              // list must match them too, or an employer whose only hit is a
              // dual-listed employee shows a non-zero count but no card at all
              // (the exact bug applyFilterToEmployerQuery() already fixed for
              // the status/step pills).
              ->orWhereHas('employees', function($qEmp) use ($tabId, $employeeMatch) {
                  $qEmp->whereHas('renewalLinks', function ($linkQ) use ($tabId) {
                      $linkQ->where('resolution_tab_id', $tabId);
                  });
                  $employeeMatch($qEmp);
              });
        });
    }

    /**
     * Tab-group renewal targets — single-query helper reused by the index()
     * stats path and every AJAX endpoint that re-renders an employee list,
     * so the card partial can short-circuit its per-row SystemSetting lookup.
     */
    protected function getRenewalTargets(string $group = 'renewal'): array
    {
        $rows = SystemSetting::where('group', $group)
            ->whereIn('key', ["{$group}_auto_visa_expiry", "{$group}_auto_work_permit_expiry"])
            ->pluck('value', 'key');
        return [
            'visa' => $rows["{$group}_auto_visa_expiry"] ?? null,
            'wp'   => $rows["{$group}_auto_work_permit_expiry"] ?? null,
        ];
    }

    /**
     * Multi-select variant — combine several renewal-progress states with OR.
     */
    protected function applyRenewalProgressMultiScope($q, array $progresses, ?string $visaTarget, ?string $wpTarget, array $statuses): void
    {
        $valid = array_values(array_intersect($progresses, ['none', 'visa_only', 'work_permit_only', 'both', 'completed']));
        if (empty($valid)) return;

        $q->where(function ($outer) use ($valid, $visaTarget, $wpTarget, $statuses) {
            foreach ($valid as $state) {
                $outer->orWhere(function ($inner) use ($state, $visaTarget, $wpTarget, $statuses) {
                    $this->applyRenewalProgressScope($inner, $state, $visaTarget, $wpTarget, $statuses);
                });
            }
        });
    }

    /**
     * Pulls the comma-separated renewal_filters query value into a clean array.
     */
    protected function parseRenewalFilters(Request $request): array
    {
        $raw = $request->input('renewal_filters');
        if (!$raw) return [];
        if (is_array($raw)) {
            $items = $raw;
        } else {
            $items = explode(',', (string) $raw);
        }
        $items = array_map('trim', $items);
        $items = array_filter($items, fn($v) => $v !== '');
        return array_values(array_intersect($items, ['none', 'visa_only', 'work_permit_only', 'both', 'completed']));
    }

    /**
     * Scope an employee-table query down to one of the renewal-progress states.
     * Mirrors RegistrationController for the renewal status set.
     *
     * @param string  $progress   none | visa_only | work_permit_only | both | completed
     * @param ?string $visaTarget configured visa expiry target (Y-m-d) — null = unset
     * @param ?string $wpTarget   configured work-permit expiry target
     * @param array   $statuses   ['pending'=>..., 'completed'=>..., 'cancelled'=>...]
     */
    protected function applyRenewalProgressScope($q, string $progress, ?string $visaTarget, ?string $wpTarget, array $statuses): void
    {
        if ($progress === 'completed') {
            $q->where('status', $statuses['completed']);
            return;
        }

        $q->whereNotIn('status', [$statuses['completed'], $statuses['cancelled']]);

        $visaNotRenewed = function ($v) use ($visaTarget) {
            $v->whereNull('visaExpiryDate')->orWhere('visaExpiryDate', '<', $visaTarget);
        };
        $wpNotRenewed = function ($w) use ($wpTarget) {
            $w->whereNull('workPermitExpiryDate')->orWhere('workPermitExpiryDate', '<', $wpTarget);
        };

        if ($progress === 'visa_only') {
            if (!$visaTarget) { $q->whereRaw('1=0'); return; }
            $q->whereNotNull('visaExpiryDate')->where('visaExpiryDate', '>=', $visaTarget);
            if ($wpTarget) { $q->where($wpNotRenewed); }
        } elseif ($progress === 'work_permit_only') {
            if (!$wpTarget) { $q->whereRaw('1=0'); return; }
            $q->whereNotNull('workPermitExpiryDate')->where('workPermitExpiryDate', '>=', $wpTarget);
            if ($visaTarget) { $q->where($visaNotRenewed); }
        } elseif ($progress === 'both') {
            if (!$visaTarget || !$wpTarget) { $q->whereRaw('1=0'); return; }
            $q->whereNotNull('visaExpiryDate')->where('visaExpiryDate', '>=', $visaTarget)
              ->whereNotNull('workPermitExpiryDate')->where('workPermitExpiryDate', '>=', $wpTarget);
        } elseif ($progress === 'none') {
            if ($visaTarget) { $q->where($visaNotRenewed); }
            if ($wpTarget)   { $q->where($wpNotRenewed); }
        }
    }

    private function applyFilterToEmployerQuery($query, $filter, $stepOneId, ?array $renewalTargets = null, ?array $renewalStatuses = null)
    {
        // Legacy single-select renewal filter — superseded by `renewal_filters`.
        // See RegistrationController for the matching comment.
        if (is_string($filter) && str_starts_with($filter, 'renewal_')) {
            return;
        }

        if ($filter === 'cancelled_employer') {
            $tabId = $this->currentTab->id;
            $query->whereHas('productionOrders', function($q) use ($tabId) {
                $q->where('status', 'renewal_resolution_cancelled')
                  ->where('resolution_tab_id', $tabId);
            });
            return;
        }

        // resolution_tab_id must be the FIRST condition inside this closure (not left
        // to the outer tab-scoping whereHas('employees', ...) call in index()) —
        // Eloquent compiles each whereHas() call into its own independent EXISTS
        // subquery, so without it here too, this filter can match on a completely
        // different employee of the same employer who merely happens to sit in a
        // DIFFERENT resolution tab, as long as *some* employee elsewhere satisfies
        // the tab-scoping whereHas. Same fix as RegistrationController's twin method.
        //
        // On top of that, Renewal (unlike Registration) also has DUAL-LISTED
        // employees — Registration employees usable in this tab via a separate
        // EmployeeRenewalLink row (their own Employee.resolution_tab_id/status
        // stay registration_*, see that model's docblock). The top-of-page
        // stats already fold these in (search $dualLinked in index()), so the
        // employer list must match them too, or an employer whose only hit is
        // a dual-listed employee shows a non-zero count but an empty list —
        // exactly the "filter says 1 but no cards show" bug this fixes.
        $tabId = $this->currentTab->id;
        $query->where(function ($outer) use ($filter, $stepOneId, $tabId) {
            $outer->whereHas('employees', function ($q) use ($filter, $stepOneId, $tabId) {
                $q->where('resolution_tab_id', $tabId);
                $this->applyRenewalEmployerFilterCondition($q, $filter, $stepOneId, $tabId, null);
            })->orWhereHas('employees', function ($q) use ($filter, $stepOneId, $tabId) {
                $q->whereHas('renewalLinks', function ($linkQ) use ($tabId) {
                    $linkQ->where('resolution_tab_id', $tabId);
                });
                $this->applyRenewalEmployerFilterCondition($q, $filter, $stepOneId, $tabId, $tabId);
            });
        });
    }

    /**
     * Shared filter-condition body for applyFilterToEmployerQuery()'s two
     * branches (direct employees vs. dual-listed ones) — $q always operates
     * on the `employees` table either way, so registrationSteps/appointments
     * checks are identical; only the "status" check differs, since a
     * dual-listed employee's real Employee.status is registration_*, never
     * renewal_* — its renewal status lives on the EmployeeRenewalLink row
     * instead (see EmployeeRenewalLink's docblock).
     *
     * @param ?int $dualTabId  null for the direct branch; the tab id for the
     *                         dual-listed branch (status checks then go
     *                         through the renewalLinks relation instead of
     *                         the employees.status column directly).
     */
    private function applyRenewalEmployerFilterCondition($q, $filter, $stepOneId, $tabId, ?int $dualTabId): void
    {
        $whereStatus = function ($q, $values) use ($dualTabId, $tabId) {
            if ($dualTabId === null) {
                $q->whereIn('status', (array) $values);
            } else {
                $q->whereHas('renewalLinks', function ($linkQ) use ($values, $tabId) {
                    $linkQ->where('resolution_tab_id', $tabId)->whereIn('status', (array) $values);
                });
            }
        };
        $whereStatusNot = function ($q, $value) use ($dualTabId, $tabId) {
            if ($dualTabId === null) {
                $q->where('status', '!=', $value);
            } else {
                $q->whereHas('renewalLinks', function ($linkQ) use ($value, $tabId) {
                    $linkQ->where('resolution_tab_id', $tabId)->where('status', '!=', $value);
                });
            }
        };

        // 2026-12-08: same "who is in the card" rule as fetchEmployees() —
        // employees finished > 24h ago live in the Job History popup, so
        // matching them here listed employer cards that opened empty (e.g.
        // clicking the last step badge). "Saved" lists them all.
        if ($filter !== 'saved') {
            if ($dualTabId === null) {
                $q->whereNot(fn ($w) => $this->whereInHistory($w));
            } else {
                $q->whereHas('renewalLinks', function ($linkQ) use ($tabId) {
                    $linkQ->where('resolution_tab_id', $tabId)
                        ->whereNot(fn ($w) => $w->where('status', 'renewal_completed')
                            ->where(fn ($d) => $d->whereNull('resolution_completed_at')
                                ->orWhere('resolution_completed_at', '<', now()->subHours(24))));
                });
            }
        }

        if ($filter === 'not_started') {
            // Completed is never "not started" (2026-12-04) — see index()'s
            // $notStartedCount for the same rule.
            $whereStatus($q, 'renewal_pending');
            $q->whereDoesntHave('registrationSteps', function($sq) use ($stepOneId) {
                $sq->where('registration_steps.id', $stepOneId);
            });
        } elseif ($filter === 'saved') {
            $whereStatus($q, 'renewal_completed');
        } elseif ($filter === 'cancelled') {
            $whereStatus($q, 'renewal_cancelled');
        } elseif ($filter === 'total_appointments') {
            $q->whereHas('appointments', function ($aq) use ($tabId) {
                $aq->where('resolution_tab_id', $tabId)->whereNotNull('appointment_date');
            });
        } elseif ($filter === 'appointment_not_scheduled') {
            $whereStatus($q, ['renewal_pending', 'renewal_completed']);
            $q->whereDoesntHave('appointments', function ($aq) use ($tabId) {
                $aq->where('resolution_tab_id', $tabId)->whereNotNull('appointment_date');
            });
        } elseif ($filter === 'appointment_pending') {
            $q->whereHas('appointments', function ($aq) use ($tabId) {
                $aq->where('resolution_tab_id', $tabId)
                   ->whereNotNull('appointment_date')
                   ->whereNull('appointment_completed_at');
            });
        } elseif ($filter === 'appointment_completed') {
            $q->whereHas('appointments', function ($aq) use ($tabId) {
                $aq->where('resolution_tab_id', $tabId)
                   ->whereNotNull('appointment_date')
                   ->whereNotNull('appointment_completed_at');
            });
        } elseif (is_numeric($filter)) { // Step ID (Highest Step Logic approximation for filter)
            // resolution_tab_id filter required here too: without it a
            // higher-order step from a DIFFERENT tab can win the
            // ORDER BY...LIMIT 1 pick, so an employee genuinely at this
            // step in the current tab silently fails to match.
            $whereStatusNot($q, 'renewal_cancelled');
            $q->whereRaw("
                 (SELECT registration_step_id
                  FROM employee_registration_status
                  JOIN registration_steps ON employee_registration_status.registration_step_id = registration_steps.id
                  WHERE employee_registration_status.employee_id = employees.id
                  AND registration_steps.resolution_tab_id = ?
                  ORDER BY registration_steps.`order` DESC
                  LIMIT 1
                 ) = ?", [$tabId, $filter]);
        }
    }

    /**
     * AJAX: Fetch stats for a batch of employers (to avoid N+1 on initial load).
     */
    public function batchStats(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $request->validate([
            'employer_ids' => 'required|array',
            'employer_ids.*' => 'exists:employers,id',
            'search' => 'nullable|string'
        ]);

        $employerIds = $request->input('employer_ids');
        $search = $request->input('search');

        // Fetch visible employers to apply logic
        $employers = Employer::with(['jobOwner', 'addresses'])->whereIn('id', $employerIds)->get();
        $steps = RegistrationStep::renewal()->where('resolution_tab_id', $this->currentTab->id)->orderBy('order')->get();
        $stepOneId = $steps->sortBy('order')->first()?->id;

        $results = [];

        foreach ($employers as $employer) {
            // Apply Search Filter Logic
            $employerMatches = false;

            if ($search) {
                $trimmedSearch = trim($search);
                $cleanedSearch = str_replace(' ', '', $trimmedSearch);

                $empNameThClean = str_replace(' ', '', $employer->employerNameTh ?? '');
                $empNameEnClean = str_replace(' ', '', $employer->employerNameEn ?? '');

                if (stripos($employer->employerNameTh, $trimmedSearch) !== false ||
                    stripos($employer->employerNameEn, $trimmedSearch) !== false ||
                    stripos($empNameThClean, $cleanedSearch) !== false ||
                    stripos($empNameEnClean, $cleanedSearch) !== false) {
                    $employerMatches = true;
                }

                if (!$employerMatches && $employer->jobOwner && stripos($employer->jobOwner->name, $trimmedSearch) !== false) {
                    $employerMatches = true;
                }

                if (!$employerMatches) {
                     foreach($employer->addresses as $addr) {
                         if (stripos($addr->addrProvince, $trimmedSearch) !== false || stripos($addr->addrDistrict, $trimmedSearch) !== false) {
                             $employerMatches = true;
                             break;
                         }
                     }
                }
            } else {
                $employerMatches = true;
            }

            // Build Query for this employer
            $query = $employer->employees();

            if (auth()->user()->can('manage-tickets')) {
                $query->withoutGlobalScope('employerTenancy');
            }

            // Base status filter
            $query->where('resolution_tab_id', $this->currentTab->id)
                  ->whereIn('status', ['renewal_pending', 'renewal_completed', 'renewal_cancelled']);

            // Operator Filter
            if ($request->has('operator_filter') && $request->operator_filter) {
                if ($request->operator_filter === 'external') {
                    $query->whereNotNull('custom_operator_name')->where('custom_operator_name', '!=', '');
                } else {
                    $query->where('operator_id', $request->operator_filter);
                }
            }

            // Insurance Filter
            if ($request->has('insurance_filter') && $request->insurance_filter) {
                if ($request->insurance_filter === 'none') {
                     $query->where(function($q) {
                         $q->whereNull('insurance_type')->orWhere('insurance_type', '');
                     });
                } else {
                     $query->where('insurance_type', $request->insurance_filter);
                }
            }

            // Same two-stage rule as the employer card's list (box 1 + box 2 + picks).
            \App\Services\TwoStageSearch::applyInsideEmployer($query, $employer->id, $request);

            $employees = $query->with('registrationSteps')->select('id', 'status', 'resolution_completed_at')->get();

            // Dual-listed employees — still owned by Registration
            // (employees.resolution_tab_id points there, status stays
            // registration_*) but also usable in THIS renewal tab via
            // EmployeeRenewalLink (see that model's docblock +
            // EmployeeObserver::syncRenewalStatus()). Mirrors
            // fetchEmployees()'s identical $linkedQuery pattern below —
            // without this union, an employer whose renewal-eligible
            // employees are ALL still Registration-owned shows 0 here
            // despite fetchEmployees()'s drawer correctly showing them
            // (the reported "card shows 0 but drawer has employees" bug).
            $linkedQuery = $employer->employees()
                ->whereHas('renewalLinks', fn ($q) => $q->where('resolution_tab_id', $this->currentTab->id))
                ->with(['registrationSteps', 'renewalLinks' => fn ($q) => $q->where('resolution_tab_id', $this->currentTab->id)])
                ->select('id', 'status', 'resolution_completed_at');

            if (auth()->user()->can('manage-tickets')) {
                $linkedQuery->withoutGlobalScope('employerTenancy');
            }

            // Operator/Insurance filters are plain Employee-column filters,
            // so the exact same conditions apply identically here.
            if ($request->has('operator_filter') && $request->operator_filter) {
                if ($request->operator_filter === 'external') {
                    $linkedQuery->whereNotNull('custom_operator_name')->where('custom_operator_name', '!=', '');
                } else {
                    $linkedQuery->where('operator_id', $request->operator_filter);
                }
            }
            if ($request->has('insurance_filter') && $request->insurance_filter) {
                if ($request->insurance_filter === 'none') {
                    $linkedQuery->where(function ($q) {
                        $q->whereNull('insurance_type')->orWhere('insurance_type', '');
                    });
                } else {
                    $linkedQuery->where('insurance_type', $request->insurance_filter);
                }
            }
            // Same two-stage rule as the employer card's list (box 1 + box 2 + picks).
            \App\Services\TwoStageSearch::applyInsideEmployer($query, $employer->id, $request);

            $linkedEmployees = $linkedQuery->get()->each(function ($emp) {
                $link = $emp->renewalLinks->first();
                if ($link) {
                    $emp->setRelation('activeRenewalLink', $link);
                }
            });

            $employees = $employees->concat($linkedEmployees);

            // Calculate in PHP
            $empStats = $steps->pluck('id')->mapWithKeys(fn($id) => [$id => 0])->toArray();
            $empNotStarted = 0;
            $empActiveCount = 0;
            $empCancelledCount = 0;
            $empSavedCount = 0;
            $graceCutoff = now()->subHours(24);

            foreach ($employees as $emp) {
                // Dual-listed employees keep employees.status = registration_*
                // (and employees.resolution_completed_at unset for renewal
                // purposes) forever (see docblock above) — their real
                // renewal progress lives on the EmployeeRenewalLink row
                // instead (which carries its own resolution_completed_at
                // too), so every check below reads these "effective" values
                // rather than $emp->status/$emp->resolution_completed_at
                // directly.
                $activeLink = $emp->relationLoaded('activeRenewalLink') ? $emp->activeRenewalLink : null;
                $effectiveStatus = $activeLink ? $activeLink->status : $emp->status;
                $effectiveCompletedAt = $activeLink ? $activeLink->resolution_completed_at : $emp->resolution_completed_at;

                if ($effectiveStatus === 'renewal_cancelled') {
                    $empCancelledCount++;
                    continue;
                }

                $empActiveCount++;

                if ($effectiveStatus === 'renewal_completed') {
                    $empSavedCount++;
                }

                if ($stepOneId && $effectiveStatus === 'renewal_pending' && !$emp->registrationSteps->contains('id', $stepOneId)) {
                    $empNotStarted++;
                }

                // Step badge — same 24h grace as the global stats: completed
                // employees whose 24h countdown finished no longer count
                // toward the per-employer step badges either.
                $countTowardsSteps = !($effectiveStatus === 'renewal_completed'
                    && (! $effectiveCompletedAt || $effectiveCompletedAt->lt($graceCutoff)));

                if ($countTowardsSteps) {
                    $highestStep = $this->highestStepInTab($emp, $steps);
                    if ($highestStep && isset($empStats[$highestStep->id])) {
                        $empStats[$highestStep->id]++;
                    }
                }
            }

            $results[$employer->id] = [
                'stepStats' => $empStats,
                'notStartedCount' => $empNotStarted,
                'activeEmployeesCount' => $empActiveCount,
                'cancelledCount' => $empCancelledCount,
                'savedCount' => $empSavedCount,
            ];
        }

        return response()->json($results);
    }

    /**
     * AJAX Method to fetch employee list for an employer.
     */
    public function fetchEmployees(Request $request, $resolutionTab, $employerId)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $employerQuery = Employer::query();
        if (auth()->user()->can('manage-tickets')) {
            $employerQuery->withoutGlobalScope('employerTenancy');
        }
        $employer = $employerQuery->withTrashed()->findOrFail($employerId);

        $steps = RegistrationStep::renewal()->where('resolution_tab_id', $this->currentTab->id)->orderBy('order')->get();
        $stepOneId = $steps->sortBy('order')->first()?->id;

        $query = $employer->employees()
            ->where('resolution_tab_id', $this->currentTab->id);

        if (auth()->user()->can('manage-tickets')) {
            $query->withoutGlobalScope('employerTenancy');
        }

        $query->where(function($q) use ($request) {
                // The "Cancelled" badge lists cancelled employees — hiding them
                // here opened every card empty (2026-12-08).
                if ($request->boolean('hide_cancelled', true) && $request->input('filter') !== 'cancelled') {
                    $q->whereIn('status', ['renewal_pending', 'renewal_completed']);
                } else {
                    $q->whereIn('status', ['renewal_pending', 'renewal_completed', 'renewal_cancelled']);
                }
            })
            ->with(['registrationSteps', 'customFields']);

        // Finished employees stay (green card) for 24 hours, then move into
        // the employer's "Job History" popup (fetchHistory). The "Saved"
        // counter filter still lists every finished employee so it matches
        // its number. (Dual-listed rows: same rule on the link, below.)
        $showArchived = $request->input('filter') === 'saved';
        if (! $showArchived) {
            $query->whereNot(fn ($q) => $this->whereInHistory($q));
        }

        foreach (\App\Services\TwoStageSearch::terms($request) as $searchTerm) {
            $this->applyEmployerSearchToQuery($query, $employer, $searchTerm);
        }
        if ($request->filled('employee_pick_id')) {
            $query->where('id', (int) $request->input('employee_pick_id'));
        }

        // Operator Filter
        if ($request->has('operator_filter') && $request->operator_filter) {
            if ($request->operator_filter === 'external') {
                $query->whereNotNull('custom_operator_name')->where('custom_operator_name', '!=', '');
            } else {
                $query->where('operator_id', $request->operator_filter);
            }
        }

        // Insurance Filter
        if ($request->has('insurance_filter') && $request->insurance_filter) {
            if ($request->insurance_filter === 'none') {
                 $query->where(function($q) {
                     $q->whereNull('insurance_type')->orWhere('insurance_type', '');
                 });
            } else {
                 $query->where('insurance_type', $request->insurance_filter);
            }
        }

        if ($request->has('filter') && $request->filter) {
            $filter = $request->filter;
            if ($filter === 'saved') $query->where('status', 'renewal_completed');
            elseif ($filter === 'cancelled') $query->where('status', 'renewal_cancelled');
            elseif ($filter === 'not_started') {
                 // Completed is never "not started" (2026-12-04) — see index()'s $notStartedCount.
                 $query->where('status', 'renewal_pending')
                       ->whereDoesntHave('registrationSteps', function($q) use ($stepOneId) {
                           $q->where('registration_steps.id', $stepOneId);
                       });
            } elseif (is_numeric($filter)) { // Step ID
                 $query->where('status', '!=', 'renewal_cancelled');
                 // We filter by highest step in PHP below
            }
        }

        // Renewal-progress multi-select filter (employee level — so opening
        // an employer drawer only shows employees matching the selected states).
        $renewalFilters = $this->parseRenewalFilters($request);
        if (!empty($renewalFilters)) {
            $targets = $this->getRenewalTargets('renewal');
            $this->applyRenewalProgressMultiScope($query, $renewalFilters, $targets['visa'], $targets['wp'], [
                'pending'   => 'renewal_pending',
                'completed' => 'renewal_completed',
                'cancelled' => 'renewal_cancelled',
            ]);
        }

        // Team filter (the "flaps" hanging off the employer card) —
        // multi-select OR: show employees in ANY of the selected teams.
        // Team assignment is keyed by (employee_id, resolution_tab_id)
        // regardless of real-vs-dual-listed status, so the exact same
        // subquery applies to $linkedQuery below too.
        if ($request->has('team_filter') && is_array($request->team_filter) && count($request->team_filter)) {
            $teamFilterScope = function ($q) use ($request) {
                $tabId = $this->currentTab->id;
                $teamFilter = $request->team_filter;
                $q->whereIn('id', function ($sub) use ($teamFilter, $tabId) {
                    $sub->select('employee_id')->from('employee_team_assignments')
                        ->where('resolution_tab_id', $tabId)
                        ->whereIn('team_name', $teamFilter);
                });
            };
            $teamFilterScope($query);
        }

        $primaryEmployees = $query->get();

        // Dual-listed employees — Registration-Resolution employees also
        // usable in this tab via EmployeeRenewalLink (see that model's
        // docblock). Fetched separately since their real `status` column
        // stays registration_* — every status-driven filter below is
        // re-applied here against the LINK's own status instead. Search /
        // operator / insurance filters are plain Employee-column filters,
        // so they apply identically via the same query builder.
        $linkedQuery = $employer->employees()
            // 2026-11-15 (owner's rule): a dual-linked employee who was
            // "แจ้งออก" (notified out) stays listed under their old employer —
            // same as the tab's own renewal employees and Registration — until
            // they are added to "แจ้งเข้า / เปลี่ยนนายจ้าง" under a new employer,
            // which moves the card there (employees are grouped by their
            // current employer_id). Before, they vanished the moment they were
            // notified out. The aggregate/count queries in this controller still
            // leave notified-out employees out of the "active" numbers.
            ->whereHas('renewalLinks', function ($q) {
                $q->where('resolution_tab_id', $this->currentTab->id);
            })
            ->with(['registrationSteps', 'customFields', 'renewalLinks' => function ($q) {
                $q->where('resolution_tab_id', $this->currentTab->id);
            }]);
        if (auth()->user()->can('manage-tickets')) {
            $linkedQuery->withoutGlobalScope('employerTenancy');
        }
        foreach (\App\Services\TwoStageSearch::terms($request) as $searchTerm) {
            $this->applyEmployerSearchToQuery($linkedQuery, $employer, $searchTerm);
        }
        if ($request->filled('employee_pick_id')) {
            $linkedQuery->where('id', (int) $request->input('employee_pick_id'));
        }
        if ($request->has('operator_filter') && $request->operator_filter) {
            if ($request->operator_filter === 'external') {
                $linkedQuery->whereNotNull('custom_operator_name')->where('custom_operator_name', '!=', '');
            } else {
                $linkedQuery->where('operator_id', $request->operator_filter);
            }
        }
        if ($request->has('insurance_filter') && $request->insurance_filter) {
            if ($request->insurance_filter === 'none') {
                $linkedQuery->where(function ($q) {
                    $q->whereNull('insurance_type')->orWhere('insurance_type', '');
                });
            } else {
                $linkedQuery->where('insurance_type', $request->insurance_filter);
            }
        }
        if (isset($teamFilterScope)) {
            $teamFilterScope($linkedQuery);
        }
        // The renewal-progress multi-select filter is status-column SQL —
        // deferred for dual rows (Phase 2, same as the aggregate counters);
        // when that filter is active, dual rows are simply left out rather
        // than risk misreading their link status as their real status.
        $linkedEmployees = empty($this->parseRenewalFilters($request)) ? $linkedQuery->get() : collect();

        $filter = $request->input('filter');
        $hideCancelled = $request->boolean('hide_cancelled', true) && $filter !== 'cancelled';
        $linkedEmployees = $linkedEmployees->filter(function ($emp) use ($hideCancelled, $filter, $stepOneId, $steps) {
            $link = $emp->renewalLinks->first();
            if (!$link) return false;
            $emp->setRelation('activeRenewalLink', $link);

            if ($hideCancelled && $link->status === 'renewal_cancelled') return false;
            if ($filter !== 'saved' && $this->linkInHistory($link)) return false;

            if ($filter) {
                if ($filter === 'saved') return $link->status === 'renewal_completed';
                if ($filter === 'cancelled') return $link->status === 'renewal_cancelled';
                if ($filter === 'not_started') {
                    // Completed is never "not started" (2026-12-04).
                    if ($link->status !== 'renewal_pending') return false;
                    return !$emp->registrationSteps->contains('id', $stepOneId);
                }
                if (is_numeric($filter)) {
                    if ($link->status === 'renewal_cancelled') return false;
                    $highest = $this->highestStepInTab($emp, $steps);
                    return $highest && $highest->id == $filter;
                }
            }
            return true;
        })->values();

        $merged = $primaryEmployees->concat($linkedEmployees);

        // If filtering by step in PHP, the primary set also needs the same
        // "highest step" re-check (unchanged from before — merged set just
        // adds the already-step-filtered linked employees on top).
        if ($request->has('filter') && is_numeric($request->filter)) {
            $filterStepId = $request->filter;
            $merged = $merged->filter(function($emp) use ($filterStepId, $steps) {
                if ($emp->relationLoaded('activeRenewalLink')) return true; // already filtered above
                if ($emp->status === 'renewal_cancelled') return false;
                $highest = $this->highestStepInTab($emp, $steps);
                return $highest && $highest->id == $filterStepId;
            })->values();
        }

        $perPage = $request->input('per_page', 100);
        // a status badge pointing at an employee past the first 100: open that page (2026-11-28)
        $page = \App\Support\CardPageLocator::employeePage($request, $merged->pluck('id'), $perPage);
        $employees = new \Illuminate\Pagination\LengthAwarePaginator(
            $merged->forPage($page, $perPage)->values(),
            $merged->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $financeOrder = ProductionOrder::with('financialGroups.transactions.items', 'financialGroups.transactions.payments')
            ->where('employer_id', $employerId)
            ->whereIn('status', ['renewal_resolution', 'renewal_resolution_cancelled'])
            ->first();

        $employeeFinancialStatus = \App\Services\FinancialStatusService::calculateStatusForEmployees($financeOrder, $employees->pluck('id'));

        // Overwrite every employee's (legacy, un-scoped) appointment
        // attributes in-memory with THIS renewal tab's own appointment —
        // covers both primary and dual-linked employees identically,
        // since both are keyed the same way in employee_appointments. See
        // HasResolutionTab::applyTabAppointments().
        $this->applyTabAppointments($employees, $this->currentTab->id);
        $this->applyTabRequestNumbers($employees, $this->currentTab->id);
        $this->applyTabTeams($employees, $this->currentTab->id);

        foreach ($employees as $emp) {
            $emp->financialStatus = $employeeFinancialStatus[$emp->id] ?? null;
        }

        return view('production.renewal._employee_list_content', array_merge([
            'employees' => $employees,
            'employer' => $employer,
            'steps' => $steps,
            'renewalTargets' => $this->getRenewalTargets('renewal'),
            'existingTeamNames' => $this->getTabTeamNames($this->currentTab->id, $employer->id),
        ], $this->getTabViewData('renewal')));
    }

    /**
     * Lightweight JSON list of every employee under this employer that is
     * eligible for the "Select All" bulk-selection checkbox — see
     * RegistrationController::selectAllEmployerEmployeeIds() for the full
     * rationale (same pattern, mirrored here for Renewal).
     */
    public function selectAllEmployerEmployeeIds(Request $request, $resolutionTab, $employerId)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $employerQuery = Employer::query();
        if (auth()->user()->can('manage-tickets')) {
            $employerQuery->withoutGlobalScope('employerTenancy');
        }
        $employer = $employerQuery->withTrashed()->findOrFail($employerId);

        $steps = RegistrationStep::renewal()->where('resolution_tab_id', $this->currentTab->id)->orderBy('order')->get();
        $stepOneId = $steps->sortBy('order')->first()?->id;

        $query = $employer->employees()
            ->where('resolution_tab_id', $this->currentTab->id)
            ->whereIn('status', $this->currentTab->getEmployeeStatuses());

        if (auth()->user()->can('manage-tickets')) {
            $query->withoutGlobalScope('employerTenancy');
        }

        foreach (\App\Services\TwoStageSearch::terms($request) as $searchTerm) {
            $this->applyEmployerSearchToQuery($query, $employer, $searchTerm);
        }
        if ($request->filled('employee_pick_id')) {
            $query->where('id', (int) $request->input('employee_pick_id'));
        }

        if ($request->has('operator_filter') && $request->operator_filter) {
            if ($request->operator_filter === 'external') {
                $query->whereNotNull('custom_operator_name')->where('custom_operator_name', '!=', '');
            } else {
                $query->where('operator_id', $request->operator_filter);
            }
        }

        if ($request->has('insurance_filter') && $request->insurance_filter) {
            if ($request->insurance_filter === 'none') {
                $query->where(function ($q) {
                    $q->whereNull('insurance_type')->orWhere('insurance_type', '');
                });
            } else {
                $query->where('insurance_type', $request->insurance_filter);
            }
        }

        if ($request->has('filter') && $request->filter) {
            $filter = $request->filter;
            if ($filter === 'saved') {
                $query->where('status', 'renewal_completed');
            } elseif ($filter === 'not_started') {
                // Completed is never "not started" (2026-12-04) — see index()'s $notStartedCount.
                $query->where('status', 'renewal_pending')
                    ->whereDoesntHave('registrationSteps', function ($q) use ($stepOneId) {
                        $q->where('registration_steps.id', $stepOneId);
                    });
            }
            // 'cancelled' pill isn't handled here — the status-group prompt
            // (see smartEmployerSelectAll()) is how cancelled employees get
            // included in select-all now. Numeric (step-id) handled below.
        }

        $renewalFilters = $this->parseRenewalFilters($request);
        if (!empty($renewalFilters)) {
            $targets = $this->getRenewalTargets('renewal');
            $this->applyRenewalProgressMultiScope($query, $renewalFilters, $targets['visa'], $targets['wp'], [
                'pending'   => 'renewal_pending',
                'completed' => 'renewal_completed',
                'cancelled' => 'renewal_cancelled',
            ]);
        }

        // Team filter flaps: "select all" takes only the teams being shown
        // (same subquery as fetchEmployees()) — before, it took everyone
        // under the employer while a team was filtered (2026-11-03).
        $teamFilterScope = function ($q) use ($request) {
            if ($request->has('team_filter') && is_array($request->team_filter) && count($request->team_filter)) {
                $tabId = $this->currentTab->id;
                $teamFilter = $request->team_filter;
                $q->whereIn('id', function ($sub) use ($teamFilter, $tabId) {
                    $sub->select('employee_id')->from('employee_team_assignments')
                        ->where('resolution_tab_id', $tabId)
                        ->whereIn('team_name', $teamFilter);
                });
            }
        };
        $teamFilterScope($query);

        $isStepFilter = $request->has('filter') && is_numeric($request->filter);

        $employees = $query->select([
            'id', 'employer_id', 'employeeNameTh', 'employeeNameEn', 'employeeTitleTh', 'employeeTitleEn',
            'employeeNationality', 'employeePhoto', 'insurance_type', 'employeePassport', 'status', 'resolution_completed_at',
        ])->when($isStepFilter, fn($q) => $q->with('registrationSteps:id,order'))->get();

        if ($isStepFilter) {
            $filterStepId = $request->filter;
            $employees = $employees->filter(function ($emp) use ($filterStepId, $steps) {
                $highest = $this->highestStepInTab($emp, $steps);
                return $highest && $highest->id == $filterStepId;
            })->values();
        }

        $items = $employees->map(function ($emp) use ($employer) {
            return [
                'id' => $emp->id,
                'employer_id' => $emp->employer_id,
                'name_th' => $emp->employeeNameTh,
                'name_en' => $emp->employeeNameEn,
                'title_th' => $emp->employeeTitleTh,
                'title_en' => $emp->employeeTitleEn,
                'nationality' => $emp->employeeNationality,
                'photo' => $emp->employeePhoto ? Storage::disk('public')->url($emp->employeePhoto) : '',
                'employer_name' => $employer->employerNameTh ?? 'N/A',
                'insurance_type' => $emp->insurance_type,
                'passport' => $emp->employeePassport,
                'production_item_id' => '',
                'request_ctx' => 'tab:' . $this->currentTab->id, // its "เลขที่คำขอ" is this tab's (2026-12-01)
                'locked_completed' => $emp->status === 'renewal_completed',
                // Drives the "which statuses do you want to select?" prompt
                // in smartEmployerSelectAll() — see that function's docblock.
                'status_group' => $emp->status === 'renewal_cancelled'
                    ? 'cancelled'
                    : ($emp->status === 'renewal_completed' ? 'completed' : 'pending'),
            ];
        })->values();

        // Dual-listed employees — same "pending, or completed-and-locked"
        // eligibility rule, but evaluated against the LINK's own status/
        // resolution_completed_at (their real Employee columns stay
        // registration_*, so they can't be used here). Renewal-progress
        // multi-filter deferred for these rows, same as fetchEmployees().
        $linkedItems = collect();
        if (empty($renewalFilters)) {
            $linkedQuery = $employer->employees()
                // listed like in fetchEmployees() — notified-out employees stay until moved (2026-11-15)
                ->whereHas('renewalLinks', function ($q) {
                    $q->where('resolution_tab_id', $this->currentTab->id);
                })
                ->with(['renewalLinks' => function ($q) {
                    $q->where('resolution_tab_id', $this->currentTab->id);
                }, 'registrationSteps:id,order']);
            if (auth()->user()->can('manage-tickets')) {
                $linkedQuery->withoutGlobalScope('employerTenancy');
            }
            foreach (\App\Services\TwoStageSearch::terms($request) as $searchTerm) {
                $this->applyEmployerSearchToQuery($linkedQuery, $employer, $searchTerm);
            }
            if ($request->filled('employee_pick_id')) {
                $linkedQuery->where('id', (int) $request->input('employee_pick_id'));
            }
            if ($request->has('operator_filter') && $request->operator_filter) {
                if ($request->operator_filter === 'external') {
                    $linkedQuery->whereNotNull('custom_operator_name')->where('custom_operator_name', '!=', '');
                } else {
                    $linkedQuery->where('operator_id', $request->operator_filter);
                }
            }
            if ($request->has('insurance_filter') && $request->insurance_filter) {
                if ($request->insurance_filter === 'none') {
                    $linkedQuery->where(function ($q) {
                        $q->whereNull('insurance_type')->orWhere('insurance_type', '');
                    });
                } else {
                    $linkedQuery->where('insurance_type', $request->insurance_filter);
                }
            }

            $teamFilterScope($linkedQuery);

            $filterVal = $request->input('filter');
            $linkedItems = $linkedQuery->get()->filter(function ($emp) use ($filterVal, $stepOneId, $steps) {
                $link = $emp->renewalLinks->first();
                if (!$link) return false;

                if ($filterVal) {
                    if ($filterVal === 'saved' && $link->status !== 'renewal_completed') return false;
                    if ($filterVal === 'not_started' && ($link->status !== 'renewal_pending' || $emp->registrationSteps->contains('id', $stepOneId))) return false;
                    if (is_numeric($filterVal)) {
                        $highest = $this->highestStepInTab($emp, $steps);
                        if (!$highest || $highest->id != $filterVal) return false;
                    }
                }
                return true;
            })->map(function ($emp) use ($employer) {
                $link = $emp->renewalLinks->first();
                return [
                    'id' => $emp->id,
                    'employer_id' => $emp->employer_id,
                    'name_th' => $emp->employeeNameTh,
                    'name_en' => $emp->employeeNameEn,
                    'title_th' => $emp->employeeTitleTh,
                    'title_en' => $emp->employeeTitleEn,
                    'nationality' => $emp->employeeNationality,
                    'photo' => $emp->employeePhoto ? Storage::disk('public')->url($emp->employeePhoto) : '',
                    'employer_name' => $employer->employerNameTh ?? 'N/A',
                    'insurance_type' => $emp->insurance_type,
                    'passport' => $emp->employeePassport,
                    'production_item_id' => '',
                    'request_ctx' => 'tab:' . $this->currentTab->id, // its "เลขที่คำขอ" is this tab's (2026-12-01)
                    'locked_completed' => $link->status === 'renewal_completed',
                    // Drives the "which statuses do you want to select?" prompt
                    // in smartEmployerSelectAll() — see that function's docblock.
                    'status_group' => $link->status === 'renewal_cancelled'
                        ? 'cancelled'
                        : ($link->status === 'renewal_completed' ? 'completed' : 'pending'),
                ];
            })->values();
        }

        $items = $items->concat($linkedItems)->values();

        return response()->json(['success' => true, 'items' => $items]);
    }

    /**
     * Import View
     */
    public function importView(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $employers = collect();
        if (auth()->user()->can('view-employers')) {
             $employers = Employer::orderBy('employerNameTh')->get(['id', 'employerNameTh', 'employerNameEn']);
        } else {
             $user = auth()->user();
             if ($user->employer) {
                 $employers = collect([$user->employer]);
             }
        }

        // resolution_tab_id must travel with the import form (see
        // employees/import.blade.php's hidden inputs) — without it,
        // ImportEmployeeController::store() creates employees with
        // resolution_tab_id = NULL, which are then invisible in every
        // Renewal tab (every tab's own query filters by its own tab id).
        $request->merge(['target_status' => 'renewal_pending', 'resolution_tab_id' => $this->currentTab->id]);
        session()->flash('finish_route', route('production.renewal.index', ['resolutionTab' => $this->currentTab->id]));

        // Hydrate imported employees from session IDs if available (Restoring Preview Feature)
        $sessionImportedEmployees = collect();
        if (session()->has('imported_employee_ids')) {
            $sessionImportedEmployees = Employee::whereIn('id', session('imported_employee_ids'))->get();
        }

        return view('employees.import', [
            'employers' => $employers,
            'production' => null,
            'back_route' => route('production.renewal.index', ['resolutionTab' => $this->currentTab->id]),
            'sessionImportedEmployees' => $sessionImportedEmployees,
        ]);
    }

    /**
     * Create View
     */
    public function create(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) {
            abort(403);
        }

        $employers = \App\Models\Employer::orderBy('employerNameTh')->get();
        $selectedEmployer = null;

        if ($request->has('employer_id')) {
            $selectedEmployer = \App\Models\Employer::find($request->employer_id);
        }

        return view('production.renewal.create', array_merge([
            'employers' => $employers,
            'employer' => $selectedEmployer,
            'formAction' => route('production.renewal.store', ['resolutionTab' => $this->currentTab->id])
        ], $this->getTabViewData('renewal')));
    }

    /**
     * Store a new renewal step.
     */
    public function storeStep(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $maxOrder = RegistrationStep::renewal()->where('resolution_tab_id', $this->currentTab->id)->max('order') ?? 0;

        $step = RegistrationStep::create([
            'name' => $validated['name'],
            'order' => $maxOrder + 1,
            'type' => 'renewal',
            'resolution_tab_id' => $this->currentTab->id,
        ]);

        return response()->json(['success' => true, 'step' => ['id' => $step->id, 'name' => $step->name, 'order' => $step->order]]);
    }

    /**
     * Update a step (rename/color).
     */
    public function updateStep(Request $request, $resolutionTab, RegistrationStep $step)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $step->update([
            'name' => $validated['name'],
        ]);

        return response()->json(['success' => true]);
    }


    /**
     * Reorder steps.
     */


    public function loadFinancialTab(Request $request, $resolutionTab, Employer $employer)
    {
        // withTrashed: bills of a deleted tab must stay reachable from Finance.
        $this->resolveTab($resolutionTab, 'renewal', true);

        // Permission Check
        if (!auth()->user()->can('view-finance') && !auth()->user()->can('edit-employees')) {
             abort(403);
        }

        // Finance Order Logic (scoped per-tab)
        $financeOrder = $employer->productionOrders()
            ->whereIn('status', ['renewal_resolution', 'renewal_resolution_cancelled'])
            ->where('resolution_tab_id', $this->currentTab->id)
            ->first();

        // Deleted tab: only existing bills may be opened — never start a new order under it.
        if (!$financeOrder && $this->currentTab->trashed()) {
            abort(404);
        }

        if (!$financeOrder) {
            $financeOrder = ProductionOrder::create([
                'employer_id' => $employer->id,
                'resolution_tab_id' => $this->currentTab->id,
                'status'      => 'renewal_resolution',
                'type'         => 'employer',
                'project_name' => 'Renewal Resolution (' . $this->currentTab->name . ') - ' . $employer->employerNameTh,
                'financial_data' => []
            ]);
        }

        if ($financeOrder->financialGroups->isEmpty()) {
            $financeOrder->financialGroups()->create([
                'name' => 'General',
                'financial_data' => $financeOrder->financial_data ?? []
            ]);
        }

        // Load relationships needed for the view
        $financeOrder->load(['financialGroups.transactions.items', 'financialGroups.transactions.payments', 'financialGroups.advanceItems', 'items.employee']);

        // Fetch ALL Active Employees for this employer (ignoring search)
        $query = $employer->employees()
            ->where('resolution_tab_id', $this->currentTab->id)
            ->whereIn('status', ['renewal_pending', 'renewal_completed', 'renewal_cancelled']);
        if (auth()->user()->can('manage-tickets')) {
            $query->withoutGlobalScope('employerTenancy');
        }

        $employees = $query
            ->whereDoesntHave('productionItems', function($q) use ($financeOrder) {
                $q->where('production_order_id', $financeOrder->id);
            })
            ->get();

        // Dual-listed employees — still owned by Registration but also
        // usable in this renewal tab via EmployeeRenewalLink (see
        // batchStats()'s identical comment/pattern above, and
        // fetchEmployees()'s original $linkedQuery). Without this union an
        // employer whose renewal-eligible employees are ALL still
        // Registration-owned shows 0 employees available to bill here even
        // though they're visible in the employer's own drawer.
        $linkedQuery = $employer->employees()
            ->whereHas('renewalLinks', fn ($q) => $q->where('resolution_tab_id', $this->currentTab->id))
            ->whereDoesntHave('productionItems', function ($q) use ($financeOrder) {
                $q->where('production_order_id', $financeOrder->id);
            });
        if (auth()->user()->can('manage-tickets')) {
            $linkedQuery->withoutGlobalScope('employerTenancy');
        }

        $employees = $employees->concat($linkedQuery->get());

        return view('production.partials.financial-tab', [
            'production' => $financeOrder,
            'employeeCount' => $employees->count(),
            'employees' => $employees
        ]);
    }
    public function reorderSteps(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $request->validate([
            'order' => 'required|array',
            'order.*' => 'exists:registration_steps,id',
            'handle_step_one_behavior' => 'nullable|string|in:auto_tick,none',
        ]);

        $order = $request->input('order');
        $behavior = $request->input('handle_step_one_behavior', 'none');

        DB::transaction(function () use ($order, $behavior) {
            // Handle Step 1 Change Logic
            if ($behavior === 'auto_tick') {
                // resolution_tab_id required — without it this can pick up
                // another tab's step 1 entirely, then auto-tick every
                // employee who ever completed THAT unrelated step.
                $oldStepOne = RegistrationStep::renewal()->where('resolution_tab_id', $this->currentTab->id)->orderBy('order')->first();
                $newStepOneId = $order[0] ?? null;

                if ($oldStepOne && $newStepOneId && $oldStepOne->id != $newStepOneId) {
                    // Find active employees (those who have the OLD Step 1 completed)
                    $employeesToUpdate = Employee::whereHas('registrationSteps', function($q) use ($oldStepOne) {
                        $q->where('registration_steps.id', $oldStepOne->id);
                    })->get();

                    // Sync the NEW Step 1 for them
                    foreach ($employeesToUpdate as $emp) {
                        $emp->registrationSteps()->syncWithoutDetaching([
                            $newStepOneId => ['completed_at' => now()]
                        ]);
                    }
                }
            }

            // Update Orders
            foreach ($order as $index => $id) {
                RegistrationStep::where('id', $id)->update(['order' => $index + 1]);
            }
        });

        return response()->json(['success' => true]);
    }

    /**
     * Delete a step.
     */
    public function destroyStep($resolutionTab, RegistrationStep $step)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $step->delete();
        return response()->json(['success' => true]);
    }

    /**
     * Store a newly created renewal employee.
     */
    public function store(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) {
            abort(403);
        }

        // Copy of validation from EmployeeController@store
        $validated = $request->validate([
            'employer_id' => 'required|exists:employers,id',
            'passportType' => 'nullable|string|max:255',
            'employeeTitleTh' => 'nullable|string|max:255',
            'employeeNameTh' => 'nullable|string|max:255',
            'employeeTitleEn' => 'nullable|string|max:255',
            'employeeNameEn' => 'required|string|max:255',
            'department' => 'nullable|string|max:255',
            'height' => 'nullable|string|max:255',
            'weight' => 'nullable|string|max:255',
            'father_name' => 'nullable|string|max:255',
            'mother_name' => 'nullable|string|max:255',
            'employeeGender' => 'nullable|string|max:255',
            'employeeDob' => 'nullable|date',
            'employeeAge' => 'nullable|integer',
            'employeePhone' => 'nullable|string|max:255',
            'employeeNationality' => 'nullable|string|max:255',
            'passport_type_cambodia' => 'nullable|string|max:255',
            'employeePassport' => 'nullable|string|max:255',
            'passport_issue_place' => 'nullable|string|max:255',
            'passport_issue_date' => 'nullable|date',
            'passportExpiryDate' => 'nullable|date',
            'pinkCardNo' => 'nullable|string|max:255',
            'visaType' => 'nullable|string|max:255',
            // on the new-employee form but not saved from here before (2026-11-03)
            'name_suffix' => 'nullable|string|max:255',
            'visaEndorsementDate' => 'nullable|date',
            'visaEndorsementNo' => 'nullable|string|max:50',
            'workPermitIssueDate' => 'nullable|date',
            'insurance_document_path_social' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'insurance_document_path_hospital' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'visa_issue_place' => 'nullable|string|max:255',
            'visaExpiryDate' => 'nullable|date',
            'job_title' => 'nullable|string|max:255',
            'job_description' => 'nullable|string',
            'outsource_code' => 'nullable|string|max:255',
            'employee_reference_id' => 'nullable|string|max:255',
            'startDate' => 'nullable|date',
            'employeeWorkPermit' => 'nullable|string|max:255',
            'workPermitExpiryDate' => 'nullable|date',
            'workPermitType' => 'nullable|string|max:255',
            'workPermitMOUGroup' => 'nullable|string|max:255',
            'workPermitMOUGroupOther' => 'nullable|string|max:255',
            'ninetyDayReportDate' => 'nullable|date',
            'name_list_number' => 'nullable|string|max:255',
            'request_number' => 'nullable|string|max:255',
            'employee_id_number' => 'nullable|string|max:255',
            'tax_id_number' => 'nullable|string|max:255',
            'employer_employee_id' => 'nullable|string|max:255',
            'insurance_type' => 'nullable|string|max:255',
            'insurance_detail' => 'nullable|string',
            'insurance_expiry_date' => 'nullable|date',
            'social_security_number' => 'nullable|string|max:255',
            'sso_issue_date' => 'nullable|date',
            'sso_expiry_date' => 'nullable|date',
            'insurance_detail_hospital' => 'nullable|string|max:255',
            'insurance_detail_private' => 'nullable|string|max:255',
            'insurance_expiry_date_private' => 'nullable|string|max:255',
            'insurance_expiry_date_hospital' => 'nullable|string|max:255',
            'insurance_detail_social' => 'nullable|string|max:255',
            'medical_hospital_name' => 'nullable|string|max:255',
            'bank_name' => 'nullable|string|max:255',
            'bank_account_number' => 'nullable|string|max:255',
            'employeeEmail' => 'nullable|email|max:255|unique:employees,email',
            'employeePassword' => 'nullable|string|min:8',
            'other_doc_1_desc' => 'nullable|string|max:255',
            'other_doc_2_desc' => 'nullable|string|max:255',
            'other_doc_3_desc' => 'nullable|string|max:255',
            'other_doc_4_desc' => 'nullable|string|max:255',
            'other_doc_5_desc' => 'nullable|string|max:255',
            'other_doc_6_desc' => 'nullable|string|max:255',
            'other_doc_7_desc' => 'nullable|string|max:255',
            'other_doc_8_desc' => 'nullable|string|max:255',
            'other_doc_9_desc' => 'nullable|string|max:255',
            'other_doc_10_desc' => 'nullable|string|max:255',
            'employeePhoto' => 'nullable|image|max:2048',
            'insurance_document_path' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'insurance_document_path_private' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'medical_certificate_path' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_1' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_2' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_3' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_4' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_5' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_6' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_7' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_8' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_9' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_10' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_11' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_12' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_13' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_14' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_15' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_16' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_17' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employee_doc_18' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
        ]);

        // Forced Status
        $validated['status'] = 'renewal_pending';
        $validated['resolution_tab_id'] = $this->currentTab->id;

        // Insurance Mapping (Same as EmployeeController)
        $validated['insuranceType'] = $validated['insurance_type'] ?? null;

        if ($validated['insuranceType'] === 'ประกันสังคม') {
            $validated['socialSecurityNumber'] = $validated['social_security_number'] ?? null;
            $validated['hospitalName'] = $validated['insurance_detail_social'] ?? null;
            $validated['sso_issue_date'] = $validated['sso_issue_date'] ?? null;
            $validated['sso_expiry_date'] = $validated['sso_expiry_date'] ?? null;
            $validated['insuranceCompany'] = null;
            $validated['insuranceExpiryDate'] = null;
        } elseif ($validated['insuranceType'] === 'ประกันเอกชน') {
            $validated['insuranceCompany'] = $validated['insurance_detail_private'] ?? null;
            $validated['insuranceExpiryDate'] = $validated['insurance_expiry_date_private'] ?? null;
            $validated['socialSecurityNumber'] = null;
            $validated['hospitalName'] = null;
            $validated['sso_issue_date'] = null;
            $validated['sso_expiry_date'] = null;
        } elseif ($validated['insuranceType'] === 'ประกันโรงพยาบาล') {
            $validated['hospitalName'] = $validated['insurance_detail_hospital'] ?? null;
            $validated['insuranceExpiryDate'] = $validated['insurance_expiry_date_hospital'] ?? null;
            $validated['socialSecurityNumber'] = null;
            $validated['insuranceCompany'] = null;
            $validated['sso_issue_date'] = null;
            $validated['sso_expiry_date'] = null;
        } else {
            $validated['socialSecurityNumber'] = null;
            $validated['hospitalName'] = null;
            $validated['insuranceCompany'] = null;
            $validated['insuranceExpiryDate'] = null;
            $validated['sso_issue_date'] = null;
            $validated['sso_expiry_date'] = null;
        }

        // Prevent email from being overwritten with null during partial updates
        if (array_key_exists('employeeEmail', $validated)) {
            $validated['email'] = $validated['employeeEmail'];
            unset($validated['employeeEmail']);
        } else {
            unset($validated['employeeEmail']);
        }

        if (!empty($validated['employeePassword'])) {
            $validated['password'] = $validated['employeePassword'];
        } else if (array_key_exists('employeePassword', $validated) && empty($validated['employeePassword'])) {
            // Do not clear the password if it's explicitly submitted as empty,
            // or if it's missing from the form completely.
            unset($validated['password']);
        }
        unset($validated['employeePassword']);

        // Prevent outsource_code from being cleared out by inline updates
        if (!array_key_exists('outsource_code', $request->all())) {
            unset($validated['outsource_code']);
        }

        // File Uploads
        $fileFields = [
            'employeePhoto', 'insurance_document_path','insurance_document_path_private', 'medical_certificate_path',
            'employee_doc_1', 'employee_doc_2', 'employee_doc_3', 'employee_doc_4',
            'employee_doc_5', 'employee_doc_6', 'employee_doc_7', 'employee_doc_8',
            'employee_doc_9', 'employee_doc_10', 'employee_doc_11', 'employee_doc_12',
            'employee_doc_13', 'employee_doc_14', 'employee_doc_15', 'employee_doc_16',
            'employee_doc_17', 'employee_doc_18'
        ];

        foreach ($fileFields as $field) {
            if ($request->hasFile($field)) {
                $file = $request->file($field);
                $filename = Str::random(20) . '.' . $file->getClientOriginalExtension();
                $path = $file->storeAs("employee_files/{$validated['employer_id']}", $filename, 'public');
                $validated[$field] = $path;
            }
        }

        // Same as the Employees menu (EmployeeController::store): the social-security
        // "hospital right" box and the social-security / hospital document slots
        // belong in insurance_detail / insurance_document_path (lost before, 2026-11-03).
        if (($validated['insurance_type'] ?? null) === 'ประกันสังคม' && ! empty($validated['insurance_detail_social']) && empty($validated['insurance_detail'])) {
            $validated['insurance_detail'] = $validated['insurance_detail_social'];
        }
        $insuranceSlot = \App\Http\Controllers\EmployeeController::newEmployeeInsuranceSlot($request);
        if ($insuranceSlot && empty($validated['insurance_document_path'])) {
            $file = $request->file($insuranceSlot);
            $validated['insurance_document_path'] = $file->storeAs("employee_files/{$validated['employer_id']}", Str::random(20) . '.' . $file->getClientOriginalExtension(), 'public');
        }
        unset($validated['insurance_document_path_social'], $validated['insurance_document_path_hospital']);

        Employee::create($validated);

        return redirect()->route('production.renewal.operations', ['resolutionTab' => $this->currentTab->id, 'highlight_employer_id' => $validated['employer_id']])
                         ->with('success', 'Renewal Employee created successfully.');
    }

    /**
     * Save Configuration & Auto-Import by Expiry
     */
    public function configureExpiry(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $request->validate([
            'target_expiry_date' => 'required|date',
        ]);

        $date = $request->target_expiry_date;
        $tabId = $this->currentTab->id;

        // 1. Save Config (per-tab)
        SystemConfig::updateOrCreate(
            ['key' => 'renewal_target_expiry_date_' . $tabId],
            ['value' => $date]
        );

        // 2. Sync Employees — assign/move to this tab
        $newlyAdded = 0;
        $reassigned = 0;
        $linked = 0;

        DB::transaction(function() use ($date, $tabId, &$newlyAdded, &$reassigned, &$linked) {
            // Find all employees with matching expiry, excluding MOU types
            $baseQuery = Employee::where(function($q) use ($date) {
                $q->whereDate('workPermitExpiryDate', $date)
                  ->orWhereDate('visaExpiryDate', $date);
            })
            ->where(function($q) {
                $q->whereNull('workPermitMOUGroup')
                  ->orWhere('workPermitMOUGroup', 'not like', '%MOU%');
            });

            // Group A: Newly added (not currently in any resolution process)
            $newEmployees = (clone $baseQuery)
                ->whereNotIn('status', [
                    'renewal_pending', 'renewal_completed', 'renewal_cancelled',
                    'registration_pending', 'registration_completed', 'registration_cancelled'
                ])->pluck('id');
            $newlyAdded = $newEmployees->count();

            if ($newlyAdded > 0) {
                Employee::whereIn('id', $newEmployees)->update([
                    'status' => 'renewal_pending',
                    'resolution_tab_id' => $tabId,
                ]);
            }

            // Group B: Reassigned (currently renewal_pending in OTHER tabs — move them here)
            // Skip completed/cancelled to preserve finalized work
            $reassignEmployees = (clone $baseQuery)
                ->where('status', 'renewal_pending')
                ->where(function($q) use ($tabId) {
                    $q->whereNull('resolution_tab_id')
                      ->orWhere('resolution_tab_id', '!=', $tabId);
                })
                ->pluck('id');
            $reassigned = $reassignEmployees->count();

            if ($reassigned > 0) {
                Employee::whereIn('id', $reassignEmployees)->update([
                    'resolution_tab_id' => $tabId,
                ]);
            }

            // Group C: Registration-Resolution employees whose dates match too —
            // dual-list them via a link instead of touching their real
            // status/resolution_tab_id (they stay fully intact in Registration
            // Resolution — the two menus are separate jobs, owner 2026-12-18).
            // See EmployeeRenewalLink's docblock.
            $registrationMatches = (clone $baseQuery)
                ->whereIn('status', ['registration_pending', 'registration_completed', 'registration_cancelled'])
                ->pluck('id');

            foreach ($registrationMatches as $empId) {
                $link = \App\Models\EmployeeRenewalLink::firstOrCreate(
                    ['employee_id' => $empId, 'resolution_tab_id' => $tabId],
                    ['status' => 'renewal_pending']
                );
                if ($link->wasRecentlyCreated) {
                    $linked++;
                }
            }
        });

        $total = $newlyAdded + $reassigned + $linked;
        $msg = "บันทึกการตั้งค่าเรียบร้อย — นำเข้าลูกจ้าง {$total} ราย (ใหม่ {$newlyAdded}, ย้ายจาก tab อื่น {$reassigned}, เชื่อมจากมติลงทะเบียน {$linked})";

        return redirect()->route('production.renewal.index', ['resolutionTab' => $this->currentTab->id])
            ->with('success', $msg);
    }

    /**
     * API: Search employees already in the system under a specific
     * employer, for the "Add Employee" modal's "Search Internal" tab. Used
     * to pull an EXISTING employee into the currently-open renewal tab
     * (see addExisting() below) instead of re-entering them from scratch.
     *
     * Unlike WorkflowController::searchGlobalEmployees()/
     * searchResignedEmployees() (which this mirrors for the field list),
     * employer_id here is MANDATORY, not an optional filter — an employee
     * must belong to the employer selected in the modal to ever be a valid
     * result, matching how Renewal Resolution is always employer-scoped.
     */
    public function searchExistingEmployees(Request $request, $resolutionTab, $employerId)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $search = trim((string) $request->input('q', ''));

        $query = Employee::withoutGlobalScope('employerTenancy')
            ->where('employer_id', $employerId)
            ->whereNull('terminated_at')
            ->with('employer');

        if ($search !== '') {
            $term = "%{$search}%";
            $query->where(function ($q) use ($term) {
                $q->where('employeeNameTh', 'like', $term)
                  ->orWhere('employeeNameEn', 'like', $term)
                  ->orWhere('name_suffix', 'like', $term)
                  ->orWhere('employeePassport', 'like', $term)
                  ->orWhere('employeeWorkPermit', 'like', $term)
                  ->orWhere('employee_id_number', 'like', $term)
                  ->orWhere('name_list_number', 'like', $term)
                  ->orWhere('employer_employee_id', 'like', $term);
            });
        }

        $employees = $query->orderBy('employeeNameTh')->limit(50)->get();

        return response()->json($employees->map(function (Employee $employee) {
            return [
                'id' => $employee->id,
                'employeeNameTh' => $employee->employeeNameTh,
                'employeeNameEn' => $employee->employeeNameEn,
                'employeePassport' => $employee->employeePassport,
                'name_list_number' => $employee->name_list_number,
                'status' => $employee->status,
                'photo_url' => $employee->photo_url,
                'employer' => $employee->employer ? [
                    'employerNameTh' => $employee->employer->employerNameTh,
                    'employerNameEn' => $employee->employer->employerNameEn,
                ] : null,
            ];
        }));
    }

    /**
     * API: Attach one or more EXISTING employees (found via
     * searchExistingEmployees() above) into the currently-open renewal
     * tab. Re-validates employer_id server-side for every employee (the
     * client-side search already scopes by employer, but a request could
     * be forged) — any employee that doesn't actually belong to the given
     * employer is silently skipped, never attached.
     */
    public function addExisting(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $validated = $request->validate([
            'employer_id' => 'required|exists:employers,id',
            'employee_ids' => 'required|array|min:1',
            'employee_ids.*' => 'integer',
        ]);

        $tabId = $this->currentTab->id;
        $attached = 0;
        $skipped = 0;

        DB::transaction(function () use ($validated, $tabId, &$attached, &$skipped) {
            $employees = Employee::withoutGlobalScope('employerTenancy')
                ->whereIn('id', $validated['employee_ids'])
                ->where('employer_id', $validated['employer_id'])
                ->whereNull('terminated_at')
                ->get();

            $skipped = count($validated['employee_ids']) - $employees->count();

            foreach ($employees as $employee) {
                if ($this->attachExistingEmployeeToTab($employee, $tabId)) {
                    $attached++;
                }
            }
        });

        return response()->json([
            'success' => true,
            'attached' => $attached,
            'skipped' => $skipped,
            'message' => "เพิ่มลูกจ้างเข้ามติต่ออายุนี้แล้ว {$attached} ราย" . ($skipped > 0 ? " (ข้าม {$skipped} รายที่ไม่ตรงเงื่อนไข)" : ''),
        ]);
    }

    /**
     * Attach a single existing Employee into resolution tab $tabId — the
     * same 3-way decision configureExpiry() applies in bulk (by expiry
     * date), extracted here so a manually-picked single employee (via
     * addExisting() above) gets identical, correct tab-scoping:
     *   - Registration-status → dual-list via EmployeeRenewalLink, their
     *     real status/resolution_tab_id is never touched (both menus at
     *     once — owner, 2026-12-18).
     *   - renewal_pending in a DIFFERENT tab → moved (resolution_tab_id
     *     reassigned) into this tab.
     *   - No resolution status yet → pulled straight in.
     *   - Already in this tab → no-op.
     * Returns true if something changed, false if it was already in this
     * tab (nothing to do).
     */
    protected function attachExistingEmployeeToTab(Employee $employee, int $tabId): bool
    {
        $registrationStatuses = ['registration_pending', 'registration_completed', 'registration_cancelled'];

        if (in_array($employee->status, $registrationStatuses, true)) {
            $link = \App\Models\EmployeeRenewalLink::firstOrCreate(
                ['employee_id' => $employee->id, 'resolution_tab_id' => $tabId],
                ['status' => 'renewal_pending']
            );
            return $link->wasRecentlyCreated;
        }

        if ($employee->status === 'renewal_pending') {
            if ((int) $employee->resolution_tab_id === $tabId) {
                return false; // already here
            }
            $employee->update(['resolution_tab_id' => $tabId]);
            return true;
        }

        // No resolution status yet — pull straight in.
        $employee->update(['status' => 'renewal_pending', 'resolution_tab_id' => $tabId]);
        return true;
    }

    /**
     * API: Update Appointment Date & Location
     *
     * Scoped to the current ResolutionTab (EmployeeAppointment, keyed by
     * employee_id + resolution_tab_id) instead of writing to the employee's
     * own appointment_date/location columns — those are shared by every
     * menu/tab that touches this Employee row, so writing there would leak
     * this appointment into Registration Resolution (or any OTHER Renewal
     * tab this employee is dual-listed into, since Renewal supports
     * multiple user-created tabs). See
     * database/migrations/2026_10_10_000007_create_employee_appointments_table.php.
     */
    public function updateAppointment(Request $request, $resolutionTab, Employee $employee)
    {
        $tab = $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) {
            abort(403);
        }

        $request->validate([
            'appointment_date' => 'nullable|date',
            'appointment_location' => 'nullable|string|max:255',
        ]);

        $appointment = EmployeeAppointment::firstOrNew([
            'employee_id' => $employee->id,
            'resolution_tab_id' => $tab->id,
        ]);

        $data = [];
        $isUpdated = false;

        if ($request->has('appointment_date')) {
            $data['appointment_date'] = $request->appointment_date;
            if ($appointment->appointment_date != $request->appointment_date) {
                $isUpdated = true;
            }
        }
        if ($request->has('appointment_location')) {
            $data['appointment_location'] = $request->appointment_location;
            if ($appointment->appointment_location != $request->appointment_location) {
                $isUpdated = true;
            }
        }

        if ($isUpdated) {
            $data['appointment_updated_by'] = auth()->id();
            $data['appointment_updated_at'] = now();
        }

        $appointment->fill($data);
        $appointment->save();

        return response()->json([
            'success' => true,
            'appointment_updated_by_name' => auth()->user()->name,
            'appointment_updated_at_human' => now()->diffForHumans()
        ]);
    }

    /**
     * Assign or clear one employee's team for this tab — see
     * EmployeeTeamAssignment's docblock. Ported from Workflow's
     * WorkflowController::updateGroup() (the live "จัดทีม" feature there),
     * scoped by resolution_tab_id instead of production_order_id.
     */
    public function updateEmployeeTeam(Request $request, $resolutionTab, Employee $employee)
    {
        $tab = $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) {
            abort(403);
        }

        $validated = $request->validate(['team_name' => 'nullable|string|max:255']);
        $teamName = trim((string) ($validated['team_name'] ?? ''));

        // A finished employee keeps the team they finished in (searchable in the history popup).
        if (in_array($employee->id, $this->finishedEmployeeIds($tab->id, (int) $employee->employer_id), true)) {
            return response()->json(['success' => false, 'message' => __('Finished employees keep the team they finished in.')], 422);
        }

        if ($teamName === '') {
            \App\Models\EmployeeTeamAssignment::where('employee_id', $employee->id)
                ->where('resolution_tab_id', $tab->id)
                ->delete();
        } else {
            \App\Models\EmployeeTeamAssignment::updateOrCreate(
                ['employee_id' => $employee->id, 'resolution_tab_id' => $tab->id],
                ['employer_id' => $employee->employer_id, 'team_name' => $teamName]
            );
        }

        return response()->json(['success' => true]);
    }

    /**
     * Rename a team across every employee under this employer, in this tab,
     * who shares the name — ported from WorkflowController::renameGroup(),
     * additionally scoped by employer_id (see EmployeeTeamAssignment's
     * docblock: team names are a per-employer vocabulary).
     */
    public function renameTeam(Request $request, $resolutionTab)
    {
        $tab = $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) {
            abort(403);
        }

        $data = $request->validate([
            'employer_id' => 'required|exists:employers,id',
            'old_name' => 'required|string|max:255',
            'new_name' => 'required|string|max:255',
        ]);

        // Finished employees keep the team name they finished under.
        \App\Models\EmployeeTeamAssignment::where('resolution_tab_id', $tab->id)
            ->where('employer_id', $data['employer_id'])
            ->where('team_name', $data['old_name'])
            ->whereNotIn('employee_id', $this->finishedEmployeeIds($tab->id, (int) $data['employer_id']))
            ->update(['team_name' => $data['new_name']]);

        return response()->json(['success' => true]);
    }

    /**
     * Clear a team label across every employee under this employer, in this
     * tab, who shares the name — ported from WorkflowController::
     * deleteGroup(). Only clears the label; employees are never touched.
     */
    public function deleteTeam(Request $request, $resolutionTab)
    {
        $tab = $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) {
            abort(403);
        }

        $data = $request->validate([
            'employer_id' => 'required|exists:employers,id',
            'name' => 'required|string|max:255',
        ]);

        // Finished employees keep the team name they finished under.
        \App\Models\EmployeeTeamAssignment::where('resolution_tab_id', $tab->id)
            ->where('employer_id', $data['employer_id'])
            ->where('team_name', $data['name'])
            ->whereNotIn('employee_id', $this->finishedEmployeeIds($tab->id, (int) $data['employer_id']))
            ->delete();

        return response()->json(['success' => true]);
    }

    /**
     * Distinct team names currently in use under this employer, in this tab
     * — fetched fresh each time the "จัดทีม" modal opens, instead of
     * scraped from whatever happens to be rendered in the DOM (Workflow's
     * version does that, but it only works there because a whole order's
     * items are always fully rendered at once; Registration/Renewal's
     * employee list is AJAX-paginated per employer, so nowhere near every
     * team would ever be visible in the DOM at once).
     */
    public function teamNames(Request $request, $resolutionTab)
    {
        $tab = $this->resolveTab($resolutionTab, 'renewal');

        $data = $request->validate(['employer_id' => 'required|exists:employers,id']);

        return response()->json(['names' => $this->getTabTeamNames($tab->id, (int) $data['employer_id'])]);
    }

    /**
     * API: Toggle Appointment Complete
     */
    public function toggleAppointmentComplete(Request $request, $resolutionTab, Employee $employee)
    {
        $tab = $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) {
            abort(403);
        }

        $appointment = EmployeeAppointment::firstOrNew([
            'employee_id' => $employee->id,
            'resolution_tab_id' => $tab->id,
        ]);

        $appointment->appointment_completed_at = $appointment->appointment_completed_at ? null : now();
        $appointment->save();

        return response()->json(['success' => true, 'completed_at' => $appointment->appointment_completed_at]);
    }

    /**
     * API: Update Notification Settings
     */
    public function updateNotificationSettings(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('manage-settings')) {
            abort(403);
        }

        $request->validate([
            'notify_days_advance' => 'required|integer|min:0|max:365'
        ]);

        NotificationSetting::updateOrCreate(
            ['notification_type' => 'renewal_appointment'],
            ['days_before_expiry' => $request->notify_days_advance, 'is_enabled' => true]
        );

        return response()->json(['success' => true]);
    }

    /**
     * API: Get Calendar Data (Counts per day)
     */
    public function getCalendarData(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $month = $request->input('month', now()->month);
        $year = $request->input('year', now()->year);

        $start = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $end = Carbon::createFromDate($year, $month, 1)->endOfMonth();

        $tabId = $this->currentTab->id;
        $query = $this->inTabForAppointments(Employee::query(), $tabId);
        if (auth()->user()->can('manage-tickets')) {
            $query->withoutGlobalScope('employerTenancy');
        }

        // Joined (not whereHas) so appointment_date can be SELECTed/GROUPed
        // by directly — scoped to this tab via the join condition. NOTE:
        // primary and dual-listed employees (inTabForAppointments).
        $counts = $query
            ->join('employee_appointments', function ($join) use ($tabId) {
                $join->on('employee_appointments.employee_id', '=', 'employees.id')
                    ->where('employee_appointments.resolution_tab_id', $tabId);
            })
            ->select(DB::raw('DATE(employee_appointments.appointment_date) as date'), DB::raw('count(*) as count'))
            ->whereBetween('employee_appointments.appointment_date', [$start, $end])
            ->whereNull('employee_appointments.appointment_completed_at') // Exclude completed appointments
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
    public function getAppointmentsByDate(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $request->validate(['date' => 'required|date']);
        $date = Carbon::parse($request->date);

        $tabId = $this->currentTab->id;
        $query = $this->inTabForAppointments(Employee::query(), $tabId);
        if (auth()->user()->can('manage-tickets')) {
            $query->withoutGlobalScope('employerTenancy');
        }

        // Joined (not whereHas), and employee_appointments' own columns
        // selected aliased over employees.* — so every existing read of
        // $employee->appointment_date/location/completed_at in
        // day_appointments_list.blade.php stays correct for this tab
        // without needing to change that view.
        $employees = $query
            ->join('employee_appointments', function ($join) use ($tabId) {
                $join->on('employee_appointments.employee_id', '=', 'employees.id')
                    ->where('employee_appointments.resolution_tab_id', $tabId);
            })
            ->select(
                'employees.*',
                'employee_appointments.appointment_date as appointment_date',
                'employee_appointments.appointment_location as appointment_location',
                'employee_appointments.appointment_completed_at as appointment_completed_at'
            )
            ->whereDate('employee_appointments.appointment_date', $date)
            ->whereNull('employee_appointments.appointment_completed_at')
            ->with(['employer'])
            ->orderBy('employee_appointments.appointment_date')
            ->get();

        $this->applyTabRequestNumbers($employees, $tabId);

        $steps = RegistrationStep::renewal()->where('resolution_tab_id', $tabId)->orderBy('order')->get();

        $html = view('production.renewal.partials.day_appointments_list', compact('employees', 'steps', 'tabId'))->render();

        return response()->json(['html' => $html]);
    }

    /**
     * Search this tab's appointments across every upcoming date (not just
     * one day) by employer/employee name, passport, ID no., etc. — reuses
     * applySearchToQuery(), the same matching logic as the operations list's
     * own search box. Groups matches by date. Renders each match with
     * search_appointment_card.blade.php rather than the normal
     * day_appointments_list partial — that one's bulk-select toolbar and
     * inline search bar use fixed element ids, which would collide if the
     * partial were repeated once per matching date.
     */
    public function searchAppointments(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $search = trim((string) $request->input('q', ''));
        if ($search === '') {
            return response()->json(['html' => '', 'count' => 0]);
        }

        // a date clicked on this tab's own calendar first (2026-12-02): search narrows to
        // that one day instead of every date — cleared on the client to search the whole tab again.
        $date = $request->filled('date') ? $request->input('date') : null;

        $tabId = $this->currentTab->id;
        $base = $this->inTabForAppointments(Employee::query(), $tabId);
        if (auth()->user()->can('manage-tickets')) {
            $base->withoutGlobalScope('employerTenancy');
        }
        $this->applySearchToQuery($base, $search);

        $joinAppointments = function ($query) use ($tabId) {
            return $query->join('employee_appointments', function ($join) use ($tabId) {
                $join->on('employee_appointments.employee_id', '=', 'employees.id')
                    ->where('employee_appointments.resolution_tab_id', $tabId);
            })->whereNull('employee_appointments.appointment_completed_at');
        };

        $dates = $joinAppointments((clone $base))
            ->selectRaw('DATE(employee_appointments.appointment_date) as d')
            ->when($date, fn ($q) => $q->whereDate('employee_appointments.appointment_date', $date))
            ->distinct()
            ->orderBy('d')
            ->pluck('d');

        $html = '';
        $totalCount = 0;
        foreach ($dates as $date) {
            $employees = $joinAppointments((clone $base))
                ->whereDate('employee_appointments.appointment_date', $date)
                ->with(['employer'])
                ->orderBy('employee_appointments.appointment_date')
                ->select('employees.*', 'employee_appointments.appointment_date as appointment_date', 'employee_appointments.appointment_location as appointment_location', 'employee_appointments.appointment_completed_at as appointment_completed_at')
                ->get();

            $this->applyTabRequestNumbers($employees, $tabId);
            $totalCount += $employees->count();

            $html .= view('partials.appointment_reminder._date_header', [
                'dateLabel' => Carbon::parse($date)->translatedFormat('j F Y'),
                'count' => $employees->count(),
            ])->render();
            $html .= '<div class="row g-3 mb-2">';
            foreach ($employees as $employee) {
                $html .= view('production.renewal.partials.search_appointment_card', compact('employee', 'tabId'))->render();
            }
            $html .= '</div>';
        }

        if ($dates->isEmpty()) {
            $html = view('partials.appointment_reminder._no_results')->render();
        }

        return response()->json(['html' => $html, 'count' => $totalCount]);
    }

    /**
     * API: Update Resolution Auto-Settings
     */
    /**
     * Build a {key => value} map for a resolution group's auto-settings, with per-tab keys
     * ({key}__tab_{id}) taking precedence over the legacy global key.
     *
     * The view templates index by the global key name (e.g. 'renewal_auto_visa_expiry'),
     * so this helper exposes the per-tab value under the global key name — no view changes.
     */
    protected function resolvePerTabSettings($settingsCollection, string $group, int $tabId): array
    {
        $byKey = $settingsCollection->pluck('value', 'key')->toArray();
        $suffix = "__tab_{$tabId}";

        $resolved = [];
        foreach (['visa_expiry', 'work_permit_expiry', 'mou_group'] as $field) {
            $globalKey = "{$group}_auto_{$field}";
            $perTabKey = $globalKey . $suffix;
            // per-tab wins; fall back to legacy global
            $resolved[$globalKey] = $byKey[$perTabKey] ?? ($byKey[$globalKey] ?? null);
        }

        // Also expose any other keys (e.g. unknown fields the view might use) using legacy values
        foreach ($byKey as $k => $v) {
            if (!array_key_exists($k, $resolved) && !str_contains($k, '__tab_')) {
                $resolved[$k] = $v;
            }
        }

        return $resolved;
    }

    public function updateResolutionSettings(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('manage-settings')) {
            abort(403);
        }

        $request->validate([
            'auto_work_permit_expiry' => 'nullable|date',
            'auto_visa_expiry' => 'nullable|date',
            'auto_mou_group' => 'nullable|string|max:255',
        ]);

        $group = 'renewal';
        $tabId = $this->currentTab->id;
        $suffix = "__tab_{$tabId}";

        SystemSetting::updateOrCreate(
            ['key' => "{$group}_auto_work_permit_expiry{$suffix}"],
            ['value' => $request->auto_work_permit_expiry, 'group' => $group]
        );

        SystemSetting::updateOrCreate(
            ['key' => "{$group}_auto_visa_expiry{$suffix}"],
            ['value' => $request->auto_visa_expiry, 'group' => $group]
        );

        SystemSetting::updateOrCreate(
            ['key' => "{$group}_auto_mou_group{$suffix}"],
            ['value' => $request->auto_mou_group, 'group' => $group]
        );

        return response()->json(['success' => true]);
    }

    // --- Actions (Finalize, Cancel, etc.) ---

    /**
     * Update progress (Toggle a step for an employee).
     */
    public function updateProgress(Request $request, $resolutionTab, $employeeId)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('update-progress-steps')) {
            abort(403);
        }

        try {
            $employeeQuery = Employee::query();
            if (auth()->user()->can('manage-tickets')) {
                $employeeQuery->withoutGlobalScope('employerTenancy');
            }
            $employee = $employeeQuery->findOrFail($employeeId);

            $validated = $request->validate([
                'step_id' => 'required|exists:registration_steps,id',
                'completed' => 'required|boolean',
            ]);

            DB::beginTransaction();

            $stepName = \App\Models\RegistrationStep::find($validated['step_id'])?->name ?? 'ขั้นตอน #' . $validated['step_id'];

            if ($validated['completed']) {
                $employee->registrationSteps()->syncWithoutDetaching([
                    $validated['step_id'] => ['completed_at' => now()]
                ]);
            } else {
                $employee->registrationSteps()->detach($validated['step_id']);
            }

            // Bump the employer's production_orders for this resolution tab so the
            // sort in the index view (MAX(production_orders.updated_at) DESC) surfaces
            // this employer card to the top on next page load. Pivot sync alone doesn't
            // touch any order, so we update them directly here.
            \App\Models\ProductionOrder::where('employer_id', $employee->employer_id)
                ->where('resolution_tab_id', $this->currentTab->id)
                ->update(['updated_at' => now()]);

            // Log step change as activity on the employee
            ActivityLogHelper::logAction('update', ($validated['completed'] ? 'ติ๊กขั้นตอน' : 'ยกเลิกติ๊กขั้นตอน') . ' "' . $stepName . '" ลูกจ้าง ' . ($employee->employeeNameTh ?: $employee->employeeNameEn), Employee::class, $employee->id, [
                'step_id' => $validated['step_id'],
                'step_name' => $stepName,
                'completed' => $validated['completed'],
            ]);

            DB::commit();

            // --- Recalculate Stats for Response (Highest Step Logic) ---
            $steps = RegistrationStep::renewal()->where('resolution_tab_id', $this->currentTab->id)->orderBy('order')->get();
            $stepOneId = $steps->sortBy('order')->first()?->id;

            ['stats' => $globalStats, 'notStarted' => $globalNotStarted] = $this->computeGlobalStepStats($request, $steps, $stepOneId);

            // Also get daily check and appointments logic for toggle step
            $globalQuery = Employee::query();
            if (auth()->user()->can('manage-tickets')) {
                $globalQuery->withoutGlobalScope('employerTenancy');
            }
            $globalQuery->whereNull('deleted_at');
            foreach (\App\Services\TwoStageSearch::terms($request) as $searchTerm) {
                $this->applySearchToQuery($globalQuery, $searchTerm);
            }
            \App\Services\TwoStageSearch::applyEmployeePicks($globalQuery, $request);
            $activeStatuses = ['renewal_pending', 'renewal_completed'];

            // Column reference redirected to the new per-tab appointments
            // table only — deliberately NOT scoped to resolution_tab_id
            // here, matching this global/daily-check block's pre-existing
            // (un-scoped) behavior exactly.
            $globalAppointmentsPending = (clone $globalQuery)
                ->whereIn('status', $activeStatuses)
                ->whereHas('appointments', function ($aq) {
                    $aq->whereNotNull('appointment_date')->whereNull('appointment_completed_at');
                })
                ->count();

            $globalAppointmentsCompleted = (clone $globalQuery)
                ->whereIn('status', $activeStatuses)
                ->whereHas('appointments', function ($aq) {
                    $aq->whereNotNull('appointment_date')->whereNotNull('appointment_completed_at');
                })
                ->count();

            ['stats' => $employerStats, 'notStarted' => $employerNotStarted] = $this->computeEmployerStepStats($request, $employee->employer_id, $steps, $stepOneId);

            // Reload steps for correct HTML rendering
            $employee->load('registrationSteps');

            return response()->json([
                'success' => true,
                'html' => $this->getEmployeeCardHtml($employee),
                'globalStats' => $globalStats,
                'globalNotStarted' => $globalNotStarted,
                'globalAppointmentsPending' => $globalAppointmentsPending,
                'globalAppointmentsCompleted' => $globalAppointmentsCompleted,
                'employerStats' => $employerStats,
                'employerNotStarted' => $employerNotStarted,
                'employerId' => $employee->employer_id
            ]);

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Error updating renewal progress: " . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Server error'], 500);
        }
    }

    /**
     * Step-tick / finalize / cancel / restore for a DUAL-listed employee
     * (Registration-Resolution employee also usable in this Renewal tab via
     * EmployeeRenewalLink — see that model's docblock). These mutate ONLY
     * the link's own status/resolution_completed_at/resolution_settings_applied
     * — the real Employee row (status, resolution_tab_id, resolution_completed_at)
     * is never touched, so Registration Resolution stays completely unaffected.
     */
    public function updateLinkProgress(Request $request, $resolutionTab, \App\Models\EmployeeRenewalLink $link)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('update-progress-steps')) {
            abort(403);
        }
        if ($link->resolution_tab_id !== $this->currentTab->id) {
            abort(403, 'This link does not belong to the current tab.');
        }

        $validated = $request->validate([
            'step_id' => 'required|exists:registration_steps,id',
            'completed' => 'required|boolean',
        ]);

        $employee = $link->employee;
        $stepName = \App\Models\RegistrationStep::find($validated['step_id'])?->name ?? 'ขั้นตอน #' . $validated['step_id'];

        if ($validated['completed']) {
            $employee->registrationSteps()->syncWithoutDetaching([
                $validated['step_id'] => ['completed_at' => now()]
            ]);
        } else {
            $employee->registrationSteps()->detach($validated['step_id']);
        }

        \App\Models\ProductionOrder::where('employer_id', $employee->employer_id)
            ->where('resolution_tab_id', $this->currentTab->id)
            ->update(['updated_at' => now()]);

        ActivityLogHelper::logAction('update', ($validated['completed'] ? 'ติ๊กขั้นตอน' : 'ยกเลิกติ๊กขั้นตอน') . ' "' . $stepName . '" ลูกจ้าง (มติต่ออายุ, เชื่อมจากมติลงทะเบียน) ' . ($employee->employeeNameTh ?: $employee->employeeNameEn), Employee::class, $employee->id, [
            'step_id' => $validated['step_id'],
            'step_name' => $stepName,
            'completed' => $validated['completed'],
            'via_renewal_link' => $link->id,
        ]);

        $employee->load('registrationSteps');

        // Stats for the badges (global + employer) — this dual-listed
        // employee's own step tick must be reflected in the same live
        // response, same as a real employee's tick via updateProgress().
        $steps = RegistrationStep::renewal()->where('resolution_tab_id', $this->currentTab->id)->orderBy('order')->get();
        $stepOneId = $steps->sortBy('order')->first()?->id;
        ['stats' => $globalStats, 'notStarted' => $globalNotStarted] = $this->computeGlobalStepStats($request, $steps, $stepOneId);
        ['stats' => $employerStats, 'notStarted' => $employerNotStarted] = $this->computeEmployerStepStats($request, $employee->employer_id, $steps, $stepOneId);

        return response()->json([
            'success' => true,
            'html' => $this->getEmployeeCardHtml($employee, $link),
            'globalStats' => $globalStats,
            'globalNotStarted' => $globalNotStarted,
            'employerStats' => $employerStats,
            'employerNotStarted' => $employerNotStarted,
            'employerId' => $employee->employer_id,
        ]);
    }

    public function finalizeLink(Request $request, $resolutionTab, \App\Models\EmployeeRenewalLink $link)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) abort(403);
        if ($link->resolution_tab_id !== $this->currentTab->id) abort(403);

        $link->update([
            'status' => 'renewal_completed',
            'resolution_completed_at' => now(),
            'resolution_settings_applied' => false,
        ]);

        if ($request->ajax()) {
            return response()->json(['success' => true, 'html' => $this->getEmployeeCardHtml($link->employee, $link)]);
        }
        return back()->with('success', 'Employee saved.');
    }

    public function cancelLink(Request $request, $resolutionTab, \App\Models\EmployeeRenewalLink $link)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) abort(403);
        if ($link->resolution_tab_id !== $this->currentTab->id) abort(403);

        $link->update(['status' => 'renewal_cancelled']);

        if ($request->ajax()) {
            return response()->json(['success' => true, 'html' => $this->getEmployeeCardHtml($link->employee, $link)]);
        }
        return back()->with('success', 'Employee cancelled.');
    }

    public function restoreLink(Request $request, $resolutionTab, \App\Models\EmployeeRenewalLink $link)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) abort(403);
        if ($link->resolution_tab_id !== $this->currentTab->id) abort(403);

        $link->update([
            'status' => 'renewal_pending',
            'resolution_completed_at' => null,
            'resolution_settings_applied' => false,
        ]);

        if ($request->ajax()) {
            return response()->json(['success' => true, 'html' => $this->getEmployeeCardHtml($link->employee, $link)]);
        }
        return back()->with('success', 'Employee restored.');
    }

    public function finalize(Request $request, $resolutionTab, Employee $employee)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) abort(403);
        // Reset resolution_settings_applied so the 24h auto-apply (UpdateResolutionData)
        // will run again on this fresh finalize cycle even if it was applied before
        // (i.e. after a previous finalize → restore → finalize sequence).
        $employee->update([
            'status' => 'renewal_completed',
            'resolution_completed_at' => now(),
            'resolution_settings_applied' => false,
        ]);
        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'html' => $this->getEmployeeCardHtml($employee)
            ]);
        }
        return back()->with('success', 'Employee saved.');
    }

    public function cancel(Request $request, $resolutionTab, Employee $employee)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) abort(403);
        $employee->update(['status' => 'renewal_cancelled']);
        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'html' => $this->getEmployeeCardHtml($employee)
            ]);
        }
        return back()->with('success', 'Employee cancelled.');
    }

    public function restore(Request $request, $resolutionTab, Employee $employee)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) abort(403);
        $employee->update([
            'status' => 'renewal_pending',
            'resolution_tab_id' => $this->currentTab->id,
            'resolution_completed_at' => null,
            'resolution_settings_applied' => false,
        ]);
        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'html' => $this->getEmployeeCardHtml($employee)
            ]);
        }
        return back()->with('success', 'Employee restored.');
    }

    /**
     * Fetch Historic Items (Completed > 24h).
     */
    public function fetchHistory(Request $request, $resolutionTab, $employerId)
    {
        $this->resolveTab($resolutionTab, 'renewal');
        $tabId = $this->currentTab->id;

        $employerQuery = Employer::query();
        if (auth()->user()->can('manage-tickets')) {
            $employerQuery->withoutGlobalScope('employerTenancy');
        }
        $employer = $employerQuery->withTrashed()->findOrFail($employerId);

        $scoped = function ($q) {
            if (auth()->user()->can('manage-tickets')) {
                $q->withoutGlobalScope('employerTenancy');
            }
            return $q;
        };
        // Primary employees of this tab, and dual-listed employees (finished on their link).
        $primary = fn () => $scoped($employer->employees()->where('resolution_tab_id', $tabId)->where(fn ($w) => $this->whereInHistory($w)));
        $linkInHistory = fn ($l) => $l->where('resolution_tab_id', $tabId)->where('status', 'renewal_completed')
            ->where(fn ($w) => $w->whereNull('resolution_completed_at')->orWhere('resolution_completed_at', '<', now()->subHours(24)));
        $linked = fn () => $scoped($employer->employees()->whereNull('terminated_at')->whereHas('renewalLinks', $linkInHistory));

        $params = \App\Support\HistoryFilter::params($request);
        $months = \App\Support\HistoryFilter::months($primary()->pluck('resolution_completed_at')->concat(
            \App\Models\EmployeeRenewalLink::whereIn('employee_id', $linked()->select('employees.id'))
                ->where(fn ($l) => $linkInHistory($l))->pluck('resolution_completed_at')));
        $month = \App\Support\HistoryFilter::selectedMonth($params, $months);

        $employeeSearch = fn ($q, $term) => \App\Services\TwoStageSearch::whereEmployee($q, $term);
        $teamSearch = fn ($q, $team) => $q->whereIn('id', fn ($sub) => $sub->select('employee_id')->from('employee_team_assignments')
            ->where('resolution_tab_id', $tabId)->where('team_name', 'like', "%{$team}%"));
        $noop = fn ($q) => null;

        $primaryQuery = $primary()->with(['registrationSteps', 'customFields']);
        \App\Support\HistoryFilter::apply($primaryQuery, $params, $month, 'resolution_completed_at', $employeeSearch, $teamSearch);

        // Dual-listed: the month / dates are on the link, the searches on the employee.
        $linkedQuery = $scoped($employer->employees()->whereNull('terminated_at')
            ->whereHas('renewalLinks', function ($l) use ($linkInHistory, $params, $month, $noop) {
                $linkInHistory($l);
                \App\Support\HistoryFilter::apply($l, array_merge($params, ['q' => '', 'team' => '']), $month, 'resolution_completed_at', $noop, $noop);
            })
            ->with(['registrationSteps', 'customFields', 'renewalLinks' => fn ($l) => $l->where('resolution_tab_id', $tabId)]));
        if ($params['q'] !== '') {
            $employeeSearch($linkedQuery, $params['q']);
        }
        if ($params['team'] !== '') {
            $teamSearch($linkedQuery, $params['team']);
        }
        $linkedEmployees = $linkedQuery->get()->each(fn ($emp) => $emp->setRelation('activeRenewalLink', $emp->renewalLinks->first()));

        $employees = $primaryQuery->get()->concat($linkedEmployees)
            ->sortByDesc(fn ($emp) => optional($emp->relationLoaded('activeRenewalLink') ? $emp->activeRenewalLink->resolution_completed_at : $emp->resolution_completed_at)->timestamp ?? 0)
            ->values();

        $this->applyTabAppointments($employees, $tabId);
        $this->applyTabRequestNumbers($employees, $tabId);
        $this->applyTabTeams($employees, $tabId);

        // Finished work: Employees-menu tiles grouped by team, no steps
        // (partials/_history_employee_tiles), inside the filter panel.
        $employees = new \Illuminate\Database\Eloquent\Collection($employees->all());
        $employees->loadMissing(['employer', 'teams.group']);
        Employee::preloadForCards($employees);

        return view('partials._history_panel', [
            'historyMonths' => $months,
            'historyMonth' => $month,
            'historyParams' => $params,
            'historyCount' => $employees->count(),
            'listView' => 'partials._history_employee_tiles',
            'listData' => [
                // grouped by team across days / months, newest first; no team = by finish day (2026-12-21)
                'blocks' => \App\Support\HistoryFilter::timeline($employees, fn ($e) => (string) $e->team_name,
                    fn ($e) => $e->relationLoaded('activeRenewalLink') ? $e->activeRenewalLink?->resolution_completed_at : $e->resolution_completed_at),
                'historyEmployerId' => $employer->id,
            ],
        ]);
    }

    /**
     * Primary employees in the "Job History" popup instead of the main list:
     * finished more than 24 hours ago, or before finish dates were kept.
     */
    private function whereInHistory($q)
    {
        return $q->where('status', 'renewal_completed')
            ->where(fn ($w) => $w->whereNull('resolution_completed_at')
                ->orWhere('resolution_completed_at', '<', now()->subHours(24)));
    }

    /**
     * Employees whose appointments belong on this tab's own calendar: the
     * tab's own employees AND those dual-listed into it (EmployeeRenewalLink).
     * The calendar used to read only the first group, so an appointment saved
     * on a dual-listed employee's card never showed on it (2026-12-09) — the
     * combined calendar (AppointmentReminderController) already counted them.
     */
    private function inTabForAppointments($query, int $tabId)
    {
        $statuses = ['renewal_pending', 'renewal_completed'];

        return $query->where(function ($w) use ($tabId, $statuses) {
            $w->where(fn ($p) => $p->where('employees.resolution_tab_id', $tabId)->whereIn('employees.status', $statuses))
                ->orWhereHas('renewalLinks', fn ($l) => $l->where('resolution_tab_id', $tabId)->whereIn('status', $statuses));
        });
    }

    /** Same rule for a dual-listed employee's link. */
    private function linkInHistory(\App\Models\EmployeeRenewalLink $link): bool
    {
        return $link->status === 'renewal_completed'
            && (! $link->resolution_completed_at || $link->resolution_completed_at->lt(now()->subHours(24)));
    }

    /** Finished employees (primary or dual-listed) under this employer in this tab — they keep their team. */
    private function finishedEmployeeIds(int $tabId, int $employerId): array
    {
        $primary = Employee::withoutGlobalScope('employerTenancy')
            ->where('employer_id', $employerId)
            ->where('resolution_tab_id', $tabId)
            ->where('status', 'renewal_completed')
            ->pluck('id');
        $linked = \App\Models\EmployeeRenewalLink::where('resolution_tab_id', $tabId)
            ->where('status', 'renewal_completed')
            ->whereIn('employee_id', Employee::withoutGlobalScope('employerTenancy')->where('employer_id', $employerId)->select('id'))
            ->pluck('employee_id');

        return $primary->concat($linked)->unique()->values()->all();
    }

    public function destroy(Request $request, $resolutionTab, Employee $employee)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) abort(403);
        $employee->delete();
        if ($request->ajax()) {
            return response()->json(['success' => true]);
        }
        return back()->with('success', 'Employee deleted.');
    }

    public function cancelEmployer(Request $request, $resolutionTab, Employer $employer)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employers')) abort(403);
        $tabId = $this->currentTab->id;
        DB::transaction(function () use ($employer, $tabId) {
            // Scope order update to current tab
            ProductionOrder::where('employer_id', $employer->id)
                ->whereIn('status', ['renewal_resolution', 'renewal_resolution_cancelled'])
                ->where('resolution_tab_id', $tabId)
                ->update(['status' => 'renewal_resolution_cancelled']);

            // Scope employee updates to current tab
            $employer->employees()
                ->where('resolution_tab_id', $tabId)
                ->where('status', 'renewal_pending')
                ->update(['status' => 'renewal_cancelled']);
        });
        if ($request->ajax()) return response()->json(['success' => true]);
        return back()->with('success', 'Employer renewal cancelled.');
    }

    public function restoreEmployer(Request $request, $resolutionTab, Employer $employer)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employers')) abort(403);
        $tabId = $this->currentTab->id;
        DB::transaction(function () use ($employer, $tabId) {
            // Scope order update to current tab
            ProductionOrder::where('employer_id', $employer->id)
                ->whereIn('status', ['renewal_resolution', 'renewal_resolution_cancelled'])
                ->where('resolution_tab_id', $tabId)
                ->update(['status' => 'renewal_resolution']);

            // Scope employee updates to current tab
            $employer->employees()
                ->where('resolution_tab_id', $tabId)
                ->where('status', 'renewal_cancelled')
                ->update(['status' => 'renewal_pending']);
        });
        if ($request->ajax()) return response()->json(['success' => true]);
        return back()->with('success', 'Employer renewal restored.');
    }

    // --- Helpers ---

    /**
     * Global step-badge stats for the updateProgress()/updateLinkProgress()
     * live AJAX responses, INCLUDING dual-listed employees (still owned by
     * Registration, but tracked in this Renewal tab via EmployeeRenewalLink
     * — see that model's docblock). Mirrors batchStats()'s proven
     * real+linked union pattern; without it, a step tick's immediate
     * response silently omits every dual-listed employee's contribution
     * (a subsequent full page reload, which uses batchStats(), would show
     * them correctly — only this live response was wrong).
     */
    private function computeGlobalStepStats(Request $request, \Illuminate\Support\Collection $steps, $stepOneId): array
    {
        $allQuery = Employee::query();
        if (auth()->user()->can('manage-tickets')) {
            $allQuery->withoutGlobalScope('employerTenancy');
        }
        $allQuery->whereNull('deleted_at')->where('resolution_tab_id', $this->currentTab->id);
        foreach (\App\Services\TwoStageSearch::terms($request) as $searchTerm) {
            $this->applySearchToQuery($allQuery, $searchTerm);
        }
        \App\Services\TwoStageSearch::applyEmployeePicks($allQuery, $request);
        $allEmployees = $allQuery->with('registrationSteps')->get();

        $linkedQuery = Employee::query()
            ->whereHas('renewalLinks', fn ($q) => $q->where('resolution_tab_id', $this->currentTab->id))
            ->with(['registrationSteps', 'renewalLinks' => fn ($q) => $q->where('resolution_tab_id', $this->currentTab->id)]);
        if (auth()->user()->can('manage-tickets')) {
            $linkedQuery->withoutGlobalScope('employerTenancy');
        }
        foreach (\App\Services\TwoStageSearch::terms($request) as $searchTerm) {
            $this->applySearchToQuery($linkedQuery, $searchTerm);
        }
        \App\Services\TwoStageSearch::applyEmployeePicks($linkedQuery, $request);
        $linkedEmployees = $linkedQuery->get()->each(function ($emp) {
            $link = $emp->renewalLinks->first();
            if ($link) {
                $emp->setRelation('activeRenewalLink', $link);
            }
        });

        $allEmployees = $allEmployees->concat($linkedEmployees);

        $stats = $steps->pluck('id')->mapWithKeys(fn($id) => [$id => 0])->toArray();
        $notStarted = 0;

        foreach ($allEmployees as $emp) {
            $activeLink = $emp->relationLoaded('activeRenewalLink') ? $emp->activeRenewalLink : null;
            $effectiveStatus = $activeLink ? $activeLink->status : $emp->status;

            if ($effectiveStatus === 'renewal_cancelled') {
                continue;
            }
            if ($stepOneId && $effectiveStatus === 'renewal_pending' && !$emp->registrationSteps->contains('id', $stepOneId)) {
                $notStarted++;
            }
            $highest = $this->highestStepInTab($emp, $steps);
            if ($highest && isset($stats[$highest->id])) {
                $stats[$highest->id]++;
            }
        }

        return ['stats' => $stats, 'notStarted' => $notStarted];
    }

    /**
     * Same as computeGlobalStepStats() but scoped to one employer — the
     * per-employer step badges. See that method's docblock for why the
     * dual-listed union is required.
     */
    private function computeEmployerStepStats(Request $request, int $employerId, \Illuminate\Support\Collection $steps, $stepOneId): array
    {
        $empQuery = Employee::query();
        if (auth()->user()->can('manage-tickets')) {
            $empQuery->withoutGlobalScope('employerTenancy');
        }
        $empQuery->whereNull('deleted_at')
            ->where('employer_id', $employerId)
            ->where('resolution_tab_id', $this->currentTab->id)
            ->with('registrationSteps');

        $employer = null;
        if ((\App\Services\TwoStageSearch::terms($request) || $request->filled('employee_pick_id'))) {
            $employerQuery = Employer::query();
            if (auth()->user()->can('manage-tickets')) {
                $employerQuery->withoutGlobalScope('employerTenancy');
            }
            $employer = $employerQuery->find($employerId);
            if ($employer) {
                foreach (\App\Services\TwoStageSearch::terms($request) as $searchTerm) { $this->applyEmployerSearchToQuery($empQuery, $employer, $searchTerm); }
                     if ($request->filled('employee_pick_id')) { $empQuery->where('id', (int) $request->input('employee_pick_id')); }
            }
        }

        $employerEmployees = $empQuery->get();

        $linkedQuery = Employee::query()
            ->where('employer_id', $employerId)
            ->whereHas('renewalLinks', fn ($q) => $q->where('resolution_tab_id', $this->currentTab->id))
            ->with(['registrationSteps', 'renewalLinks' => fn ($q) => $q->where('resolution_tab_id', $this->currentTab->id)]);
        if (auth()->user()->can('manage-tickets')) {
            $linkedQuery->withoutGlobalScope('employerTenancy');
        }
        if ($employer) {
            foreach (\App\Services\TwoStageSearch::terms($request) as $searchTerm) {
                $this->applyEmployerSearchToQuery($linkedQuery, $employer, $searchTerm);
            }
            if ($request->filled('employee_pick_id')) {
                $linkedQuery->where('id', (int) $request->input('employee_pick_id'));
            }
        }
        $linkedEmployees = $linkedQuery->get()->each(function ($emp) {
            $link = $emp->renewalLinks->first();
            if ($link) {
                $emp->setRelation('activeRenewalLink', $link);
            }
        });

        $employerEmployees = $employerEmployees->concat($linkedEmployees);

        $stats = $steps->pluck('id')->mapWithKeys(fn($id) => [$id => 0])->toArray();
        $notStarted = 0;

        foreach ($employerEmployees as $emp) {
            $activeLink = $emp->relationLoaded('activeRenewalLink') ? $emp->activeRenewalLink : null;
            $effectiveStatus = $activeLink ? $activeLink->status : $emp->status;

            if ($effectiveStatus === 'renewal_cancelled') {
                continue;
            }
            if ($stepOneId && $effectiveStatus === 'renewal_pending' && !$emp->registrationSteps->contains('id', $stepOneId)) {
                $notStarted++;
            }
            $highest = $this->highestStepInTab($emp, $steps);
            if ($highest && isset($stats[$highest->id])) {
                $stats[$highest->id]++;
            }
        }

        return ['stats' => $stats, 'notStarted' => $notStarted];
    }

    private function applySearchToQuery($query, $search)
    {
        $search = trim($search);

        // Support ID:123 format for direct employee ID lookup
        if (preg_match('/^ID:\s*(\d+)$/i', $search, $matches)) {
            return $query->where('id', (int) $matches[1]);
        }

        $cleanedSearch = str_replace(' ', '', $search);

        return $query->where(function($q) use ($search, $cleanedSearch) {
            $q->where('employeeNameTh', 'like', "%{$search}%")
              ->orWhere('employeeNameEn', 'like', "%{$search}%")
              ->orWhere('name_suffix', 'like', "%{$search}%")
              ->orWhere('employeePassport', 'like', "%{$search}%")
              ->orWhere('employeeWorkPermit', 'like', "%{$search}%")
              ->orWhere('employee_id_number', 'like', "%{$search}%")
              ->orWhere('name_list_number', 'like', "%{$search}%")
              ->orWhere('pinkCardNo', 'like', "%{$search}%")
              ->orWhere('request_number', 'like', "%{$search}%")
              ->orWhere('renewal_request_number', 'like', "%{$search}%")
              ->orWhereHas('requestNumbers', fn ($rn) => $rn->where('request_number', 'like', "%{$search}%")) // card request no. (per resolution tab)
              ->orWhere('employer_employee_id', 'like', "%{$search}%")
              ->orWhereRaw("REPLACE(employeeNameTh, ' ', '') LIKE ?", ["%{$cleanedSearch}%"])
              ->orWhereRaw("REPLACE(employeeNameEn, ' ', '') LIKE ?", ["%{$cleanedSearch}%"])
              ->orWhereHas('employer', function($q2) use ($search, $cleanedSearch) {
                  $q2->where('employerNameTh', 'like', "%{$search}%")
                     ->orWhere('employerNameEn', 'like', "%{$search}%")
                     ->orWhere('employerId', 'like', "%{$search}%")
                     ->orWhere('employerTaxId', 'like', "%{$search}%")
                     ->orWhere('outsource_re_code', 'like', "%{$search}%")
                     ->orWhereRaw("REPLACE(employerNameTh, ' ', '') LIKE ?", ["%{$cleanedSearch}%"])
                     ->orWhereRaw("REPLACE(employerNameEn, ' ', '') LIKE ?", ["%{$cleanedSearch}%"])
                     ->orWhereHas('jobOwner', function($q3) use ($search, $cleanedSearch) {
                         $q3->where('name', 'like', "%{$search}%")
                            ->orWhereRaw("REPLACE(name, ' ', '') LIKE ?", ["%{$cleanedSearch}%"]);
                     })
                     ->orWhere(function($addrQ) use ($search) {
                         $addrQ->filterByAddress($search);
                     });
              });
        });
    }

    private function applyEmployerSearchToQuery($query, $employer, $search)
    {
        $search = trim($search);
        $cleanedSearch = str_replace(' ', '', $search);

        $employerMatches = false;
        if (stripos($employer->employerNameTh, $search) !== false ||
            stripos($employer->employerNameEn, $search) !== false ||
            stripos(str_replace(' ', '', $employer->employerNameTh ?? ''), $cleanedSearch) !== false ||
            stripos(str_replace(' ', '', $employer->employerNameEn ?? ''), $cleanedSearch) !== false) {
            $employerMatches = true;
        }

        if (!$employerMatches && $employer->jobOwner && stripos($employer->jobOwner->name, $search) !== false) {
            $employerMatches = true;
        }

        // Check address match
        if (!$employerMatches) {
             $addressMatch = $employer->addresses()->where(function($q) use ($search) {
                 $q->where('addrProvince', 'like', "%{$search}%")
                   ->orWhere('addrDistrict', 'like', "%{$search}%");
             })->exists();

             if ($addressMatch) {
                 $employerMatches = true;
             }
        }

        if ($employerMatches) {
            return $query;
        } else {
            return $query->where(function($q) use ($search, $cleanedSearch) {
                $q->where('employeeNameTh', 'like', "%{$search}%")
                  ->orWhere('employeeNameEn', 'like', "%{$search}%")
                  ->orWhere('name_suffix', 'like', "%{$search}%")
                  ->orWhere('employeePassport', 'like', "%{$search}%")
                  ->orWhere('employeeWorkPermit', 'like', "%{$search}%")
                  ->orWhere('employee_id_number', 'like', "%{$search}%")
                  ->orWhere('name_list_number', 'like', "%{$search}%")
                  ->orWhere('pinkCardNo', 'like', "%{$search}%")
                  ->orWhere('request_number', 'like', "%{$search}%")
                  ->orWhere('renewal_request_number', 'like', "%{$search}%")
                  ->orWhereHas('requestNumbers', fn ($rn) => $rn->where('request_number', 'like', "%{$search}%")) // card request no. (per resolution tab)
                  ->orWhere('employer_employee_id', 'like', "%{$search}%")
                  ->orWhereRaw("REPLACE(employeeNameTh, ' ', '') LIKE ?", ["%{$cleanedSearch}%"])
                  ->orWhereRaw("REPLACE(employeeNameEn, ' ', '') LIKE ?", ["%{$cleanedSearch}%"]);
            });
        }
    }

    /**
     * Fetch Trash
     */
    public function fetchTrash(Request $request, $resolutionTab)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $query = Employee::onlyTrashed()
            ->with(['employer' => fn($q) => $q->withTrashed(), 'registrationSteps'])
            ->where('resolution_tab_id', $this->currentTab->id)
            ->whereIn('status', ['renewal_pending', 'renewal_completed', 'renewal_cancelled'])
            ->latest('deleted_at');

        if ($request->has('search') && $request->search) {
             $search = $request->search;
             // Apply search logic manually to support withTrashed() on relations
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
                   ->orWhere('renewal_request_number', 'like', "%{$search}%")
                   ->orWhereHas('requestNumbers', fn ($rn) => $rn->where('request_number', 'like', "%{$search}%")) // card request no. (per resolution tab)
                   ->orWhere('employer_employee_id', 'like', "%{$search}%")
                   ->orWhereHas('employer', function($q2) use ($search) {
                       $q2->withTrashed()
                          ->where('employerNameTh', 'like', "%{$search}%")
                          ->orWhere('employerNameEn', 'like', "%{$search}%");
                   });
             });
        }

        $items = $query->paginate(10);

        return view('production.renewal.partials.trash_list', compact('items'));
    }

    /**
     * Restore Trash
     */
    public function restoreTrash(Request $request, $resolutionTab, $id)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) {
            abort(403);
        }

        $employee = Employee::onlyTrashed()->with(['employer' => fn($q) => $q->withTrashed()])->findOrFail($id);

        if ($employee->employer && $employee->employer->trashed()) {
             $employee->employer->restore();
        }

        $employee->restore();

        return response()->json(['success' => true]);
    }

    /**
     * Helper to render employee card HTML.
     */
    private function getEmployeeCardHtml(Employee $employee, ?\App\Models\EmployeeRenewalLink $renewalLink = null)
    {
        // A Registration employee listed in this Renewal tab ("dual-listed")
        // gets its status from its link, not from the employee record (which
        // says registration_completed). Callers like toggleOperator() don't
        // pass the link, so the returned card fell back to the employee's own
        // status and showed as "completed" (green) — look the link up here.
        if (!$renewalLink) {
            $renewalLink = \App\Models\EmployeeRenewalLink::where('employee_id', $employee->id)
                ->where('resolution_tab_id', $this->currentTab->id)
                ->first();
        }
        $this->prepareEmployeeForCard($employee, 'renewal');

        $steps = RegistrationStep::renewal()
            ->where('resolution_tab_id', $this->currentTab->id)
            ->orderBy('order')->get();
        // Uses the shared partial but with renewal steps
        return view('production.registration._employee_card', array_merge([
            'employee' => $employee,
            'steps' => $steps,
            'isHistory' => false,
            'renewalLink' => $renewalLink,
            'renewalTargets' => $this->getRenewalTargets('renewal'),
        ], $this->getTabViewData('renewal')))->render();
    }

    public function updateRemarks(Request $request, $resolutionTab, Employee $employee)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        if (!auth()->user()->can('edit-employees')) {
            abort(403);
        }

        $validated = $request->validate([
            'remarks' => 'nullable|string'
        ]);

        $employee->update(['renewal_remarks' => $validated['remarks']]);

        return response()->json([
            'success' => true,
            'remarks' => $employee->renewal_remarks,
            'message' => 'Remarks updated successfully.'
        ]);
    }

    public function toggleOperator(Request $request, $resolutionTab, $employeeId)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $employee = Employee::findOrFail($employeeId);

        if ($request->has('operator_id') || $request->has('custom_operator_name')) {
            $userId = $request->input('operator_id');
            $customOperatorName = $request->input('custom_operator_name');

            if (!empty($customOperatorName)) {
                $employee->update([
                    'operator_id' => null,
                    'custom_operator_name' => $customOperatorName
                ]);
                $message = 'Operator assigned to external: ' . $customOperatorName;
            } else if (empty($userId)) {
                $employee->update([
                    'operator_id' => null,
                    'custom_operator_name' => null
                ]);
                $message = 'Operator unassigned.';
            } else {
                $user = User::find($userId);
                if ($user) {
                    $employee->update([
                        'operator_id' => $user->id,
                        'custom_operator_name' => null
                    ]);
                    $message = 'Operator assigned to ' . $user->name;
                } else {
                     return response()->json(['success' => false, 'message' => 'User not found'], 404);
                }
            }
        } else {
            $userId = auth()->id();
            if ($employee->operator_id === $userId && empty($employee->custom_operator_name)) {
                $employee->update(['operator_id' => null, 'custom_operator_name' => null]);
                $message = 'Operator unassigned.';
            } else {
                $employee->update(['operator_id' => $userId, 'custom_operator_name' => null]);
                $message = 'Operator assigned to ' . auth()->user()->name;
            }
        }

        $employee->load('operator');

        return response()->json([
            'success' => true,
            'message' => $message,
            'operator' => [
                'id' => $employee->operator_id,
                'name' => $employee->operator?->name,
                'custom' => $employee->custom_operator_name,
                'is_me' => $employee->operator_id === auth()->id(),
            ],
            'html' => $this->getEmployeeCardHtml($employee)
        ]);
    }

    public function updateInsurance(Request $request, $resolutionTab, $employeeId)
    {
        $this->resolveTab($resolutionTab, 'renewal');

        $employee = Employee::findOrFail($employeeId);

        if (!auth()->user()->can('edit-employees')) {
            return response()->json(['success' => false, 'message' => 'Permission denied'], 403);
        }

        $validated = $request->validate([
            'insurance_type' => 'nullable|string',
            'insurance_detail_social' => 'nullable|string',
            'insurance_detail_private' => 'nullable|string',
            'insurance_detail_hospital' => 'nullable|string',
        ]);

        $updateData = ['insurance_type' => $validated['insurance_type']];

        // Conditional Logic based on Type (Clear others)
        if ($validated['insurance_type'] === 'ประกันสังคม') {
            $updateData['insurance_detail'] = $validated['insurance_detail_social'] ?? null; // Map to main detail column if needed or keep separate
            $updateData['insurance_detail_social'] = $validated['insurance_detail_social'] ?? null;
            // Clear others
            $updateData['insurance_detail_private'] = null;
            $updateData['insurance_detail_hospital'] = null;
        } elseif ($validated['insurance_type'] === 'ประกันเอกชน') {
             $updateData['insurance_detail_private'] = $validated['insurance_detail_private'] ?? null;
             // Clear others
             $updateData['insurance_detail_social'] = null;
             $updateData['insurance_detail_hospital'] = null;
        } elseif ($validated['insurance_type'] === 'ประกันโรงพยาบาล') {
             $updateData['insurance_detail_hospital'] = $validated['insurance_detail_hospital'] ?? null;
             // Clear others
             $updateData['insurance_detail_social'] = null;
             $updateData['insurance_detail_private'] = null;
        } else {
            // None or cleared
            $updateData['insurance_detail_social'] = null;
            $updateData['insurance_detail_private'] = null;
            $updateData['insurance_detail_hospital'] = null;
        }

        $employee->update($updateData);

        return response()->json([
            'success' => true,
            'message' => 'Insurance updated.',
            'html' => $this->getEmployeeCardHtml($employee)
        ]);
    }

}
