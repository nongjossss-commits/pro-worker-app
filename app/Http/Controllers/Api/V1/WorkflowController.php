<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use App\Models\WorkType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Workflow for the mobile app: work types (tabs) → job cards → employees
 * with their steps. Same visibility as the website's WorkflowController
 * (admin / super-admin / staff / caretaker; caretakers only see their
 * employers through the Employer + ProductionItem scopes). Ticking a step
 * goes to the website's own WorkflowController::toggleStep (routes/api.php)
 * so permissions and the activity log are exactly the same.
 */
class WorkflowController extends Controller
{
    /** true in PreProductionController: the same screens for orders still in Pre-Production. */
    protected bool $preProduction = false;

    public function __construct()
    {
        $this->middleware('role:admin|super-admin|staff|caretaker');
    }

    public function tabs(): JsonResponse
    {
        $tabs = WorkType::withCount(['orders' => fn ($q) => ($this->preProduction
                ? $q->where('status', 'pre_production')
                : $q->whereNotIn('status', ['pre_production', 'completed']))->whereHas('employer')])
            ->orderBy('order')->get();

        return response()->json(['tabs' => $tabs->map(fn ($t) => ['id' => $t->id, 'slug' => $t->slug, 'name' => $t->name, 'count' => $t->orders_count])->values()]);
    }

    public function orders(Request $request): JsonResponse
    {
        $request->validate(['work_type_id' => ['required', 'integer']]);
        $query = ProductionOrder::with(['employer', 'workType'])
            ->withCount([
                'items as items_total' => fn ($q) => $q->where('status', '!=', 'cancelled'),
                'items as items_done' => fn ($q) => $q->where('status', 'completed'),
            ])
            ->whereHas('employer')
            ->where('work_type_id', (int) $request->input('work_type_id'))
            ->when($this->preProduction,
                fn ($q) => $q->where('status', 'pre_production'),
                fn ($q) => $q->where('status', '!=', 'pre_production')
                    ->where('status', $request->boolean('completed') ? '=' : '!=', 'completed'));

        if ($search = trim((string) $request->input('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('project_name', 'like', "%{$search}%")
                    ->orWhereHas('employer', fn ($e) => $e->where('employerNameTh', 'like', "%{$search}%")->orWhere('employerNameEn', 'like', "%{$search}%")->orWhere('name_suffix', 'like', "%{$search}%"))
                    ->orWhereHas('items', fn ($i) => $i->where('request_number', 'like', "%{$search}%")
                        ->orWhereHas('employee', fn ($e) => $e->where('employeeNameTh', 'like', "%{$search}%")
                            ->orWhere('employeeNameEn', 'like', "%{$search}%")
                            ->orWhere('employeePassport', 'like', "%{$search}%")
                            ->orWhere('employeeWorkPermit', 'like', "%{$search}%")));
            });
        }

        $page = $query->latest('updated_at')->paginate(min(max((int) $request->input('per_page', 20), 1), 50));

        return response()->json([
            'data' => collect($page->items())->map(fn (ProductionOrder $o) => [
                'id' => $o->id,
                'project_name' => $o->project_name,
                'employer' => $o->employer ? ['id' => $o->employer->id, 'name' => $o->employer->employerNameTh] : null,
                'work_type' => $o->workType?->name,
                'status' => $o->status,
                'items_total' => (int) $o->items_total,
                'items_done' => (int) $o->items_done,
                'remarks' => $o->remarks,
                'updated_at' => $o->updated_at?->toIso8601String(),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /** Same item list as WorkflowController::fetchOrderItems (active + completed in the last 24 h). */
    public function order(Request $request, int $order): JsonResponse
    {
        $model = ProductionOrder::with(['workType', 'employer'])->whereHas('employer')
            ->when($this->preProduction, fn ($q) => $q->where('status', 'pre_production'))
            ->findOrFail($order);
        $steps = $model->status === 'pre_production' ? $model->workType->preparationSteps : $model->workType->workflowSteps;

        $items = ProductionItem::with(['employee', 'completedWorkTypeSteps'])
            ->visibleToUser()
            ->where('production_order_id', $model->id)
            ->where(fn ($q) => $q->where('status', '!=', 'completed')->orWhere(fn ($s) => $s->where('status', 'completed')->where('completed_at', '>=', now()->subHours(24))))
            ->orderBy('group_name')->orderBy('id')
            ->get();

        $user = $request->user();

        return response()->json([
            'order' => [
                'id' => $model->id,
                'project_name' => $model->project_name,
                'employer' => $model->employer ? ['id' => $model->employer->id, 'name' => $model->employer->employerNameTh] : null,
                'work_type' => $model->workType?->name,
                'status' => $model->status,
                'remarks' => $model->remarks,
            ],
            'steps' => $steps->sortBy('order')->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'order' => $s->order])->values(),
            'can_tick' => $user->can('update-progress-steps'),
            'items' => $items->map(fn (ProductionItem $i) => [
                'id' => $i->id,
                'status' => $i->status,
                'group' => $i->group_name,
                'request_number' => $i->request_number,
                'remarks' => $i->remarks,
                'employee' => $i->employee ? [
                    'id' => $i->employee->id,
                    'name' => $i->employee->employeeNameEn ?: $i->employee->employeeNameTh,
                    'name_th' => $i->employee->employeeNameTh,
                    'passport' => $i->employee->employeePassport,
                    'photo_url' => $i->employee->employeePhoto ? asset('storage/'.$i->employee->employeePhoto) : null,
                ] : null,
                'done_steps' => $i->completedWorkTypeSteps->pluck('id')->values(),
            ])->values(),
        ]);
    }
}
