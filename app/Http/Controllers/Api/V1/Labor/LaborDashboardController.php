<?php

namespace App\Http\Controllers\Api\V1\Labor;

use App\Http\Controllers\Labor\LaborDashboardController as WebLaborDashboardController;
use App\Models\LaborChargeType;
use App\Models\LaborTeam;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pro Walker Labor dashboard for the mobile app — the same numbers and the
 * same "who sees what" rules as the web page (labor/dashboard.blade.php).
 *
 * It extends the web controller and reuses its calculations
 * (teamSummary / memberSummary / recentActivity / totalBooksBalance) so
 * the app and the website can never show different totals. Only the
 * output changes: JSON instead of a Blade view.
 */
class LaborDashboardController extends WebLaborDashboardController
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasLaborPosition('labor-member')) {
            $member = $user->laborTeamMember;
            abort_unless($member, 403, 'บัญชีนี้ยังไม่ได้ถูกจับคู่กับข้อมูลลูกทีมใด กรุณาติดต่อ Super Admin');

            return response()->json([
                'mode' => 'own-member-only',
                'own_member' => $this->memberJson(
                    $this->memberSummary($member->id),
                    $this->memberRecentActivity($member->id)
                ),
            ]);
        }

        if ($user->hasLaborPosition('labor-team')) {
            abort_unless($user->labor_team_id, 403, 'บัญชีนี้ยังไม่ได้ผูกกับทีมงานใด กรุณาติดต่อ Super Admin');

            return response()->json([
                'mode' => 'own-team-only',
                'own_team' => $this->teamJson(
                    $this->teamSummary($user->labor_team_id),
                    $this->recentActivity($user->labor_team_id)
                ),
            ]);
        }

        $chargeTypeStats = LaborChargeType::nationalityStats();

        $data = [
            'mode' => 'overview',
            'teams' => LaborTeam::orderBy('name')->get()
                ->map(fn ($team) => $this->teamJson($this->teamSummary($team->id)))
                ->values(),
            'can_manage' => $user->can('manage-labor-ledger'),
            'recent_activity' => $this->activityJson($this->recentActivity(null)),
            'books_balance' => $this->totalBooksBalance(),
            'charge_type_stats' => $chargeTypeStats->map(fn ($row) => array_merge($row, [
                'type' => ['id' => $row['type']->id, 'name' => $row['type']->name],
            ]))->values(),
            'charge_type_grand_total' => (float) $chargeTypeStats->sum('total'),
        ];

        if ($user->hasLaborPosition('labor-shareholder') && $user->labor_team_id) {
            $data['mode'] = 'overview-plus-own-team';
            $data['own_team'] = $this->teamJson(
                $this->teamSummary($user->labor_team_id),
                $this->recentActivity($user->labor_team_id)
            );
        }

        return response()->json($data);
    }

    protected function teamJson(array $summary, $recentActivity = null): array
    {
        $json = [
            'team' => [
                'id' => $summary['team']->id,
                'name' => $summary['team']->name,
                'is_active' => (bool) $summary['team']->is_active,
            ],
            'billed' => $summary['billed'],
            'paid' => $summary['paid'],
            'outstanding' => $summary['outstanding'],
            'members' => $summary['members']->map(fn ($m) => [
                'id' => $m->id,
                'name' => $m->name,
                'is_active' => (bool) $m->is_active,
            ])->values(),
        ];

        if ($recentActivity !== null) {
            $json['recent_activity'] = $this->activityJson($recentActivity);
        }

        return $json;
    }

    protected function memberJson(array $summary, $recentActivity): array
    {
        return [
            'member' => [
                'id' => $summary['member']->id,
                'name' => $summary['member']->name,
                'team_name' => $summary['member']->team?->name,
            ],
            'billed' => $summary['billed'],
            'paid' => $summary['paid'],
            'outstanding' => $summary['outstanding'],
            'recent_activity' => $this->activityJson($recentActivity),
        ];
    }

    /** Web rows carry a "link" to a web page — the app has its own screens. */
    protected function activityJson($rows): array
    {
        return collect($rows)->map(function ($row) {
            unset($row['link']);
            $row['date'] = $row['date'] ? \Illuminate\Support\Carbon::parse($row['date'])->toDateString() : null;

            return $row;
        })->values()->all();
    }
}
