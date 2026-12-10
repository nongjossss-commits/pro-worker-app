<?php

namespace App\Services\AiAssistant;

use App\Models\Employer;
use App\Models\ProductionItem;
use App\Models\WorkType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * ผู้ช่วย AI ดูงานใน Workflow / Pre-Production (Jarvis ระยะ 5, 2026-12-10) — อ่านอย่างเดียว ตามสิทธิ์ผู้ถาม
 * ลูกจ้าง 1 คนในการ์ดงาน = ProductionItem · การ์ด = ProductionOrder (นายจ้าง + ประเภทงาน)
 * ขั้นปัจจุบัน = ขั้นสูงสุดที่ติ๊กแล้ว (เหมือนป้ายขั้นในหน้า Workflow)
 */
class WorkflowQuery
{
    public const STATUSES = ['active', 'not_started', 'completed', 'cancelled', 'all'];

    public static function normalize(array $in): array
    {
        $f = [];
        $f['stage'] = ($in['stage'] ?? '') === 'pre_production' ? 'pre_production' : 'workflow';
        $f['status'] = in_array($in['status'] ?? '', self::STATUSES, true) ? $in['status'] : 'active';
        if (! empty($in['employer_id']) && is_numeric($in['employer_id'])) {
            $f['employer_id'] = (int) $in['employer_id'];
        } elseif (! empty($in['employer'])) {
            $f['employer'] = mb_substr(trim((string) $in['employer']), 0, 80);
        }
        if (! empty($in['work_type'])) {
            $wt = is_numeric($in['work_type']) ? WorkType::find((int) $in['work_type'])
                : WorkType::query()->get(['id', 'name'])->first(fn ($w) => mb_stripos($w->name, trim((string) $in['work_type'])) !== false);
            $f['work_type'] = $wt?->id ?? -1;
        }
        if (isset($in['step']) && $in['step'] !== '' && $in['step'] !== null) {
            $f['step'] = is_numeric($in['step']) ? (int) $in['step'] : mb_substr(trim((string) $in['step']), 0, 80);
        }
        if (in_array($in['missing'] ?? '', ['request_number', 'appointment'], true)) {
            $f['missing'] = $in['missing'];
        }
        if (! empty($in['appointment_on']) && ($d = SheetMapper::date((string) $in['appointment_on']))) {
            $f['appointment_on'] = $d;
        }
        if (isset($in['appointment_within_days']) && is_numeric($in['appointment_within_days'])) {
            $f['appointment_within_days'] = max(0, min(365, (int) $in['appointment_within_days']));
        }
        if (! empty($in['request_number'])) {
            $f['request_number'] = preg_replace('/\D/', '', (string) $in['request_number']);
        }
        if (! empty($in['q'])) {
            $f['q'] = mb_substr(trim((string) $in['q']), 0, 80);
        }

        return $f;
    }

    public static function build(array $f): Builder
    {
        $q = ProductionItem::query()->visibleToUser()->shownOnCard()
            ->with(['order.employer:id,employerNameTh,employerNameEn', 'order.workType:id,name', 'employee:id,employeeNameEn,employeeNameTh,employeePassport',
                'completedWorkTypeSteps:id,name,order'])
            ->whereHas('order', function ($o) use ($f) {
                $f['stage'] === 'pre_production' ? $o->where('status', 'pre_production') : $o->where('status', '!=', 'pre_production');
                if (! empty($f['employer_id'])) {
                    $o->where('employer_id', $f['employer_id']);
                }
                if (! empty($f['employer'])) {
                    $o->whereHas('employer', fn ($e) => $e->where(fn ($w) => $w->where('employerNameTh', 'like', '%'.$f['employer'].'%')->orWhere('employerNameEn', 'like', '%'.$f['employer'].'%')));
                }
                if (! empty($f['work_type'])) {
                    $o->where('work_type_id', $f['work_type']);
                }
                if (in_array($f['status'], ['active', 'not_started'], true)) {
                    $o->whereNotIn('status', ['cancelled', 'completed']);
                }
            });
        match ($f['status']) {
            'active' => $q->whereNotIn('production_items.status', ['cancelled', 'completed']),
            'not_started' => $q->where('production_items.status', 'pending')->whereDoesntHave('completedWorkTypeSteps', fn ($s) => $s->where('order', 1)),
            'completed' => $q->where('production_items.status', 'completed'),
            'cancelled' => $q->where(fn ($w) => $w->where('production_items.status', 'cancelled')->orWhereHas('order', fn ($o) => $o->where('status', 'cancelled'))),
            default => null,
        };
        if (isset($f['step'])) {
            // ขั้นปัจจุบัน = ขั้นสูงสุดที่ติ๊กแล้ว (เลขลำดับขั้น หรือชื่อขั้น)
            $top = '(SELECT work_type_steps.%s FROM production_item_step JOIN work_type_steps ON production_item_step.work_type_step_id = work_type_steps.id'
                .' WHERE production_item_step.production_item_id = production_items.id ORDER BY work_type_steps.`order` DESC LIMIT 1)';
            is_int($f['step']) ? $q->whereRaw(sprintf($top, '`order`').' = ?', [$f['step']])
                : $q->whereRaw(sprintf($top, 'name').' LIKE ?', ['%'.$f['step'].'%']);
        }
        if (($f['missing'] ?? null) === 'request_number') {
            $q->where(fn ($w) => $w->whereNull('request_number')->orWhere('request_number', ''));
        }
        if (($f['missing'] ?? null) === 'appointment') {
            $q->whereNull('appointment_date');
        }
        if (! empty($f['appointment_on'])) {
            $q->whereDate('appointment_date', $f['appointment_on']);
        }
        if (isset($f['appointment_within_days'])) {
            $q->whereBetween('appointment_date', [now()->startOfDay(), now()->addDays($f['appointment_within_days'])->endOfDay()]);
        }
        if (! empty($f['request_number'])) {
            $q->where('request_number', 'like', '%'.$f['request_number'].'%');
        }
        if (! empty($f['q'])) {
            $t = '%'.$f['q'].'%';
            $q->whereHas('employee', fn ($e) => $e->where(fn ($w) => $w->where('employeeNameEn', 'like', $t)->orWhere('employeeNameTh', 'like', $t)->orWhere('employeePassport', 'like', $t)));
        }

        return $q->orderByRaw('appointment_date IS NULL')->orderBy('appointment_date')->orderByDesc('production_items.id');
    }

    public static function row(ProductionItem $i): array
    {
        $o = $i->order;
        $top = $i->completedWorkTypeSteps->sortByDesc('order')->first();
        $er = $o?->employer;

        return [
            'item_id' => $i->id,
            'card_id' => $o?->id,
            'name' => $i->employee->employeeNameEn ?? $i->employee->employeeNameTh ?? '(ไม่มีลูกจ้าง)',
            'passport' => $i->employee->employeePassport ?? '',
            'employer' => $er ? ($er->employerNameTh ?: $er->employerNameEn) : '',
            'work_type' => $o?->workType?->name ?? '',
            'step' => $top ? $top->order.'. '.$top->name : 'ยังไม่เริ่ม',
            'status' => ['pending' => 'กำลังทำ', 'active' => 'กำลังทำ', 'completed' => 'เสร็จแล้ว', 'cancelled' => 'ยกเลิก'][$i->status] ?? (string) $i->status,
            'request_number' => (string) ($i->request_number ?? ''),
            'appointment' => $i->appointment_date ? Carbon::parse($i->appointment_date)->format('d/m/Y H:i') : '',
            'appointment_location' => (string) ($i->appointment_location ?? ''),
        ];
    }

    public static function describe(array $f): string
    {
        $p = [$f['stage'] === 'pre_production' ? 'Pre-Production' : 'Workflow'];
        $p[] = ['active' => 'งานที่ยังไม่เสร็จ', 'not_started' => 'ยังไม่เริ่ม', 'completed' => 'เสร็จแล้ว', 'cancelled' => 'ยกเลิก', 'all' => 'ทุกสถานะ'][$f['status']];
        if (! empty($f['employer_id'])) {
            $e = Employer::find($f['employer_id']);
            $p[] = 'นายจ้าง '.($e ? ($e->employerNameTh ?: $e->employerNameEn) : '#'.$f['employer_id']);
        }
        if (! empty($f['employer'])) {
            $p[] = 'นายจ้างชื่อมีคำว่า "'.$f['employer'].'"';
        }
        if (! empty($f['work_type'])) {
            $p[] = 'ประเภทงาน '.(WorkType::find($f['work_type'])->name ?? '(ไม่พบประเภทงานนี้)');
        }
        if (isset($f['step'])) {
            $p[] = 'อยู่ขั้น '.$f['step'];
        }
        if (($f['missing'] ?? null) === 'request_number') {
            $p[] = 'ยังไม่มีเลขที่คำขอ';
        }
        if (($f['missing'] ?? null) === 'appointment') {
            $p[] = 'ยังไม่มีวันนัด';
        }
        if (! empty($f['appointment_on'])) {
            $p[] = 'นัดวันที่ '.Carbon::parse($f['appointment_on'])->format('d/m/Y');
        }
        if (isset($f['appointment_within_days'])) {
            $p[] = 'มีนัดภายใน '.$f['appointment_within_days'].' วัน';
        }
        if (! empty($f['request_number'])) {
            $p[] = 'เลขคำขอ '.$f['request_number'];
        }
        if (! empty($f['q'])) {
            $p[] = 'ค้น "'.$f['q'].'"';
        }

        return implode(' · ', $p);
    }
}
