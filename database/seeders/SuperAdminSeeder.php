<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use App\Models\SuperAdminSetting;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use Illuminate\Support\Facades\Hash;

class SuperAdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // 1. Create Super Admin Role
        $role = Role::firstOrCreate(['name' => 'super-admin']);

        // Give all permissions to super-admin (optional, but good practice if using Spatie)
        // Usually Super Admin bypasses checks via Gate::before, but explicit assignment helps in some setups.
        // For now, I'll assume Spatie's Gate::before is configured or I'll give all existing permissions.
        $permissions = Permission::all();
        $role->syncPermissions($permissions);

        // 2. Create Super Admin User
        // No password in the code (security audit 2026-12-01): from .env if set, else a random one shown once.
        $password = env('SEED_SUPERADMIN_PASSWORD') ?: \Illuminate\Support\Str::password(20);
        $isNew = ! User::where('email', 'superadmin@proworker.com')->exists();
        $user = User::firstOrCreate(
            ['email' => 'superadmin@proworker.com'], // Using a distinct email
            [
                'name' => 'Super Administrator',
                'password' => Hash::make($password),
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        $user->assignRole($role);
        if ($isNew && ! env('SEED_SUPERADMIN_PASSWORD')) {
            $this->command?->warn("Super Admin superadmin@proworker.com — password: {$password} (shown once; change it after signing in)");
        }

        // 3. Seed Default Settings
        //
        // KEEP IN SYNC WITH SettingsController::index() $menus array and the
        // sidebar's SuperAdmin::isVisible('xxx') calls. New menu? add the key
        // here too so fresh installs get the default-visible row.
        $keys = [
            'dashboard',
            'finance',
            'financial_profiles',
            'activity_logs',
            'notifications',
            'incomplete_data',
            'ticket_inbox',
            'employer_ticket',
            'employers',
            'employees',
            'sales',
            'production',
            'workflow',
            'registration_resolution',
            'renewal_resolution',
            'importers',
            'agents',
            'delegates',
            'user_management',
            'pdf_templates',
            'central_trash',
            'finance_books',
            'wht_inbox',
            'bank_accounts',
            'expense_categories',
            'duplicate_records',
            'attachment_sizes',
            'employment_history',
            'group_team',
            'pro_walker_labour',
        ];

        foreach ($keys as $key) {
            SuperAdminSetting::firstOrCreate(
                ['key' => $key],
                ['is_visible' => true, 'access_password' => null]
            );
        }
    }
}
