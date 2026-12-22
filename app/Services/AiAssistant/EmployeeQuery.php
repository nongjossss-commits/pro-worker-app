<?php

namespace App\Services\AiAssistant;

use App\Models\Employee;
use App\Models\ResolutionTab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

/**
 * ตัวกรองลูกจ้างที่ผู้ช่วย AI ใช้ (อ่านอย่างเดียว) — ใช้ร่วมกันทั้งตอน AI นับ/สรุป
 * และตอนพนักงานกดดาวน์โหลด Excel เพื่อให้ตัวเลขตรงกันเสมอ
 *
 * ต้องเรียกตอนที่ Auth::user() เป็นพนักงานที่ถาม: global scope ของ Employee
 * (นายจ้าง/ผู้ดูแล) จะจำกัดข้อมูลตามสิทธิ์ของคนนั้นเอง
 */
class EmployeeQuery
{
    /** เอกสารที่มีวันหมดอายุ → คอลัมน์ */
    public const DOCS = [
        'passport' => ['passportExpiryDate', 'พาสปอร์ต'],
        'visa' => ['visaExpiryDate', 'วีซ่า'],
        'work_permit' => ['workPermitExpiryDate', 'ใบอนุญาตทำงาน'],
        'ninety_day' => ['ninetyDayReportDate', 'รายงานตัว 90 วัน'],
        'sso' => ['sso_expiry_date', 'ประกันสังคม'],
        'insurance' => ['insurance_expiry_date', 'ประกันสุขภาพ'],
    ];

    /** ไฟล์แนบที่ถามได้ว่า "ยังไม่ได้แนบ" → คอลัมน์ที่เก็บไฟล์ (มีไฟล์ในคอลัมน์ใดก็ได้ = แนบแล้ว) */
    public const FILES = [
        'photo' => [['employeePhoto'], 'รูปถ่าย'],
        'passport_file' => [['employee_doc_1'], 'ไฟล์พาสปอร์ต'],
        'visa_file' => [['employee_doc_2'], 'ไฟล์วีซ่า'],
        'work_permit_file' => [['employee_doc_3'], 'ไฟล์ใบอนุญาตทำงาน'],
        'pink_card_file' => [['employee_doc_4'], 'ไฟล์บัตรชมพู'],
        'house_registration_file' => [['employee_doc_5'], 'ไฟล์ทะเบียนบ้าน (ทร.38)'],
        'ninety_day_file' => [['employee_doc_6'], 'ไฟล์รายงานตัว 90 วัน'],
        'accommodation_file' => [['employee_doc_7'], 'ไฟล์แจ้งที่พัก'],
        'medical_file' => [['medical_certificate_path'], 'ไฟล์ใบรับรองแพทย์'],
        'insurance_file' => [['insurance_document_path', 'insurance_document_path_private'], 'ไฟล์ประกัน'],
    ];

    /**
     * ช่องข้อมูลที่ถามได้ว่า "ยังไม่ได้กรอก" (พจนานุกรม: คำที่พนักงานใช้ → คอลัมน์จริง)
     * "ไม่มีข้อมูลพาสปอร์ต" = ยังไม่ได้กรอกเลขพาสปอร์ต (passport_no)
     */
    public const FIELDS = [
        'passport_no' => ['employeePassport', 'เลขพาสปอร์ต'],
        'passport_expiry' => ['passportExpiryDate', 'วันหมดอายุพาสปอร์ต'],
        'visa_expiry' => ['visaExpiryDate', 'วันหมดอายุวีซ่า'],
        'visa_type' => ['visaType', 'ประเภทวีซ่า'],
        'work_permit_no' => ['employeeWorkPermit', 'เลขใบอนุญาตทำงาน'],
        'work_permit_expiry' => ['workPermitExpiryDate', 'วันหมดอายุใบอนุญาตทำงาน'],
        'pink_card_no' => ['pinkCardNo', 'เลขบัตรชมพู'],
        'id_number' => ['employee_id_number', 'เลขประจำตัว 13 หลัก'],
        'ninety_day' => ['ninetyDayReportDate', 'วันรายงานตัว 90 วัน'],
        'dob' => ['employeeDob', 'วันเกิด'],
        'nationality' => ['employeeNationality', 'สัญชาติ'],
        'phone' => ['employeePhone', 'เบอร์โทร'],
        'name_th' => ['employeeNameTh', 'ชื่อภาษาไทย'],
        'sso_number' => ['social_security_number', 'เลขประกันสังคม'],
        'start_date' => ['startDate', 'วันเริ่มงาน'],
    ];

    /** หัวข้อของหน้าต่าง "การส่งออกขั้นสูง" (employees/modals/advanced_export) ที่ AI ติ๊กให้ล่วงหน้าได้ — ไม่รวมรหัสผ่าน/บัญชีธนาคาร */
    public const EXPORT_COLUMNS = ['employeePhoto', 'employeeTitleTh', 'employeeNameTh', 'employeeTitleEn', 'employeeNameEn', 'father_name', 'mother_name',
        'employeeGender', 'employeeDob', 'employeeAge', 'height', 'weight', 'employeePhone', 'employeeNationality', 'passportType', 'passport_type_cambodia',
        'employeePassport', 'passport_issue_date', 'passport_issue_place', 'passportExpiryDate', 'pinkCardNo', 'visaType', 'visaEndorsementDate',
        'visaEndorsementNo', 'visaExpiryDate', 'visa_issue_place', 'job_title', 'job_description', 'department', 'startDate', 'employeeWorkPermit',
        'workPermitIssueDate', 'workPermitExpiryDate', 'ninetyDayReportDate', 'workPermitMOUGroup', 'workPermitMOUGroupOther', 'name_list_number',
        'request_number', 'employee_id_number', 'tax_id_number', 'employer_employee_id', 'employee_reference_id', 'insurance_type',
        'social_security_number', 'sso_issue_date', 'sso_expiry_date', 'insurance_detail', 'insurance_detail_hospital', 'medical_hospital_name',
        'insurance_expiry_date_hospital', 'insurance_detail_private', 'insurance_expiry_date_private', 'email', 'outsource_code', 'employerTaxId',
        'businessType', 'job_owner_id', 'employerNameTh', 'employerNameEn', 'employerAddressTh', 'employerAddressEn'];

    public const MAX_ROWS = 2000;

    /** ทำความสะอาดตัวกรองที่ AI ส่งมา (ค่าที่ไม่รู้จักถูกตัดทิ้ง) */
    public static function normalize(array $in): array
    {
        $doc = isset($in['doc']) && isset(self::DOCS[$in['doc']]) ? $in['doc'] : null;
        $within = isset($in['within_days']) && is_numeric($in['within_days']) ? max(0, min(3650, (int) $in['within_days'])) : null;

        // นัดในปฏิทินนัดหมายรวม (ทุกเมนู: มติลงทะเบียน มติต่ออายุ Workflow) — เมื่อไม่ได้ระบุแท็บมติ (2026-12-21)
        // เดิม appointment_on ที่ไม่มีแท็บถูกทิ้งเงียบๆ → ได้ลูกจ้างทั้งหมด (AI ตอบ 4,145 คน) · วันที่อ่านไม่ออก = ไม่มีใคร ไม่ใช่ทุกคน
        [$calFrom, $calTo, $calBad] = [null, null, null];
        if (! (isset($in['resolution_tab']) && is_numeric($in['resolution_tab']))) {
            if (! empty($in['appointment_on'])) {
                $calFrom = $calTo = \App\Support\ThaiDate::parse((string) $in['appointment_on']);
                $calBad = $calFrom ? null : true;
            } elseif (! empty($in['appointment_from']) || ! empty($in['appointment_to'])) {
                $calFrom = \App\Support\ThaiDate::parse((string) ($in['appointment_from'] ?? $in['appointment_to']));
                $calTo = \App\Support\ThaiDate::parse((string) ($in['appointment_to'] ?? $in['appointment_from']));
                $calBad = ($calFrom && $calTo) ? null : true;
            } elseif (isset($in['appointment_within_days']) && is_numeric($in['appointment_within_days'])) {
                $calFrom = now()->toDateString();
                $calTo = now()->addDays(max(0, min(365, (int) $in['appointment_within_days'])))->toDateString();
            }
            if ($calFrom && $calTo && $calFrom > $calTo) {
                [$calFrom, $calTo] = [$calTo, $calFrom];
            }
            if ($calBad) {
                [$calFrom, $calTo] = [null, null];
            }
        }

        return array_filter([
            'appointment_from' => $calFrom,
            'appointment_to' => $calTo,
            'appointment_bad_date' => $calBad,
            'q' => trim((string) ($in['q'] ?? '')) ?: null,
            'employer_id' => isset($in['employer_id']) && is_numeric($in['employer_id']) ? (int) $in['employer_id'] : null,
            'employer' => trim((string) ($in['employer'] ?? '')) ?: null,
            'doc' => $doc,
            'within_days' => $doc ? $within : null,
            'expired' => $doc && filter_var($in['expired'] ?? false, FILTER_VALIDATE_BOOLEAN) ? true : null,
            // วันหมดอายุวันเดียว (พ.ศ. แปลงให้) · ใส่มาคู่กับ "ภายใน N วัน" = ขัดกัน (AI เผลอใส่วันนี้) → ใช้ "ภายใน N วัน"
            'expires_on' => $doc && ! empty($in['expires_on']) && $within === null ? SheetMapper::date((string) $in['expires_on']) : null,
            'missing' => $doc && filter_var($in['missing'] ?? false, FILTER_VALIDATE_BOOLEAN) ? true : null,
            'nationality' => trim((string) ($in['nationality'] ?? '')) ?: null,
            'missing_field' => isset($in['missing_field']) && isset(self::FIELDS[$in['missing_field']]) ? $in['missing_field'] : null,
            'resolution_tab' => isset($in['resolution_tab']) && is_numeric($in['resolution_tab']) ? (int) $in['resolution_tab'] : null,
            'resolution_status' => in_array($in['resolution_status'] ?? null, ['pending', 'completed', 'cancelled'], true) ? $in['resolution_status'] : null,
            'billed' => in_array($in['billed'] ?? null, ['yes', 'no'], true) ? $in['billed'] : null,
            // ในแท็บมติ (2026-12-10): ขั้นปัจจุบัน (เลขลำดับ/ชื่อขั้น · 0 = ยังไม่เริ่ม) และวันนัดของแท็บนั้น
            'resolution_step' => isset($in['resolution_tab'], $in['resolution_step']) && $in['resolution_step'] !== '' && $in['resolution_step'] !== null
                ? (is_numeric($in['resolution_step']) ? (int) $in['resolution_step'] : mb_substr(trim((string) $in['resolution_step']), 0, 80)) : null,
            'appointment_on' => isset($in['resolution_tab']) && ! empty($in['appointment_on']) ? SheetMapper::date((string) $in['appointment_on']) : null,
            'appointment_within_days' => isset($in['resolution_tab'], $in['appointment_within_days']) && is_numeric($in['appointment_within_days']) ? max(0, min(365, (int) $in['appointment_within_days'])) : null,
            'missing_appointment' => isset($in['resolution_tab']) && filter_var($in['missing_appointment'] ?? false, FILTER_VALIDATE_BOOLEAN) ? true : null,
            'no_file' => isset($in['no_file']) && isset(self::FILES[$in['no_file']]) ? $in['no_file'] : null,
            'include_inactive' => filter_var($in['include_inactive'] ?? false, FILTER_VALIDATE_BOOLEAN) ? true : null,
        ], fn ($v) => $v !== null);
    }

    public static function build(array $f): Builder
    {
        $q = Employee::query()->with('employer:id,employerNameTh,employerNameEn,name_suffix');

        // อยู่ในมติ (ลงทะเบียน/ต่ออายุ) แท็บไหน — เหมือนที่เมนูมตินับ: resolution_tab_id + สถานะของประเภทนั้น
        // หรือ (มติต่ออายุ) ผูกข้ามมาจากมติลงทะเบียนด้วย EmployeeRenewalLink
        $tab = ! empty($f['resolution_tab']) ? ResolutionTab::find($f['resolution_tab']) : null;
        if (! empty($f['resolution_tab'])) {
            if (! $tab) {
                return $q->whereRaw('1 = 0');
            }
            $type = $tab->type === 'renewal' ? 'renewal' : 'registration';
            $st = $f['resolution_status'] ?? null;
            $q->where(function ($w) use ($tab, $type, $st) {
                $w->where(function ($x) use ($tab, $type, $st) {
                    $x->where('resolution_tab_id', $tab->id);
                    $x->whereIn('status', $st ? ["{$type}_{$st}"] : ["{$type}_pending", "{$type}_completed", "{$type}_cancelled"]);
                });
                if ($type === 'renewal') {
                    $w->orWhereHas('renewalLinks', function ($l) use ($tab, $st) {
                        $l->where('resolution_tab_id', $tab->id);
                        if ($st) {
                            $l->where('status', "renewal_{$st}");
                        }
                    });
                }
            });
            if (isset($f['resolution_step'])) {
                $top = '(SELECT registration_steps.%s FROM employee_registration_status JOIN registration_steps ON employee_registration_status.registration_step_id = registration_steps.id'
                    .' WHERE employee_registration_status.employee_id = employees.id AND registration_steps.resolution_tab_id = '.(int) $tab->id
                    .' ORDER BY registration_steps.`order` DESC LIMIT 1)';
                if ($f['resolution_step'] === 0) {
                    $q->whereRaw(sprintf($top, 'id').' IS NULL');
                } else {
                    is_int($f['resolution_step']) ? $q->whereRaw(sprintf($top, '`order`').' = ?', [$f['resolution_step']])
                        : $q->whereRaw(sprintf($top, 'name').' LIKE ?', ['%'.$f['resolution_step'].'%']);
                }
            }
            if (! empty($f['appointment_on']) || isset($f['appointment_within_days'])) {
                $q->whereHas('appointments', function ($a) use ($tab, $f) {
                    $a->where('resolution_tab_id', $tab->id);
                    ! empty($f['appointment_on']) ? $a->whereDate('appointment_date', $f['appointment_on'])
                        : $a->whereBetween('appointment_date', [now()->startOfDay(), now()->addDays($f['appointment_within_days'])->endOfDay()]);
                });
            }
            if (! empty($f['missing_appointment'])) {
                $q->whereDoesntHave('appointments', fn ($a) => $a->where('resolution_tab_id', $tab->id)->whereNotNull('appointment_date'));
            }
            // นายจ้างของลูกจ้างในแท็บนี้ วางบิลในแท็บนี้แล้วหรือยัง (บิล = financial_transactions ของงานในแท็บ)
            if (! empty($f['billed'])) {
                $has = function ($x) use ($tab) {
                    $x->select(DB::raw(1))->from('production_orders')
                        ->whereColumn('production_orders.employer_id', 'employees.employer_id')
                        ->where('production_orders.resolution_tab_id', $tab->id)->whereNull('production_orders.deleted_at')
                        ->whereExists(fn ($t) => $t->select(DB::raw(1))->from('financial_transactions')->whereColumn('financial_transactions.production_order_id', 'production_orders.id'));
                };
                $f['billed'] === 'yes' ? $q->whereExists($has) : $q->whereNotExists($has);
            }
        }

        // นัดในปฏิทินรวม: คนเดียวกับที่ปฏิทินนัดหมายรวมแสดง (App\Services\AppointmentFeed) — 2026-12-21
        if (! empty($f['appointment_bad_date'])) {
            return $q->whereRaw('1 = 0');
        }
        $calendar = ! empty($f['appointment_from']) && ! empty($f['appointment_to']);
        if ($calendar) {
            $ids = \App\Services\AppointmentFeed::items(Carbon::parse($f['appointment_from']), Carbon::parse($f['appointment_to']))
                ->pluck('employee_id')->filter()->unique()->values()->all();
            $q->whereIn('employees.id', $ids ?: [0]);
        }

        // ค่าเริ่มต้นเหมือนเมนูข้อมูลลูกจ้าง: ไม่รวมคนที่แจ้งออก / ถูกยกเลิกในมติลงทะเบียน
        // (นัดในปฏิทินรวม: ใครที่ปฏิทินแสดงก็นับ เช่น คนแจ้งออกที่มีนัดแจ้งเข้าใน Workflow)
        // (ค้นในมติ: ไม่ตัดคนที่ถูกยกเลิกในมติ เพราะสถานะของมติบอกอยู่แล้ว — ตัดเฉพาะคนแจ้งออก)
        if ($calendar) {
            // ไม่ตัดใคร
        } elseif (! empty($f['resolution_tab']) && empty($f['include_inactive'])) {
            $q->whereNull('terminated_at');
        } elseif (empty($f['include_inactive'])) {
            $q->whereNull('terminated_at')
                ->where(fn ($w) => $w->whereNotIn('status', ['registration_cancelled'])->orWhereNull('status'));
        }
        if (! empty($f['employer_id'])) {
            $q->where('employer_id', $f['employer_id']);
        }
        if (! empty($f['employer'])) {
            $term = '%'.$f['employer'].'%';
            $q->whereHas('employer', fn ($e) => $e->where('employerNameTh', 'like', $term)
                ->orWhere('employerNameEn', 'like', $term)->orWhere('name_suffix', 'like', $term));
        }
        if (! empty($f['q'])) {
            $term = '%'.$f['q'].'%';
            $q->where(fn ($w) => $w->where('employeeNameTh', 'like', $term)
                ->orWhere('employeeNameEn', 'like', $term)
                ->orWhere('name_suffix', 'like', $term)
                ->orWhere('employeePassport', 'like', $term)
                ->orWhere('pinkCardNo', 'like', $term)
                ->orWhere('employeeWorkPermit', 'like', $term)
                ->orWhere('employee_id_number', 'like', $term));
        }
        if (! empty($f['missing_field'])) {
            $col = self::FIELDS[$f['missing_field']][0];
            $q->where(fn ($w) => $w->whereNull($col)->orWhere($col, '')->orWhere($col, 'N/A')->orWhere($col, '-'));
        }
        if (! empty($f['no_file'])) {
            foreach (self::FILES[$f['no_file']][0] as $col) {
                $q->where(fn ($w) => $w->whereNull($col)->orWhere($col, ''));
            }
        }
        if (! empty($f['nationality'])) {
            $q->where('employeeNationality', 'like', '%'.$f['nationality'].'%');
        }
        if (! empty($f['doc'])) {
            $col = self::DOCS[$f['doc']][0];
            $today = Carbon::today()->toDateString();
            if (! empty($f['expires_on'])) {
                $q->whereDate($col, $f['expires_on']);
            } elseif (! empty($f['missing'])) {
                $q->whereNull($col);
            } elseif (! empty($f['expired'])) {
                $q->whereNotNull($col)->where($col, '<', $today);
            } elseif (isset($f['within_days'])) {
                $q->whereNotNull($col)->whereBetween($col, [$today, Carbon::today()->addDays($f['within_days'])->toDateString()]);
            }
            $q->orderBy($col);
        } else {
            $q->orderBy('employer_id')->orderBy('id');
        }

        return $q;
    }

    /** แถวสำหรับตาราง/Excel (เฉพาะคอลัมน์ที่จำเป็น) */
    public static function row(Employee $e, ?string $doc, array $f = []): array
    {
        $r = [
            'id' => $e->id,
            'name' => trim(($e->employeeNameEn ?: $e->employeeNameTh).' '.($e->name_suffix ?? '')),
            'name_th' => $e->employeeNameTh,
            'employer' => $e->employer?->display_name,
            'employer_id' => $e->employer_id,
            'nationality' => $e->employeeNationality,
            'passport' => $e->employeePassport,
            'status' => self::statusText($e),
        ];
        if ($doc) {
            $col = self::DOCS[$doc][0];
            $date = $e->{$col} ? Carbon::parse($e->{$col}) : null;
            $r['expiry'] = $date?->format('d/m/Y');
            $r['days_left'] = $date ? Carbon::today()->diffInDays($date, false) : null;
        }
        if (! empty($f['resolution_tab'])) {                    // ในแท็บมติ: ขั้นปัจจุบัน + วันนัดของแท็บ
            $r += self::resolutionInfo($e, (int) $f['resolution_tab']);
        }

        return $r;
    }

    /** ขั้นสูงสุดที่ติ๊กในแท็บมติ + วันนัดของแท็บนั้น */
    public static function resolutionInfo(Employee $e, int $tabId): array
    {
        $top = DB::table('employee_registration_status')->join('registration_steps', 'employee_registration_status.registration_step_id', '=', 'registration_steps.id')
            ->where('employee_registration_status.employee_id', $e->id)->where('registration_steps.resolution_tab_id', $tabId)
            ->orderByDesc('registration_steps.order')->first(['registration_steps.order', 'registration_steps.name']);
        $ap = \App\Models\EmployeeAppointment::where('employee_id', $e->id)->where('resolution_tab_id', $tabId)->first();

        return [
            'step' => $top ? $top->order.'. '.$top->name : 'ยังไม่เริ่ม',
            'appointment' => $ap?->appointment_date ? Carbon::parse($ap->appointment_date)->format('d/m/Y H:i') : '',
            'appointment_location' => (string) ($ap?->appointment_location ?? ''),
        ];
    }

    public static function statusText(Employee $e): string
    {
        return match (true) {
            method_exists($e, 'trashed') && $e->trashed() => 'อยู่ในถังขยะ',
            (bool) $e->terminated_at => 'แจ้งออกแล้ว',
            $e->status === 'registration_cancelled' => 'ถูกยกเลิกในมติลงทะเบียน',
            $e->status === 'registration_pending' => 'มติลงทะเบียน: ยังไม่เสร็จ',
            $e->status === 'registration_completed' => 'มติลงทะเบียน: เสร็จแล้ว',
            $e->status === 'renewal_pending' => 'มติต่ออายุ: ยังไม่เสร็จ',
            $e->status === 'renewal_completed' => 'มติต่ออายุ: เสร็จแล้ว',
            $e->status === 'renewal_cancelled' => 'มติต่ออายุ: ยกเลิก',
            default => 'ปกติ',
        };
    }

    /** คำอธิบายตัวกรองเป็นภาษาไทย (ใช้เป็นหัวรายงาน/ชื่อไฟล์) */
    public static function describe(array $f): string
    {
        $p = [];
        if (! empty($f['employer'])) {
            $p[] = 'นายจ้าง "'.$f['employer'].'"';
        } elseif (! empty($f['employer_id']) && ($er = \App\Models\Employer::find($f['employer_id']))) {
            $p[] = 'นายจ้าง "'.($er->display_name).'"';
        }
        if (! empty($f['doc'])) {
            $label = self::DOCS[$f['doc']][1];
            $p[] = match (true) {
                ! empty($f['expires_on']) => "{$label}หมดอายุวันที่ ".Carbon::parse($f['expires_on'])->format('d/m/Y'),
                ! empty($f['missing']) => "ยังไม่มีข้อมูล{$label}",
                ! empty($f['expired']) => "{$label}หมดอายุแล้ว",
                isset($f['within_days']) => "{$label}หมดอายุภายใน {$f['within_days']} วัน",
                default => $label,
            };
        }
        if (! empty($f['resolution_tab'])) {
            $tab = ResolutionTab::find($f['resolution_tab']);
            $label = ['pending' => ' (ยังไม่เสร็จ)', 'completed' => ' (เสร็จแล้ว)', 'cancelled' => ' (ยกเลิก)'][$f['resolution_status'] ?? ''] ?? '';
            $p[] = ($tab ? ($tab->type === 'renewal' ? 'มติต่ออายุ' : 'มติลงทะเบียน').' แท็บ "'.$tab->name.'"' : 'มติ #'.$f['resolution_tab']).$label;
            if (isset($f['resolution_step'])) {
                $p[] = $f['resolution_step'] === 0 ? 'ยังไม่เริ่มขั้นแรก' : 'อยู่ขั้น '.$f['resolution_step'];
            }
            if (! empty($f['appointment_on'])) {
                $p[] = 'นัดวันที่ '.Carbon::parse($f['appointment_on'])->format('d/m/Y');
            }
            if (isset($f['appointment_within_days'])) {
                $p[] = 'มีนัดภายใน '.$f['appointment_within_days'].' วัน';
            }
            if (! empty($f['missing_appointment'])) {
                $p[] = 'ยังไม่มีวันนัด';
            }
            if (! empty($f['billed'])) {
                $p[] = $f['billed'] === 'yes' ? 'นายจ้างวางบิลในแท็บนี้แล้ว' : 'นายจ้างยังไม่ได้วางบิลในแท็บนี้';
            }
        }
        if (! empty($f['appointment_bad_date'])) {
            $p[] = 'วันที่นัดอ่านไม่ออก (ระบุเป็น วัน/เดือน/ปี)';
        } elseif (! empty($f['appointment_from'])) {
            $a = Carbon::parse($f['appointment_from'])->format('d/m/Y');
            $b = Carbon::parse($f['appointment_to'])->format('d/m/Y');
            $p[] = 'มีนัดในปฏิทินนัดหมายรวม (ทุกเมนู) '.($a === $b ? 'วันที่ '.$a : "ระหว่าง {$a} – {$b}");
        }
        if (! empty($f['missing_field'])) {
            $p[] = 'ยังไม่ได้กรอก'.self::FIELDS[$f['missing_field']][1];
        }
        if (! empty($f['no_file'])) {
            $p[] = 'ยังไม่ได้แนบ'.self::FILES[$f['no_file']][1];
        }
        if (! empty($f['nationality'])) {
            $p[] = 'สัญชาติ '.$f['nationality'];
        }
        if (! empty($f['q'])) {
            $p[] = 'ค้นหา "'.$f['q'].'"';
        }
        if (! empty($f['include_inactive'])) {
            $p[] = 'รวมคนที่แจ้งออก/ยกเลิก';
        }

        return $p ? implode(' · ', $p) : 'ลูกจ้างทั้งหมด';
    }
}
