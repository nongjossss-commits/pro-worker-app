<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Services\Workflow\JobCardSteps;
use Illuminate\Http\Request;

/**
 * Pointing at a status badge on an employee card → that job card's steps
 * (2026-12-26 owner). Read-only JSON for the popup in layouts/_app_scripts.
 * The Employee binding keeps the tenancy scopes: someone who can't see the
 * employee gets 404.
 */
class JobCardStepsController extends Controller
{
    public function show(Request $request, Employee $employee)
    {
        $data = JobCardSteps::for($employee, (string) $request->query('ctx'));
        abort_if($data === null, 404);

        return response()->json($data)->header('Cache-Control', 'private, max-age=20');
    }
}
