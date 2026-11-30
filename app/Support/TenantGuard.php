<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\Employer;

/**
 * "May the signed-in account work with this employer / employee?" (security audit
 * 2026-12-01). Uses the models' own employerTenancy scope: a customer account sees only
 * its employer, a caretaker only the employers they look after; staff / admin see all.
 * Actions that take an employer / employee id from the request (not from a scoped
 * lookup) ask here first, so a caretaker can't act on another customer by sending its id.
 */
class TenantGuard
{
    public static function employerVisible($employerId): bool
    {
        return $employerId !== null && $employerId !== '' && Employer::query()->whereKey($employerId)->exists();
    }

    public static function employeeVisible($employeeId): bool
    {
        if ($employeeId === null || $employeeId === '') {
            return false;
        }
        $q = Employee::query()->whereKey($employeeId);
        if (method_exists(Employee::class, 'bootSoftDeletes')) {
            $q->withTrashed();
        }

        return $q->exists();
    }

    /** 403 unless visible */
    public static function employerOrAbort($employerId): void
    {
        abort_unless(self::employerVisible($employerId), 403, __('This employer is not one of yours.'));
    }

    public static function employeeOrAbort($employeeId): void
    {
        abort_unless(self::employeeVisible($employeeId), 403, __('This employee is not one of yours.'));
    }
}
