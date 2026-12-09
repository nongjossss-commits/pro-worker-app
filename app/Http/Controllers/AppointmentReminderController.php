<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\ProductionItem;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Combined appointment reminder — sums pending appointments across the 3
 * places they're tracked independently: employee_appointments rows whose
 * resolution_tab_id belongs to a 'registration' ResolutionTab, the same for
 * 'renewal' (this naturally includes dual-listed employees too — each
 * dual-listed appointment is its own row scoped to that specific renewal
 * tab, see EmployeeAppointment), and ProductionItem.appointment_date
 * (Workflow, a separate model entirely). Mirrors the per-module calendar
 * logic in RegistrationController/RenewalController/WorkflowController
 * exactly (same status/tenancy-scope conditions) rather than introducing
 * new filtering rules.
 */
class AppointmentReminderController extends Controller
{
    /**
     * Only appointments of employees who are still in that tab — the same
     * people each tab's own calendar lists (Registration: home tab;
     * Renewal: home tab while pending/finished, or a leftover dual-listing).
     * An appointment row stays behind when someone leaves a tab (e.g. the
     * end of dual-listing, 2026-12-09) and used to keep showing here.
     */
    private function stillInTab($query, string $type): void
    {
        $query->where(function ($w) use ($type) {
            $w->where(function ($p) use ($type) {
                $p->whereColumn('employees.resolution_tab_id', 'employee_appointments.resolution_tab_id');
                if ($type === 'renewal') {
                    $p->whereIn('employees.status', ['renewal_pending', 'renewal_completed']);
                }
            });
            if ($type === 'renewal') {
                $w->orWhereExists(fn ($l) => $l->from('employee_renewal_links')
                    ->whereColumn('employee_renewal_links.employee_id', 'employees.id')
                    ->whereColumn('employee_renewal_links.resolution_tab_id', 'employee_appointments.resolution_tab_id')
                    ->whereIn('employee_renewal_links.status', ['renewal_pending', 'renewal_completed']));
            }
        });
    }

    public function calendarData(Request $request)
    {
        abort_unless(auth()->user()->can('edit-employees'), 403);

        $month = $request->input('month', now()->month);
        $year = $request->input('year', now()->year);
        $start = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $end = Carbon::createFromDate($year, $month, 1)->endOfMonth();

        $counts = [];

        foreach (['registration', 'renewal'] as $type) {
            // Joined through employee_appointments (not Employee's own
            // resolution_tab_id) so dual-listed employees' tab-specific
            // appointments are counted too — each dual listing has its own
            // row here, scoped to the exact renewal tab it belongs to.
            $query = Employee::query()
                ->join('employee_appointments', 'employee_appointments.employee_id', '=', 'employees.id')
                ->join('resolution_tabs', 'resolution_tabs.id', '=', 'employee_appointments.resolution_tab_id')
                ->where('resolution_tabs.type', $type);
            $this->stillInTab($query, $type);
            if (auth()->user()->can('manage-tickets')) {
                $query->withoutGlobalScope('employerTenancy');
            }

            $query->select(DB::raw('DATE(employee_appointments.appointment_date) as date'), DB::raw('count(*) as count'))
                ->whereBetween('employee_appointments.appointment_date', [$start, $end])
                ->whereNull('employee_appointments.appointment_completed_at')
                ->groupBy('date')
                ->get()
                ->each(function ($row) use (&$counts) {
                    $counts[$row->date] = ($counts[$row->date] ?? 0) + $row->count;
                });
        }

        $workflowQuery = ProductionItem::select(DB::raw('DATE(appointment_date) as date'), DB::raw('count(*) as count'))
            ->whereBetween('appointment_date', [$start, $end])
            ->where('status', '!=', 'cancelled')
            ->where('status', '!=', 'completed')
            ->whereNull('appointment_completed_at');

        // ProductionItem has no automatic tenancy scope of its own (unlike
        // Employee, used above) — see ProductionItem::scopeVisibleToUser().
        if (!auth()->user()->can('manage-tickets')) {
            $workflowQuery->visibleToUser();
        }

        $workflowQuery
            ->groupBy('date')
            ->get()
            ->each(function ($row) use (&$counts) {
                $counts[$row->date] = ($counts[$row->date] ?? 0) + $row->count;
            });

        return response()->json($counts);
    }

    public function appointmentsByDate(Request $request)
    {
        abort_unless(auth()->user()->can('edit-employees'), 403);

        $request->validate(['date' => 'required|date']);
        $date = Carbon::parse($request->date);

        $items = collect();

        foreach (['registration' => 'มติลงทะเบียน', 'renewal' => 'มติต่ออายุ'] as $type => $label) {
            // Same join as calendarData() — also covers dual-listed
            // employees, and employees.* is aliased over by
            // employee_appointments' own columns (including
            // resolution_tab_id) so the link below points at the exact
            // tab this appointment belongs to, not necessarily the
            // employee's home tab.
            $query = Employee::query()
                ->join('employee_appointments', 'employee_appointments.employee_id', '=', 'employees.id')
                ->join('resolution_tabs', 'resolution_tabs.id', '=', 'employee_appointments.resolution_tab_id')
                ->where('resolution_tabs.type', $type);
            $this->stillInTab($query, $type);
            if (auth()->user()->can('manage-tickets')) {
                $query->withoutGlobalScope('employerTenancy');
            }

            $query->select(
                    'employees.*',
                    'employee_appointments.resolution_tab_id as resolution_tab_id',
                    'employee_appointments.appointment_date as appointment_date',
                    'employee_appointments.appointment_location as appointment_location',
                    'employee_appointments.appointment_completed_at as appointment_completed_at'
                )
                ->whereDate('employee_appointments.appointment_date', $date)
                ->whereNull('employee_appointments.appointment_completed_at')
                ->with(['employer', 'resolutionTab'])
                ->orderBy('employee_appointments.appointment_date')
                ->get()
                ->each(function ($employee) use (&$items, $type, $label) {
                    $items->push((object) [
                        'source' => $type,
                        'source_label' => $label,
                        'employee_id' => $employee->id,
                        'employer_id' => $employee->employer_id,
                        'name_th' => $employee->employeeNameTh,
                        'name_en' => $employee->employeeNameEn,
                        'title_th' => $employee->employeeTitleTh,
                        'title_en' => $employee->employeeTitleEn,
                        'passport' => $employee->employeePassport,
                        'photo_url' => $employee->photo_url,
                        'company' => $employee->employer->employerNameTh ?? '-',
                        'appointment_date' => $employee->appointment_date,
                        'appointment_location' => $employee->appointment_location,
                        'share_context' => 'tab:' . $employee->resolution_tab_id,
                        'resolution_tab_id' => $employee->resolution_tab_id,
                        'link' => route($type === 'registration' ? 'production.registration.index' : 'production.renewal.index', ['resolutionTab' => $employee->resolution_tab_id]),
                    ]);
                });
        }

        $workflowItemsQuery = ProductionItem::whereDate('appointment_date', $date)
            ->where('status', '!=', 'cancelled')
            ->whereNull('appointment_completed_at');

        if (!auth()->user()->can('manage-tickets')) {
            $workflowItemsQuery->visibleToUser();
        }

        $workflowItemsQuery
            ->with(['employee', 'order.employer'])
            ->get()
            ->each(function ($item) use (&$items) {
                $employee = $item->employee;
                $items->push((object) [
                    'source' => 'workflow',
                    'source_label' => 'Workflow',
                    'employee_id' => $employee->id ?? null,
                    'employer_id' => $item->order->employer_id ?? null,
                    'name_th' => $employee->employeeNameTh ?? null,
                    'name_en' => $employee->employeeNameEn ?? null,
                    'title_th' => $employee->employeeTitleTh ?? null,
                    'title_en' => $employee->employeeTitleEn ?? null,
                    'passport' => $employee->employeePassport ?? null,
                    'photo_url' => $employee->photo_url ?? null,
                    'company' => $item->order->employer->employerNameTh ?? '-',
                    'appointment_date' => $item->appointment_date,
                    'appointment_location' => $item->appointment_location,
                    'share_context' => 'item:' . $item->id,
                    'item_id' => $item->id,
                    'link' => route('workflow.index'),
                ]);
            });

        $items = $items->sortBy('appointment_date')->values();

        $html = view('partials.appointment_reminder.day_list', compact('items'))->render();

        return response()->json(['html' => $html]);
    }

    /**
     * Search across every upcoming (not-yet-completed) appointment in all 3
     * sources, with no date restriction — unlike calendarData()/
     * appointmentsByDate() above, which are always scoped to one day. Groups
     * matches by date so a search for one employer/employee surfaces every
     * date they have an appointment on at a glance, instead of having to
     * click through the calendar day by day. Reuses the same day_list
     * partial per date group — identical card markup to the normal
     * single-day view.
     *
     * Place of the appointment (2026-11-30): the typed words are also looked
     * for in the appointment place (free text). When they name a province
     * ("นนทบุรี", "จ.นนทบุรี", "Nonthaburi", "กทม" … — App\Support\ProvinceMatcher)
     * the search is by place only: every appointment whose place names that
     * province or one of its districts. mode=text searches the words as
     * plain text instead (names, numbers and place). Within a date the
     * results are grouped by employer, A→Z.
     */
    public function search(Request $request)
    {
        abort_unless(auth()->user()->can('edit-employees'), 403);

        $search = trim((string) $request->input('q', ''));
        if ($search === '') {
            return response()->json(['html' => '', 'count' => 0]);
        }
        // a date clicked on the calendar first (2026-12-02): search narrows to that one day
        // instead of every upcoming appointment — cleared on the client to search everything again.
        $date = $request->filled('date') ? $request->input('date') : null;
        $cleaned = str_replace(' ', '', $search);
        $province = $request->input('mode') === 'text' ? null : \App\Support\ProvinceMatcher::detect($search);
        $placeTerms = $province
            ? array_values(array_unique(array_filter(array_map(fn ($t) => str_replace(' ', '', $t), $province['terms']))))
            : [];

        // the place column contains one of the province's words (spaces ignored: "จ. นนทบุรี", "Chon Buri")
        $placeIsProvince = function ($q, string $column) use ($placeTerms) {
            $q->where(function ($w) use ($column, $placeTerms) {
                foreach ($placeTerms as $t) {
                    $w->orWhereRaw("REPLACE({$column}, ' ', '') LIKE ?", ['%' . $t . '%']);
                }
            });
        };
        // the place contains the typed words
        $placeHasText = function ($q, string $column) use ($search, $cleaned) {
            $q->orWhere($column, 'like', "%{$search}%")
              ->orWhereRaw("REPLACE({$column}, ' ', '') LIKE ?", ["%{$cleaned}%"]);
        };

        $items = collect();

        foreach (['registration' => 'มติลงทะเบียน', 'renewal' => 'มติต่ออายุ'] as $type => $label) {
            $query = Employee::query()
                ->join('employee_appointments', 'employee_appointments.employee_id', '=', 'employees.id')
                ->join('resolution_tabs', 'resolution_tabs.id', '=', 'employee_appointments.resolution_tab_id')
                ->where('resolution_tabs.type', $type);
            $this->stillInTab($query, $type);
            if (auth()->user()->can('manage-tickets')) {
                $query->withoutGlobalScope('employerTenancy');
            }

            if ($province) {
                $placeIsProvince($query, 'employee_appointments.appointment_location');
            } else {
                $query->where(function ($q) use ($search, $cleaned, $placeHasText) {
                    $q->where('employeeNameTh', 'like', "%{$search}%")
                      ->orWhere('employeeNameEn', 'like', "%{$search}%")
                      ->orWhere('employeePassport', 'like', "%{$search}%")
                      ->orWhere('employee_id_number', 'like', "%{$search}%")
                      ->orWhere('name_list_number', 'like', "%{$search}%")
                      ->orWhereRaw("REPLACE(employeeNameTh, ' ', '') LIKE ?", ["%{$cleaned}%"])
                      ->orWhereRaw("REPLACE(employeeNameEn, ' ', '') LIKE ?", ["%{$cleaned}%"])
                      ->orWhereHas('employer', function ($q2) use ($search, $cleaned) {
                          $q2->where('employerNameTh', 'like', "%{$search}%")
                             ->orWhere('employerNameEn', 'like', "%{$search}%")
                             ->orWhere('employerId', 'like', "%{$search}%")
                             ->orWhere('employerTaxId', 'like', "%{$search}%")
                             ->orWhereRaw("REPLACE(employerNameTh, ' ', '') LIKE ?", ["%{$cleaned}%"])
                             ->orWhereRaw("REPLACE(employerNameEn, ' ', '') LIKE ?", ["%{$cleaned}%"]);
                      });
                    $placeHasText($q, 'employee_appointments.appointment_location');
                });
            }

            $query->select(
                    'employees.*',
                    'employee_appointments.resolution_tab_id as resolution_tab_id',
                    'employee_appointments.appointment_date as appointment_date',
                    'employee_appointments.appointment_location as appointment_location',
                    'employee_appointments.appointment_completed_at as appointment_completed_at'
                )
                ->whereNull('employee_appointments.appointment_completed_at')
                ->whereNotNull('employee_appointments.appointment_date')
                ->when($date, fn ($q) => $q->whereDate('employee_appointments.appointment_date', $date))
                ->with(['employer', 'resolutionTab'])
                ->orderBy('employee_appointments.appointment_date')
                ->get()
                ->each(function ($employee) use (&$items, $type, $label) {
                    $items->push((object) [
                        'source' => $type,
                        'source_label' => $label,
                        'employee_id' => $employee->id,
                        'employer_id' => $employee->employer_id,
                        'name_th' => $employee->employeeNameTh,
                        'name_en' => $employee->employeeNameEn,
                        'title_th' => $employee->employeeTitleTh,
                        'title_en' => $employee->employeeTitleEn,
                        'passport' => $employee->employeePassport,
                        'photo_url' => $employee->photo_url,
                        'company' => $employee->employer->employerNameTh ?? '-',
                        'appointment_date' => $employee->appointment_date,
                        'appointment_location' => $employee->appointment_location,
                        'share_context' => 'tab:' . $employee->resolution_tab_id,
                        'resolution_tab_id' => $employee->resolution_tab_id,
                        'link' => route($type === 'registration' ? 'production.registration.index' : 'production.renewal.index', ['resolutionTab' => $employee->resolution_tab_id]),
                    ]);
                });
        }

        $workflowItemsQuery = ProductionItem::where('status', '!=', 'cancelled')
            ->where('status', '!=', 'completed')
            ->whereNull('appointment_completed_at')
            ->whereNotNull('appointment_date')
            ->when($date, fn ($q) => $q->whereDate('appointment_date', $date));

        if (!auth()->user()->can('manage-tickets')) {
            $workflowItemsQuery->visibleToUser();
        }

        if ($province) {
            $placeIsProvince($workflowItemsQuery, 'appointment_location');
        } else {
            $workflowItemsQuery->where(function ($q) use ($search, $cleaned, $placeHasText) {
                $q->where('request_number', 'like', "%{$search}%")
                  ->orWhereHas('employee', function ($emp) use ($search, $cleaned) {
                      $emp->where('employeeNameTh', 'like', "%{$search}%")
                          ->orWhere('employeeNameEn', 'like', "%{$search}%")
                          ->orWhere('employeePassport', 'like', "%{$search}%")
                          ->orWhere('employee_id_number', 'like', "%{$search}%")
                          ->orWhereRaw("REPLACE(employeeNameTh, ' ', '') LIKE ?", ["%{$cleaned}%"])
                          ->orWhereRaw("REPLACE(employeeNameEn, ' ', '') LIKE ?", ["%{$cleaned}%"]);
                  })
                  ->orWhereHas('order.employer', function ($emp) use ($search, $cleaned) {
                      $emp->where('employerNameTh', 'like', "%{$search}%")
                          ->orWhere('employerNameEn', 'like', "%{$search}%")
                          ->orWhere('employerId', 'like', "%{$search}%")
                          ->orWhere('employerTaxId', 'like', "%{$search}%")
                          ->orWhereRaw("REPLACE(employerNameTh, ' ', '') LIKE ?", ["%{$cleaned}%"])
                          ->orWhereRaw("REPLACE(employerNameEn, ' ', '') LIKE ?", ["%{$cleaned}%"]);
                  });
                $placeHasText($q, 'appointment_location');
            });
        }

        $workflowItemsQuery
            ->with(['employee', 'order.employer'])
            ->get()
            ->each(function ($item) use (&$items) {
                $employee = $item->employee;
                $items->push((object) [
                    'source' => 'workflow',
                    'source_label' => 'Workflow',
                    'employee_id' => $employee->id ?? null,
                    'employer_id' => $item->order->employer_id ?? null,
                    'name_th' => $employee->employeeNameTh ?? null,
                    'name_en' => $employee->employeeNameEn ?? null,
                    'title_th' => $employee->employeeTitleTh ?? null,
                    'title_en' => $employee->employeeTitleEn ?? null,
                    'passport' => $employee->employeePassport ?? null,
                    'photo_url' => $employee->photo_url ?? null,
                    'company' => $item->order->employer->employerNameTh ?? '-',
                    'appointment_date' => $item->appointment_date,
                    'appointment_location' => $item->appointment_location,
                    'share_context' => 'item:' . $item->id,
                    'item_id' => $item->id,
                    'link' => route('workflow.index'),
                ]);
            });

        // which word of the place matched (shown on the card, so it is clear why it is listed)
        if ($province) {
            $items->each(function ($item) use ($placeTerms) {
                $place = mb_strtolower(str_replace(' ', '', (string) $item->appointment_location));
                foreach ($placeTerms as $t) {
                    if ($t !== '' && str_contains($place, mb_strtolower($t))) {
                        $item->place_hit = $t;
                        break;
                    }
                }
            });
        }

        // by date; within a date by employer (A→Z, no employer last), then time, then name
        $employerKey = fn ($item) => ($item->company && $item->company !== '-' ? '0' : '1') . mb_strtolower((string) $item->company) . '#' . ($item->employer_id ?? 0);
        $groups = $items
            ->sortBy([
                fn ($a, $b) => strcmp(optional($a->appointment_date)->format('Y-m-d') ?? '', optional($b->appointment_date)->format('Y-m-d') ?? ''),
                fn ($a, $b) => strcmp($employerKey($a), $employerKey($b)),
                fn ($a, $b) => strcmp(optional($a->appointment_date)->format('H:i:s') ?? '', optional($b->appointment_date)->format('H:i:s') ?? ''),
                fn ($a, $b) => strcmp(mb_strtolower((string) ($a->name_en ?: $a->name_th)), mb_strtolower((string) ($b->name_en ?: $b->name_th))),
            ])
            ->groupBy(fn ($item) => optional($item->appointment_date)->format('Y-m-d'))
            ->map(fn ($dayItems, $date) => (object) [
                'date' => $date,
                'date_label' => Carbon::parse($date)->translatedFormat('j F Y'),
                'items' => $dayItems->values(),
                'employers' => $dayItems->groupBy($employerKey)->map(fn ($rows) => (object) [
                    'name' => $rows->first()->company ?: '-',
                    'employer_id' => $rows->first()->employer_id,
                    'items' => $rows->values(),
                ])->values(),
            ])
            ->values();

        $html = view('partials.appointment_reminder.search_results', [
            'groups' => $groups,
            'province' => $province,
            'search' => $search,
            'textMode' => $request->input('mode') === 'text',
            'count' => $items->count(),
        ])->render();

        return response()->json(['html' => $html, 'count' => $items->count(), 'province' => $province['name'] ?? null]);
    }

    /**
     * Mark one appointment done / not done from the combined calendar — the
     * same flag as each menu's own "Mark Completed" (registration / renewal:
     * employee_appointments.appointment_completed_at for that tab; Workflow:
     * production_items.appointment_completed_at). Same permission and the
     * same who-can-see-what rules as the list itself.
     */
    public function complete(Request $request)
    {
        abort_unless(auth()->user()->can('edit-employees'), 403);

        $data = $request->validate([
            'source' => 'required|in:registration,renewal,workflow',
            'done' => 'required|boolean',
            'employee_id' => 'nullable|required_unless:source,workflow|integer',
            'resolution_tab_id' => 'nullable|required_unless:source,workflow|integer',
            'item_id' => 'nullable|required_if:source,workflow|integer',
        ]);
        $stamp = $request->boolean('done') ? now() : null;

        if ($data['source'] === 'workflow') {
            $query = ProductionItem::query();
            if (!auth()->user()->can('manage-tickets')) {
                $query->visibleToUser();
            }
            $item = $query->findOrFail($data['item_id']);
            $item->update(['appointment_completed_at' => $stamp]);

            return response()->json(['success' => true, 'completed_at' => $item->appointment_completed_at]);
        }

        // the employee must be one this user can see (employer accounts: their own)
        $employees = Employee::query();
        if (auth()->user()->can('manage-tickets')) {
            $employees->withoutGlobalScope('employerTenancy');
        }
        $employee = $employees->findOrFail($data['employee_id']);
        $tab = \App\Models\ResolutionTab::where('type', $data['source'])->findOrFail($data['resolution_tab_id']);

        $appointment = \App\Models\EmployeeAppointment::where('employee_id', $employee->id)
            ->where('resolution_tab_id', $tab->id)
            ->firstOrFail();
        $appointment->appointment_completed_at = $stamp;
        $appointment->save();

        return response()->json(['success' => true, 'completed_at' => $appointment->appointment_completed_at]);
    }

    /**
     * The edit-employee popup (same as the menus use), for pages that don't
     * already have it — fetched only when someone presses "Edit" in the
     * combined calendar, so no page gets heavier.
     */
    public function editKit()
    {
        abort_unless(auth()->user()->can('edit-employees'), 403);

        return response()->view('partials.appointment_reminder.edit_kit');
    }
}
