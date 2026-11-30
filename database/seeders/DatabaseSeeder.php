<?php

namespace Database\Seeders;

// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::firstOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => Hash::make(env('SEED_TEST_USER_PASSWORD') ?: \Illuminate\Support\Str::password(20)), // No password in the code (security audit 2026-12-01): from .env if set, else a random one shown once.
            ]
        );

        // Call the other seeders
        $this->call([
            CounterSeeder::class,
            RoleAndPermissionSeeder::class,
            NotificationSettingSeeder::class,
            ApproveProductionPermissionSeeder::class,
            WorkflowPermissionSeeder::class,
            UpdateProgressStepsPermissionSeeder::class,
            MoveAttachmentsPermissionSeeder::class,
            LaborMemberRolePermissionSeeder::class,
            SuperAdminSeeder::class,
        ]);
    }
}
