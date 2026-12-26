<?php

namespace App\Http\Controllers;

use App\Helpers\ActivityLogHelper;
use App\Models\Employer;
use App\Models\JobOwner;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use App\Models\Employee;
use App\Services\SignatureGeneratorService; // Import Service
use Illuminate\Support\Facades\Hash;
use App\Traits\AddressFilterTrait;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class EmployerController extends Controller
{
    use AddressFilterTrait;
    use \App\Traits\RemembersPerPage;

    /**
     * Apply permission middleware to the controller.
     */
    public function __construct()
    {
        $this->middleware('permission:view-employers', ['only' => ['index', 'show']]);
        $this->middleware('permission:create-employers', ['only' => ['create', 'store']]);
        $this->middleware('permission:edit-employers', ['only' => ['edit', 'update']]);
        $this->middleware('permission:delete-employers', ['only' => ['destroy']]);
    }

    public function index(Request $request)
    {
        $query = Employer::with(['jobOwner', 'caretakers', 'addresses'])->latest();

        // Picked job owner from the search suggestions → every employer under them.
        if ($request->filled('job_owner_pick_id')) {
            $query->where('job_owner_id', (int) $request->input('job_owner_pick_id'));
        } elseif ($request->filled('search')) {
            $rawSearch = trim($request->input('search'));

            // Support ID:123 format for direct employer ID lookup
            if (preg_match('/^ID:\s*(\d+)$/i', $rawSearch, $matches)) {
                $query->where('id', (int) $matches[1]);
            } else {
                $searchTerm = '%' . $rawSearch . '%';

                $query->where(function($q) use ($searchTerm) {
                    $q->where('employerNameTh', 'like', $searchTerm)
                      ->orWhere('employerNameEn', 'like', $searchTerm)
                      ->orWhere('name_suffix', 'like', $searchTerm)
                      ->orWhere('businessType', 'like', $searchTerm)
                      ->orWhere('employerId', 'like', $searchTerm)
                      ->orWhere('employerTaxId', 'like', $searchTerm)
                      ->orWhereHas('jobOwner', function($subQ) use ($searchTerm) {
                          $subQ->where('name', 'like', $searchTerm);
                      })
                      ->orWhereHas('caretakers', function($subQ) use ($searchTerm) {
                          $subQ->where('name', 'like', $searchTerm);
                      })
                      ->orWhere(function($subQ) use ($searchTerm) {
                          $subQ->filterByAddress($searchTerm);
                      });
                });
            }
        }

        // Address options (before address filtering)
        $addressOptions = $this->getAddressOptions($query);

        // Apply address filters
        $query = $this->applyAddressFilters($query, $request);

        $perPage = $request->input('per_page', 10);
        $employers = $query->paginate($perPage)->withQueryString();

        return view('employers.index', compact('employers', 'addressOptions'));
    }

    /**
     * Live-search preview for the index() search box — same core name/ID
     * fields index() matches on, independent lightweight query.
     */
    public function previewSearch(Request $request)
    {
        $q = trim($request->input('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $like = "%{$q}%";

        $employers = Employer::where(function ($eq) use ($like) {
                $eq->where('employerNameTh', 'like', $like)
                   ->orWhere('employerNameEn', 'like', $like)
                   ->orWhere('name_suffix', 'like', $like)
                   ->orWhere('businessType', 'like', $like)
                   ->orWhere('employerId', 'like', $like)
                   ->orWhere('employerTaxId', 'like', $like)
                   // same as index(): job owner / caretaker names find the employer too
                   ->orWhereHas('jobOwner', fn ($o) => $o->where('name', 'like', $like))
                   ->orWhereHas('caretakers', fn ($c) => $c->where('name', 'like', $like));
            })
            ->limit(10)
            ->get(['id', 'employerNameTh', 'employerNameEn']);

        $results = [];
        foreach ($employers as $er) {
            $results[] = [
                'id' => $er->id,
                'label' => $er->display_name ?: '-',
                'sub_label' => ($er->employerNameEn && $er->employerNameEn !== $er->employerNameTh) ? $er->employerNameEn : '',
                'group' => __('นายจ้าง'),
            ];
        }

        // Job owners as their own rows — picking one lists every employer under them.
        array_push($results, ...\App\Services\TwoStageSearch::jobOwnerSuggestions($q, 3));

        return response()->json($results);
    }

    public function create()
    {
        $jobOwners = JobOwner::orderBy('name')->get();
        $staffUsers = User::role(['admin', 'staff', 'caretaker'])->orderBy('name')->get();

        return view('employers.create', compact('jobOwners', 'staffUsers'));
    }

    public function store(Request $request)
    {
        // Validation with new fields
        $validated = $request->validate([
            'employerNameTh' => 'required|string|max:255',
            'employerNameEn' => 'nullable|string|max:255',
            'name_suffix' => 'nullable|string|max:255',
            'employerTaxId' => 'nullable|string|max:255',
            'employerEmail' => 'nullable|string|max:255|unique:employers,employerEmail',
            'employerPassword' => 'nullable|string|max:255',
            'employerPhone' => 'nullable|string|max:255',
            'outsource_re_code' => 'nullable|string|max:255',
            'outsource_password' => 'nullable|string|max:255',
            'socialSecurityHospital' => 'nullable|string|max:255',
            'businessType' => 'required|string|max:255',
            'signerNameTh' => 'nullable|string|max:255',
            'signerNameEn' => 'nullable|string|max:255',
            'signer_2_name_th' => 'nullable|string|max:255',
            'signer_2_name_en' => 'nullable|string|max:255',
            'businessTypeEn' => 'nullable|string|max:255',
            'regCapital' => 'nullable|numeric',
            'regDate' => 'nullable|date',
            'minimum_wage' => 'nullable|numeric',
            'employer_doc_company' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employer_doc_company_expiry' => 'nullable|date',
            'employer_doc_lease' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employer_doc_construction' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employer_doc_other_1' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employer_doc_other_1_desc' => 'nullable|string|max:255',
            'employer_doc_other_2' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employer_doc_other_2_desc' => 'nullable|string|max:255',
            'employer_doc_other_3' => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employer_doc_other_3_desc' => 'nullable|string|max:255',
            'job_owner_id' => 'required|exists:job_owners,id',
            'assigned_staff_ids' => 'nullable|array',
            'assigned_staff_ids.*' => 'exists:users,id',
            // Signatures & Stamp
            'signature_1_file' => 'nullable|image|max:2048',
            'signature_2_file' => 'nullable|image|max:2048',
            'employer_stamp_file' => 'nullable|image|max:2048',
        ]);

        // Generate ID
        do {
            $randomId = 'EMP-' . str_pad(mt_rand(1, 99999), 5, '0', STR_PAD_LEFT);
        } while (Employer::where('employerId', $randomId)->exists());

        $validated['employerId'] = $randomId;

        // Handle docs
        $docFields = ['employer_doc_company', 'employer_doc_lease', 'employer_doc_construction', 'employer_doc_other_1', 'employer_doc_other_2', 'employer_doc_other_3'];
        foreach ($docFields as $field) {
            if ($request->hasFile($field)) {
                $validated[$field] = $request->file($field)->store('employer_documents', 'public');
            }
        }

        // Handle Signatures Uploads
        if ($request->hasFile('signature_1_file')) {
            $validated['signature_1_path'] = $request->file('signature_1_file')->store('signatures/employers', 'public');
        }
        if ($request->hasFile('signature_2_file')) {
            $validated['signature_2_path'] = $request->file('signature_2_file')->store('signatures/employers', 'public');
        }
        if ($request->hasFile('employer_stamp_file')) {
            $validated['employer_stamp_path'] = $request->file('employer_stamp_file')->store('signatures/employers', 'public');
        }

        // Remove file inputs from array before create
        unset($validated['signature_1_file']);
        unset($validated['signature_2_file']);
        unset($validated['employer_stamp_file']);

        // Apply SuperAdmin defaults for Employer Other Document Descriptions if not provided
        $defaults = \App\Models\SuperAdminSetting::where('key', 'like', 'employer_other_%_desc')->pluck('value', 'key');
        for ($i = 1; $i <= 3; $i++) {
            $descField = "employer_doc_other_{$i}_desc";
            $settingKey = "employer_other_{$i}_desc";
            if (!isset($validated[$descField]) || trim($validated[$descField]) === '') {
                if (isset($defaults[$settingKey])) {
                    $validated[$descField] = $defaults[$settingKey];
                }
            }
        }

        $staffIds = $validated['assigned_staff_ids'] ?? [];
        unset($validated['assigned_staff_ids']);

        $employer = Employer::create($validated);
        $employer->caretakers()->sync($staffIds);

        return redirect()->route('employers.index')->with('success', 'Employer created successfully.');
    }

    public function edit(Request $request, Employer $employer)
    {
        $employer->load('caretakers');
        $jobOwners = JobOwner::orderBy('name')->get();
        $staffUsers = User::role(['admin', 'staff', 'caretaker'])->orderBy('name')->get();

        $employeeQuery = $employer->employees()
            ->whereNull('terminated_at')
            ->where(function($q) {
                $q->whereNotIn('status', ['registration_cancelled'])
                  ->orWhereNull('status');
            })
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc');

        // Filter Logic
        if ($request->filled('search')) {
            $searchTerm = '%' . $request->input('search') . '%';
            $employeeQuery->where(function ($q) use ($searchTerm) {
                $q->where('employeeNameTh', 'like', $searchTerm)
                  ->orWhere('employeeNameEn', 'like', $searchTerm)
                  ->orWhere('name_suffix', 'like', $searchTerm)
                  ->orWhere('employeePassport', 'like', $searchTerm)
                  ->orWhere('employeeWorkPermit', 'like', $searchTerm)
                  ->orWhere('employee_id_number', 'like', $searchTerm)
                  ->orWhere('name_list_number', 'like', $searchTerm)
                  ->orWhere('request_number', 'like', $searchTerm)
                  ->orWhere('employer_employee_id', 'like', $searchTerm)
                  ->orWhere('pinkCardNo', 'like', $searchTerm);
            });
        }

        if ($request->filled('nationality')) {
            $employeeQuery->where('employeeNationality', $request->input('nationality'));
        }

        if ($request->filled('mou_group')) {
            $employeeQuery->where('workPermitMOUGroup', $request->input('mou_group'));
        }

        if ($request->filled('insurance_type')) {
            $insuranceType = $request->input('insurance_type');
            if ($insuranceType === 'none') {
                $employeeQuery->where(function ($q) {
                    $q->whereNull('insurance_type')->orWhere('insurance_type', '=', '');
                });
            } else {
                $employeeQuery->where('insurance_type', $insuranceType);
            }
        }

        if ($request->filled('pink_card')) {
            if ($request->input('pink_card') === 'yes') {
                $employeeQuery->where(function ($q) {
                    $q->whereNotNull('pinkCardNo')->where('pinkCardNo', '!=', '');
                });
            } elseif ($request->input('pink_card') === 'no') {
                $employeeQuery->where(function ($q) {
                    $q->whereNull('pinkCardNo')->orWhere('pinkCardNo', '=', '');
                });
            }
        }

        if ($request->filled('passport_status')) {
            if ($request->input('passport_status') === 'has_passport') {
                $employeeQuery->where(function ($q) {
                    $q->whereNotNull('employeePassport')->where('employeePassport', '!=', '');
                });
            } elseif ($request->input('passport_status') === 'no_passport') {
                $employeeQuery->where(function ($q) {
                    $q->whereNull('employeePassport')->orWhere('employeePassport', '=', '');
                });
            }
        }

        if ($request->filled('visa_status')) {
            if ($request->input('visa_status') === 'has_visa') {
                $employeeQuery->where(function ($q) {
                    $q->whereNotNull('visaExpiryDate')->where('visaExpiryDate', '!=', '');
                });
            } elseif ($request->input('visa_status') === 'no_visa') {
                $employeeQuery->where(function ($q) {
                    $q->whereNull('visaExpiryDate')->orWhere('visaExpiryDate', '=', '');
                });
            }
        }

        if ($request->filled('work_permit_expiry_date')) {
            // Work permit OR visa expiring on that date.
            $employeeQuery->where(function ($q) use ($request) {
                $q->whereDate('workPermitExpiryDate', $request->input('work_permit_expiry_date'))
                  ->orWhereDate('visaExpiryDate', $request->input('work_permit_expiry_date'));
            });
        }

        if ($request->filled('passport_type_myanmar')) {
            $employeeQuery->where('passportType', $request->input('passport_type_myanmar'));
        }

        if ($request->filled('passport_type_cambodia')) {
            $employeeQuery->where('passport_type_cambodia', $request->input('passport_type_cambodia'));
        }

        // Employees tab: 25 / 50 / 100 per page, last pick remembered for this browser
        // (RemembersPerPage). EmployeeController@locate reads the same setting to find an employee's page.
        $perPageOptions = [25, 50, 100];
        $currentPerPage = $this->rememberedPerPage($request, 'employer_employees', $perPageOptions, 100);
        $employees = $employeeQuery->paginate($currentPerPage)->withQueryString();
        Employee::preloadForCards($employees); // work-status badges + last-edited label for the whole page at once
        $currentView = $request->input('view', 'card');
        $terminatedEmployees = $employer->employees()->whereNotNull('terminated_at')->get();

        return view('employers.edit', compact(
            'employer',
            'jobOwners',
            'staffUsers',
            'employees',
            'terminatedEmployees',
            'perPageOptions',
            'currentView',
            'currentPerPage'
        ));
    }

    public function update(Request $request, Employer $employer)
    {
        $validated = $request->validate($this->getEmployerUpdateRules($employer));

        // Employer role ห้ามแก้ลายเซ็นและตราประทับ — ตัด field ที่ส่งมาออกก่อนประมวลผล
        if (auth()->user()->hasRole('employer')) {
            $this->stripSignatureFields($validated);
        }

        $this->applyEmployerDocs($employer, $request, $validated);

        // Signer 1: รองรับทั้ง 4 modes (keep/generate/upload/draw)
        $this->applySignatureField($employer, $request, $validated,
            $request->input('signature_1_action', 'keep'),
            'signature_1_file', 'signature_1_base64', 'signature_1_path', 'sig1',
            'EMPR-' . $employer->id . '-1-' . time()
        );

        // Signer 2: รองรับเหมือนกัน
        $this->applySignatureField($employer, $request, $validated,
            $request->input('signature_2_action', 'keep'),
            'signature_2_file', 'signature_2_base64', 'signature_2_path', 'sig2',
            'EMPR-' . $employer->id . '-2-' . time()
        );

        // Stamp: ไม่รองรับ generate (ส่ง null seed) + employer role ห้ามแก้
        if (!auth()->user()->hasRole('employer')) {
            $this->applySignatureField($employer, $request, $validated,
                $request->input('employer_stamp_action', 'keep'),
                'employer_stamp_file', 'employer_stamp_base64', 'employer_stamp_path', 'stamp',
                null
            );
        }

        $this->cleanupSignatureMetaFields($validated);

        $staffIds = $validated['assigned_staff_ids'] ?? [];
        unset($validated['assigned_staff_ids']);

        // Someone else saved this employer after the form was opened → keep
        // their newer values for the fields this form only re-sent.
        $keptFields = \App\Support\StaleFormGuard::protect($employer, $validated, $request->input(\App\Support\StaleFormGuard::INPUT));

        $employer->update($validated);
        $employer->caretakers()->sync($staffIds);
        if ($keptFields) {
            session()->flash('warning', __('Someone else changed this employer while the form was open — their newer value was kept for: :fields', ['fields' => \App\Support\StaleFormGuard::labels($employer, $keptFields)]));
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Employer updated successfully.'
            ]);
        }

        return redirect()->route('employers.index')->with('success', 'Employer updated successfully.');
    }

    /**
     * Soft duplicate check for employerTaxId — names may legitimately
     * repeat (branches of the same company), so this only checks the tax
     * ID / juristic-person number. Used by resources/js/duplicate-check.js
     * to warn (not block) before save; the warning points the user at the
     * existing `name_suffix` field if the duplication is intentional
     * (e.g. "สาขา 2"). Bypasses employerTenancy so the check sees across
     * every employer, not just ones the current user can normally list.
     */
    public function checkDuplicate(Request $request)
    {
        $value = trim((string) $request->input('employerTaxId', ''));
        $excludeId = $request->input('exclude_id');
        $duplicates = [];

        if ($value !== '') {
            $match = Employer::withoutGlobalScope('employerTenancy')
                ->where('employerTaxId', $value)
                ->when($excludeId, fn ($q) => $q->where('id', '!=', $excludeId))
                ->first();

            if ($match && ! \App\Support\TenantGuard::employerVisible($match->id)) {
                // another customer (customer / caretaker accounts): only that the number is taken (2026-12-01)
                $duplicates[] = ['field' => 'employerTaxId', 'label' => 'เลขประจำตัวนายจ้าง', 'value' => $value, 'blocking' => false,
                    'record' => ['id' => null, 'name' => __('(another customer)'), 'business_type' => '-', 'edit_url' => null]];
            } elseif ($match) {
                $duplicates[] = [
                    'field' => 'employerTaxId',
                    'label' => 'เลขประจำตัวนายจ้าง',
                    'value' => $value,
                    'blocking' => false,
                    'record' => [
                        'id' => $match->id,
                        'name' => $match->employerNameTh,
                        'business_type' => $match->businessType ?: '-',
                        'edit_url' => route('employers.edit', $match->id),
                    ],
                ];
            }
        }

        return response()->json(['duplicates' => $duplicates]);
    }

    public function destroy(Employer $employer)
    {
        // Moving to the trash keeps the files: the employer can be restored
        // from the trash, and its documents must come back with it (they used
        // to be deleted here, so a restored employer had lost its files).
        $employer->delete();
        return redirect()->route('employers.index')->with('success', 'Employer deleted successfully.');
    }

    public function filterHistory(Request $request, Employer $employer)
    {
        $query = $employer->employees()->whereNotNull('terminated_at');

        if ($request->filled('search')) {
            $searchTerm = '%' . $request->input('search') . '%';
            $query->where(function ($q) use ($searchTerm) {
                $q->where('employeeNameTh', 'like', $searchTerm)
                  ->orWhere('employeeNameEn', 'like', $searchTerm)
                  ->orWhere('name_suffix', 'like', $searchTerm)
                  ->orWhere('employeePassport', 'like', $searchTerm)
                  ->orWhere('employeeWorkPermit', 'like', $searchTerm)
                  ->orWhere('employee_id_number', 'like', $searchTerm)
                  ->orWhere('name_list_number', 'like', $searchTerm)
                  ->orWhere('request_number', 'like', $searchTerm)
                  ->orWhere('employer_employee_id', 'like', $searchTerm)
                  ->orWhere('pinkCardNo', 'like', $searchTerm);
            });
        }

        $terminatedEmployees = $query->paginate(10)->withQueryString();

        $terminatedEmployees->getCollection()->transform(function ($employee) {
            $employee->can_restore = auth()->user()->can('restore-employees');
            $employee->can_force_delete = auth()->user()->can('force-delete-employees');
            $employee->photo_url = $employee->employeePhoto ? asset('storage/' . $employee->employeePhoto) : asset('images/default-avatar.png');
            $employee->days_since_termination = floor($employee->terminated_at ? \Carbon\Carbon::parse($employee->terminated_at)->diffInDays(\Carbon\Carbon::now()) : 0);
            return $employee;
        });

        return response()->json($terminatedEmployees);
    }

    public function exportHistory(Request $request, Employer $employer)
    {
        $request->merge(['history' => true]);
        return $this->exportEmployees($request, $employer);
    }

    public function exportEmployees(Request $request, Employer $employer)
    {
        $this->authorize('view-employees');

        $isHistoryExport = $request->has('history');

        ActivityLogHelper::logAction('export', 'ส่งออกข้อมูลลูกจ้าง (' . ($isHistoryExport ? 'ประวัติ' : 'ปัจจุบัน') . ') ของ ' . $employer->employerNameTh, Employer::class, $employer->id, [
            'type' => $isHistoryExport ? 'history' : 'active',
            'employer' => $employer->employerNameTh,
        ]);

        if ($isHistoryExport) {
            $query = $employer->employees()->whereNotNull('terminated_at');
        } else {
            $query = $employer->employees()
                ->whereNull('terminated_at')
                ->where(function($q) {
                    $q->whereNotIn('status', ['registration_cancelled'])
                      ->orWhereNull('status');
                });
        }

        if ($request->filled('search')) {
            $searchTerm = '%' . $request->input('search') . '%';
            $query->where(function ($q) use ($searchTerm) {
                $q->where('employeeNameTh', 'like', $searchTerm)
                  ->orWhere('employeeNameEn', 'like', $searchTerm)
                  ->orWhere('name_suffix', 'like', $searchTerm)
                  ->orWhere('employeePassport', 'like', $searchTerm)
                  ->orWhere('employeeWorkPermit', 'like', $searchTerm)
                  ->orWhere('employee_id_number', 'like', $searchTerm)
                  ->orWhere('name_list_number', 'like', $searchTerm)
                  ->orWhere('request_number', 'like', $searchTerm)
                  ->orWhere('employer_employee_id', 'like', $searchTerm)
                  ->orWhere('pinkCardNo', 'like', $searchTerm);
            });
        }

        if (!$isHistoryExport) {
            if ($request->filled('nationality')) {
                $query->where('employeeNationality', $request->input('nationality'));
            }
            if ($request->filled('mou_group')) {
                $query->where('workPermitMOUGroup', $request->input('mou_group'));
            }
            if ($request->filled('insurance_type')) {
                $insuranceType = $request->input('insurance_type');
                if ($insuranceType === 'none') {
                    $query->where(function ($q) {
                        $q->whereNull('insurance_type')->orWhere('insurance_type', '=', '');
                    });
                } else {
                    $query->where('insurance_type', $insuranceType);
                }
            }
            if ($request->filled('pink_card')) {
                if ($request->input('pink_card') === 'yes') {
                    $query->where(fn($q) => $q->whereNotNull('pinkCardNo')->where('pinkCardNo', '!=', ''));
                } elseif ($request->input('pink_card') === 'no') {
                    $query->where(fn($q) => $q->whereNull('pinkCardNo')->orWhere('pinkCardNo', '=', ''));
                }
            }

            if ($request->filled('passport_status')) {
                if ($request->input('passport_status') === 'has_passport') {
                    $query->where(function ($q) {
                        $q->whereNotNull('employeePassport')->where('employeePassport', '!=', '');
                    });
                } elseif ($request->input('passport_status') === 'no_passport') {
                    $query->where(function ($q) {
                        $q->whereNull('employeePassport')->orWhere('employeePassport', '=', '');
                    });
                }
            }

            if ($request->filled('passport_type_myanmar')) {
                $query->where('passportType', $request->input('passport_type_myanmar'));
            }

            if ($request->filled('passport_type_cambodia')) {
                $query->where('passport_type_cambodia', $request->input('passport_type_cambodia'));
            }
        }

        $employees = $query->get();

        $safeEmployerName = preg_replace('/[^A-Za-z0-9\-]/', '_', $employer->employerNameTh);
        $exportType = $isHistoryExport ? 'history' : 'active';
        $fileName = \App\Support\DownloadFileName::spaced("{$safeEmployerName}_{$exportType}_employees_" . date('Y-m-d') . '.xlsx');

        $columns = [
            'Employee Name (TH)', 'Employee Name (EN)', 'Nationality',
            'Passport No', 'Passport Expiry', 'Work Permit No',
            'Work Permit Issue Date', 'Work Permit Expiry', 'Visa Endorsement Date', 'Visa Endorsement No', 'Visa Expiry', '90 Day Report', 'Pink Card No'
        ];

        if ($isHistoryExport) {
            $columns[] = 'Terminated At';
            $columns[] = 'Termination Reason';
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Write Header
        $columnIndex = 1;
        foreach ($columns as $col) {
            $cell = $sheet->getCell([$columnIndex, 1]);
            $cell->setValue($col);
            $sheet->getStyle([$columnIndex, 1])->applyFromArray([
                'font' => ['bold' => true],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN],
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FFF2F2F2'], // Light gray
                ],
            ]);
            $sheet->getColumnDimensionByColumn($columnIndex)->setAutoSize(true);
            $columnIndex++;
        }

        // Write Data Rows
        $currentRow = 2;
        $textColumns = ['Passport No', 'Work Permit No', 'Pink Card No', 'Visa Endorsement No'];

        foreach ($employees as $employee) {
            $row = [
                'Employee Name (TH)'   => $employee->employeeNameTh,
                'Employee Name (EN)'   => $employee->getRawOriginal('employeeNameEn'),
                'Nationality'          => $employee->employeeNationality,
                'Passport No'          => $employee->employeePassport,
                'Passport Expiry'      => $employee->passportExpiryDate ? \Carbon\Carbon::parse($employee->passportExpiryDate)->format('d/m/Y') : '-',
                'Work Permit No'       => $employee->employeeWorkPermit,
                'Work Permit Issue Date' => $employee->workPermitIssueDate ? \Carbon\Carbon::parse($employee->workPermitIssueDate)->format('d/m/Y') : '-',
                'Work Permit Expiry'   => $employee->workPermitExpiryDate ? \Carbon\Carbon::parse($employee->workPermitExpiryDate)->format('d/m/Y') : '-',
                'Visa Endorsement Date' => $employee->visaEndorsementDate ? \Carbon\Carbon::parse($employee->visaEndorsementDate)->format('d/m/Y') : '-',
                'Visa Endorsement No'  => $employee->visaEndorsementNo ?? '-',
                'Visa Expiry'          => $employee->visaExpiryDate ? \Carbon\Carbon::parse($employee->visaExpiryDate)->format('d/m/Y') : '-',
                '90 Day Report'        => $employee->ninetyDayReportDate ? \Carbon\Carbon::parse($employee->ninetyDayReportDate)->format('d/m/Y') : '-',
                'Pink Card No'         => $employee->pinkCardNo,
            ];

            if ($isHistoryExport) {
                $row['Terminated At'] = $employee->terminated_at ? \Carbon\Carbon::parse($employee->terminated_at)->format('d/m/Y H:i:s') : '-';
                $row['Termination Reason'] = $employee->termination_reason;
            }

            $columnIndex = 1;
            foreach ($columns as $col) {
                $val = $row[$col] ?? '-';
                $cell = $sheet->getCell([$columnIndex, $currentRow]);

                if (in_array($col, $textColumns) && $val !== '' && $val !== '-') {
                    $cell->setValueExplicit($val, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                } else {
                    $cell->setValue($val);
                }

                $sheet->getStyle([$columnIndex, $currentRow])->applyFromArray([
                    'alignment' => [
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                    ],
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN],
                    ]
                ]);
                $columnIndex++;
            }
            $currentRow++;
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function() use ($writer) {
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function export(Request $request)
    {
        $this->authorize('view-employers');

        ActivityLogHelper::logAction('export', 'ส่งออกรายชื่อนายจ้างทั้งหมด (Excel)', null, null, [
            'search' => $request->input('search'),
        ]);

        $query = Employer::with('jobOwner')->latest();

        if ($request->filled('search')) {
            $searchTerm = '%' . $request->input('search') . '%';
            $query->where(function($q) use ($searchTerm) {
                $q->where('employerNameTh', 'like', $searchTerm)
                  ->orWhere('employerNameEn', 'like', $searchTerm)
                  ->orWhere('name_suffix', 'like', $searchTerm)
                  ->orWhere('employerId', 'like', $searchTerm)
                  ->orWhere('employerTaxId', 'like', $searchTerm)
                  ->orWhereHas('jobOwner', function($subQ) use ($searchTerm) {
                      $subQ->where('name', 'like', $searchTerm);
                  })
                  ->orWhere(function($subQ) use ($searchTerm) {
                      $subQ->filterByAddress($searchTerm);
                  });
            });
        }

        $employers = $query->get();
        $fileName = \App\Support\DownloadFileName::spaced('employers_export_' . date('Y-m-d') . '.xlsx');

        $columns = [
            'Employer ID', 'Employer Name (TH)', 'Employer Name (EN)',
            'Job Owner', 'Business Type', 'Tax ID', 'Email', 'Phone'
        ];

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        // Write Header
        $columnIndex = 1;
        foreach ($columns as $col) {
            $cell = $sheet->getCell([$columnIndex, 1]);
            $cell->setValue($col);
            $sheet->getStyle([$columnIndex, 1])->applyFromArray([
                'font' => ['bold' => true],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN],
                ],
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FFF2F2F2'], // Light gray
                ],
            ]);
            $sheet->getColumnDimensionByColumn($columnIndex)->setAutoSize(true);
            $columnIndex++;
        }

        // Write Data Rows
        $currentRow = 2;
        $textColumns = ['Employer ID', 'Tax ID', 'Phone'];

        foreach ($employers as $employer) {
            $row = [
                'Employer ID'        => $employer->employerId,
                'Employer Name (TH)' => $employer->getRawOriginal('employerNameTh'),
                'Employer Name (EN)' => $employer->employerNameEn,
                'Job Owner'          => $employer->jobOwner->name ?? 'N/A',
                'Business Type'      => $employer->businessType,
                'Tax ID'             => $employer->employerTaxId,
                'Email'              => $employer->employerEmail,
                'Phone'              => $employer->employerPhone,
            ];

            $columnIndex = 1;
            foreach ($columns as $col) {
                $val = $row[$col] ?? '-';
                $cell = $sheet->getCell([$columnIndex, $currentRow]);

                if (in_array($col, $textColumns) && $val !== '' && $val !== '-') {
                    $cell->setValueExplicit($val, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                } else {
                    $cell->setValue($val);
                }

                $sheet->getStyle([$columnIndex, $currentRow])->applyFromArray([
                    'alignment' => [
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                    ],
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN],
                    ]
                ]);
                $columnIndex++;
            }
            $currentRow++;
        }

        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function() use ($writer) {
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function listApi(Request $request)
    {
        $this->authorize('view-employers');
        $query = Employer::query();

        if ($request->filled('search')) {
            $searchTerm = '%' . $request->input('search') . '%';
            $query->where(function($q) use ($searchTerm) {
                $q->where('employerNameTh', 'like', $searchTerm)
                  ->orWhere('employerNameEn', 'like', $searchTerm)
                  ->orWhere('name_suffix', 'like', $searchTerm)
                  ->orWhere('employerId', 'like', $searchTerm)
                  ->orWhere('employerTaxId', 'like', $searchTerm)
                  ->orWhere(function($subQ) use ($searchTerm) {
                      $subQ->filterByAddress($searchTerm);
                  });
            });
        }

        $employers = $query->select(['id', 'employerNameTh', 'employerNameEn', 'name_suffix', 'employerId'])->take(10)->get();
        return response()->json($employers);
    }

    public function locate(Employer $employer)
    {
        return redirect()->route('employers.index')
                         ->with('highlight_employer', $employer->id);
    }

    public function downloadDocumentAsPdf(Request $request, Employer $employer, $field)
    {
        $allowedFields = [
            'employer_doc_company',
            'employer_doc_lease',
            'employer_doc_construction',
            'employer_doc_other_1',
            'employer_doc_other_2',
            'employer_doc_other_3'
        ];

        if (!in_array($field, $allowedFields)) {
            abort(404, 'Document type not found.');
        }

        $this->authorize('view-employers');
        $filePath = $employer->{$field};
        $disk = 'public';

        if (!$filePath || !Storage::disk($disk)->exists($filePath)) {
            abort(404, 'File not found.');
        }

        // Map field to readable name
        $fieldMapping = [
            'employer_doc_company' => 'Company_Registration',
            'employer_doc_lease' => 'Lease_Agreement',
            'employer_doc_construction' => 'Construction_Contract',
            'employer_doc_other_1' => 'Other_1',
            'employer_doc_other_2' => 'Other_2',
            'employer_doc_other_3' => 'Other_3',
        ];

        $docName = $fieldMapping[$field] ?? $field;
        // Use English name for filename compatibility
        $employerName = $employer->employerNameEn ?: 'Employer_' . $employer->employerId;
        // Sanitize name to be safe
        $employerName = preg_replace('/[^A-Za-z0-9\-\_]/', '_', $employerName);

        $employerId = preg_replace('/[^A-Za-z0-9\-\_]/', '_', (string)$employer->employerId);

        // Construct filename: [DocType]_[EmployerName]_[EmployerID].pdf
        $filename = \App\Support\DownloadFileName::spaced("{$docName}_{$employerName}_{$employerId}.pdf");   // spaces, no underscores (2026-12-26)

        $disposition = $request->input('disposition', 'inline');

        return \App\Helpers\PdfHelper::streamFile($disk, $filePath, $disposition, $filename);
    }

    // === Helpers ของ update() — แตกออกมาเพื่อให้ orchestrator อ่านง่าย ===

    /** Doc field ทั้งหมดของ employer ที่ใช้ใน update */
    private const EMPLOYER_DOC_FIELDS = [
        'employer_doc_company',
        'employer_doc_lease',
        'employer_doc_construction',
        'employer_doc_other_1',
        'employer_doc_other_2',
        'employer_doc_other_3',
    ];

    /** ฟิลด์ meta ของ signature/stamp ที่ไม่อยู่ใน DB — ต้อง unset ก่อน $employer->update() */
    private const SIGNATURE_META_FIELDS = [
        'signature_1_action', 'signature_1_file', 'signature_1_base64',
        'signature_2_action', 'signature_2_file', 'signature_2_base64',
        'employer_stamp_action', 'employer_stamp_file', 'employer_stamp_base64',
    ];

    /**
     * Validation rules ของ update() — แยกเป็น method เพราะมี Rule::unique ที่ต้อง ignore $employer->id
     */
    private function getEmployerUpdateRules(Employer $employer): array
    {
        return [
            'employerNameTh'              => 'required|string|max:255',
            'employerNameEn'              => 'nullable|string|max:255',
            'name_suffix'                 => 'nullable|string|max:255',
            'employerId'                  => ['required', 'string', Rule::unique('employers')->ignore($employer->id), 'max:255'],
            'employerTaxId'               => 'nullable|string|max:255',
            'employerEmail'               => ['nullable', 'string', 'max:255', Rule::unique('employers', 'employerEmail')->ignore($employer->id)],
            'employerPassword'            => 'nullable|string|max:255',
            'employerPhone'               => 'nullable|string|max:255',
            'outsource_re_code'           => 'nullable|string|max:255',
            'outsource_password'          => 'nullable|string|max:255',
            'socialSecurityHospital'      => 'nullable|string|max:255',
            'businessType'                => 'required|string|max:255',
            'signerNameTh'                => 'nullable|string|max:255',
            'signerNameEn'                => 'nullable|string|max:255',
            'signer_2_name_th'            => 'nullable|string|max:255',
            'signer_2_name_en'            => 'nullable|string|max:255',
            'businessTypeEn'              => 'nullable|string|max:255',
            'regCapital'                  => 'nullable|numeric',
            'regDate'                     => 'nullable|date',
            'minimum_wage'                => 'nullable|numeric',
            'employer_doc_company'        => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employer_doc_company_expiry' => 'nullable|date',
            'employer_doc_lease'          => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employer_doc_construction'   => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employer_doc_other_1'        => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employer_doc_other_1_desc'   => 'nullable|string|max:255',
            'employer_doc_other_2'        => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employer_doc_other_2_desc'   => 'nullable|string|max:255',
            'employer_doc_other_3'        => 'nullable|file|mimes:pdf,jpg,jpeg,png',
            'employer_doc_other_3_desc'   => 'nullable|string|max:255',
            'job_owner_id'                => 'required|exists:job_owners,id',
            'assigned_staff_ids'          => 'nullable|array',
            'assigned_staff_ids.*'        => 'exists:users,id',
            // Signatures & Stamp
            'signature_1_action'          => 'nullable|in:keep,generate,upload,draw',
            'signature_1_file'            => 'nullable|required_if:signature_1_action,upload|image|max:2048',
            'signature_1_base64'          => 'nullable|string',
            'signature_2_action'          => 'nullable|in:keep,generate,upload,draw',
            'signature_2_file'            => 'nullable|required_if:signature_2_action,upload|image|max:2048',
            'signature_2_base64'          => 'nullable|string',
            'employer_stamp_action'       => 'nullable|in:keep,upload,draw',
            'employer_stamp_file'         => 'nullable|required_if:employer_stamp_action,upload|image|max:2048',
            'employer_stamp_base64'       => 'nullable|string',
            // Physical dimensions in millimetres. 1..200 mm covers every
            // real seal we've seen (biggest ~ 10cm rectangle). Leaving both
            // null tells the PDF renderer to fall back to image aspect ratio.
            'employer_stamp_width_mm'     => 'nullable|numeric|min:1|max:200',
            'employer_stamp_height_mm'    => 'nullable|numeric|min:1|max:200',
        ];
    }

    /** ลบ signature/stamp meta fields จาก validated (ใช้ตอน user role = employer) */
    private function stripSignatureFields(array &$validated): void
    {
        foreach (self::SIGNATURE_META_FIELDS as $field) {
            unset($validated[$field]);
        }
    }

    /** unset signature/stamp meta fields ก่อน $employer->update() — กัน DB error เพราะไม่มี column */
    private function cleanupSignatureMetaFields(array &$validated): void
    {
        foreach (self::SIGNATURE_META_FIELDS as $field) {
            unset($validated[$field]);
        }
    }

    /** จัดการ doc files (6 fields) — ลบไฟล์เก่าก่อน save ใหม่เพื่อไม่ให้ storage รก */
    private function applyEmployerDocs(Employer $employer, Request $request, array &$validated): void
    {
        foreach (self::EMPLOYER_DOC_FIELDS as $field) {
            if (!$request->hasFile($field)) continue;

            // The replaced file is kept in the archive, not deleted (App\Support\AttachmentArchive)
            \App\Support\AttachmentArchive::keep($employer->{$field}, 'employers', $employer->id, $field);
            $validated[$field] = $request->file($field)->store('employer_documents', 'public');
        }
    }

    /**
     * Universal handler สำหรับ signature/stamp 1 ตัว
     *
     * @param Employer    $employer       Owner
     * @param Request     $request        HTTP request
     * @param array       $validated      array ที่จะเซต path ที่ได้ (by-ref)
     * @param string      $action         Mode: 'keep' | 'generate' | 'upload' | 'draw'
     * @param string      $fileInput      Name ของ file input (เช่น 'signature_1_file')
     * @param string      $base64Field    Name ของ base64 input (เช่น 'signature_1_base64')
     * @param string      $dbField        Field ใน DB ที่จะเก็บ path (เช่น 'signature_1_path')
     * @param string      $filenameSlug   Slug สำหรับชื่อไฟล์ (เช่น 'sig1', 'sig2', 'stamp')
     * @param string|null $generateSeed   Seed สำหรับ procedural gen — null = ไม่รองรับ generate (เช่น stamp)
     */
    private function applySignatureField(
        Employer $employer,
        Request $request,
        array &$validated,
        string $action,
        string $fileInput,
        string $base64Field,
        string $dbField,
        string $filenameSlug,
        ?string $generateSeed
    ): void {
        if ($action === 'upload' && $request->hasFile($fileInput)) {
            \App\Support\AttachmentArchive::keep($employer->{$dbField}, 'employers', $employer->id, $dbField); // kept, not deleted
            $validated[$dbField] = $request->file($fileInput)->store('signatures/employers', 'public');
            return;
        }

        if ($action === 'generate' && $generateSeed !== null) {
            \App\Support\AttachmentArchive::keep($employer->{$dbField}, 'employers', $employer->id, $dbField); // kept, not deleted
            $sigService = app(SignatureGeneratorService::class);
            $content = $sigService->generate($generateSeed);
            // ใช้ uniqid + microtime แทน time() กัน filename collision เมื่อ concurrent uploads
            $unique = uniqid('', true);
            $path = "signatures/employers/emp_{$employer->id}_{$filenameSlug}_{$unique}.png";
            Storage::disk('public')->put($path, $content);
            $validated[$dbField] = $path;
            return;
        }

        if ($action === 'draw' && $request->filled($base64Field)) {
            $base64Image = $request->input($base64Field);
            if (preg_match('/^data:image\/(\w+);base64,/', $base64Image, $type)) {
                \App\Support\AttachmentArchive::keep($employer->{$dbField}, 'employers', $employer->id, $dbField); // kept, not deleted
                $data = base64_decode(substr($base64Image, strpos($base64Image, ',') + 1));
                $unique = uniqid('', true);
                $path = "signatures/employers/emp_{$employer->id}_{$filenameSlug}_{$unique}." . strtolower($type[1]);
                Storage::disk('public')->put($path, $data);
                $validated[$dbField] = $path;
            }
        }
    }
}
