<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\EmployeeController as WebEmployeeController;
use App\Models\Employee;
use App\Support\StaleFormGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Edit an employee's text / date details from the mobile app.
 *
 * Saving goes through the website's own EmployeeController::update()
 * (validation, activity log, StaleFormGuard for two people editing at once,
 * the "don't blank fields the form didn't send" guards) — the app only
 * sends the fields the user changed, like the website's quick edits do.
 *
 * Not editable here (still on the website): employer, files and photo,
 * nationality, insurance type, email / password.
 */
class EmployeeEditController extends Controller
{
    /**
     * tab => [title, [field => [label, type, options]]] — the same three tabs
     * and field order as the website's employee form
     * (employees/partials/_edit_form.blade.php). Files are the 4th tab
     * (upload()).
     */
    public const TABS = [
        'personal' => ['Personal Information', [
            'employeeTitleEn' => ['Prefix (EN)', 'select', ['Mr.', 'Miss', 'Mrs.']],
            'employeeNameEn' => ['Name (English)', 'text'],
            'name_suffix' => ['Name Suffix (EN)', 'text'],
            'employeeTitleTh' => ['Prefix (Thai)', 'select', ['นาย', 'นางสาว', 'นาง']],
            'employeeNameTh' => ['Name (Thai)', 'text'],
            'employeeDob' => ['Date of Birth (Full)', 'date'],
            'height' => ['Height', 'number'],
            'weight' => ['Weight', 'number'],
            'father_name' => ['Father Name', 'text'],
            'mother_name' => ['Mother Name', 'text'],
            'employeePhone' => ['Phone Number', 'phone'],
        ]],
        'passport' => ['Passport, Visa & Work Permit', [
            'employeePassport' => ['Passport No. (Preview)', 'text'],
            'passport_issue_place' => ['Passport Issue Place', 'text'],
            'passport_issue_date' => ['Passport Issued On', 'date'],
            'passportExpiryDate' => ['Passport Expiry (Preview)', 'date'],
            'visaType' => ['Visa Type', 'text'],
            'visa_issue_place' => ['Visa Issue Place', 'text'],
            'visaEndorsementDate' => ['Visa Endorsement Date (Stamped)', 'date'],
            'visaEndorsementNo' => ['Visa Endorsement Number', 'text'],
            'visaExpiryDate' => ['Visa Expiry Date', 'date'],
            'employeeWorkPermit' => ['Work Permit', 'text'],
            'workPermitIssueDate' => ['Work Permit Issue Date', 'date'],
            'workPermitExpiryDate' => ['Work Permit Expiry Date', 'date'],
            'job_title' => ['Job Title', 'text'],
            'job_description' => ['Job Description', 'textarea'],
            'ninetyDayReportDate' => ['90-Day Report', 'date'],
            'pinkCardNo' => ['Pink Card ID', 'text'],
            'employee_id_number' => ['ID Number', 'text'],
            'name_list_number' => ['RA Number (from Outsource System)', 'text'],
        ]],
        'employment' => ['Employment & Insurance', [
            'department' => ['Department', 'text'],
            'startDate' => ['Start Date (Employment)', 'date'],
            'employer_employee_id' => ['Worker Code (Company)', 'text'],
            'employee_reference_id' => ['Worker Reference Number', 'text'],
            'request_number' => ['Request Number', 'text'],
            'tax_id_number' => ['Tax ID Number', 'text'],
            'bank_name' => ['Bank Name', 'text'],
            'bank_account_number' => ['Bank Account Number', 'text'],
            'social_security_number' => ['Social Security Number', 'text'],
            'medical_hospital_name' => ['Hospital Name (Medical Exam)', 'text'],
        ]],
    ];

    public function __construct()
    {
        $this->middleware('permission:edit-employees');
    }

    /** The form: current values + when it was opened (sent back on save). */
    public function edit(Employee $employee): JsonResponse
    {
        $sections = [];
        foreach (self::TABS as $tab => [$title, $fields]) {
            $rows = [];
            foreach ($fields as $key => $def) {
                $rows[] = array_filter([
                    'key' => $key,
                    'label' => __($def[0]),
                    'type' => $def[1],
                    'options' => $def[2] ?? null,
                    'required' => $key === 'employeeNameEn' ?: null,
                    'value' => $this->value($employee, $key, $def[1]),
                ], fn ($v) => $v !== null) + ['value' => null];
            }
            $sections[] = ['key' => $tab, 'title' => __($title), 'fields' => $rows];
        }

        return response()->json([
            'employee' => EmployeeController::summary($employee->loadMissing('employer')),
            'sections' => $sections,
            'loaded_at' => now()->timestamp,
            'documents' => $this->slots($employee),
        ]);
    }

    /**
     * Attach (or replace) one file — the photo or document slot 1–18 — through
     * the website's update(). A replaced file is kept in the archive by the
     * website's code (AttachmentArchive), same as replacing it on the website.
     */
    public function upload(Request $request, Employee $employee): JsonResponse
    {
        $fields = array_column($this->slots($employee), 'field');
        $validated = $request->validate([
            'field' => ['required', 'string', \Illuminate\Validation\Rule::in($fields)],
            // Photos from the phone camera; the website's own rules still apply on top (photo ≤ 2 MB).
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);
        $field = $validated['field'];

        $payload = [
            'employer_id' => $employee->employer_id,
            'employeeNameEn' => $employee->employeeNameEn,
        ];
        // Name of an "other document" slot (9–18), like the box under it on the website.
        $n = (int) str_replace('employee_doc_', '', $field);
        if ($n >= 9 && $request->filled('description')) {
            $payload['other_doc_'.($n - 8).'_desc'] = trim($validated['description']);
        }

        $sub = Request::create('/employees/'.$employee->id, 'PUT', $payload, [], [$field => $request->file('file')]);
        $sub->headers->set('X-Requested-With', 'XMLHttpRequest');
        $sub->headers->set('Accept', 'application/json');
        $sub->setUserResolver(fn () => $request->user());
        app(WebEmployeeController::class)->update($sub, $employee);

        return response()->json([
            'success' => true,
            'documents' => $this->slots($employee->fresh()),
        ]);
    }

    /** The photo + the 18 document slots, named like the website's edit form. */
    private function slots(Employee $e): array
    {
        $names = [
            1 => 'Passport (Doc)', 2 => 'Visa', 3 => 'Work Permit Receipt', 4 => 'Pink Card',
            5 => 'House Registration (Tor.Ror.38)', 6 => '90-Day Report', 7 => 'Accommodation Notification', 8 => 'Home Country Documents',
        ];
        $slots = [['field' => 'employeePhoto', 'label' => __('Photo'), 'attached' => (bool) $e->employeePhoto, 'image_only' => true]];
        for ($i = 1; $i <= 18; $i++) {
            $field = 'employee_doc_'.$i;
            $slot = [
                'field' => $field,
                'label' => $i.'. '.($i <= 8 ? __($names[$i]) : \App\Support\OtherDocumentNames::employee($i - 8)),
                'attached' => (bool) $e->{$field},
                'image_only' => false,
            ];
            if ($i >= 9) {
                $slot['description'] = $e->{'other_doc_'.($i - 8).'_desc'};
            }
            $slots[] = $slot;
        }

        return $slots;
    }

    /** Save the changed fields through the website's update(). */
    public function update(Request $request, Employee $employee): JsonResponse
    {
        $allowed = collect(self::TABS)->flatMap(fn ($t) => array_keys($t[1]))->all();
        $changes = $request->input('fields');
        if (! is_array($changes) || $changes === []) {
            throw ValidationException::withMessages(['fields' => __('validation.required', ['attribute' => 'fields'])]);
        }
        $unknown = array_diff(array_keys($changes), $allowed);
        if ($unknown) {
            throw ValidationException::withMessages(['fields' => 'Not editable here: '.implode(', ', $unknown)]);
        }

        // The website's update() requires these two on every save; send the
        // current values when the user did not change them.
        $payload = $changes + [
            'employer_id' => $employee->employer_id,
            'employeeNameEn' => $employee->employeeNameEn,
            StaleFormGuard::INPUT => $request->input('loaded_at'),
        ];
        $payload = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $payload);
        $payload = array_map(fn ($v) => $v === '' ? null : $v, $payload);

        $sub = Request::create('/employees/'.$employee->id, 'PUT', $payload);
        $sub->headers->set('X-Requested-With', 'XMLHttpRequest');
        $sub->headers->set('Accept', 'application/json');
        $sub->setUserResolver(fn () => $request->user());

        $response = app(WebEmployeeController::class)->update($sub, $employee);
        $body = $response instanceof JsonResponse ? $response->getData(true) : [];

        return response()->json([
            'success' => true,
            'kept_notice' => $body['kept_notice'] ?? null,
            'employee' => EmployeeController::summary($employee->fresh('employer')),
        ]);
    }

    private function value(Employee $e, string $key, string $type): ?string
    {
        $v = $e->getRawOriginal($key);
        if ($v === null || $v === '') {
            return null;
        }

        return $type === 'date' ? Carbon::parse($v)->toDateString() : (string) $v;
    }
}
