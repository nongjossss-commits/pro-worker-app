<?php

namespace App\Http\Controllers;

use App\Models\JobOwner;
use Illuminate\Http\Request;

class JobOwnerController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $jobOwners = JobOwner::all();
        return response()->json($jobOwners);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        // job owners are shared by every customer — only staff who edit employers (security audit 2026-12-01)
        abort_unless(auth()->user()?->can('edit-employers'), 403);
        $request->validate([
            'name' => 'required|string|max:255|unique:job_owners',
        ]);

        $jobOwner = JobOwner::create($request->only('name'));

        return response()->json(['success' => true, 'jobOwner' => $jobOwner], 201);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(JobOwner $jobOwner)
    {
        abort_unless(auth()->user()?->can('edit-employers'), 403);
        $jobOwner->delete();

        return response()->json(['success' => true, 'message' => 'Job owner deleted successfully.']);
    }
}
