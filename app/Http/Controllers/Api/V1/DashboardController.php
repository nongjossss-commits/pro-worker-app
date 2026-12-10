<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\ProductionItem;
use App\Models\ProductionOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Main program dashboard for the mobile app — the same counts as the
 * website's DashboardController::index() (keep the two in step).
 */
class DashboardController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:view-dashboard');
    }

    public function show(): JsonResponse
    {
        $statusBreakdown = [
            'active' => Employee::where('status', 'active')->count(),
            'registration_pending' => Employee::where('status', 'registration_pending')->count(),
            'renewal_pending' => Employee::where('status', 'renewal_pending')->count(),
            'terminated' => Employee::onlyTrashed()->count() + Employee::where('status', 'terminated')->count(),
        ];

        return response()->json([
            'employees' => [
                'total' => Employee::withTrashed()->count(),
                'active' => Employee::where('status', '!=', 'terminated')->count(),
                'breakdown' => $statusBreakdown,
            ],
            'orders' => [
                'pre_production' => ProductionOrder::where('status', 'pre_production')->count(),
                'active' => ProductionOrder::where('status', 'active')->count(),
                'completed' => ProductionOrder::where('status', 'completed')->count(),
            ],
            'items' => ProductionItem::select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status'),
            'recent_activity' => ActivityLog::with('user')->latest()->take(10)->get()->map(fn ($log) => [
                'id' => $log->id,
                'user' => $log->user?->name,
                'action' => $log->action,
                'description' => $log->description,
                'at' => $log->created_at?->toIso8601String(),
            ]),
        ]);
    }
}
