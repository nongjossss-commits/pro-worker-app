<?php

namespace App\Services\Expenses;

use App\Models\EmployeeExpense;
use App\Models\EmployeeRenewalLink;
use App\Models\EmployeeRequestNumber;
use App\Models\ProductionItem;
use App\Models\RegistrationStep;

/**
 * The job card of an expense, as shown on the claim page (2026-12-23 owner):
 * the request number + RA number to copy, and the card's steps to tick right
 * there — through the SAME endpoints as the menu (Workflow / Pre-Production /
 * Registration / Renewal), so a tick here is the tick in the menu.
 *
 * Returns null when the card is gone. Read-only otherwise: ticking is done by
 * the browser posting to 'toggle_url' with {step_id, completed}.
 */
class ClaimWorkCard
{
    /**
     * @return array{request_no: ?string, ra_no: ?string, steps: array<int, array{id:int,name:string,color:?string,done:bool}>,
     *               toggle_url: ?string, note: ?string, card_url: ?string}|null
     */
    public static function for(EmployeeExpense $e): ?array
    {
        $emp = $e->employee;
        if (! $emp) {
            return null;
        }
        $ra = trim((string) ($emp->name_list_number ?? '')) ?: null;

        if ($e->context_type === 'production_item') {
            $item = ProductionItem::with(['order.workType', 'completedWorkTypeSteps'])->find($e->context_id);
            if (! $item || ! $item->order || ! $item->order->workType) {
                return null;
            }
            $wt = $item->order->workType;
            $steps = $item->order->status === 'pre_production' ? $wt->preparationSteps : $wt->workflowSteps;
            $done = $item->completedWorkTypeSteps->pluck('id')->all();
            $note = null;
            $url = route('workflow.step.toggle', $item->id);
            // tab 5 "notify-in report": the steps are ticked on the employer card for everyone (WorkflowController::toggleStep)
            if (method_exists($wt, 'isNotifyInReport') && $wt->isNotifyInReport()) {
                $url = null;
                $note = __('In this tab, tick the step on the employer card.');
            }

            return [
                'request_no' => trim((string) ($item->request_number ?? '')) ?: null,
                'ra_no' => $ra,
                'steps' => self::steps($steps, $done),
                'toggle_url' => $url,
                'note' => $note,
                'card_url' => $e->cardUrl(),
            ];
        }

        if (in_array($e->context_type, ['registration', 'renewal'], true)) {
            $tabId = (int) $e->context_id;
            $q = RegistrationStep::query()->where('resolution_tab_id', $tabId)->orderBy('order');
            $e->context_type === 'registration' ? $q->registration() : $q->renewal();
            $done = $emp->registrationSteps()->pluck('registration_steps.id')->all();
            if ($e->context_type === 'registration') {
                $url = route('production.registration.progress.update', [$tabId, $emp->id]);
            } else {
                // an employee listed here through a link from another tab ticks through the link (same pivot)
                $link = EmployeeRenewalLink::where('employee_id', $emp->id)->where('resolution_tab_id', $tabId)->first();
                $url = $link
                    ? route('production.renewal.link.progress.update', [$tabId, $link->id])
                    : route('production.renewal.progress.update', [$tabId, $emp->id]);
            }

            return [
                'request_no' => trim((string) (EmployeeRequestNumber::where('employee_id', $emp->id)->where('resolution_tab_id', $tabId)->value('request_number') ?? '')) ?: null,
                'ra_no' => $ra,
                'steps' => self::steps($q->get(), $done),
                'toggle_url' => $url,
                'note' => null,
                'card_url' => $e->cardUrl(),
            ];
        }

        return null;
    }

    private static function steps($steps, array $done): array
    {
        return collect($steps)->map(fn ($s) => [
            'id' => (int) $s->id, 'name' => (string) $s->name, 'color' => $s->color ?? null, 'done' => in_array($s->id, $done),
        ])->values()->all();
    }
}
