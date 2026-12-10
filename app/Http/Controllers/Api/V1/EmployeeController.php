<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Employees for the mobile app — read only (view and search).
 *
 * Same rules as the website (EmployeeController): permission
 * view-employees, the Employee model's own employer/caretaker scope, and
 * EmployeePolicy::view for files. Search covers the same fields as the
 * website's employee list.
 */
class EmployeeController extends Controller
{
    /** Same list as EmployeeController::serveDocument()'s whitelist. */
    public const DOCUMENTS = [
        'employee_doc_1' => 'Passport (Doc)', 'employee_doc_2' => 'Visa', 'employee_doc_3' => 'Work Permit',
        'employee_doc_4' => 'Pink Card', 'employee_doc_5' => 'House Registration (Tor.Ror.38)',
        'employee_doc_6' => '90-Day Report', 'employee_doc_7' => 'Accommodation Notification',
        'employee_doc_8' => 'Home Country Documents',
        'employee_doc_9' => 'Other Document 1', 'employee_doc_10' => 'Other Document 2', 'employee_doc_11' => 'Other Document 3',
        'employee_doc_12' => 'Other Document 4', 'employee_doc_13' => 'Other Document 5', 'employee_doc_14' => 'Other Document 6',
        'employee_doc_15' => 'Other Document 7', 'employee_doc_16' => 'Other Document 8', 'employee_doc_17' => 'Other Document 9',
        'employee_doc_18' => 'Other Document 10',
        'medical_certificate_path' => 'View Medical Certificate',
        'insurance_document_path' => 'Insurance', 'insurance_document_path_private' => 'Insurance Company',
        'passport_file_path' => 'Passport (Doc)', 'visa_file_path' => 'Visa',
        'work_permit_file_path' => 'Work Permit', 'pink_card_file_path' => 'Pink Card',
    ];

    public function __construct()
    {
        // document() is reached through a signed link with no login (the
        // phone's viewer opens it) — show() already checked the permission.
        $this->middleware('permission:view-employees')->except('document');
    }

    public function index(Request $request): JsonResponse
    {
        $query = Employee::query()->with('employer');
        $search = trim((string) $request->input('search'));

        // Same default as the website list: hide terminated / cancelled
        // unless the user is searching for someone specific.
        if ($search === '') {
            $query->whereNull('terminated_at')
                ->where(fn ($q) => $q->whereNotIn('status', ['registration_cancelled'])->orWhereNull('status'));
        } elseif (preg_match('/^ID:\s*(\d+)$/i', $search, $m)) {
            $query->where('id', (int) $m[1]);
        } else {
            $term = '%'.$search.'%';
            $query->where(function ($q) use ($term) {
                $q->where('employeeNameTh', 'like', $term)
                    ->orWhere('employeeNameEn', 'like', $term)
                    ->orWhere('name_suffix', 'like', $term)
                    ->orWhere('employeePassport', 'like', $term)
                    ->orWhere('pinkCardNo', 'like', $term)
                    ->orWhere('employeeWorkPermit', 'like', $term)
                    ->orWhere('employee_id_number', 'like', $term)
                    ->orWhere('name_list_number', 'like', $term)
                    ->orWhere('request_number', 'like', $term)
                    ->orWhere('employer_employee_id', 'like', $term)
                    ->orWhereHas('employer', fn ($e) => $e->where('employerNameTh', 'like', $term)
                        ->orWhere('employerNameEn', 'like', $term)
                        ->orWhere('name_suffix', 'like', $term));
            });
        }

        if ($request->filled('employer_id')) {
            $query->where('employer_id', (int) $request->input('employer_id'));
        }

        $page = $query->latest()->paginate(min(max((int) $request->input('per_page', 25), 1), 50));

        return response()->json([
            'data' => collect($page->items())->map(fn (Employee $e) => self::summary($e))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Employee $employee): JsonResponse
    {
        // Route model binding already applied the employer/caretaker scope;
        // the policy is the same check the website uses for files.
        $this->authorize('view', $employee);
        $employee->loadMissing('employer');

        $d = fn ($value) => $value ? Carbon::parse($value)->format('d/m/Y') : null;
        $row = fn (string $label, $value, $expiry = null) => array_filter([
            'label' => __($label),
            'value' => ($value === null || $value === '' || $value === 'N/A') ? null : (string) $value,
            'expiry' => $expiry ? $this->expiry($expiry) : null,
        ], fn ($v) => $v !== null);

        $sec = fn (string $title, array $rows) => ['title' => $title, 'rows' => $rows];
        $wpGroup = $employee->workPermitMOUGroup === 'อื่นๆ' ? $employee->workPermitMOUGroupOther : $employee->workPermitMOUGroup;

        // Same three tabs (and the same fields in each) as the website's
        // employee record (employees/partials/_edit_form.blade.php).
        $tabs = [
            ['key' => 'personal', 'title' => __('Personal Information'), 'sections' => [
                $sec(__('Personal Information'), [
                    $row('Employer (Affiliation)', $employee->employer?->employerNameTh),
                    $row('Name (English)', trim($employee->employeeTitleEn.' '.$employee->employeeNameEn)),
                    $row('Name Suffix (EN)', $employee->name_suffix),
                    $row('Name (Thai)', trim($employee->employeeTitleTh.' '.$employee->employeeNameTh)),
                    $row('Date of Birth (Full)', $d($employee->employeeDob)),
                    $row('Age', $employee->age),
                    $row('Gender', $employee->gender),
                    $row('Nationality', $employee->employeeNationality ? \App\Helpers\NationalityList::label($employee->employeeNationality) : null),
                    $row('Height', $employee->height ? $employee->height.' cm' : null),
                    $row('Weight', $employee->weight ? $employee->weight.' kg' : null),
                    $row('Father Name', $employee->father_name),
                    $row('Mother Name', $employee->mother_name),
                    $row('Phone Number', $employee->employeePhone),
                    $row('Outsource System Code', $employee->outsource_code),
                ]),
            ]],
            ['key' => 'passport', 'title' => __('Passport, Visa & Work Permit'), 'sections' => [
                $sec(__('Passport'), [
                    $row('Passport No. (Preview)', $employee->employeePassport),
                    $row('Passport Type (Preview)', $employee->passportType ?: $employee->passport_type_cambodia),
                    $row('Passport Issue Place', $employee->passport_issue_place),
                    $row('Passport Issued On', $d($employee->passport_issue_date)),
                    $row('Passport Expiry (Preview)', $d($employee->passportExpiryDate), $employee->passportExpiryDate),
                ]),
                $sec(__('Visa'), [
                    $row('Visa Type', $employee->visaType),
                    $row('Visa Issue Place', $employee->visa_issue_place),
                    $row('Visa Endorsement Date (Stamped)', $d($employee->visaEndorsementDate)),
                    $row('Visa Endorsement Number', $employee->visaEndorsementNo),
                    $row('Visa Expiry Date', $d($employee->visaExpiryDate), $employee->visaExpiryDate),
                ]),
                $sec(__('Work Permit'), [
                    $row('Work Permit', $employee->employeeWorkPermit),
                    $row('Work Permit Type', $employee->workPermitType),
                    $row('Work Permit Type (Resolution Group)', $wpGroup),
                    $row('Work Permit Issue Date', $d($employee->workPermitIssueDate)),
                    $row('Work Permit Expiry Date', $d($employee->workPermitExpiryDate), $employee->workPermitExpiryDate),
                    $row('Job Title', $employee->job_title),
                    $row('Job Description', $employee->job_description),
                ]),
                $sec(__('Official Documents'), [
                    $row('90-Day Report', $d($employee->ninetyDayReportDate), $employee->ninetyDayReportDate),
                    $row('Pink Card ID', $employee->pinkCardNo),
                    $row('ID Number', $employee->employee_id_number),
                    $row('RA Number (from Outsource System)', $employee->name_list_number),
                ]),
            ]],
            ['key' => 'employment', 'title' => __('Employment & Insurance'), 'sections' => [
                $sec(__('Employment'), [
                    $row('Department', $employee->department),
                    $row('Start Date (Employment)', $d($employee->startDate)),
                    $row('Work Age', $employee->work_age),
                    $row('Worker Code (Company)', $employee->employer_employee_id),
                    $row('Worker Reference Number', $employee->employee_reference_id),
                    $row('Request Number', $employee->request_number),
                    $row('Tax ID Number', $employee->tax_id_number),
                    $row('Bank Name', $employee->bank_name),
                    $row('Bank Account Number', $employee->bank_account_number),
                ]),
                $sec(__('Insurance'), [
                    $row('Insurance Type', $employee->insurance_type),
                    $row('Social Security Number', $employee->social_security_number),
                    $row('Card Issue Date', $d($employee->sso_issue_date)),
                    $row('Expiry Date (Full Label)', $d($employee->sso_expiry_date), $employee->sso_expiry_date),
                    $row('Hospital Benefit', $employee->insurance_detail),
                    $row('Insurance Company', $employee->insurance_detail_private),
                    $row('Hospital Name (Medical Exam)', $employee->medical_hospital_name),
                ]),
            ]],
        ];

        // Drop empty rows/sections so the phone screen stays short.
        $tabs = array_map(function ($tab) {
            $tab['sections'] = collect($tab['sections'])
                ->map(fn ($s) => ['title' => $s['title'], 'rows' => array_values(array_filter($s['rows'], fn ($r) => isset($r['value'])))])
                ->filter(fn ($s) => count($s['rows']) > 0)
                ->values()->all();

            return $tab;
        }, $tabs);
        // Older app versions read one flat list of sections.
        $sections = collect($tabs)->flatMap(fn ($t) => $t['sections'])->values();

        return response()->json([
            'employee' => self::summary($employee),
            'header' => $this->header($employee),
            'tabs' => $tabs,
            'sections' => $sections,
            'documents' => $this->documents($employee),
            // Same permission as the website's Edit button.
            'can_edit' => (bool) request()->user()?->can('edit-employees'),
        ]);
    }

    /**
     * Opens one file. Reached only through the short-lived signed link that
     * show() hands out (after its permission checks) — so the phone's
     * browser / PDF viewer can open it without the login token.
     */
    public function document(Request $request, int $employee, string $field)
    {
        abort_unless(array_key_exists($field, self::DOCUMENTS), 404);

        // Signed by show() for this exact employee + field; the employer
        // scope does not apply here (no logged-in user on this request).
        $model = Employee::withoutGlobalScopes()->findOrFail($employee);
        $path = $model->{$field};
        abort_unless($path, 404);
        // Files saved by the website's edit form are on the 'public' disk
        // (EmployeeController::update()); older ones on 'private'.
        foreach (['private', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return Storage::disk($disk)->response($path);
            }
        }
        abort(404);
    }

    /** One row of an employee list (also used by the history / incomplete lists). */
    public static function summary(Employee $e): array
    {
        return [
            'id' => $e->id,
            'name' => trim(($e->employeeTitleEn ? $e->employeeTitleEn.' ' : '').($e->employeeNameEn ?: $e->employeeNameTh ?: 'ID:'.$e->id)),
            'name_th' => $e->employeeNameTh,
            'nationality' => $e->employeeNationality,
            'passport' => $e->employeePassport,
            'work_permit_expiry' => $e->workPermitExpiryDate ? Carbon::parse($e->workPermitExpiryDate)->toDateString() : null,
            'status' => $e->status,
            'terminated' => (bool) $e->terminated_at,
            'employer' => $e->employer ? ['id' => $e->employer->id, 'name' => $e->employer->employerNameTh] : null,
            'photo_url' => $e->employeePhoto ? asset('storage/'.$e->employeePhoto) : null,
        ];
    }

    private function documents(Employee $e): array
    {
        $docs = [];
        foreach (self::DOCUMENTS as $field => $label) {
            $path = $e->{$field};
            if (! $path) {
                continue;
            }
            $n = (int) str_replace('employee_doc_', '', $field);
            $desc = ($n >= 9 && $n <= 18) ? $e->{'other_doc_'.($n - 8).'_desc'} : null;
            $docs[] = [
                'field' => $field,
                'label' => ($n ? $n.'. ' : '').__($label).($desc ? ' — '.$desc : ''),
                'type' => str_ends_with(strtolower($path), '.pdf') ? 'pdf' : 'image',
                'url' => URL::temporarySignedRoute('api.v1.files.employee', now()->addMinutes(30), ['employee' => $e->id, 'field' => $field]),
            ];
        }

        return $docs;
    }

    /** The website's profile header: who + the four expiry badges (same colours / day limits). */
    private function header(Employee $e): array
    {
        $today = now()->startOfDay();
        $badges = [
            ['key' => 'passport', 'label' => __('Passport'), 'date' => $e->passportExpiryDate, 'soon' => 30],
            ['key' => 'visa', 'label' => __('Visa'), 'date' => $e->visaExpiryDate, 'soon' => 30],
            ['key' => 'work_permit', 'label' => 'Work Permit', 'date' => $e->workPermitExpiryDate, 'soon' => 30],
            ['key' => 'ninety_day', 'label' => __('90-Day Report'), 'date' => $e->ninetyDayReportDate, 'soon' => 15],
        ];

        return [
            'name_en' => trim(($e->employeeTitleEn ?? '').' '.($e->getRawOriginal('employeeNameEn') ?? '')),
            'name_th' => trim(($e->employeeTitleTh ?? '').' '.($e->employeeNameTh ?? '')) ?: null,
            'dob' => $e->employeeDob ? Carbon::parse($e->employeeDob)->format('d/m/Y') : null,
            'age' => $e->age,
            'badges' => array_map(function ($b) use ($today) {
                if (! $b['date']) {
                    return ['key' => $b['key'], 'label' => $b['label'], 'date' => null, 'days' => null, 'state' => 'none'];
                }
                $date = Carbon::parse($b['date'])->startOfDay();
                $days = (int) $today->diffInDays($date, false);

                return ['key' => $b['key'], 'label' => $b['label'], 'date' => $date->format('d/m/Y'), 'days' => $days,
                    'state' => $days < 0 ? 'expired' : ($days <= $b['soon'] ? 'soon' : 'ok')];
            }, $badges),
        ];
    }

    private function expiry($date): array
    {
        $days = (int) now()->startOfDay()->diffInDays(Carbon::parse($date)->startOfDay(), false);

        return ['days' => $days, 'state' => $days < 0 ? 'expired' : ($days <= 30 ? 'soon' : 'ok')];
    }
}
