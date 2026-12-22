<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\ProductionItem;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * นัดหมายรวมทุกเมนู (ปฏิทินนัดหมายรวม) — มติลงทะเบียน + มติต่ออายุ + Workflow / Pre-Production
 * แหล่งเดียวที่ทั้งป๊อปอัปปฏิทิน (AppointmentReminderController::appointmentsByDate) และผู้ช่วย AI ใช้ (2026-12-21)
 * → ตัวเลขของ AI ตรงกับที่หน้าจอแสดงเสมอ · กฎเดิมของปฏิทินทุกข้อ (ยังไม่ทำเครื่องหมายเสร็จสิ้น, ยังอยู่ในแท็บ, สิทธิ์เห็นนายจ้าง)
 */
class AppointmentFeed
{
    public const LABELS = ['registration' => 'มติลงทะเบียน', 'renewal' => 'มติต่ออายุ', 'workflow' => 'Workflow'];

    /** เฉพาะนัดของคนที่ยังอยู่ในแท็บนั้น (ย้ายมาจาก AppointmentReminderController) */
    public static function stillInTab($query, string $type): void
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

    /**
     * นัดทุกเมนูในช่วงวันที่ (รวมวันสุดท้าย) ของผู้ใช้ที่ล็อกอินอยู่ เรียงตามเวลานัด
     *
     * @return Collection<int, object>
     */
    public static function items(Carbon $from, Carbon $to): Collection
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();
        $user = auth()->user();
        $items = collect();

        foreach (['registration', 'renewal'] as $type) {
            // join ผ่าน employee_appointments (ไม่ใช่ resolution_tab_id ของลูกจ้าง) → นัดของคนที่อยู่ 2 แท็บก็มาด้วย
            $query = Employee::query()
                ->join('employee_appointments', 'employee_appointments.employee_id', '=', 'employees.id')
                ->join('resolution_tabs', 'resolution_tabs.id', '=', 'employee_appointments.resolution_tab_id')
                ->where('resolution_tabs.type', $type);
            self::stillInTab($query, $type);
            if ($user?->can('manage-tickets')) {
                $query->withoutGlobalScope('employerTenancy');
            }
            $query->select(
                'employees.*',
                'employee_appointments.resolution_tab_id as resolution_tab_id',
                'employee_appointments.appointment_date as appointment_date',
                'employee_appointments.appointment_location as appointment_location',
                'employee_appointments.appointment_completed_at as appointment_completed_at',
                'resolution_tabs.name as appt_tab_name'
            )
                ->whereBetween('employee_appointments.appointment_date', [$from, $to])
                ->whereNull('employee_appointments.appointment_completed_at')
                ->with(['employer'])
                ->orderBy('employee_appointments.appointment_date')
                ->get()
                ->each(function ($employee) use (&$items, $type) {
                    $items->push((object) [
                        'source' => $type,
                        'source_label' => self::LABELS[$type],
                        'employee_id' => $employee->id,
                        'employer_id' => $employee->employer_id,
                        'name_th' => $employee->employeeNameTh,
                        'name_en' => $employee->employeeNameEn,
                        'title_th' => $employee->employeeTitleTh,
                        'title_en' => $employee->employeeTitleEn,
                        'passport' => $employee->employeePassport,
                        'photo_url' => $employee->photo_url,
                        'company' => $employee->employer->employerNameTh ?? '-',
                        'employer_display' => $employee->employer?->display_name ?? '-',
                        'appointment_date' => $employee->appointment_date,
                        'appointment_location' => $employee->appointment_location,
                        'work' => $employee->appt_tab_name,
                        'share_context' => 'tab:'.$employee->resolution_tab_id,
                        'resolution_tab_id' => $employee->resolution_tab_id,
                        'link' => route($type === 'registration' ? 'production.registration.index' : 'production.renewal.index', ['resolutionTab' => $employee->resolution_tab_id]),
                    ]);
                });
        }

        $wf = ProductionItem::whereBetween('appointment_date', [$from, $to])
            ->where('status', '!=', 'cancelled')
            ->whereNull('appointment_completed_at');
        // ProductionItem ไม่มี tenancy scope ของตัวเอง — ProductionItem::scopeVisibleToUser()
        if (! $user?->can('manage-tickets')) {
            $wf->visibleToUser();
        }
        $wf->with(['employee', 'order.employer', 'order.workType'])
            ->get()
            ->each(function ($item) use (&$items) {
                $employee = $item->employee;
                $items->push((object) [
                    'source' => 'workflow',
                    'source_label' => self::LABELS['workflow'],
                    'employee_id' => $employee->id ?? null,
                    'employer_id' => $item->order->employer_id ?? null,
                    'name_th' => $employee->employeeNameTh ?? null,
                    'name_en' => $employee->employeeNameEn ?? null,
                    'title_th' => $employee->employeeTitleTh ?? null,
                    'title_en' => $employee->employeeTitleEn ?? null,
                    'passport' => $employee->employeePassport ?? null,
                    'photo_url' => $employee->photo_url ?? null,
                    'company' => $item->order->employer->employerNameTh ?? '-',
                    'employer_display' => $item->order?->employer?->display_name ?? '-',
                    'appointment_date' => $item->appointment_date,
                    'appointment_location' => $item->appointment_location,
                    'work' => trim(($item->order?->status === 'pre_production' ? 'Pre-Production · ' : '').($item->order?->workType?->name ?? '')),
                    'share_context' => 'item:'.$item->id,
                    'item_id' => $item->id,
                    'link' => route('workflow.index'),
                ]);
            });

        return $items->sortBy('appointment_date')->values();
    }
}
