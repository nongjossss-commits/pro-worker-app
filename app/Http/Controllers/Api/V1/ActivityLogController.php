<?php

namespace App\Http\Controllers\Api\V1;

use App\Helpers\ActivityLogHelper;
use App\Http\Controllers\Admin\ActivityLogController as WebActivityLogController;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\ActivityLogPresenter;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Activity Logs for the mobile app (admin / super-admin, menu
 * activity_logs) — read only. Days of a month, then one day's log with the
 * same filters as the website's day page (person, action, search). The
 * search reuses the website's matchingSubjects() (inherited), and every row
 * uses ActivityLogPresenter so the wording matches the website.
 */
class ActivityLogController extends WebActivityLogController
{
    public function __construct()
    {
        $this->middleware('role:admin|super-admin');
    }

    /** Days that have activity in ?month=YYYY-MM (default: this month), with counts. */
    public function days(Request $request): JsonResponse
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = Carbon::createFromFormat('Y-m-d', ($request->input('month') ?: now()->format('Y-m')).'-01')->startOfDay();

        $counts = ActivityLog::whereBetween('created_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->get(['created_at'])
            ->groupBy(fn ($l) => $l->created_at->toDateString())
            ->map->count()
            ->sortKeysDesc();

        return response()->json([
            'month' => $month->format('Y-m'),
            'days' => $counts->map(fn ($c, $d) => ['date' => $d, 'count' => $c])->values(),
        ]);
    }

    /** One day's log — same filters as ActivityLogController::showDay. */
    public function day(Request $request): JsonResponse
    {
        $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $date = $request->input('date');

        $query = ActivityLog::with(['user.roles', 'subject'])->whereDate('created_at', $date)->orderByDesc('created_at')->orderByDesc('id');

        if ($userId = $request->input('user_id')) {
            $query->where('user_id', $userId);
        }
        if ($action = $request->input('action')) {
            $query->where('action', $action);
        }
        if ($search = trim((string) $request->input('search'))) {
            if (preg_match('/^ID:\s*(\d+)$/i', $search, $m)) {
                $query->where('subject_id', (int) $m[1]);
            } else {
                $matches = $this->matchingSubjects($search);
                $escaped = trim(json_encode($search), '"');
                $query->where(function ($q) use ($search, $escaped, $matches) {
                    $q->where('description', 'like', '%'.$search.'%')
                        ->orWhere('subject_id', 'like', '%'.$search.'%')
                        ->orWhere('properties', 'like', '%'.$search.'%')
                        ->orWhere('properties', 'like', '%'.$escaped.'%');
                    foreach ($matches as $type => $ids) {
                        if ($ids) {
                            $q->orWhere(fn ($s) => $s->where('subject_type', $type)->whereIn('subject_id', $ids));
                        }
                    }
                    if (! empty($matches[User::class])) {
                        $q->orWhereIn('user_id', $matches[User::class]);
                    }
                });
            }
        }

        $page = $query->paginate(min(max((int) $request->input('per_page', 30), 1), 50));
        $plain = fn (string $html) => trim(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5));

        return response()->json([
            'date' => $date,
            'users' => User::whereIn('id', ActivityLog::whereDate('created_at', $date)->distinct()->pluck('user_id'))->orderBy('name')->get(['id', 'name']),
            'actions' => ActivityLog::whereDate('created_at', $date)->distinct()->pluck('action')->sort()->values(),
            'data' => collect($page->items())->map(fn (ActivityLog $log) => [
                'id' => $log->id,
                'at' => $log->created_at?->toIso8601String(),
                'action' => $log->action,
                'user' => $log->user ? ['id' => $log->user->id, 'name' => $log->user->name, 'role' => $log->user->roles->pluck('name')->first()] : null,
                'text' => ActivityLogPresenter::sentence($log),
                'subject' => $log->subject_type ? [
                    'type' => ActivityLogPresenter::modelName($log->subject_type),
                    'id' => $log->subject_id,
                    'name' => ActivityLogHelper::getSubjectName($log),
                    'employee_id' => $log->subject_type === \App\Models\Employee::class ? $log->subject_id : null,
                ] : null,
                'changes' => array_values(array_filter(array_map($plain, ActivityLogPresenter::changeLines($log)))),
                'device' => ActivityLogPresenter::device($log->user_agent),
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }
}
