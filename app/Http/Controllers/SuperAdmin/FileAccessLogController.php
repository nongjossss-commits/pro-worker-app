<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin → who opened which personal document, when (security 2026-12-01).
 * Each row: a person, a file, a day (with how many times). An employee's file shows
 * that employee's name and employer.
 */
class FileAccessLogController extends Controller
{
    private const EMPLOYEE_FILE_COLUMNS = ['employeePhoto', 'insurance_document_path', 'insurance_document_path_private', 'medical_certificate_path',
        'employee_doc_1', 'employee_doc_2', 'employee_doc_3', 'employee_doc_4', 'employee_doc_5', 'employee_doc_6', 'employee_doc_7', 'employee_doc_8',
        'employee_doc_9', 'employee_doc_10', 'employee_doc_11', 'employee_doc_12', 'employee_doc_13', 'employee_doc_14', 'employee_doc_15',
        'employee_doc_16', 'employee_doc_17', 'employee_doc_18'];

    public function index(Request $request)
    {
        abort_unless(auth()->user()?->hasRole('super-admin'), 403);
        $ready = Schema::hasTable('file_access_logs');
        $q = $ready ? DB::table('file_access_logs')->orderByDesc('last_at') : null;
        if ($ready) {
            if ($request->filled('from')) {
                $q->where('day', '>=', $request->input('from'));
            }
            if ($request->filled('to')) {
                $q->where('day', '<=', $request->input('to'));
            }
            if ($request->filled('user_id')) {
                $q->where('user_id', (int) $request->input('user_id'));
            }
            if ($request->filled('search')) {
                $s = trim((string) $request->input('search'));
                // a name / passport → that employee's files
                $empPaths = $this->pathsOfEmployeesMatching($s);
                $q->where(fn ($w) => $w->where('path', 'like', "%{$s}%")->orWhereIn('path', $empPaths ?: ['']));
            }
        }
        $rows = $ready ? $q->paginate(50)->withQueryString() : collect();
        $users = User::whereIn('id', $ready ? DB::table('file_access_logs')->distinct()->pluck('user_id')->filter() : [])->orderBy('name')->get(['id', 'name', 'email']);
        $userNames = $users->pluck('name', 'id');
        $owners = $ready ? $this->employeesOf(collect($rows->items())->pluck('path')->all()) : [];

        return view('super_admin.file_access.index', compact('rows', 'users', 'userNames', 'owners', 'ready'));
    }

    /** [path => Employee] for the employee files in $paths */
    private function employeesOf(array $paths): array
    {
        $paths = array_values(array_filter($paths, fn ($p) => str_starts_with($p, 'employee_files/')));
        if (! $paths) {
            return [];
        }
        $cols = array_values(array_filter(self::EMPLOYEE_FILE_COLUMNS, fn ($c) => Schema::hasColumn('employees', $c)));
        $emps = Employee::withoutGlobalScopes()->with('employer:id,employerNameTh')->where(function ($w) use ($cols, $paths) {
            foreach ($cols as $c) {
                $w->orWhereIn($c, $paths);
            }
        })->get(array_merge(['id', 'employer_id', 'employeeNameEn', 'employeeNameTh', 'employeePassport'], $cols));
        $out = [];
        foreach ($emps as $e) {
            foreach ($cols as $c) {
                if ($e->{$c} && in_array($e->{$c}, $paths, true)) {
                    $out[$e->{$c}] = $e;
                }
            }
        }

        return $out;
    }

    private function pathsOfEmployeesMatching(string $s): array
    {
        $cols = array_values(array_filter(self::EMPLOYEE_FILE_COLUMNS, fn ($c) => Schema::hasColumn('employees', $c)));
        $emps = Employee::withoutGlobalScopes()->where(fn ($w) => $w->where('employeeNameEn', 'like', "%{$s}%")->orWhere('employeeNameTh', 'like', "%{$s}%")->orWhere('employeePassport', 'like', "%{$s}%"))
            ->limit(200)->get($cols);

        return $emps->flatMap(fn ($e) => collect($cols)->map(fn ($c) => $e->{$c})->filter())->values()->all();
    }
}
