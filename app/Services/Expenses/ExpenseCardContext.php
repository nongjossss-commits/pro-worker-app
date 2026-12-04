<?php

namespace App\Services\Expenses;

use App\Models\Employee;
use App\Models\EmployeeRenewalLink;
use App\Models\ProductionItem;
use App\Models\ResolutionTab;
use App\Models\WorkType;
use Illuminate\Validation\ValidationException;

/**
 * The job card a work expense belongs to (2026-11-27):
 *   production_item + item id  → Pre-Production / Workflow card
 *   registration + tab id      → Registration Resolution card
 *   renewal + tab id           → Renewal Resolution card (own or linked employee)
 * Expenses can be added while the card is open (not finished / cancelled).
 */
class ExpenseCardContext
{
    public function __construct(
        public Employee $employee,
        public string $type,
        public int $id,
        public string $menu,
        public string $label,
        public bool $open,
        public ?int $employerId,
        public string $tab = '',   // work type slug (Pre-Production / Workflow) or tab id — for the selection-bar tools
    ) {
    }

    /** The card a button on the page points at. 422 when it doesn't match. */
    public static function resolve(int $employeeId, string $type, int $id): self
    {
        $employee = Employee::find($employeeId);
        if (! $employee) {
            throw ValidationException::withMessages(['employee_id' => __('Employee not found.')]);
        }

        if ($type === 'production_item') {
            $item = ProductionItem::with(['order.workType'])->where('employee_id', $employee->id)->find($id);
            if (! $item || ! $item->order) {
                throw ValidationException::withMessages(['context_id' => __('This job card was not found for this employee.')]);
            }
            $pre = $item->order->status === 'pre_production';
            $menu = $pre ? 'pre_production' : 'workflow';
            $open = ! in_array($item->status, ['completed', 'cancelled'], true) && $item->order->status !== 'cancelled';
            $label = ($pre ? 'Pre-Production' : 'Workflow') . ' › ' . ($item->order->workType->name ?? '-');

            return new self($employee, $type, $item->id, $menu, $label, $open, $item->order->employer_id ?: $employee->employer_id, (string) ($item->order->workType->slug ?? ''));
        }

        if (in_array($type, ['registration', 'renewal'], true)) {
            $tab = ResolutionTab::withTrashed()->where('type', $type)->find($id);
            if (! $tab) {
                throw ValidationException::withMessages(['context_id' => __('This job card was not found for this employee.')]);
            }
            $status = null;
            if ($type === 'renewal') {
                $link = EmployeeRenewalLink::where('employee_id', $employee->id)->where('resolution_tab_id', $tab->id)->first();
                $status = $link?->status;
            }
            if ($status === null && (int) $employee->resolution_tab_id === (int) $tab->id && str_starts_with((string) $employee->status, $type . '_')) {
                $status = $employee->status;
            }
            if ($status === null) {
                throw ValidationException::withMessages(['context_id' => __('This employee is not on this tab.')]);
            }
            $open = ! in_array($status, [$type . '_completed', $type . '_cancelled'], true) && ! $tab->trashed();
            // stored with the expense and printed on the claim — Thai, like the claim PDF
            $label = ($type === 'registration' ? 'มติลงทะเบียน' : 'มติต่ออายุ') . ' › ' . $tab->name;

            return new self($employee, $type, $tab->id, $type, $label, $open, $employee->employer_id, (string) $tab->id);
        }

        throw ValidationException::withMessages(['context_type' => __('Unknown job card.')]);
    }

    /**
     * Link back to the job card an expense was recorded on (2026-12-04) — the
     * same deep links the status badges of the Employees menu use (the page
     * holding the card opens, the employer / employee highlighted). Null when
     * the card is gone. Read-only.
     */
    public static function cardUrl(string $type, int $id, int $employeeId, ?int $employerId): ?string
    {
        try {
            if ($type === 'production_item') {
                $item = ProductionItem::withTrashed()->with(['order' => fn ($q) => $q->withTrashed()->with('workType')])->find($id);
                if (! $item || ! $item->order) {
                    return null;
                }

                return route($item->order->status === 'pre_production' ? 'production.index' : 'workflow.index', [
                    'tab' => $item->order->workType->slug ?? '',
                    'order' => $item->production_order_id,
                    'item' => $item->id,
                    'highlight_employer_id' => $item->order->employer_id ?: $employerId,
                    'highlight_employee_id' => $employeeId,
                ]);
            }
            if (in_array($type, ['registration', 'renewal'], true)) {
                return route('production.' . $type . '.operations', [
                    'resolutionTab' => $id,
                    'highlight_employer_id' => $employerId,
                    'highlight_employee_id' => $employeeId,
                ]);
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }

    /**
     * The employee's open card in the menu / tab a selection was made on
     * (selection-bar tools): Pre-Production / Workflow by work type slug,
     * Registration / Renewal by tab id. Null when they have none open there.
     */
    public static function forSelection(int $employeeId, string $menu, string $tab): ?self
    {
        try {
            if (in_array($menu, ['pre_production', 'workflow'], true)) {
                $wt = WorkType::where('slug', $tab)->first() ?? (ctype_digit($tab) ? WorkType::find((int) $tab) : null);
                if (! $wt) {
                    return null;
                }
                $item = ProductionItem::where('employee_id', $employeeId)
                    ->whereNotIn('status', ['completed', 'cancelled'])
                    ->whereHas('order', function ($q) use ($wt, $menu) {
                        $q->where('work_type_id', $wt->id)->where('status', '!=', 'cancelled');
                        $menu === 'pre_production' ? $q->where('status', 'pre_production') : $q->where('status', '!=', 'pre_production');
                    })
                    ->orderByDesc('id')
                    ->first();

                return $item ? self::resolve($employeeId, 'production_item', $item->id) : null;
            }
            if (in_array($menu, ['registration', 'renewal'], true) && ctype_digit($tab)) {
                $ctx = self::resolve($employeeId, $menu, (int) $tab);

                return $ctx->open ? $ctx : null;
            }
        } catch (ValidationException $e) {
            return null;
        }

        return null;
    }
}
