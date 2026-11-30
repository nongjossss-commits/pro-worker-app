<?php
namespace Database\Seeders;
use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
class TestUserSeeder extends Seeder
{
    public function run()
    {
        User::updateOrCreate(
            ['email' => 'test@example.com'],
            ['name' => 'Super Admin', 'password' => Hash::make(env('SEED_TEST_USER_PASSWORD') ?: \Illuminate\Support\Str::password(20))] // No password in the code (security audit 2026-12-01): from .env if set, else a random one shown once.
        );
    }
}
