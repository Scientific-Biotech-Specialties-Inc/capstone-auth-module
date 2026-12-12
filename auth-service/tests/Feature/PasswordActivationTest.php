<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Role;
use App\Models\User;
use App\Models\UserCredential;
use App\Models\UserProfile;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Self-activation deadlock fix: UI-created accounts start inactive and
 * activate inside changePassword(). That endpoint must therefore be
 * reachable WITHOUT passing the active.session check (which 401s
 * inactive users before the controller ever runs). RSA-encrypts fields
 * in-test exactly like real clients (no reliance on APP_ENV bypasses).
 */
class PasswordActivationTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, string> */
    private array $sessionIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(DepartmentSeeder::class);
        $this->seed(UserSeeder::class);
        Mail::fake();
    }

    private function makeInactiveUser(): User
    {
        $role = Role::where('name', 'Employee')->firstOrFail();
        $dept = Department::where('name', 'Operations')->firstOrFail();

        $user = User::updateOrCreate(
            ['email' => 'inactive.probe@example.com'],
            ['is_active' => false, 'is_password_changed' => false, 'email_verified' => true, 'email_verified_at' => now()]
        );
        UserCredential::updateOrCreate(
            ['user_id' => $user->id],
            ['password_hash' => Hash::make('TempPass123!', ['rounds' => 4]), 'must_change_password' => true, 'password_changed_at' => now()]
        );
        UserProfile::updateOrCreate(
            ['user_id' => $user->id],
            ['first_name' => 'Inactive', 'middle_name' => null, 'last_name' => 'Probe', 'role_id' => $role->id, 'department_id' => $dept->id]
        );

        $sessionId = (string) Str::uuid();
        DB::table('user_sessions')->insert([
            'user_id' => $user->id,
            'session_id' => $sessionId,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Testing',
            'last_active_at' => now(),
            'is_active' => true,
            'created_at' => now(),
        ]);
        $this->sessionIds[$user->id] = $sessionId;

        return $user;
    }

    /** Encrypt fields the way browser clients do (PKCS#1 v1.5 + base64).
     * Uses ONE key for all fields per call (fewer moving parts). */
    private function rsaSeal(string $plain, string $publicKey): string
    {
        openssl_public_encrypt($plain, $encrypted, $publicKey);

        return base64_encode($encrypted);
    }

    private function changePassword(User $user, string $current, string $next)
    {
        $key = $this->getJson('/api/encryption-key')->assertOk()->json();

        return $this->actingAs($user, 'api')
            ->postJson('/api/me/password', [
                'current_password' => $this->rsaSeal($current, $key['public_key']),
                'new_password' => $this->rsaSeal($next, $key['public_key']),
                'new_password_confirmation' => $this->rsaSeal($next, $key['public_key']),
            ], [
                'X-Session-ID' => $this->sessionIds[$user->id],
                'X-Key-Id' => $key['key_id'],
            ]);
    }

    public function test_inactive_user_can_change_password_and_activates()
    {
        $user = $this->makeInactiveUser();
        $this->assertFalse((bool) $user->is_active);

        $response = $this->changePassword($user, 'TempPass123!', 'NewSecurePass456@');

        $response->assertStatus(200)
            ->assertCookie('access_token')
            ->assertCookie('refresh_token')
            ->assertJsonPath('user.is_active', true)
            ->assertJsonPath('user.is_password_changed', true);

        $user->refresh();
        $this->assertTrue((bool) $user->is_active);
        $this->assertTrue((bool) $user->is_password_changed);
        $freshHash = DB::table('user_credentials')->where('user_id', $user->id)->value('password_hash');
        $this->assertTrue(Hash::check('NewSecurePass456@', (string) $freshHash));

        // Verify subsequent login & /api/user do not kick the user out
        $loginResponse = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'NewSecurePass456@',
        ]);
        $loginResponse->assertStatus(200)
            ->assertJson(['password_change_required' => false])
            ->assertCookie('access_token');

        $token = $loginResponse->getCookie('access_token', false)->getValue();
        $sessionId = $loginResponse->getCookie('session_id', false)->getValue();

        $this->getJson('/api/user', [
            'Authorization' => 'Bearer '.$token,
            'X-Session-ID' => $sessionId,
        ])->assertStatus(200)
            ->assertJsonPath('user.is_active', true);
    }

    public function test_change_password_still_rejects_wrong_current_password()
    {
        $user = $this->makeInactiveUser();

        $response = $this->changePassword($user, 'WrongPass999!', 'NewSecurePass456@');

        $response->assertStatus(422);
        $this->assertFalse((bool) $user->refresh()->is_active);
    }

    public function test_expired_temporary_password_blocks_login(): void
    {
        $user = $this->makeInactiveUser();
        DB::table('user_credentials')
            ->where('user_id', $user->id)
            ->update(['password_changed_at' => now()->subHours(49)]);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'TempPass123!',
        ]);

        $response->assertStatus(403)
            ->assertJson(['code' => 'TEMP_PASSWORD_EXPIRED']);
    }

    public function test_expired_force_change_window_rejects_session_only_change(): void
    {
        $user = $this->makeInactiveUser();
        DB::table('user_sessions')
            ->where('session_id', $this->sessionIds[$user->id])
            ->update(['created_at' => now()->subMinutes(16)]);

        $key = $this->getJson('/api/encryption-key')->assertOk()->json();

        $response = $this->postJson('/api/me/password', [
            'current_password' => $this->rsaSeal('TempPass123!', $key['public_key']),
            'new_password' => $this->rsaSeal('NewSecurePass456@', $key['public_key']),
            'new_password_confirmation' => $this->rsaSeal('NewSecurePass456@', $key['public_key']),
        ], [
            'X-Session-ID' => $this->sessionIds[$user->id],
            'X-Key-Id' => $key['key_id'],
        ]);

        $response->assertStatus(401)
            ->assertJson(['code' => 'PASSWORD_CHANGE_WINDOW_EXPIRED']);
    }

    public function test_admin_deactivated_user_is_blocked_at_login(): void
    {
        $user = $this->makeInactiveUser();
        $user->update(['is_password_changed' => true, 'is_active' => false, 'deactivated_at' => now()]);
        $sessionsBefore = DB::table('user_sessions')->where('user_id', $user->id)->count();

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'TempPass123!',
        ]);

        $response->assertStatus(403)
            ->assertJson([
                'code' => 'ACCOUNT_INACTIVE',
                'message' => 'Your account has been deactivated. Please contact your administrator.',
            ])
            ->assertCookieMissing('access_token')
            ->assertCookieMissing('refresh_token')
            ->assertCookieMissing('session_id')
            ->assertCookieMissing('is_authenticated');

        $this->assertEquals(
            $sessionsBefore,
            DB::table('user_sessions')->where('user_id', $user->id)->count()
        );

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $user->id,
            'action' => 'LOGIN_BLOCKED_INACTIVE',
        ]);
    }

    public function test_pre_activation_user_deactivated_by_admin_is_blocked_at_login(): void
    {
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $user = $this->makeInactiveUser();
        $user->update(['is_active' => true, 'is_password_changed' => false]);

        $adminToken = $admin->createToken('auth_token')->accessToken;
        $adminSessionId = (string) Str::uuid();
        DB::table('user_sessions')->insert([
            'user_id' => $admin->id,
            'session_id' => $adminSessionId,
            'is_active' => true,
            'last_active_at' => now(),
            'created_at' => now(),
        ]);
        DB::table('user_credentials')->updateOrInsert(
            ['user_id' => $admin->id],
            ['password_hash' => Hash::make('AdminPass123!', ['rounds' => 4]), 'must_change_password' => false, 'created_at' => now(), 'updated_at' => now()]
        );

        // Admin explicitly toggles user to inactive before user changed temporary password.
        $this->patchJson("/api/admin/users/{$user->id}/status", [
            'password' => 'AdminPass123!',
        ], [
            'Authorization' => 'Bearer '.$adminToken,
            'X-Session-ID' => $adminSessionId,
        ])->assertOk();

        $user->refresh();
        $this->assertFalse((bool) $user->is_active);
        $this->assertNotNull($user->deactivated_at);

        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'TempPass123!',
        ])->assertStatus(403)
            ->assertJson([
                'code' => 'ACCOUNT_INACTIVE',
                'message' => 'Your account has been deactivated. Please contact your administrator.',
            ])
            ->assertCookieMissing('access_token')
            ->assertCookieMissing('session_id');
    }

    public function test_deactivated_user_cannot_refresh_or_access_me(): void
    {
        $user = $this->makeInactiveUser();
        $user->update(['is_active' => true, 'is_password_changed' => true, 'deactivated_at' => null]);
        DB::table('user_credentials')
            ->where('user_id', $user->id)
            ->update([
                'password_hash' => Hash::make('ActivePass123!', ['rounds' => 4]),
                'must_change_password' => false,
            ]);

        $loginResponse = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'ActivePass123!',
        ])->assertOk();

        $accessToken = $loginResponse->getCookie('access_token', false)->getValue();
        $refreshToken = $loginResponse->getCookie('refresh_token', false)->getValue();
        $sessionId = $loginResponse->getCookie('session_id', false)->getValue();

        $user->update(['is_active' => false, 'deactivated_at' => now()]);
        DB::table('user_sessions')->where('user_id', $user->id)->update(['is_active' => false]);

        $this->getJson('/api/user', [
            'Authorization' => 'Bearer '.$accessToken,
            'X-Session-ID' => $sessionId,
        ])->assertStatus(401)
            ->assertJson([
                'code' => 'ACCOUNT_INACTIVE',
                'message' => 'Your account has been deactivated. Please contact your administrator.',
            ]);

        $refreshCountBefore = DB::table('refresh_tokens')->where('user_id', $user->id)->count();

        $this->postJson('/api/refresh', [
            'refresh_token' => $refreshToken,
        ])->assertStatus(403)
            ->assertJson([
                'code' => 'ACCOUNT_INACTIVE',
                'message' => 'Your account has been deactivated. Please contact your administrator.',
            ]);

        $this->assertEquals(
            $refreshCountBefore,
            DB::table('refresh_tokens')->where('user_id', $user->id)->count()
        );
    }
}
