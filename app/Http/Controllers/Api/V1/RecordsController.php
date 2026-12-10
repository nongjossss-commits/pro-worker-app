<?php

namespace App\Http\Controllers\Api\V1;

use App\Helpers\CompletenessHelper;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\SystemConfig;
use App\Services\TwoStageSearch;
use App\Support\ActivityLogPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * Employee record lists for the mobile app — read only:
 *  - history():    Employment History (EmployeeController::historyIndex) —
 *                  terminated employees, newest termination first.
 *  - incomplete(): Incomplete Data (Admin\IncompleteEmployeeController) —
 *                  active employees missing a Super-Admin mandatory field,
 *                  with the names of the missing fields.
 * Same search (TwoStageSearch) and the same Employee tenancy scope.
 */
class RecordsController extends Controller
{
    public function history(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('view-employees'), 403);

        $query = Employee::query()->with('employer')->whereNotNull('terminated_at');
        $this->search($query, $request);
        // The employer screen's "Employment History" tab.
        if ($request->filled('employer_id')) {
            $query->where('employer_id', (int) $request->input('employer_id'));
        }

        $page = $query->latest('terminated_at')->paginate($this->perPage($request));

        return response()->json([
            'data' => collect($page->items())->map(fn (Employee $e) => EmployeeController::summary($e) + [
                'terminated_at' => $e->terminated_at?->toDateString(),
                'termination_reason' => $e->termination_reason,
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function incomplete(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('manage-tickets'), 403);

        $config = SystemConfig::where('key', 'employee_mandatory_fields')->first();
        $fields = $config ? (json_decode($config->value, true) ?: []) : [];
        $fields = array_values(array_intersect($fields, Schema::getColumnListing('employees')));

        if (empty($fields)) {
            return response()->json(['data' => [], 'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => 0], 'mandatory_fields' => []]);
        }

        $query = Employee::query()->with('employer')->whereNull('terminated_at');
        $this->search($query, $request);
        $query->where(function ($q) use ($fields) {
            foreach ($fields as $field) {
                $q->orWhereNull($field)->orWhere($field, '');
            }
        });

        $page = $query->latest()->paginate($this->perPage($request));
        $label = fn (string $f) => ActivityLogPresenter::fieldLabel('Employee', $f);

        return response()->json([
            'data' => collect($page->items())->map(fn (Employee $e) => EmployeeController::summary($e) + [
                'missing' => array_map($label, CompletenessHelper::getMissingFields($e, $fields)),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
            'mandatory_fields' => array_map($label, $fields),
        ]);
    }

    /** Same search box as the website lists (TwoStageSearch, ID:123 form). */
    private function search($query, Request $request): void
    {
        $term = trim((string) $request->input('search'));
        if ($term === '') {
            return;
        }
        if (preg_match('/^ID:\s*(\d+)$/i', $term, $m)) {
            $query->where('id', (int) $m[1]);

            return;
        }
        TwoStageSearch::whereEmployeeOrEmployer($query, $term, true);
    }

    private function perPage(Request $request): int
    {
        return min(max((int) $request->input('per_page', 25), 1), 50);
    }
}
