<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\EmployeeRequestNumber;
use App\Models\ProductionItem;

/**
 * "เลขที่คำขอ" depends on WHERE the employee was picked (2026-12-01).
 *
 * Every working menu keeps its own number on its own job card, so one person can have
 * several at once:
 *  - Workflow / Pre-Production: on the job card — production_items.request_number
 *  - Registration / Renewal Resolution: per resolution tab — employee_request_numbers
 *    (employee_id + resolution_tab_id)
 *  - picked in the Employees menu (or anywhere without a job card): the employee
 *    record's own employees.request_number
 *
 * The context travels with the ticked employee ("item:{production item id}" or
 * "tab:{resolution tab id}" — the same strings the share cards use), so printing a
 * document fills the number of the card the user picked the person from.
 *
 * Read-only: nothing here ever writes a number. A card with no number gives an empty
 * value — never another menu's number (that would print a wrong request number).
 */
class RequestNumberContext
{
    /** @return array{0: ?string, 1: ?int} [kind ('item'|'tab'|null), id] */
    public static function parse(?string $context): array
    {
        if (! $context || ! preg_match('/^(item|tab):(\d+)$/', trim($context), $m)) {
            return [null, null];
        }

        return [$m[1], (int) $m[2]];
    }

    public static function resolve(Employee $employee, ?string $context): ?string
    {
        [$kind, $id] = self::parse($context);

        if ($kind === 'item') {
            // only a card of THIS employee counts (a wrong / foreign id falls back below)
            $item = ProductionItem::withTrashed()->where('id', $id)->where('employee_id', $employee->id)->first(['id', 'request_number']);
            if ($item) {
                return self::clean($item->request_number);
            }
        }

        if ($kind === 'tab') {
            return self::clean(EmployeeRequestNumber::where('employee_id', $employee->id)->where('resolution_tab_id', $id)->value('request_number'));
        }

        return self::clean($employee->getRawOriginal('request_number') ?? $employee->request_number);
    }

    private static function clean($v): ?string
    {
        $v = is_string($v) ? trim($v) : $v;

        return ($v === '' || $v === null) ? null : (string) $v;
    }
}
