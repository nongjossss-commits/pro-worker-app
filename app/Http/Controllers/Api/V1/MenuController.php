<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Middleware\Api\EnsureMenuAccess;
use App\Http\Middleware\ConfineToLaborModule;
use App\Models\SuperAdminSetting;
use App\Models\User;
use App\Services\SuperAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

/**
 * Which app menus this account may open — the app's home screen. Uses the
 * same permission + Super Admin menu-visibility rules as the website
 * sidebar (partials/sidebar-menu.blade.php). Still only a hint for the
 * app: every endpoint checks again on its own.
 */
class MenuController extends Controller
{
    /**
     * The website sidebar's groups, in the same order and with the same
     * names (partials/sidebar-menu.blade.php). Tickets is not in the app.
     */
    public const GROUPS = [
        'alerts' => 'Alerts & Checks',
        'data' => 'Records',
        'production' => 'P Production',
        'finance' => 'Finance & Sales',
        'system' => 'Settings & System',
    ];

    /**
     * app menu => [menu-settings key, permission check, sidebar group, website route].
     * Same order, rules and groups as the website sidebar. A website route
     * means the app has no screen of its own yet: the menu opens that
     * website page in the phone's browser.
     */
    public static function definitions(): array
    {
        $staffRoles = ['super-admin', 'admin', 'staff', 'caretaker', 'delegate'];
        $admins = fn (User $u) => $u->hasRole(['super-admin', 'admin']);
        $production = fn (User $u) => $u->hasRole(['super-admin', 'admin', 'staff', 'caretaker']);

        return [
            'dashboard' => ['dashboard', fn (User $u) => $u->can('view-dashboard'), null, null],

            'notifications' => ['notifications', fn (User $u) => $u->can('view-notifications'), 'alerts', null],
            'incomplete' => ['incomplete_data', fn (User $u) => $u->can('manage-tickets'), 'alerts', null],
            'duplicates' => ['duplicate_records', fn (User $u) => $u->can('manage-tickets'), 'alerts', 'admin.duplicate-records.index'],
            'attachment_sizes' => ['attachment_sizes', $admins, 'alerts', 'admin.attachment-sizes.index'],
            'logs' => ['activity_logs', $admins, 'alerts', null],

            'employers' => ['employers', fn (User $u) => $u->can('view-employers'), 'data', null],
            'employees' => ['employees', fn (User $u) => $u->can('view-employees'), 'data', null],
            'history' => ['employment_history', fn (User $u) => $u->can('view-employees'), 'data', null],
            'groups' => ['group_team', fn (User $u) => $u->can('view-employees'), 'data', null],
            'importers' => ['importers', fn (User $u) => $u->hasRole(['super-admin', 'admin', 'staff']) && $u->can('view-importers'), 'data', null],
            'agents' => ['agents', fn (User $u) => $u->hasRole(['super-admin', 'admin', 'staff']) && $u->can('view-agents'), 'data', null],
            'delegates' => ['delegates', fn (User $u) => $u->hasRole(['super-admin', 'admin', 'staff']) && $u->can('view-delegates'), 'data', null],

            'preproduction' => ['production', $production, 'production', null],
            'workflow' => ['workflow', $production, 'production', null],
            'registration' => ['registration_resolution', $production, 'production', null],
            'renewal' => ['renewal_resolution', $production, 'production', null],

            'finance' => ['finance', $admins, 'finance', null],
            'finance_books' => ['finance_books', $admins, 'finance', 'finance.books.index'],
            'wht_inbox' => ['wht_inbox', $admins, 'finance', 'finance.wht_inbox'],
            'bank_accounts' => ['bank_accounts', $admins, 'finance', 'finance.bank-accounts.index'],
            'expense_categories' => ['expense_categories', $admins, 'finance', 'finance.expense-categories.index'],
            'financial_profiles' => ['financial_profiles', $admins, 'finance', 'finance.profiles.builder'],
            'sales' => ['sales', fn (User $u) => $u->hasRole(['super-admin', 'admin', 'staff']), 'finance', null],

            'users' => ['user_management', fn (User $u) => $u->hasRole(['super-admin', 'admin']) && $u->can('manage-users'), 'system', null],
            'pdf_templates' => ['pdf_templates', fn (User $u) => $u->can('view-pdf-templates'), 'system', 'admin.pdf-templates.index'],
            'trash' => ['central_trash', fn (User $u) => $u->can('view-trash'), 'system', 'admin.trash.index'],
            'super_admin' => [null, fn (User $u) => $u->hasRole('super-admin'), 'system', 'super-admin.settings.index'],

            // Same rule ChatController applies (bottom tab, no group).
            'chat' => [null, fn (User $u) => ! ($u->hasRole('employer') && ! $u->hasRole($staffRoles))
                && ($u->can('use-chat') || $u->hasRole($staffRoles)), null, null],
        ];
    }

    /** Menu names exactly as the website shows them. */
    public const TITLES = [
        'dashboard' => 'Dashboard', 'notifications' => 'Notifications', 'incomplete' => 'Incomplete Data',
        'duplicates' => 'Duplicate Records', 'attachment_sizes' => 'Attachment File Sizes', 'logs' => 'Activity Logs',
        'employers' => 'Employers', 'employees' => 'Employees', 'history' => 'Employment History', 'groups' => 'Group & Team',
        'importers' => 'Importers', 'agents' => 'Agents', 'delegates' => 'Delegates',
        'preproduction' => 'P Production', 'workflow' => 'Workflow', 'registration' => 'Registration Resolution', 'renewal' => 'Renewal Resolution',
        'finance' => 'Finance', 'finance_books' => 'Income & Expense Books', 'wht_inbox' => 'WHT Inbox', 'bank_accounts' => 'Bank Accounts',
        'expense_categories' => 'Expense Categories', 'financial_profiles' => 'Financial Profiles', 'sales' => 'Read and Sale',
        'users' => 'User Management', 'pdf_templates' => 'PDF Templates', 'trash' => 'Central Trash', 'super_admin' => 'Super Admin Settings',
        'labor' => 'Pro Walker Labour',
    ];

    public function index(Request $request, SuperAdminService $superAdmin): JsonResponse
    {
        $user = $request->user();
        $confined = $user->hasAnyRole(ConfineToLaborModule::LABOR_ROLES);
        $menus = [];

        if (! $confined) {
            foreach (self::definitions() as $name => [$key, $allowed, $group, $webRoute]) {
                $key = $key ? EnsureMenuAccess::resolveKey($request, $key) : null;
                if (! $allowed($user) || ($key && ! $superAdmin->isVisible($key))) {
                    continue;
                }
                $menus[] = array_filter([
                    'name' => $name,
                    'title' => isset(self::TITLES[$name]) ? __(self::TITLES[$name]) : null,
                    'group' => $group,
                    'locked' => $key && $superAdmin->hasPassword($key) && ! Cache::has(EnsureMenuAccess::unlockCacheKey($request, $key)),
                    'menu_key' => $key,
                    // No app screen yet → opens this website page.
                    'web_path' => $webRoute && Route::has($webRoute) ? route($webRoute, [], false) : null,
                ], fn ($v) => $v !== null) + ['locked' => false, 'menu_key' => null];
            }
        }

        if (MeController::hasLaborAccess($user)) {
            $menus[] = ['name' => 'labor', 'title' => __(self::TITLES['labor']), 'group' => $confined ? null : 'system', 'locked' => false, 'menu_key' => null];
        }
        // A web-only menu whose website route is missing is not offered.
        $menus = array_values(array_filter($menus, fn ($m) => ! (isset(self::definitions()[$m['name']][3]) && ! isset($m['web_path']))));

        return response()->json([
            'menus' => $menus,
            'groups' => collect(self::GROUPS)->map(fn ($title, $key) => ['key' => $key, 'title' => __($title)])->values(),
        ]);
    }

    /** Same password check as SuperAdmin\SettingsController::unlock(). */
    public function unlock(Request $request, string $key): JsonResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);

        $throttle = 'api-menu-unlock|'.$request->user()->id.'|'.$key;
        if (RateLimiter::tooManyAttempts($throttle, 5)) {
            return response()->json(['message' => trans('auth.throttle', ['seconds' => RateLimiter::availableIn($throttle), 'minutes' => 1])], 429);
        }

        $setting = SuperAdminSetting::where('key', $key)->first();

        if ($setting && ! empty($setting->access_password) && ! Hash::check($data['password'], $setting->access_password)) {
            RateLimiter::hit($throttle);

            return response()->json(['message' => 'Incorrect password.', 'errors' => ['password' => ['Incorrect password.']]], 422);
        }

        RateLimiter::clear($throttle);
        Cache::put(EnsureMenuAccess::unlockCacheKey($request, $key), true, now()->addMinutes(EnsureMenuAccess::UNLOCK_MINUTES));

        return response()->json(['success' => true]);
    }
}
