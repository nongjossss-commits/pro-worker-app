<?php

use App\Http\Controllers\Api\V1\ActivityLogController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BrandController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DirectoryController;
use App\Http\Controllers\Api\V1\EmployeeController;
use App\Http\Controllers\Api\V1\EmployeeEditController;
use App\Http\Controllers\Api\V1\PushTokenController;
use App\Http\Controllers\Api\V1\EmployerController;
use App\Http\Controllers\Api\V1\FinanceController;
use App\Http\Controllers\Api\V1\GroupController;
use App\Http\Controllers\Api\V1\Labor\LaborTeamController;
use App\Http\Controllers\Api\V1\Labor\LaborDashboardController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MenuController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\PreProductionController;
use App\Http\Controllers\Api\V1\RecordsController;
use App\Http\Controllers\Api\V1\SalesController;
use App\Http\Controllers\Api\V1\Resolution\RegistrationResolutionController;
use App\Http\Controllers\Api\V1\Resolution\RenewalResolutionController;
use App\Http\Controllers\Api\V1\UserListController;
use App\Http\Controllers\Api\V1\WorkflowController;
use App\Http\Controllers\WorkflowController as WebWorkflowController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\Production\RegistrationController as WebRegistrationController;
use App\Http\Controllers\Production\RenewalController as WebRenewalController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mobile app API — version 1  (served at /api/v1/...)
|--------------------------------------------------------------------------
| Used only by the Pro Walker mobile app. Separate from routes/web.php:
| nothing here changes how the website works.
|
| Sign-in gives the app a Sanctum token ("Authorization: Bearer <token>").
| Every signed-in route also:
|   - api.active       — cuts off accounts deactivated after sign-in
|   - api.locale       — answers in the user's saved language
|   - contract.status  — the same Read-Only block as the website when the
|                        licence has expired (writes → 423)
| Permission rules are the existing ones: endpoints reuse the web
| controllers / middleware (ChatController, labor.access, ...).
*/

Route::prefix('v1')->name('api.v1.')->middleware('api.locale')->group(function () {

    // ---- Public ----------------------------------------------------------
    Route::get('/brand', [BrandController::class, 'show'])->name('brand');
    Route::post('/auth/login', [AuthController::class, 'login'])->name('auth.login');

    // Employee files: short-lived signed links handed out by
    // EmployeeController::show() after its permission checks, so the phone's
    // PDF / image viewer can open them without the login token.
    Route::get('/files/employees/{employee}/{field}', [EmployeeController::class, 'document'])
        ->middleware('signed')->whereNumber('employee')->name('files.employee');
    Route::get('/files/employers/{employer}/{field}', [EmployerController::class, 'document'])
        ->middleware('signed')->whereNumber('employer')->name('files.employer');

    // ---- Signed in -------------------------------------------------------
    Route::middleware(['auth:sanctum', 'api.active', 'api.locale'])->group(function () {

        // Always allowed, even in Read-Only mode.
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        // Push notifications on/off for this phone (not business data — allowed in Read-Only mode too).
        Route::post('/push-tokens', [PushTokenController::class, 'store'])->name('push.store');
        Route::delete('/push-tokens', [PushTokenController::class, 'destroy'])->name('push.destroy');
        Route::get('/me', [MeController::class, 'show'])->name('me');
        Route::get('/menus', [MenuController::class, 'index'])->name('menus');
        Route::post('/menus/{key}/unlock', [MenuController::class, 'unlock'])->name('menus.unlock');

        Route::middleware('contract.status')->group(function () {
            Route::put('/me/locale', [MeController::class, 'updateLocale'])->name('me.locale');

            // Pro Walker Labor — same entry rule as the website module.
            Route::middleware('labor.access')->prefix('labor')->name('labor.')->group(function () {
                Route::get('/dashboard', [LaborDashboardController::class, 'show'])->name('dashboard');
                Route::get('/teams', [LaborTeamController::class, 'teams'])->name('teams');
                Route::get('/teams/{team}', [LaborTeamController::class, 'team'])->whereNumber('team')->name('team');
                Route::get('/bills', [LaborTeamController::class, 'bills'])->name('bills');
                Route::get('/bills/{bill}', [LaborTeamController::class, 'bill'])->whereNumber('bill')->name('bill');
            });

            // Main program (not for dedicated Labor accounts, same as the
            // website). api.menu = Super Admin menu visibility / password.
            Route::middleware('api.main')->group(function () {
                Route::get('/dashboard', [DashboardController::class, 'show'])->middleware('api.menu:dashboard')->name('dashboard');

                Route::middleware('api.menu:employees')->group(function () {
                    Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
                    Route::get('/employees/{employee}', [EmployeeController::class, 'show'])->whereNumber('employee')->name('employees.show');
                    Route::get('/employees/{employee}/edit', [EmployeeEditController::class, 'edit'])->whereNumber('employee')->name('employees.edit');
                    Route::put('/employees/{employee}', [EmployeeEditController::class, 'update'])->whereNumber('employee')->name('employees.update');
                    Route::post('/employees/{employee}/documents', [EmployeeEditController::class, 'upload'])->whereNumber('employee')->name('employees.documents.upload');
                });

                Route::middleware('api.menu:employers')->group(function () {
                    Route::get('/employers', [EmployerController::class, 'index'])->name('employers.index');
                    Route::get('/employers/{employer}', [EmployerController::class, 'show'])->whereNumber('employer')->name('employers.show');
                });

                Route::middleware('api.menu:notifications')->group(function () {
                    Route::get('/notifications/summary', [NotificationController::class, 'summary'])->name('notifications.summary');
                    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
                });

                Route::middleware('api.menu:workflow')->prefix('workflow')->name('workflow.')->group(function () {
                    Route::get('/tabs', [WorkflowController::class, 'tabs'])->name('tabs');
                    Route::get('/orders', [WorkflowController::class, 'orders'])->name('orders');
                    Route::get('/orders/{order}', [WorkflowController::class, 'order'])->whereNumber('order')->name('order');
                    // The website's own step tick (same permission check + activity log).
                    Route::post('/items/{item}/step-toggle', [WebWorkflowController::class, 'toggleStep'])->whereNumber('item')->name('step.toggle');
                });


                // Finance hub (admin / super-admin) — read only.
                Route::middleware('api.menu:finance')->prefix('finance')->name('finance.')->group(function () {
                    Route::get('/summary', [FinanceController::class, 'summary'])->name('summary');
                    Route::get('/transactions', [FinanceController::class, 'index'])->name('transactions');
                    Route::get('/transactions/{transaction}', [FinanceController::class, 'show'])->whereNumber('transaction')->name('transaction');
                });

                // Pre-Production — job cards still in status pre_production
                // (preparation steps). Ticking = the website's toggleStep.
                Route::middleware('api.menu:production')->prefix('pre-production')->name('preproduction.')->group(function () {
                    Route::get('/tabs', [PreProductionController::class, 'tabs'])->name('tabs');
                    Route::get('/orders', [PreProductionController::class, 'orders'])->name('orders');
                    Route::get('/orders/{order}', [PreProductionController::class, 'order'])->whereNumber('order')->name('order');
                    Route::post('/items/{item}/step-toggle', [WebWorkflowController::class, 'toggleStep'])->whereNumber('item')->name('step.toggle');
                });

                // Sales board ("Read and Sale") — admin / super-admin / staff.
                Route::middleware('api.menu:sales')->prefix('sales')->name('sales.')->group(function () {
                    Route::get('/summary', [SalesController::class, 'summary'])->name('summary');
                    Route::get('/', [SalesController::class, 'index'])->name('index');
                    Route::get('/{lead}', [SalesController::class, 'show'])->whereNumber('lead')->name('show');
                    Route::put('/{lead}/status', [SalesController::class, 'move'])->whereNumber('lead')->name('status');
                });

                // Registration / Renewal Resolution ("แถบมติ") — read only, plus
                // step ticking through the website's own updateProgress (same
                // update-progress-steps permission + activity log).
                foreach ([
                    'registration' => [RegistrationResolutionController::class, WebRegistrationController::class],
                    'renewal' => [RenewalResolutionController::class, WebRenewalController::class],
                ] as $type => [$api, $web]) {
                    Route::middleware("api.menu:{$type}_resolution")->prefix("resolutions/{$type}")->name("resolutions.{$type}.")->group(function () use ($api, $web) {
                        Route::get('/tabs', [$api, 'tabs'])->name('tabs');
                        Route::get('/tabs/{tab}', [$api, 'show'])->whereNumber('tab')->name('show');
                        Route::get('/tabs/{tab}/employers', [$api, 'employers'])->whereNumber('tab')->name('employers');
                        Route::get('/tabs/{tab}/employers/{employer}', [$api, 'employer'])->whereNumber(['tab', 'employer'])->name('employer');
                        Route::post('/tabs/{resolutionTab}/progress/{employee}', [$web, 'updateProgress'])->whereNumber(['resolutionTab', 'employee'])->name('progress');
                    });
                }

                // Records — Employment History, Incomplete Data, Group & Team (read only).
                Route::get('/employment-history', [RecordsController::class, 'history'])->middleware('api.menu:employment_history')->name('history');
                Route::get('/incomplete-employees', [RecordsController::class, 'incomplete'])->middleware('api.menu:incomplete_data')->name('incomplete');
                Route::middleware('api.menu:group_team')->prefix('groups')->name('groups.')->group(function () {
                    Route::get('/', [GroupController::class, 'index'])->name('index');
                    Route::get('/{group}', [GroupController::class, 'show'])->whereNumber('group')->name('show');
                });

                // Activity Logs (admin / super-admin) and the user list — read only.
                Route::middleware('api.menu:activity_logs')->prefix('activity-logs')->name('logs.')->group(function () {
                    Route::get('/days', [ActivityLogController::class, 'days'])->name('days');
                    Route::get('/', [ActivityLogController::class, 'day'])->name('day');
                });
                Route::get('/users', [UserListController::class, 'index'])->middleware('api.menu:user_management')->name('users');

                Route::get('/agents', [DirectoryController::class, 'agents'])->middleware('api.menu:agents')->name('agents');
                Route::get('/importers', [DirectoryController::class, 'importers'])->middleware('api.menu:importers')->name('importers');
                Route::get('/delegates', [DirectoryController::class, 'delegates'])->middleware('api.menu:delegates')->name('delegates');
            });

            // Chat — the website's own chat endpoints (same access rules:
            // ChatController checks roles / the use-chat permission itself).
            Route::prefix('chat')->name('chat.')->group(function () {
                Route::get('/contacts', [ChatController::class, 'fetchContacts'])->name('contacts');
                Route::get('/messages/{id}', [ChatController::class, 'fetchMessages'])->name('messages');
                Route::get('/check-new', [ChatController::class, 'checkNewMessages'])->name('check_new');
                Route::post('/mark-as-read', [ChatController::class, 'markAsRead'])->name('mark_as_read');
                Route::post('/send', [ChatController::class, 'sendMessage'])->name('send');
                Route::post('/upload', [ChatController::class, 'uploadFile'])->name('upload');
                Route::get('/search-users', [ChatController::class, 'searchUsers'])->name('users.search');
                Route::get('/groups/{id}', [ChatController::class, 'getGroupDetails'])->name('groups.details');
            });
        });
    });
});
