<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * "ลูกจ้างที่ถูกยกเลิกในมติลงทะเบียน" review page (2026-12-08) — Super Admin
 * always; an Admin only when a Super Admin ticks it for them
 * (AppServiceProvider's delegated list). No data is changed here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Permission::firstOrCreate(['name' => 'manage-registration-cancelled', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', 'manage-registration-cancelled')->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
