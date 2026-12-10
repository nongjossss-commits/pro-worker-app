<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Employer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * Employers for the mobile app — read only. Same permission
 * (view-employers) and the Employer model's own employer/caretaker scope
 * as the website's EmployerController; search covers the same fields.
 * Passwords stored on the employer are never sent.
 */
class EmployerController extends Controller
{
    public function __construct()
    {
        // document() is opened through a signed link with no login (the
        // phone's viewer) — show() already checked the permission.
        $this->middleware('permission:view-employers')->except('document');
    }

    public function index(Request $request): JsonResponse
    {
        $query = Employer::query()->with(['jobOwner', 'caretakers', 'addresses'])->withCount(['employees as active_employees_count' => fn ($q) => $q->whereNull('terminated_at')])->latest();
        $search = trim((string) $request->input('search'));

        if (preg_match('/^ID:\s*(\d+)$/i', $search, $m)) {
            $query->where('id', (int) $m[1]);
        } elseif ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(function ($q) use ($term) {
                $q->where('employerNameTh', 'like', $term)
                    ->orWhere('employerNameEn', 'like', $term)
                    ->orWhere('name_suffix', 'like', $term)
                    ->orWhere('businessType', 'like', $term)
                    ->orWhere('employerId', 'like', $term)
                    ->orWhere('employerTaxId', 'like', $term)
                    ->orWhereHas('jobOwner', fn ($s) => $s->where('name', 'like', $term))
                    ->orWhereHas('caretakers', fn ($s) => $s->where('name', 'like', $term))
                    ->orWhere(fn ($s) => $s->filterByAddress($term));
            });
        }

        $page = $query->paginate(min(max((int) $request->input('per_page', 25), 1), 50));

        return response()->json([
            'data' => collect($page->items())->map(fn (Employer $e) => $this->summary($e))->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Employer $employer): JsonResponse
    {
        $employer->loadMissing(['jobOwner', 'caretakers', 'addresses', 'assignedStaff'])
            ->loadCount(['employees as active_employees_count' => fn ($q) => $q->whereNull('terminated_at')]);

        $row = fn (string $label, $value) => ['label' => __($label), 'value' => ($value === null || $value === '') ? null : (string) $value];
        $d = fn ($v) => $v ? Carbon::parse($v)->format('d/m/Y') : null;

        $rows = [
            $row('Employer Name (TH)', $employer->employerNameTh),
            $row('Employer Name (EN)', $employer->employerNameEn),
            $row('Employer ID', $employer->employerId),
            $row('Tax ID', $employer->employerTaxId),
            $row('Business Type', $employer->businessType),
            $row('Phone', $employer->employerPhone),
            $row('Email', $employer->employerEmail),
            $row('Social Security Hospital', $employer->socialSecurityHospital),
            $row('Registration Date', $d($employer->regDate)),
            $row('Signer Name (TH)', $employer->signerNameTh),
            $row('Job Owner', $employer->jobOwner?->name),
            $row('Assigned Staff', $employer->assignedStaff?->name),
            $row('Caretakers', $employer->caretakers->pluck('name')->join(', ')),
        ];

        $keep = fn (array $rows) => array_values(array_filter($rows, fn ($r) => $r['value'] !== null));
        $yes = fn ($v) => $v ? __('Yes') : __('No');

        // Same tabs as the website's employer record (employers/edit.blade.php).
        // The two passwords in "System Access & Outsource" are never sent.
        $tabs = [
            ['key' => 'info', 'title' => __('Employer Info'), 'rows' => $keep([
                $row('Employer Name (Thai)', $employer->employerNameTh),
                $row('Employer Name (English)', $employer->employerNameEn),
                $row('Name Suffix', $employer->name_suffix),
                $row('Employer ID', $employer->employerId),
                $row('Employer Tax ID', $employer->employerTaxId),
                $row('Business Type (Thai)', $employer->businessType),
                $row('Business Type (English)', $employer->businessTypeEn),
                $row('Phone Number', $employer->employerPhone),
                $row('Registration Date', $d($employer->regDate)),
                $row('Registered Capital', $employer->regCapital !== null && $employer->regCapital !== '' ? (is_numeric($employer->regCapital) ? number_format((float) $employer->regCapital) : $employer->regCapital) : null),
                $row('Minimum Wage', $employer->minimum_wage),
                $row('Social Security Hospital', $employer->socialSecurityHospital),
                $row('Job Owner', $employer->jobOwner?->name),
                $row('Assigned Staff', $employer->assignedStaff?->name),
                $row('Caretakers', $employer->caretakers->pluck('name')->join(', ')),
            ])],
            ['key' => 'access', 'title' => __('System Access & Outsource'), 'rows' => $keep([
                $row('Employer Email', $employer->employerEmail),
                $row('RE Code', $employer->outsource_re_code),
            ])],
            ['key' => 'signers', 'title' => __('Authorized Signatories & Stamp'), 'rows' => $keep([
                $row('Signer 1', trim($employer->signerNameTh.($employer->signerNameEn ? ' / '.$employer->signerNameEn : '')) ?: null),
                $row('Signer 2 (Optional)', trim($employer->signer_2_name_th.($employer->signer_2_name_en ? ' / '.$employer->signer_2_name_en : '')) ?: null),
                $row('Signature attached', collect([$employer->signature_1_path ? __('Signer 1') : null, $employer->signature_2_path ? __('Signer 2 (Optional)') : null])->filter()->join(' · ') ?: __('No')),
                $row('Stamp attached', $yes($employer->employer_stamp_path)),
            ])],
        ];

        return response()->json([
            'employer' => $this->summary($employer),
            // Older app versions: one flat list.
            'rows' => array_values(array_filter($rows, fn ($r) => $r['value'] !== null)),
            'tabs' => $tabs,
            'documents' => $this->documents($employer),
            'addresses' => $employer->addresses->map(fn ($a) => [
                'type' => $a->type,
                'type_label' => $a->type === 'registered' ? __('Registered Address') : ($a->type === 'workplace' ? __('Workplace Address') : $a->type),
                'is_document_address' => (bool) $a->is_document_address,
                'text' => $a->full_address,
            ])->values(),
        ]);
    }

    /** Same list as the website's "Employer Attachments" tab. */
    public const DOCUMENTS = [
        'employer_doc_company' => ['Company Certificate / ID Card', 'employer_doc_company_expiry', null],
        'employer_doc_lease' => ['Lease Agreement / House Registration', null, null],
        'employer_doc_construction' => ['Construction Contract / Map', null, null],
        'employer_doc_other_1' => ['Other Document', null, 'employer_doc_other_1_desc'],
        'employer_doc_other_2' => ['Other Document', null, 'employer_doc_other_2_desc'],
        'employer_doc_other_3' => ['Other Document', null, 'employer_doc_other_3_desc'],
    ];

    private function documents(Employer $e): array
    {
        $docs = [];
        $n = 0;
        foreach (self::DOCUMENTS as $field => [$label, $expiryField, $descField]) {
            $other = $descField !== null;
            $n += $other ? 1 : 0;
            $path = $e->{$field};
            $expiry = $expiryField && $e->{$expiryField} ? Carbon::parse($e->{$expiryField}) : null;
            $docs[] = [
                'field' => $field,
                'label' => __($label).($other ? ' '.$n : '').($descField && $e->{$descField} ? ' — '.$e->{$descField} : ''),
                'attached' => (bool) $path,
                'expiry' => $expiry?->format('d/m/Y'),
                'expired' => $expiry ? $expiry->isPast() : false,
                'type' => $path && str_ends_with(strtolower($path), '.pdf') ? 'pdf' : 'image',
                'url' => $path ? URL::temporarySignedRoute('api.v1.files.employer', now()->addMinutes(30), ['employer' => $e->id, 'field' => $field]) : null,
            ];
        }

        return $docs;
    }

    /** Opens one attachment — only through the signed link show() hands out. */
    public function document(int $employer, string $field)
    {
        abort_unless(array_key_exists($field, self::DOCUMENTS), 404);
        $model = Employer::withoutGlobalScopes()->findOrFail($employer);
        $path = $model->{$field};
        abort_unless($path, 404);
        foreach (['public', 'private'] as $disk) {
            if (Storage::disk($disk)->exists($path)) {
                return Storage::disk($disk)->response($path);
            }
        }
        abort(404);
    }

    private function summary(Employer $e): array
    {
        $address = $e->addresses->first();

        return [
            'id' => $e->id,
            'name' => $e->employerNameTh,
            'name_en' => $e->employerNameEn,
            'business_type' => $e->businessType,
            'province' => $address?->addrProvince,
            'phone' => $e->employerPhone,
            'active_employees' => (int) ($e->active_employees_count ?? 0),
        ];
    }
}
