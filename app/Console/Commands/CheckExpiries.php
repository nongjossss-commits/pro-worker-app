<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Employee;
use App\Models\Employer;
use App\Models\Notification;
use App\Models\NotificationSetting;
use App\Models\WorkPermitType;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class CheckExpiries extends Command
{
    protected $signature = 'app:check-expiries {employee_id? : The ID of a specific employee to check}';
    protected $description = 'Check for expiring/expired documents and create notifications. Can optionally check for a single employee.';

    public function handle()
    {
        // ต้องเห็นการแจ้งเตือนของลูกจ้างที่ถูกแจ้งออกด้วย (ซ่อนแค่ตอนแสดงผล — Notification::booted) ไม่งั้นสร้างซ้ำ/ลบไม่ครบ
        return Notification::withNotifiedOut(fn () => $this->check());
    }

    protected function check()
    {
        $employeeId = $this->argument('employee_id');

        if ($employeeId) {
            $this->info("Running targeted expiry check for employee ID: {$employeeId}");
            // Clear out all previous notifications for this employee to get a clean slate —
            // except the ones a user cancelled: they stay cancelled while their document
            // date is unchanged (purgeStaleCancelled() drops them once it changes).
            Notification::where('employee_id', $employeeId)->where('status', '!=', 'cancelled')->delete();
        } else {
            $this->info('Starting full expiry check process for all entities...');
        }

        $today = now()->startOfDay();

        $this->info('Loading notification settings...');
        $settings = NotificationSetting::all()->keyBy('notification_type');

        if (!$employeeId) {
            // Clean up very old notifications (older than 1 year) only on full runs
            $this->info('Cleaning up old notifications...');
            Notification::where('due_date', '<', $today->copy()->subYear())->delete();

            // Strict cleanup: Remove notifications that no longer match the "days_before_expiry" setting
            $this->cleanupOutdatedNotifications($settings, $today);
        }

        // Use withoutGlobalScopes to ensure we check ALL employees in the system,
        // regardless of who triggered the command (e.g. an admin via web interface).
        $baseEmployeeQuery = Employee::withoutGlobalScopes();
        if ($employeeId) {
            $baseEmployeeQuery->where('id', $employeeId);
        }

        // workPermitMOUGroup stores the type's editable display NAME, which
        // a Super Admin can rename at any time (see WorkPermitTypeController).
        // Classify by the type's stable `slug` instead of the name itself,
        // so a rename never silently misroutes these into the generic
        // 'work_permit_expiry' bucket instead of their specialized one.
        $workPermitTypeSlugsByName = WorkPermitType::pluck('slug', 'name')->all();

        $documentChecks = [
            'passportExpiryDate'   => 'passport_expiry',
            'workPermitExpiryDate' => 'work_permit_expiry',
            'visaExpiryDate'       => 'visa_expiry',
            'ninetyDayReportDate'  => 'ninety_day_report',
        ];

        // Mapping to know which actual notification types belong to which check group
        $checkTypeToNotificationTypes = [
            'passport_expiry' => ['passport_expiry', 'ci_renewal'],
            'work_permit_expiry' => ['work_permit_mou', 'resolution_renewal', 'new_registration_renewal'],
            'visa_expiry' => ['visa_expiry'],
            'ninety_day_report' => ['ninety_day_report'],
        ];

        foreach ($documentChecks as $dateField => $notificationType) {
            $this->info("Checking: {$notificationType}...");

            $maxDays = 0;
            // Use optional() to safely access settings, defaulting to 60 days if setting or value is missing
            if ($notificationType === 'passport_expiry') {
                $maxDays = max(
                    optional($settings->get('passport_expiry'))->days_before_expiry ?? 60,
                    optional($settings->get('ci_renewal'))->days_before_expiry ?? 60
                );
            } elseif ($notificationType === 'work_permit_expiry') {
                $maxDays = max(
                    optional($settings->get('work_permit_mou'))->days_before_expiry ?? 60,
                    optional($settings->get('resolution_renewal'))->days_before_expiry ?? 60,
                    optional($settings->get('new_registration_renewal'))->days_before_expiry ?? 60
                );
            } else {
                $maxDays = optional($settings->get($notificationType))->days_before_expiry ?? 60;
            }

            $pastThreshold = $today->copy()->subDays(365);
            $futureThreshold = $today->copy()->addDays($maxDays);

            $employees = (clone $baseEmployeeQuery)
                ->whereNotNull($dateField)
                ->whereBetween($dateField, [$pastThreshold, $futureThreshold])
                ->get();

            $this->info("Found {$employees->count()} employees for field [{$dateField}] within a {$maxDays}-day threshold.");

            $validEmployeeIdsForThisCheck = [];

            foreach ($employees as $employee) {
                if ($employee->is_cancelled ?? false) {
                    continue;
                }

                $expiryDate = Carbon::parse($employee->{$dateField});
                $daysRemaining = $today->diffInDays($expiryDate, false);
                $currentNotificationType = $notificationType;

                if ($notificationType === 'work_permit_expiry') {
                    $groupSlug = $workPermitTypeSlugsByName[$employee->workPermitMOUGroup] ?? null;

                    if ($groupSlug === 'mou' || $groupSlug === 'mou-2-years-later') {
                        $currentNotificationType = 'work_permit_mou';
                    } elseif ($groupSlug === 'resolution-renewal-domestic') {
                        $currentNotificationType = 'resolution_renewal';
                    } elseif ($groupSlug === 'resolution-registration') {
                        $currentNotificationType = 'new_registration_renewal';
                    }
                }

                if ($notificationType === 'passport_expiry' && $employee->passportType === 'CI') {
                    $currentNotificationType = 'ci_renewal';
                }

                $setting = $settings->get($currentNotificationType);
                $shouldHaveNotification = $setting &&
                    $setting->is_enabled &&
                    $setting->days_before_expiry !== null &&
                    $daysRemaining <= $setting->days_before_expiry &&
                    $daysRemaining >= -365;

                if ($shouldHaveNotification) {
                    $this->upsertAlert(
                        [
                            'employee_id' => $employee->id,
                            'type' => $currentNotificationType,
                        ],
                        [
                            'due_date' => $expiryDate,
                            'days_remaining' => $daysRemaining,
                            'status' => 'unread',
                            'message' => "เอกสารจะหมดอายุใน {$daysRemaining} วัน (ตั้งค่าแจ้งเตือน: {$setting->days_before_expiry} วัน)",
                        ]
                    );

                    // Mark this employee as having a valid notification for this group
                    $validEmployeeIdsForThisCheck[] = $employee->id;

                    // Remove sibling types if they exist (e.g. switched from MOU to Resolution)
                    $siblingTypes = array_diff($checkTypeToNotificationTypes[$notificationType], [$currentNotificationType]);
                    if (!empty($siblingTypes)) {
                        Notification::where('employee_id', $employee->id)
                                    ->whereIn('type', $siblingTypes)
                                    ->delete();
                    }

                } else {
                    // Explicitly remove if settings imply no notification (cancelled ones stay cancelled)
                    Notification::where('employee_id', $employee->id)
                                  ->where('type', $currentNotificationType)
                                  ->where('status', '!=', 'cancelled')
                                  ->delete();
                }
            }

            // Sync Cleanup:
            // Delete notifications for any employee that is NOT in the valid list.
            // This handles cases where dates were updated to be safe (outside threshold),
            // or the employee was deleted/hidden, or settings changed.
            if (!$employeeId) {
                $typesToClean = $checkTypeToNotificationTypes[$notificationType] ?? [$notificationType];
                if (!empty($typesToClean)) {
                     $deletedCount = Notification::whereIn('type', $typesToClean)
                         ->whereNotIn('employee_id', $validEmployeeIdsForThisCheck)
                         ->where('status', '!=', 'cancelled')
                         ->delete();
                     if ($deletedCount > 0) {
                         $this->info("Cleaned up {$deletedCount} stale notifications for type group: {$notificationType}.");
                     }
                }
            }
        }

        $this->info('Finished checking for expiring documents.');

        if (!$employeeId) {
            $this->info('Checking for expiring employer documents...');
            $this->checkEmployerDocumentExpiries($today, $settings);
        }

        $this->info('Checking for expiring employee insurances...');
        $this->checkEmployeeInsuranceExpiries($today, $settings, $baseEmployeeQuery);

        $this->info('Checking for missing Pink Cards...');
        $this->checkPinkCardMissing($today, $settings, $baseEmployeeQuery);

        $this->info('Checking for missing Residence Notifications...');
        $this->checkResidencePermitMissing($today, $settings, $baseEmployeeQuery);

        // If this is a full run (not targeted at a specific employee), update the cache
        if (!$employeeId) {
            Cache::put('last_expiry_check_date', now()->toDateString(), now()->addDay());
            $this->info('Updated last_expiry_check_date cache.');
        }

        $this->purgeStaleCancelled($employeeId, $workPermitTypeSlugsByName);

        $this->info('Expiry check process finished.');
        return 0;
    }

    /**
     * updateOrCreate that respects a user's cancel: a cancelled alert for the
     * same document date stays cancelled (only its countdown text is refreshed)
     * — before, every run set it back to 'unread', so cancelled items came back
     * after the daily check, a settings save or an employee edit (2026-12-08).
     * A different date means the document changed — that is a new alert.
     */
    protected function upsertAlert(array $keys, array $values): void
    {
        $existing = Notification::where($keys)->first();
        if ($existing && $existing->status === 'cancelled' && $existing->due_date
            && $existing->due_date->isSameDay(Carbon::parse($values['due_date']))) {
            $existing->update(array_intersect_key($values, array_flip(['days_remaining', 'message'])));

            return;
        }
        Notification::updateOrCreate($keys, $values);
    }

    /**
     * Cancelled alerts are no longer removed by settings changes (window, on/off),
     * so drop the ones whose reason is gone: the document date changed (renewed /
     * corrected), the missing document was filled in, the employee moved to
     * another alert type (CI passport, work-permit group) or the record is gone.
     */
    protected function purgeStaleCancelled($employeeId, array $workPermitTypeSlugsByName): void
    {
        $dateFields = [
            'passport_expiry' => 'passportExpiryDate', 'ci_renewal' => 'passportExpiryDate',
            'work_permit_mou' => 'workPermitExpiryDate', 'resolution_renewal' => 'workPermitExpiryDate',
            'new_registration_renewal' => 'workPermitExpiryDate', 'work_permit_expiry' => 'workPermitExpiryDate',
            'visa_expiry' => 'visaExpiryDate', 'ninety_day_report' => 'ninetyDayReportDate',
        ];
        $insuranceFields = ['insurance_expiry_date', 'insurance_expiry_date_hospital', 'insurance_expiry_date_private', 'sso_expiry_date'];
        $sameDay = fn ($a, $b) => $a && $b && Carbon::parse($a)->isSameDay(Carbon::parse($b));

        $query = Notification::where('status', 'cancelled');
        if ($employeeId) {
            $query->where('employee_id', $employeeId);
        }

        $stale = [];
        $query->chunkById(200, function ($rows) use (&$stale, $dateFields, $insuranceFields, $sameDay, $workPermitTypeSlugsByName) {
            $employees = Employee::withoutGlobalScopes()->whereIn('id', $rows->pluck('employee_id')->filter())->get()->keyBy('id');
            $employers = Employer::withoutGlobalScopes()->whereIn('id', $rows->pluck('employer_id')->filter())->get()->keyBy('id');

            foreach ($rows as $n) {
                if ($n->type === 'employer_document_expiry') {
                    $er = $employers->get($n->employer_id);
                    $keep = $er && $sameDay($er->employer_doc_company_expiry, $n->due_date);
                } else {
                    $e = $employees->get($n->employee_id);
                    if (!$e) {
                        $keep = false;
                    } elseif ($n->type === 'pink_card_missing') {
                        $keep = ($e->pinkCardNo === null || $e->pinkCardNo === '') && !$e->terminated_at;
                    } elseif ($n->type === 'residence_permit_missing') {
                        $keep = $e->employee_doc_7 === null && !$e->terminated_at;
                    } elseif ($n->type === 'employee_insurance_expiry') {
                        $keep = collect($insuranceFields)->contains(fn ($f) => $sameDay($e->{$f}, $n->due_date));
                    } elseif (isset($dateFields[$n->type])) {
                        $keep = $sameDay($e->{$dateFields[$n->type]}, $n->due_date)
                            && $this->stillSameAlertType($e, $n->type, $workPermitTypeSlugsByName);
                    } else {
                        $keep = true; // unknown type — leave it alone
                    }
                }
                if (!$keep) {
                    $stale[] = $n->id;
                }
            }
        });

        if ($stale) {
            Notification::whereIn('id', $stale)->delete();
            $this->info('Removed ' . count($stale) . ' cancelled notifications whose document changed.');
        }
    }

    /** Same type choice as handle(): CI passports → ci_renewal; work permit by its group's slug. */
    protected function stillSameAlertType(Employee $e, string $type, array $workPermitTypeSlugsByName): bool
    {
        if (in_array($type, ['passport_expiry', 'ci_renewal'], true)) {
            return $type === ($e->passportType === 'CI' ? 'ci_renewal' : 'passport_expiry');
        }
        if (in_array($type, ['work_permit_mou', 'resolution_renewal', 'new_registration_renewal', 'work_permit_expiry'], true)) {
            $slug = $workPermitTypeSlugsByName[$e->workPermitMOUGroup] ?? null;
            $expected = match (true) {
                $slug === 'mou' || $slug === 'mou-2-years-later' => 'work_permit_mou',
                $slug === 'resolution-renewal-domestic' => 'resolution_renewal',
                $slug === 'resolution-registration' => 'new_registration_renewal',
                default => 'work_permit_expiry',
            };

            return $type === $expected;
        }

        return true;
    }

    protected function cleanupOutdatedNotifications($settings, $today)
    {
        $this->info('Performing strict cleanup of outdated notifications...');

        $typesToCheck = [
            'passport_expiry',
            'ci_renewal',
            // 'work_permit_expiry', // Generic type if MOU group is missing
            'work_permit_mou',
            'resolution_renewal',
            'new_registration_renewal',
            'visa_expiry',
            'ninety_day_report',
            'pink_card_missing',      // Added to ensure disabled settings are cleaned up
            'residence_permit_missing' // Added to ensure disabled settings are cleaned up
        ];

        foreach ($typesToCheck as $type) {
            $setting = $settings->get($type);

            // Safety: If setting doesn't exist in DB, skip.
            // We should NOT assume missing = disabled for these core types, as it risks deleting valid data
            // if the settings table is incomplete.
            if (!$setting) {
                continue;
            }

            if (!$setting->is_enabled) {
                Notification::where('type', $type)->where('status', '!=', 'cancelled')->delete();
                continue;
            }

            // For missing document types, date-based cleanup is irrelevant as due_date is always today.
            if (in_array($type, ['pink_card_missing', 'residence_permit_missing'])) {
                continue;
            }

            $daysBefore = $setting->days_before_expiry ?? 60;
            $maxDate = $today->copy()->addDays($daysBefore);
            $minDate = $today->copy()->subDays(365);

            // Delete notifications that are outside the allowed window
            // i.e. Due date is further in the future than allowed OR older than 1 year
            $deleted = Notification::where('type', $type)
                ->where('status', '!=', 'cancelled')
                ->where(function ($query) use ($maxDate, $minDate) {
                    $query->where('due_date', '>', $maxDate)
                          ->orWhere('due_date', '<', $minDate);
                })
                ->delete();

            if ($deleted > 0) {
                $this->info("Cleaned up {$deleted} outdated notifications for type: {$type} (Max Days: {$daysBefore})");
            }
        }
    }

    protected function checkEmployerDocumentExpiries($today, $settings)
    {
        $notificationType = 'employer_document_expiry';
        $setting = $settings->get($notificationType);

        if (!$setting || !$setting->is_enabled) {
            $this->info("Skipping {$notificationType} (disabled or settings missing).");
            // Ensure strictly cleaned up if disabled (cancelled ones stay cancelled)
            Notification::where('type', $notificationType)->where('status', '!=', 'cancelled')->delete();
            return;
        }

        $threshold = $setting->days_before_expiry;
        $futureThreshold = $today->copy()->addDays($threshold);
        // Look back 365 days to ensure we catch expired documents
        $pastThreshold = $today->copy()->subDays(365);

        $employers = Employer::whereNotNull('employer_doc_company_expiry')
            ->whereBetween('employer_doc_company_expiry', [$pastThreshold, $futureThreshold])
            ->get();

        $this->info("Found {$employers->count()} employers with expiring documents within a {$threshold}-day threshold.");

        $employerIdsInScope = $employers->pluck('id');

        // Strict cleanup: Remove any that are NOT in the current scope
        Notification::where('type', $notificationType)
            ->whereNotIn('employer_id', $employerIdsInScope)
            ->where('status', '!=', 'cancelled')
            ->delete();

        foreach ($employers as $employer) {
            $expiryDate = Carbon::parse($employer->employer_doc_company_expiry);
            $daysRemaining = $today->diffInDays($expiryDate, false);

            $this->upsertAlert(
                [
                    'employer_id' => $employer->id,
                    'type' => $notificationType,
                ],
                [
                    'employee_id' => null,
                    'due_date' => $expiryDate,
                    'days_remaining' => $daysRemaining,
                    'status' => 'unread',
                    'message' => "เอกสารบริษัทของนายจ้างจะหมดอายุใน {$daysRemaining} วัน",
                ]
            );
        }
    }

    protected function checkEmployeeInsuranceExpiries($today, $settings, $baseEmployeeQuery)
    {
        $notificationType = 'employee_insurance_expiry';
        $setting = $settings->get($notificationType);

        if (!$setting || !$setting->is_enabled) {
            $this->info("Skipping {$notificationType} (disabled or settings missing).");
            // Ensure strictly cleaned up if disabled (cancelled ones stay cancelled)
            Notification::where('type', $notificationType)->where('status', '!=', 'cancelled')->delete();
            return;
        }

        $threshold = $setting->days_before_expiry;
        $futureThreshold = $today->copy()->addDays($threshold);
        // Look back 365 days to ensure we catch expired documents
        $pastThreshold = $today->copy()->subDays(365);
        $insuranceFields = ['insurance_expiry_date', 'insurance_expiry_date_hospital', 'insurance_expiry_date_private', 'sso_expiry_date'];

        $allEmployeeIdsInScope = collect();

        foreach ($insuranceFields as $field) {
            $query = (clone $baseEmployeeQuery)
                ->whereNotNull($field)
                ->whereBetween($field, [$pastThreshold, $futureThreshold]);

            if ($field === 'sso_expiry_date') {
                $query->where('insurance_type', 'ประกันสังคม');
            } else {
                $query->where('insurance_type', '!=', 'ประกันสังคม');
            }

            $employees = $query->get();

            $allEmployeeIdsInScope = $allEmployeeIdsInScope->merge($employees->pluck('id'));

            $this->info("Found {$employees->count()} employees with expiring insurance (field: {$field}) within a {$threshold}-day threshold.");

            foreach ($employees as $employee) {
                $expiryDate = Carbon::parse($employee->{$field});
                $daysRemaining = $today->diffInDays($expiryDate, false);

                $this->upsertAlert(
                    [
                        'employee_id' => $employee->id,
                        'type' => $notificationType,
                    ],
                    [
                        'due_date' => $expiryDate,
                        'days_remaining' => $daysRemaining,
                        'status' => 'unread',
                        'message' => "ประกันของลูกจ้างจะหมดอายุใน {$daysRemaining} วัน",
                    ]
                );
            }
        }

        // Strict cleanup
        Notification::where('type', $notificationType)
            ->whereNotIn('employee_id', $allEmployeeIdsInScope->unique())
            ->where('status', '!=', 'cancelled')
            ->delete();
    }

    protected function checkPinkCardMissing($today, $settings, $baseEmployeeQuery)
    {
        $notificationType = 'pink_card_missing';
        $setting = $settings->get($notificationType);

        if (!$setting || !$setting->is_enabled) {
            $this->info("Deleting disabled notification type: {$notificationType}...");
            Notification::where('type', $notificationType)->where('status', '!=', 'cancelled')->delete();
            return;
        }

        $this->info("Processing: {$notificationType}");

        $employeeIdsWithMissingDoc = (clone $baseEmployeeQuery)->where(function ($query) {
            $query->whereNull('pinkCardNo')->orWhere('pinkCardNo', '=', '');
        })
        ->whereNull('terminated_at')
        ->pluck('id');

        $employeeIdsWithNotification = Notification::where('type', $notificationType)->pluck('employee_id');

        $idsToCreate = $employeeIdsWithMissingDoc->diff($employeeIdsWithNotification);

        $idsToDelete = $employeeIdsWithNotification->diff($employeeIdsWithMissingDoc);

        if ($idsToDelete->isNotEmpty()) {
            $this->info("Deleting {$idsToDelete->count()} outdated '{$notificationType}' notifications.");
            Notification::where('type', $notificationType)->whereIn('employee_id', $idsToDelete)->delete();
        }

        if ($idsToCreate->isNotEmpty()) {
            $this->info("Creating {$idsToCreate->count()} new '{$notificationType}' notifications.");
            $newNotifications = [];
            $now = now();
            foreach ($idsToCreate as $employeeId) {
                $newNotifications[] = [
                    'employee_id' => $employeeId,
                    'employer_id' => null,
                    'type' => $notificationType,
                    'due_date' => $today,
                    'days_remaining' => 0,
                    'status' => 'unread',
                    'message' => "ยังไม่มีข้อมูลบัตรชมพู",
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            Notification::insert($newNotifications);
        }

        $this->info("Finished processing for {$notificationType}.");
    }

    protected function checkResidencePermitMissing($today, $settings, $baseEmployeeQuery)
    {
        $notificationType = 'residence_permit_missing';
        $setting = $settings->get($notificationType);

        if (!$setting || !$setting->is_enabled) {
            $this->info("Deleting disabled notification type: {$notificationType}...");
            Notification::where('type', $notificationType)->where('status', '!=', 'cancelled')->delete();
            return;
        }

        $this->info("Processing: {$notificationType}");

        $employeeIdsWithMissingDoc = (clone $baseEmployeeQuery)
            ->whereNull('employee_doc_7')
            ->whereNull('terminated_at')
            ->pluck('id');

        $employeeIdsWithNotification = Notification::where('type', $notificationType)->pluck('employee_id');

        $idsToCreate = $employeeIdsWithMissingDoc->diff($employeeIdsWithNotification);

        $idsToDelete = $employeeIdsWithNotification->diff($employeeIdsWithMissingDoc);

        if ($idsToDelete->isNotEmpty()) {
            $this->info("Deleting {$idsToDelete->count()} outdated '{$notificationType}' notifications.");
            Notification::where('type', $notificationType)->whereIn('employee_id', $idsToDelete)->delete();
        }

        if ($idsToCreate->isNotEmpty()) {
            $this->info("Creating {$idsToCreate->count()} new '{$notificationType}' notifications.");
            $newNotifications = [];
            $now = now();
            foreach ($idsToCreate as $employeeId) {
                $newNotifications[] = [
                    'employee_id' => $employeeId,
                    'employer_id' => null,
                    'type' => $notificationType,
                    'due_date' => $today,
                    'days_remaining' => 0,
                    'status' => 'unread',
                    'message' => "ยังไม่มีเอกสารแจ้งที่พักอาศัย",
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
            Notification::insert($newNotifications);
        }

        $this->info("Finished processing for {$notificationType}.");
    }
}
