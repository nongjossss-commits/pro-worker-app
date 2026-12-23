<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\JobTicket;
use App\Models\LaborBill;
use App\Models\LaborLedgerEntry;
use App\Observers\EmployerObserver;
use App\Observers\EmployeeObserver;
use App\Observers\LaborBillObserver;
use App\Observers\LaborLedgerEntryObserver;
use App\Observers\ChatMessagePushObserver;
use Illuminate\Support\Facades\Event;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use App\Listeners\LogSuccessfulLogin;
use App\Listeners\LogSuccessfulLogout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // ผู้ช่วย AI: นับโควตาของเครื่อง AI แยกจากของคน (2026-12-09)
        // เดิมใช้ 'throttle:240,1' ซึ่งนับรวมกับ throttle อื่นของ IP เดียวกัน (เช่น ล็อกอิน 6 ครั้ง/นาที)
        // → เครื่อง AI ในออฟฟิศที่ใช้ IP เดียวกับพนักงาน ทำให้หน้า login ขึ้น 429 Too Many Requests
        \Illuminate\Support\Facades\RateLimiter::for('ai-hub', fn (\Illuminate\Http\Request $r) => \Illuminate\Cache\RateLimiting\Limit::perMinute(240)->by('ai-hub|'.$r->ip()));

        // Implicitly grant "admin"/"super-admin" all permissions (including any added
        // in the future without an explicit role grant). Per-user revocation below a
        // role's base permission set (users.revoked_permissions) is enforced in
        // User::hasPermissionTo() instead of here — Spatie registers its own
        // Gate::before that resolves role/direct permissions and can short-circuit
        // ahead of this one, so a revoke check placed here isn't reliably reached.
        //
        // NOTE: app\Providers\AuthServiceProvider.php has an identical-looking
        // Gate::before, but that provider is NOT registered in
        // bootstrap/providers.php, so it never actually runs — this is the only
        // one that takes effect. Left as-is/unregistered rather than touched,
        // since fixing that is outside what was asked here.
        //
        // Carve-out: Pro Walker Labor's manage-labor-ledger/view-labor-ledger
        // abilities are the one place `admin`'s blanket bypass needed to become
        // conditional — Super Admin grants each admin user a tier via
        // users.labor_access_level ('none'/'view'/'edit') instead of an
        // all-or-nothing flag. Returning null (not false) here for a tier that
        // doesn't grant the ability just defers to the normal permission check,
        // which denies on its own since `admin` was never seeded with either
        // permission. super-admin is untouched — still bypasses everything.
        Gate::before(function ($user, $ability) {
            if ($user->hasRole('admin') && in_array($ability, ['manage-labor-ledger', 'view-labor-ledger'], true)) {
                if ($ability === 'manage-labor-ledger') {
                    return $user->labor_access_level === 'edit' ? true : null;
                }

                return in_array($user->labor_access_level, ['view', 'edit'], true) ? true : null;
            }

            // 'move-attachments' (Super Admin's "Move Attachment Files" bulk
            // tool) is explicitly opt-in even for Admin — per explicit
            // request, Admin must be individually ticked by a Super Admin
            // via admin.users.edit's Delegate Permissions list, same as
            // Staff, rather than getting it automatically like every other
            // permission. Returning null here (not false) defers to the
            // normal per-user permission check instead of denying outright.
            // Super Admin is untouched — still always bypasses.
            // Approving expense claims and handling them (finance officer) are
            // granted per user by a Super Admin — Admin too (2026-11-28).
            if (in_array($ability, ['move-attachments', 'view-attachment-archive', 'approve-expense-claims', 'manage-expense-claims', 'waive-charges', 'manage-registration-cancelled', 'use-ai-assistant', 'receive-expense-claim-updates'], true)) {
                // Approving expense claims (2026-11-30): every Super Admin has it by default,
                // and another Super Admin can take it away per user (users.revoked_permissions)
                // — and give it back. false = denied outright (Super Admin holds no role
                // permissions, so nothing before this grants it).
                if ($ability === 'approve-expense-claims' && $user->hasRole('super-admin')) {
                    return ! $user->hasRevoked('approve-expense-claims');
                }

                // กล่องฝ่ายบัญชี (2026-12-23): เฉพาะคนที่ได้รับมอบหมาย — Super Admin ก็ไม่ได้อัตโนมัติ (ไม่งั้นกรรมการทุกคนได้แจ้งเตือนบัญชี)
                if ($ability === 'receive-expense-claim-updates') {
                    return null;
                }

                return $user->hasRole('super-admin') ? true : null;
            }

            return $user->hasRole('admin') || $user->hasRole('super-admin') ? true : null;
        });

        Paginator::useBootstrapFive();
        Employer::observe(EmployerObserver::class);
        Employee::observe(EmployeeObserver::class);
        LaborLedgerEntry::observe(LaborLedgerEntryObserver::class);
        LaborBill::observe(LaborBillObserver::class);
        // Mobile app push notifications (no-op until a phone registers a token).
        \App\Models\ChatMessage::observe(ChatMessagePushObserver::class);

        // LogSuccessfulLogin / LogSuccessfulLogout (and LogFailedLogin) are picked up by
        // Laravel's event discovery in app/Listeners — registering them here as well
        // wrote every login/logout to the activity log twice.

        // Share incomplete employee count with specific views (layout)
        view()->composer('layouts.app', function ($view) {
            if (auth()->check()) {
                // 1. Incomplete Data Count & Admin Ticket Unread (Admin/Staff only)
                if (auth()->user()->can('manage-tickets')) {
                    $incompleteCount = \App\Helpers\CompletenessHelper::getIncompleteCount();
                    $view->with('incompleteCount', $incompleteCount);

                    $duplicateRecordCount = \App\Helpers\DuplicateDataHelper::getGroupCount();
                    $view->with('duplicateRecordCount', $duplicateRecordCount);

                    // Logic update: "adminTicketUnreadCount" should respect visibility scope.
                    $currentUser = auth()->user();
                    $canViewAllTickets = $currentUser->hasRole(['super-admin', 'admin', 'staff']);

                    $unreadQuery = JobTicket::query();

                    // Apply Caretaker Scope if not Admin/Staff
                    if (!$canViewAllTickets) {
                        $unreadQuery->whereHas('employerUser.employer', function ($q) use ($currentUser) {
                            $q->where('assigned_staff_id', $currentUser->id);
                        });
                    }

                    $adminTicketUnreadCount = $unreadQuery->sum('admin_unread_count');
                    $view->with('adminTicketUnreadCount', $adminTicketUnreadCount);
                }
                // 2. Employer Ticket Unread (Employer only, if not Admin/Staff)
                elseif (auth()->user()->hasRole('employer')) {
                    $employerTicketUnreadCount = JobTicket::where('employer_user_id', auth()->id())
                        ->sum('employer_unread_count');
                    $view->with('employerTicketUnreadCount', $employerTicketUnreadCount);
                }

                // 3. Notification Count (All users who can view notifications)
                if (auth()->user()->can('view-notifications')) {
                    $totalNotificationCount = \App\Helpers\NotificationHelper::getTotalNotificationCount();
                    $view->with('totalNotificationCount', $totalNotificationCount);
                }
            }
        });
    }
}
