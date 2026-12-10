<?php

namespace App\Http\Controllers\Api\V1\Resolution;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeAppointment;
use App\Models\EmployeeRequestNumber;
use App\Models\EmployeeTeamAssignment;
use App\Models\Employer;
use App\Models\NotificationSetting;
use App\Models\ProductionOrder;
use App\Models\RegistrationStep;
use App\Models\ResolutionTab;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Registration / Renewal Resolution ("แถบมติ") for the mobile app — read
 * only. Mirrors Production\RegistrationController / RenewalController:
 *  - same role gate (admin | super-admin | staff | caretaker)
 *  - same employee set per tab: employees.resolution_tab_id = tab with the
 *    tab's {type}_pending/_completed/_cancelled statuses, plus (Renewal only)
 *    Registration employees dual-listed through EmployeeRenewalLink, whose
 *    status in this tab is the LINK's status
 *  - same counters: "current step" = highest ticked step WITHIN this tab,
 *    completed employees stop counting toward step badges 24 h after
 *    finalize, cancelled never count
 *  - same tenancy: Employee/Employer employerTenancy scope, lifted for
 *    accounts with manage-tickets exactly like the website.
 * Ticking a step goes to the website's own updateProgress (routes/api.php).
 */
abstract class ResolutionController extends Controller
{
    /** 'registration' | 'renewal' */
    protected string $type;

    public function __construct()
    {
        $this->middleware('role:admin|super-admin|staff|caretaker');
    }

    // ---------------------------------------------------------------------
    // Endpoints
    // ---------------------------------------------------------------------

    public function tabs(): JsonResponse
    {
        $tabs = ResolutionTab::where('type', $this->type)->ordered()->get();

        return response()->json([
            'type' => $this->type,
            'tabs' => $tabs->map(function (ResolutionTab $tab) {
                $members = $this->members($tab);

                return [
                    'id' => $tab->id,
                    'name' => $tab->name,
                    'is_default' => (bool) $tab->is_default,
                    'active' => $members->where('tab_state', '!=', 'cancelled')->count(),
                    'employers' => $members->pluck('employer_id')->unique()->count(),
                ];
            })->values(),
        ]);
    }

    /** Tab overview: counters, steps with counts, upcoming appointments. */
    public function show(int $tab): JsonResponse
    {
        $tab = $this->tab($tab);
        $steps = $this->steps($tab);
        $members = $this->members($tab);
        $this->attachAppointments($members, $tab->id);

        $active = $members->where('tab_state', '!=', 'cancelled');
        $stepOneId = $steps->first()?->id;

        $days = NotificationSetting::where('notification_type', $this->type.'_appointment')->first()->days_before_expiry ?? 3;
        $from = now()->startOfDay();
        $to = now()->addDays($days)->endOfDay();

        $upcoming = $active
            ->filter(fn ($e) => $e->appointment_date && ! $e->appointment_completed_at
                && $e->appointment_date->between($from, $to))
            ->sortBy('appointment_date')
            ->values();
        $upcoming->load('employer');

        return response()->json([
            'tab' => ['id' => $tab->id, 'name' => $tab->name, 'type' => $this->type],
            'stats' => [
                'active' => $active->count(),
                'saved' => $members->where('tab_state', 'completed')->count(),
                'cancelled' => $members->where('tab_state', 'cancelled')->count(),
                'not_started' => $stepOneId ? $active->filter(fn ($e) => ! $e->tabStepIds->contains($stepOneId))->count() : 0,
                'biometrics' => $active->whereNotNull('biometrics_collected_at')->count(),
                'appointments_pending' => $members->filter(fn ($e) => $e->appointment_date && ! $e->appointment_completed_at)->count(),
                'appointments_completed' => $members->filter(fn ($e) => $e->appointment_date && $e->appointment_completed_at)->count(),
                'not_scheduled' => $active->filter(fn ($e) => ! $e->appointment_date)->count(),
                'employers' => $members->pluck('employer_id')->unique()->count(),
            ],
            'steps' => $this->stepCounts($steps, $members),
            'upcoming_days' => (int) $days,
            'upcoming' => $upcoming->map(fn ($e) => [
                'employee_id' => $e->id,
                'name' => $e->employeeNameTh ?: $e->employeeNameEn,
                'employer' => $e->employer ? ['id' => $e->employer->id, 'name' => $e->employer->employerNameTh ?: $e->employer->employerNameEn] : null,
                'date' => $e->appointment_date?->toIso8601String(),
                'location' => $e->appointment_location,
            ])->values(),
        ]);
    }

    /** Employers in this tab with their own counters (website card list). */
    public function employers(Request $request, int $tab): JsonResponse
    {
        $tab = $this->tab($tab);
        $steps = $this->steps($tab);
        $members = $this->members($tab);

        $employers = $this->employerQuery()->withTrashed()
            ->whereIn('id', $members->pluck('employer_id')->unique()->values())
            ->get(['id', 'employerNameTh', 'employerNameEn', 'name_suffix', 'deleted_at'])
            ->keyBy('id');

        if ($search = trim((string) $request->input('search'))) {
            $hits = $this->searchEmployees($members, $search)->pluck('employer_id')->unique();
            $needle = mb_strtolower(str_replace(' ', '', $search));
            $employers = $employers->filter(fn ($er) => $hits->contains($er->id)
                || str_contains(mb_strtolower(str_replace(' ', '', ($er->employerNameTh ?? '').'|'.($er->employerNameEn ?? '').'|'.($er->name_suffix ?? ''))), $needle));
        }

        // Same order as the website: employers with active employees first,
        // then most recently worked on (this tab's production order).
        $touched = ProductionOrder::where('resolution_tab_id', $tab->id)
            ->whereIn('employer_id', $employers->keys())
            ->selectRaw('employer_id, MAX(updated_at) as touched')
            ->groupBy('employer_id')
            ->pluck('touched', 'employer_id');

        $grouped = $members->groupBy('employer_id');
        $rows = $employers->map(function ($er) use ($grouped, $steps, $touched) {
            $list = $grouped->get($er->id, collect());
            $active = $list->where('tab_state', '!=', 'cancelled');

            return [
                'id' => $er->id,
                'name' => $er->employerNameTh ?: $er->employerNameEn,
                'name_en' => $er->employerNameEn,
                'deleted' => $er->trashed(),
                'active' => $active->count(),
                'saved' => $list->where('tab_state', 'completed')->count(),
                'cancelled' => $list->where('tab_state', 'cancelled')->count(),
                'not_started' => ($first = $steps->first()) ? $active->filter(fn ($e) => ! $e->tabStepIds->contains($first->id))->count() : 0,
                'steps' => collect($this->stepCounts($steps, $list))->map(fn ($s) => ['id' => $s['id'], 'count' => $s['count']])->values(),
                '_touched' => (string) ($touched[$er->id] ?? ''),
                '_has_active' => $list->where('tab_state', '!=', 'cancelled')->whereNull('terminated_at')->isNotEmpty(),
            ];
        })->sort(function ($a, $b) {
            return [$b['_has_active'], $b['_touched'], $a['name']] <=> [$a['_has_active'], $a['_touched'], $b['name']];
        })->values()->map(fn ($r) => collect($r)->except(['_touched', '_has_active'])->all());

        $perPage = min(max((int) $request->input('per_page', 20), 1), 50);
        $page = max((int) $request->input('page', 1), 1);
        $paginator = new LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page);

        return response()->json([
            'steps' => $steps->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'color' => $s->color])->values(),
            'data' => $paginator->items(),
            'meta' => ['current_page' => $paginator->currentPage(), 'last_page' => $paginator->lastPage(), 'total' => $paginator->total()],
        ]);
    }

    /** One employer's employees in this tab, with steps + appointment. */
    public function employer(Request $request, int $tab, int $employer): JsonResponse
    {
        $tab = $this->tab($tab);
        $steps = $this->steps($tab);
        $er = $this->employerQuery()->withTrashed()->findOrFail($employer);

        $members = $this->members($tab, $er->id);
        abort_if($members->isEmpty(), 404);

        if ($search = trim((string) $request->input('search'))) {
            $members = $this->searchEmployees($members, $search);
        }
        if (! $request->boolean('show_cancelled')) {
            $members = $members->where('tab_state', '!=', 'cancelled');
        }

        $members->load('operator:id,name');
        $this->attachAppointments($members, $tab->id);
        $requestNumbers = EmployeeRequestNumber::where('resolution_tab_id', $tab->id)->whereIn('employee_id', $members->pluck('id'))->pluck('request_number', 'employee_id');
        $teams = EmployeeTeamAssignment::where('resolution_tab_id', $tab->id)->whereIn('employee_id', $members->pluck('id'))->pluck('team_name', 'employee_id');
        $remarksField = $this->type.'_remarks';
        $user = $request->user();

        return response()->json([
            'tab' => ['id' => $tab->id, 'name' => $tab->name, 'type' => $this->type],
            'employer' => ['id' => $er->id, 'name' => $er->employerNameTh ?: $er->employerNameEn, 'name_en' => $er->employerNameEn, 'deleted' => $er->trashed()],
            'can_tick' => $user->can('update-progress-steps'),
            'steps' => $steps->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'color' => $s->color])->values(),
            'employees' => $members->sortBy(fn ($e) => [$e->tab_state === 'cancelled' ? 1 : 0, $e->employeeNameTh ?: $e->employeeNameEn])
                ->values()->map(function ($e) use ($steps, $requestNumbers, $teams, $remarksField) {
                    $current = $steps->whereIn('id', $e->tabStepIds)->sortByDesc('order')->first();

                    return [
                        'id' => $e->id,
                        'name' => $e->employeeNameTh ?: $e->employeeNameEn,
                        'name_en' => $e->employeeNameEn,
                        'nationality' => $e->employeeNationality,
                        'passport' => $e->employeePassport,
                        'work_permit' => $e->employeeWorkPermit,
                        'state' => $e->tab_state,
                        'dual_listed' => (bool) $e->dual_listed,
                        'terminated' => (bool) $e->terminated_at,
                        'current_step' => $current ? ['id' => $current->id, 'name' => $current->name, 'color' => $current->color] : null,
                        'done_step_ids' => $e->tabStepIds->values(),
                        'appointment' => $e->appointment_date ? [
                            'date' => $e->appointment_date->toIso8601String(),
                            'location' => $e->appointment_location,
                            'completed' => (bool) $e->appointment_completed_at,
                        ] : null,
                        'biometrics' => (bool) $e->biometrics_collected_at,
                        'operator' => $e->custom_operator_name ?: $e->operator?->name,
                        'team' => $teams[$e->id] ?? null,
                        'request_number' => $requestNumbers[$e->id] ?? null,
                        'remarks' => $e->{$remarksField},
                    ];
                }),
        ]);
    }

    // ---------------------------------------------------------------------
    // Helpers (same rules as the website controllers)
    // ---------------------------------------------------------------------

    protected function tab(int $id): ResolutionTab
    {
        return ResolutionTab::where('type', $this->type)->findOrFail($id);
    }

    protected function steps(ResolutionTab $tab): Collection
    {
        return RegistrationStep::where('type', $this->type)->where('resolution_tab_id', $tab->id)->orderBy('order')->get();
    }

    protected function employerQuery()
    {
        $q = Employer::query();
        if (auth()->user()->can('manage-tickets')) {
            $q->withoutGlobalScope('employerTenancy');
        }

        return $q;
    }

    protected function employeeQuery()
    {
        $q = Employee::query();
        if (auth()->user()->can('manage-tickets')) {
            $q->withoutGlobalScope('employerTenancy');
        }

        return $q;
    }

    /**
     * Everyone visible in this tab. Each employee gets:
     *  - tab_state:   pending | completed | cancelled (link status for dual-listed)
     *  - tabStepIds:  ticked steps that belong to THIS tab
     *  - dual_listed: true when shown here through EmployeeRenewalLink
     */
    protected function members(ResolutionTab $tab, ?int $employerId = null): Collection
    {
        $statuses = $tab->getEmployeeStatuses();
        $stepIds = RegistrationStep::where('resolution_tab_id', $tab->id)->pluck('id');
        $stepsWith = ['registrationSteps' => fn ($q) => $q->whereIn('registration_steps.id', $stepIds)];

        $own = $this->employeeQuery()
            ->where('resolution_tab_id', $tab->id)
            ->whereIn('status', $statuses)
            ->when($employerId, fn ($q) => $q->where('employer_id', $employerId))
            ->with($stepsWith)
            ->get();
        foreach ($own as $e) {
            $e->tab_state = str_replace($this->type.'_', '', $e->status);
            $e->dual_listed = false;
        }

        $dual = collect();
        if ($this->type === 'renewal') {
            $dual = $this->employeeQuery()
                ->whereNull('terminated_at')
                ->whereNotIn('id', $own->pluck('id'))
                ->whereHas('renewalLinks', fn ($q) => $q->where('resolution_tab_id', $tab->id))
                ->when($employerId, fn ($q) => $q->where('employer_id', $employerId))
                ->with(array_merge($stepsWith, ['renewalLinks' => fn ($q) => $q->where('resolution_tab_id', $tab->id)]))
                ->get();
            foreach ($dual as $e) {
                $e->tab_state = str_replace('renewal_', '', $e->renewalLinks->first()->status ?? 'renewal_pending');
                $e->dual_listed = true;
            }
        }

        $all = $own->concat($dual);
        $grace = now()->subHours(24);
        foreach ($all as $e) {
            $e->tabStepIds = $e->registrationSteps->pluck('id');
            $completedAt = $e->dual_listed ? $e->renewalLinks->first()?->resolution_completed_at : $e->resolution_completed_at;
            // 24 h grace: finished employees drop out of the step badges.
            $e->counts_for_steps = $e->tab_state !== 'cancelled'
                && ! ($e->tab_state === 'completed' && $completedAt && $completedAt->lt($grace));
        }

        return new \Illuminate\Database\Eloquent\Collection($all->all());
    }

    protected function stepCounts(Collection $steps, Collection $members): array
    {
        $counts = $steps->pluck('id')->mapWithKeys(fn ($id) => [$id => 0])->all();
        foreach ($members as $e) {
            if (! $e->counts_for_steps) {
                continue;
            }
            $current = $steps->whereIn('id', $e->tabStepIds)->sortByDesc('order')->first();
            if ($current) {
                $counts[$current->id]++;
            }
        }

        return $steps->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'color' => $s->color, 'count' => $counts[$s->id]])->values()->all();
    }

    /** This tab's appointment (EmployeeAppointment), in memory only. */
    protected function attachAppointments(Collection $members, int $tabId): void
    {
        $appts = EmployeeAppointment::where('resolution_tab_id', $tabId)
            ->whereIn('employee_id', $members->pluck('id'))->get()->keyBy('employee_id');
        foreach ($members as $e) {
            $a = $appts->get($e->id);
            $e->appointment_date = $a?->appointment_date;
            $e->appointment_location = $a?->appointment_location;
            $e->appointment_completed_at = $a?->appointment_completed_at;
        }
    }

    /** Same employee fields the website search looks at. */
    protected function searchEmployees(Collection $members, string $search): Collection
    {
        $needle = mb_strtolower($search);
        $compact = str_replace(' ', '', $needle);
        $fields = ['employeeNameTh', 'employeeNameEn', 'name_suffix', 'employeePassport', 'employeeWorkPermit', 'employee_id_number',
            'name_list_number', 'pinkCardNo', 'request_number', 'registration_request_number', 'employer_employee_id'];

        return $members->filter(function ($e) use ($fields, $needle, $compact) {
            foreach ($fields as $f) {
                $v = mb_strtolower((string) $e->{$f});
                if ($v !== '' && (str_contains($v, $needle) || str_contains(str_replace(' ', '', $v), $compact))) {
                    return true;
                }
            }

            return false;
        })->values();
    }
}
