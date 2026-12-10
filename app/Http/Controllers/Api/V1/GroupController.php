<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\EmployeeGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Group & Team for the mobile app — read only. Same two kinds as
 * GroupTeamController on the website: "affiliated" groups belong to one
 * employer (only employers this account can see — the Employer tenancy
 * scope), "independent" groups stand alone. Members come through the
 * Employee model's own scope, like the website's manage pages.
 */
class GroupController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:view-employees');
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['type' => ['required', 'in:affiliated,independent']]);
        $type = $request->input('type');

        $query = EmployeeGroup::with('employer')->withCount('teams')->where('type', $type);
        if ($type === 'affiliated') {
            $query->whereHas('employer');
        }
        if ($search = trim((string) $request->input('search'))) {
            $query->where(fn ($q) => $q->where('name', 'like', "%{$search}%")
                ->orWhereHas('employer', fn ($e) => $e->where('employerNameTh', 'like', "%{$search}%")
                    ->orWhere('employerNameEn', 'like', "%{$search}%")
                    ->orWhere('name_suffix', 'like', "%{$search}%")));
        }

        $page = $query->orderBy('name')->paginate(min(max((int) $request->input('per_page', 30), 1), 50));
        $members = $this->memberCounts(collect($page->items())->pluck('id')->all());

        return response()->json([
            'data' => collect($page->items())->map(fn (EmployeeGroup $g) => [
                'id' => $g->id,
                'name' => $g->name,
                'type' => $g->type,
                'employer' => $g->employer ? ['id' => $g->employer->id, 'name' => $g->employer->employerNameTh] : null,
                'teams' => (int) $g->teams_count,
                'members' => (int) ($members[$g->id] ?? 0),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(int $group): JsonResponse
    {
        $g = EmployeeGroup::with(['employer', 'teams' => fn ($q) => $q->orderBy('name'), 'teams.employees' => fn ($q) => $q->with('employer')->orderBy('employeeNameEn')])
            ->findOrFail($group);
        abort_if($g->type === 'affiliated' && ! $g->employer, 404);

        return response()->json([
            'group' => ['id' => $g->id, 'name' => $g->name, 'type' => $g->type,
                'employer' => $g->employer ? ['id' => $g->employer->id, 'name' => $g->employer->employerNameTh] : null],
            'teams' => $g->teams->map(fn ($t) => [
                'id' => $t->id,
                'name' => $t->name,
                'members' => $t->employees->map(fn (Employee $e) => EmployeeController::summary($e))->values(),
            ])->values(),
        ]);
    }

    /** Members per group, counted through the Employee scope (caretakers see their own). */
    private function memberCounts(array $groupIds): array
    {
        if (! $groupIds) {
            return [];
        }

        return Employee::query()
            ->join('employee_team_members', 'employee_team_members.employee_id', '=', 'employees.id')
            ->join('employee_teams', 'employee_teams.id', '=', 'employee_team_members.employee_team_id')
            ->whereNull('employee_teams.deleted_at')
            ->whereIn('employee_teams.employee_group_id', $groupIds)
            ->selectRaw('employee_teams.employee_group_id as gid, COUNT(DISTINCT employees.id) as c')
            ->groupBy('employee_teams.employee_group_id')
            ->pluck('c', 'gid')
            ->all();
    }
}
