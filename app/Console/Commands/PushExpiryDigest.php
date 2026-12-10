<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Middleware\ConfineToLaborModule;
use App\Models\PushToken;
use App\Models\User;
use App\Services\ExpoPushService;
use App\Services\SuperAdminService;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Mobile app: each morning, a push to everyone whose phone receives
 * notifications and who can open the Notifications menu — how many expiry
 * items they have, counted exactly like their Notifications screen (same
 * employer / caretaker scoping). Nobody with 0 items gets a push.
 */
class PushExpiryDigest extends Command
{
    protected $signature = 'app:push-expiry-digest';

    protected $description = 'Push each mobile app user a summary of their expiry notifications';

    public function handle(ExpoPushService $push, SuperAdminService $superAdmin): int
    {
        if (! ExpoPushService::enabled() || ! $superAdmin->isVisible('notifications')) {
            $this->info('Push notifications or the Notifications menu are turned off.');

            return self::SUCCESS;
        }

        $users = User::whereIn('id', PushToken::select('user_id'))->get()
            ->filter(fn (User $u) => $u->can('view-notifications') && ! $u->hasAnyRole(ConfineToLaborModule::LABOR_ROLES));

        $sent = 0;
        foreach ($users as $user) {
            // Count as this user (the scoping in getFilteredQuery() reads the signed-in user).
            Auth::setUser($user);
            $tabs = collect(app(NotificationController::class)->summary(new Request)->getData(true)['tabs'] ?? [])
                ->where('count', '>', 0)->sortByDesc('count')->values();
            $total = $tabs->sum('count');
            if ($total === 0) {
                continue;
            }
            $sent += $push->toUsers([$user], fn () => [
                'title' => __('Expiring documents'),
                'body' => __(':count items to check', ['count' => number_format($total)]).' · '
                    .$tabs->take(3)->map(fn ($t) => $t['title'].' '.$t['count'])->implode(', '),
                'data' => ['kind' => 'notifications'],
            ]);
        }
        Auth::forgetUser();

        $this->info("Sent to {$sent} phone(s).");

        return self::SUCCESS;
    }
}
