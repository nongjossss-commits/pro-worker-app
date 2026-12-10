<?php

namespace Tests\Feature\Api;

use App\Models\ActivityLog;
use App\Models\LaborLedgerEntry;
use App\Models\LaborTeam;
use App\Models\LaborTeamMember;
use App\Models\User;
use App\Services\ContractStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Mobile app API (routes/api.php) — sign-in, profile, Labor dashboard
 * and chat, checked against the same access rules as the website.
 */
class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['super-admin', 'admin', 'staff', 'employer', 'labor-accounting', 'labor-shareholder', 'labor-team', 'labor-member'] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
        Permission::firstOrCreate(['name' => 'use-chat', 'guard_name' => 'web']);
        Role::findByName('admin', 'web')->givePermissionTo('use-chat');
        Role::findByName('staff', 'web')->givePermissionTo('use-chat');
    }

    private function user(string $role, array $attrs = []): User
    {
        $user = User::factory()->create(array_merge(['password' => bcrypt('secret-pass'), 'status' => 'active'], $attrs));
        $user->assignRole($role);

        return $user;
    }

    private function login(User $user, string $password = 'secret-pass')
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => $password,
            'device_name' => 'Test phone',
        ]);
    }

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.$this->login($user)->json('token')];
    }

    // ---- Sign-in ---------------------------------------------------------

    public function test_login_returns_token_and_profile_and_logs_activity(): void
    {
        $user = $this->user('staff');

        $this->login($user)
            ->assertOk()
            ->assertJsonStructure(['token', 'token_type', 'expires_at', 'user' => ['id', 'name', 'roles', 'labor']])
            ->assertJsonPath('user.id', $user->id);

        $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => $user->id, 'name' => 'Test phone']);
        $this->assertTrue(ActivityLog::where('user_id', $user->id)->where('action', 'login')->exists());
    }

    public function test_wrong_password_is_rejected_and_logged(): void
    {
        $user = $this->user('staff');

        $this->login($user, 'wrong')->assertStatus(422)->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertTrue(ActivityLog::where('user_id', $user->id)->where('action', 'login_failed')->exists());
    }

    public function test_inactive_account_cannot_login(): void
    {
        $user = $this->user('staff', ['status' => 'inactive']);

        $this->login($user)->assertStatus(422);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_is_throttled_after_five_wrong_passwords(): void
    {
        $user = $this->user('staff');

        for ($i = 0; $i < 5; $i++) {
            $this->login($user, 'wrong')->assertStatus(422);
        }

        $this->login($user)->assertStatus(429);
    }

    public function test_requests_without_token_get_json_401_not_a_redirect(): void
    {
        $this->get('/api/v1/me')->assertStatus(401)->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_logout_revokes_only_this_device_token(): void
    {
        $user = $this->user('staff');
        $phoneA = $this->bearer($user);
        $phoneB = $this->bearer($user);

        $this->postJson('/api/v1/auth/logout', [], $phoneA)->assertOk();
        $this->app['auth']->forgetGuards();

        $this->getJson('/api/v1/me', $phoneA)->assertStatus(401);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', $phoneB)->assertOk();
    }

    public function test_account_deactivated_after_login_is_cut_off(): void
    {
        $user = $this->user('staff');
        $headers = $this->bearer($user);

        $user->update(['status' => 'inactive']);

        $this->getJson('/api/v1/me', $headers)->assertStatus(401);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    // ---- Profile / language -------------------------------------------------

    public function test_me_reports_labor_position_and_confinement(): void
    {
        $team = LaborTeam::create(['name' => 'ทีม A', 'is_active' => true]);
        $leader = $this->user('labor-team', ['labor_team_id' => $team->id]);

        $this->getJson('/api/v1/me', $this->bearer($leader))
            ->assertOk()
            ->assertJsonPath('user.labor.has_access', true)
            ->assertJsonPath('user.labor.position', 'labor-team')
            ->assertJsonPath('user.labor.team_name', 'ทีม A')
            ->assertJsonPath('user.labor.confined', true);

        $staff = $this->user('staff');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/me', $this->bearer($staff))
            ->assertJsonPath('user.labor.has_access', false)
            ->assertJsonPath('user.labor.confined', false);
    }

    public function test_update_locale_saves_users_locale(): void
    {
        $user = $this->user('staff', ['locale' => 'th']);

        $this->putJson('/api/v1/me/locale', ['locale' => 'my'], $this->bearer($user))
            ->assertOk()
            ->assertJsonPath('user.locale', 'my');
        $this->assertSame('my', $user->fresh()->locale);

        $this->putJson('/api/v1/me/locale', ['locale' => 'fr'], $this->bearer($user))->assertStatus(422);
    }

    public function test_brand_is_public(): void
    {
        $this->getJson('/api/v1/brand')
            ->assertOk()
            ->assertJsonStructure(['app_name', 'short_name', 'primary_color', 'logo_url']);
    }

    // ---- Labor dashboard ---------------------------------------------------

    private function teamWithLedger(string $name, float $charge, float $payment): array
    {
        $team = LaborTeam::create(['name' => $name, 'is_active' => true]);
        $member = LaborTeamMember::create(['labor_team_id' => $team->id, 'name' => "ลูกทีม $name", 'is_active' => true]);
        LaborLedgerEntry::create(['labor_team_id' => $team->id, 'labor_team_member_id' => $member->id,
            'entry_date' => '2026-09-01', 'description' => 'ค่าบริการ', 'amount' => $charge, 'quantity' => 1, 'unit_rate' => $charge]);
        LaborLedgerEntry::create(['labor_team_id' => $team->id, 'labor_team_member_id' => $member->id,
            'entry_date' => '2026-09-05', 'description' => 'รับชำระ', 'amount' => -$payment]);

        return [$team, $member];
    }

    public function test_labor_team_leader_sees_only_own_team(): void
    {
        [$teamA] = $this->teamWithLedger('ทีม A', 1000, 400);
        $this->teamWithLedger('ทีม B', 5000, 0);
        $leader = $this->user('labor-team', ['labor_team_id' => $teamA->id]);

        $response = $this->getJson('/api/v1/labor/dashboard', $this->bearer($leader))->assertOk();

        $response->assertJsonPath('mode', 'own-team-only')
            ->assertJsonPath('own_team.team.name', 'ทีม A')
            ->assertJsonPath('own_team.billed', 1000)
            ->assertJsonPath('own_team.paid', 400)
            ->assertJsonPath('own_team.outstanding', 600)
            ->assertJsonMissingPath('teams');
        $this->assertStringNotContainsString('ทีม B', $response->getContent());
    }

    public function test_labor_member_sees_only_own_totals(): void
    {
        [$team, $member] = $this->teamWithLedger('ทีม A', 1000, 250);
        $memberUser = $this->user('labor-member', ['labor_team_id' => $team->id]);
        $member->update(['user_id' => $memberUser->id]);

        $this->getJson('/api/v1/labor/dashboard', $this->bearer($memberUser))
            ->assertOk()
            ->assertJsonPath('mode', 'own-member-only')
            ->assertJsonPath('own_member.outstanding', 750)
            ->assertJsonMissingPath('own_team')
            ->assertJsonMissingPath('teams');
    }

    public function test_labor_accounting_sees_all_teams_overview(): void
    {
        $this->teamWithLedger('ทีม A', 1000, 400);
        $this->teamWithLedger('ทีม B', 5000, 0);
        $accounting = $this->user('labor-accounting');

        $this->getJson('/api/v1/labor/dashboard', $this->bearer($accounting))
            ->assertOk()
            ->assertJsonPath('mode', 'overview')
            ->assertJsonCount(2, 'teams')
            ->assertJsonStructure(['recent_activity', 'books_balance', 'charge_type_stats', 'charge_type_grand_total']);
    }

    public function test_user_without_labor_access_is_forbidden(): void
    {
        $this->getJson('/api/v1/labor/dashboard', $this->bearer($this->user('staff')))->assertStatus(403);

        $admin = $this->user('admin', ['labor_access_level' => 'none']);
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/labor/dashboard', $this->bearer($admin))->assertStatus(403);
    }

    // ---- Chat ------------------------------------------------------------

    public function test_chat_contacts_and_send_work_with_token(): void
    {
        $admin = $this->user('admin');
        $staff = $this->user('staff');
        $headers = $this->bearer($admin);

        $this->getJson('/api/v1/chat/contacts', $headers)
            ->assertOk()
            ->assertJsonFragment(['name' => $staff->name]);

        $this->postJson('/api/v1/chat/send', ['receiver_id' => $staff->id, 'message' => 'สวัสดีจากมือถือ'], $headers)
            ->assertSuccessful();

        $this->assertDatabaseHas('chat_messages', [
            'sender_id' => $admin->id,
            'receiver_id' => $staff->id,
            'message' => 'สวัสดีจากมือถือ',
        ]);
    }

    public function test_chat_rules_match_web_for_employer(): void
    {
        $employer = $this->user('employer');

        $this->getJson('/api/v1/chat/contacts', $this->bearer($employer))->assertStatus(403);
    }

    // ---- Read-only (expired contract) -------------------------------------

    public function test_read_only_mode_blocks_writes_but_not_reads_or_logout(): void
    {
        $user = $this->user('staff');
        $headers = $this->bearer($user);

        Cache::put(ContractStatusService::CACHE_KEY, ['mode' => ContractStatusService::MODE_READ_ONLY, 'effective_end' => '2026-01-01'], 600);

        $this->putJson('/api/v1/me/locale', ['locale' => 'en'], $headers)->assertStatus(423)->assertJsonPath('read_only', true);
        $this->getJson('/api/v1/me', $headers)->assertOk();
        $this->postJson('/api/v1/auth/logout', [], $headers)->assertOk();
    }
}
