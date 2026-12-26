<?php

namespace App\Services\Workflow;

use App\Models\Employee;
use App\Models\ProductionItem;
use App\Models\RegistrationStep;
use App\Models\ResolutionTab;

/**
 * Quick look at how far an employee is on ONE job card (2026-12-26 owner):
 * pointing at the status badge on an employee card (Employees, Notifications,
 * employer cards …) pops up that card's steps — ticked ones in the colour the
 * job card shows, the rest empty — without leaving the page.
 *
 * Read-only. The card is named the way the badges and share cards do it:
 * "item:{production item id}" (Workflow / Pre-Production) or
 * "tab:{resolution tab id}" (Registration / Renewal). Null = not this
 * employee's card (or gone).
 */
class JobCardSteps
{
    /**
     * @return array{title: string, menu: string, steps: array<int, array{name: string, done: bool, color: ?string}>, done: int, total: int}|null
     */
    public static function for(Employee $employee, string $context): ?array
    {
        if (! preg_match('/^(item|tab):(\d+)$/', trim($context), $m)) {
            return null;
        }

        return $m[1] === 'item' ? self::item($employee, (int) $m[2]) : self::tab($employee, (int) $m[2]);
    }

    private static function item(Employee $employee, int $itemId): ?array
    {
        $item = ProductionItem::with(['order.workType', 'completedWorkTypeSteps:work_type_steps.id'])
            ->where('employee_id', $employee->id)->find($itemId);
        if (! $item || ! $item->order || ! $item->order->workType) {
            return null;
        }
        $wt = $item->order->workType;
        $pre = $item->order->status === 'pre_production';
        $done = $item->completedWorkTypeSteps->pluck('id')->all();
        // Workflow steps have no colour of their own: a ticked one is green, as on the job card
        $steps = collect($pre ? $wt->preparationSteps : $wt->workflowSteps)
            ->map(fn ($s) => ['name' => (string) $s->name, 'done' => in_array($s->id, $done), 'color' => 'success']);

        return self::pack($wt->name ?? '', $pre ? __('Pre-Production') : __('Workflow'), $steps);
    }

    private static function tab(Employee $employee, int $tabId): ?array
    {
        $tab = ResolutionTab::find($tabId);
        if (! $tab || ! in_array($tab->type, ['registration', 'renewal'], true)) {
            return null;
        }
        // listed in this tab: as its own tab, or dual-listed into a Renewal tab (EmployeeRenewalLink)
        $inTab = (int) $employee->resolution_tab_id === $tabId
            || ($tab->type === 'renewal' && $employee->renewalLinks()->where('resolution_tab_id', $tabId)->exists());
        if (! $inTab) {
            return null;
        }
        $q = RegistrationStep::query()->where('resolution_tab_id', $tabId)->orderBy('order');
        $tab->type === 'registration' ? $q->registration() : $q->renewal();
        $stepList = $q->get();
        $done = $employee->registrationSteps()->whereIn('registration_steps.id', $stepList->pluck('id'))->pluck('registration_steps.id')->all();
        // the step's own colour (hex or a Bootstrap name) — a ticked step without one is blue, as on the job card
        $steps = $stepList->map(fn ($s) => ['name' => (string) $s->name, 'done' => in_array($s->id, $done), 'color' => $s->color ?: 'primary']);

        return self::pack($tab->name ?? '', $tab->type === 'registration' ? __('Registration Resolution') : __('Renewal Resolution'), $steps);
    }

    private static function pack(string $title, string $menu, $steps): array
    {
        $steps = collect($steps)->values();

        return ['title' => $title, 'menu' => $menu, 'steps' => $steps->all(),
            'done' => $steps->where('done', true)->count(), 'total' => $steps->count()];
    }
}
