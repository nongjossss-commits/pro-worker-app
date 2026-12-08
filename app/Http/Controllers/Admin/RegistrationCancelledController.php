<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\ActivityLogHelper;
use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\ResolutionTab;
use Illuminate\Http\Request;

/**
 * "ลูกจ้างที่ถูกยกเลิกในมติลงทะเบียน" (2026-12-08).
 *
 * Cancelling an employee in Registration Resolution sets status
 * `registration_cancelled`, which hides them from the Employees menu,
 * the employer page, quotas, … (EmployeeController::activeEmployeeScope()).
 * Right for someone the office registered itself, wrong for someone who was
 * auto-pulled into the menu (before 2026-08-04, see EmployeeObserver) after
 * coming in some other way (Employees menu, notify-in / change-employer,
 * import) — staff cancelled them to get them out of the list and they
 * vanished from the Employees menu too.
 *
 * This page lists every such employee (all tabs, grouped by employer), says
 * where each one came from — read from their "create" activity log: created
 * with a registration_* status = added in the Registration menu, anything
 * else = came from elsewhere, no log = unknown — and can put them back as an
 * ordinary employee (status `active`). Nothing else on the record changes;
 * a Renewal Resolution listing (EmployeeRenewalLink) stays as it is.
 *
 * Super Admin always; an Admin when ticked (permission
 * manage-registration-cancelled, AppServiceProvider's delegated list).
 */
class RegistrationCancelledController extends Controller
{
    public const ORIGIN_REGISTRATION = 'registration';
    public const ORIGIN_ELSEWHERE = 'elsewhere';
    public const ORIGIN_UNKNOWN = 'unknown';

    public function index(Request $request)
    {
        $query = Employee::query()
            ->where('status', 'registration_cancelled')
            ->with(['employer:id,employerNameTh,employerNameEn,employerId', 'resolutionTab:id,name', 'renewalLinks.resolutionTab:id,name', 'teams.group']);

        $search = trim((string) $request->input('q', ''));
        if ($search !== '') {
            \App\Services\TwoStageSearch::whereEmployeeOrEmployer($query, $search);
        }
        if ($request->filled('tab')) {
            $query->where('resolution_tab_id', (int) $request->input('tab'));
        }

        $employees = $query->orderBy('employer_id')->orderBy('id')->get();
        $info = $this->logInfo($employees->pluck('id')->all());
        foreach ($employees as $e) {
            $e->cancel_origin = $info[$e->id]['origin'] ?? self::ORIGIN_UNKNOWN;
            $e->cancelled_log = $info[$e->id]['cancelled'] ?? null;
        }

        $originCounts = [
            self::ORIGIN_ELSEWHERE => $employees->where('cancel_origin', self::ORIGIN_ELSEWHERE)->count(),
            self::ORIGIN_REGISTRATION => $employees->where('cancel_origin', self::ORIGIN_REGISTRATION)->count(),
            self::ORIGIN_UNKNOWN => $employees->where('cancel_origin', self::ORIGIN_UNKNOWN)->count(),
        ];
        $origin = $request->input('origin');
        if (in_array($origin, array_keys($originCounts), true)) {
            $employees = $employees->where('cancel_origin', $origin)->values();
        }

        return view('admin.registration_cancelled.index', [
            'groups' => $employees->groupBy('employer_id'),
            'total' => $employees->count(),
            'originCounts' => $originCounts,
            'tabs' => ResolutionTab::where('type', 'registration')->orderBy('id')->get(['id', 'name']),
        ]);
    }

    /** Put the ticked employees back as ordinary employees (shown in the Employees menu again). */
    public function release(Request $request)
    {
        $request->validate([
            'employee_ids' => 'required|array|min:1',
            'employee_ids.*' => 'integer',
        ]);

        $employees = Employee::whereIn('id', $request->input('employee_ids'))
            ->where('status', 'registration_cancelled') // anything else was already handled — never touched
            ->get();

        foreach ($employees as $employee) {
            $employee->update(['status' => 'active']);
            ActivityLogHelper::logAction(
                'update',
                'คืนลูกจ้าง ' . ($employee->employeeNameEn ?: $employee->employeeNameTh) . ' สู่เมนูข้อมูลลูกจ้าง (เดิมถูกยกเลิกในมติลงทะเบียน)',
                Employee::class,
                $employee->id,
                ['resolution_tab_id' => $employee->resolution_tab_id]
            );
        }

        return redirect()->back()->with('success', __(':count employee(s) returned to the Employees menu.', ['count' => $employees->count()]));
    }

    /**
     * Per employee: where they came from (their "create" log) and the latest
     * cancel in Registration Resolution (an update log setting that status —
     * "cancel the whole employer" wrote none before, so it can be missing).
     *
     * @return array<int, array{origin: string, cancelled: ?ActivityLog}>
     */
    private function logInfo(array $ids): array
    {
        $out = [];
        if (! $ids) {
            return $out;
        }
        $type = (new Employee)->getMorphClass();

        foreach (array_chunk($ids, 500) as $chunk) {
            $creates = ActivityLog::where('subject_type', $type)->whereIn('subject_id', $chunk)
                ->where('action', 'create')->orderBy('id')->get(['id', 'subject_id', 'properties']);
            foreach ($creates as $log) {
                if (isset($out[$log->subject_id]['origin'])) {
                    continue; // the first one counts
                }
                $status = $this->props($log)['attributes']['status'] ?? null;
                $out[$log->subject_id]['origin'] = is_string($status) && str_starts_with($status, 'registration_')
                    ? self::ORIGIN_REGISTRATION
                    : self::ORIGIN_ELSEWHERE;
            }

            $cancels = ActivityLog::with('user:id,name')->where('subject_type', $type)->whereIn('subject_id', $chunk)
                ->where('action', 'update')->where('properties', 'like', '%registration_cancelled%')
                ->orderBy('id')->get(['id', 'user_id', 'subject_id', 'properties', 'created_at']);
            foreach ($cancels as $log) {
                if (($this->props($log)['attributes']['status'] ?? null) === 'registration_cancelled') {
                    $out[$log->subject_id]['cancelled'] = $log; // the latest wins
                }
            }
        }

        return $out;
    }

    private function props(ActivityLog $log): array
    {
        $p = $log->properties;
        if (is_string($p)) {
            $p = json_decode($p, true);
        }

        return is_array($p) ? $p : [];
    }
}
