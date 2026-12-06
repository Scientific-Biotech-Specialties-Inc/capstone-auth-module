<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\PasswordHistory;
use App\Models\PasswordPolicy;
use App\Models\User;
use Database\Seeders\DepartmentSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class PasswordPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(DepartmentSeeder::class);
        $this->seed(UserSeeder::class);
        Mail::fake();
    }

    private function sessionHeadersFor(User $user): array
    {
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

        return ['X-Session-ID' => $sessionId];
    }

    public function test_public_password_policy_endpoint_returns_defaults(): void
    {
        $this->getJson('/api/password-policy')
            ->assertOk()
            ->assertJsonPath('policy.min_length', 12)
            ->assertJsonPath('policy.temp_password_expiry_hours', 48)
            ->assertJsonPath('policy.max_password_age_days', 90)
            ->assertJsonPath('policy.password_history_count', 5)
            ->assertJsonPath('policy.change_cooldown_hours', 24)
            ->assertJsonPath('policy.force_change_window_minutes', 15);
    }

    public function test_only_super_admin_can_view_and_update_password_policy(): void
    {
        $itAdmin = User::where('email', 'admin@example.com')->firstOrFail();
        $superAdmin = User::where('email', 'superadmin@sbsi.com')->firstOrFail();

        $this->actingAs($itAdmin, 'api')
            ->withHeaders($this->sessionHeadersFor($itAdmin))
            ->getJson('/api/admin/password-policy')
            ->assertStatus(403);

        $this->actingAs($itAdmin, 'api')
            ->withHeaders($this->sessionHeadersFor($itAdmin))
            ->putJson('/api/admin/password-policy', [
                'min_length' => 14,
                'temp_password_expiry_hours' => 72,
                'max_password_age_days' => 60,
                'password_history_count' => 6,
                'change_cooldown_hours' => 12,
                'force_change_window_minutes' => 20,
            ])
            ->assertStatus(403);

        $this->actingAs($superAdmin, 'api')
            ->withHeaders($this->sessionHeadersFor($superAdmin))
            ->putJson('/api/admin/password-policy', [
                'min_length' => 14,
                'temp_password_expiry_hours' => 72,
                'max_password_age_days' => 60,
                'password_history_count' => 6,
                'change_cooldown_hours' => 12,
                'force_change_window_minutes' => 20,
            ])
            ->assertOk()
            ->assertJsonPath('policy.max_password_age_days', 60)
            ->assertJsonPath('policy.password_history_count', 6);

        $this->assertDatabaseHas('password_policies', [
            'max_password_age_days' => 60,
            'password_history_count' => 6,
            'updated_by' => $superAdmin->id,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $superAdmin->id,
            'action' => 'PASSWORD_POLICY_UPDATED',
        ]);
    }

    public function test_max_password_age_forces_password_rotation_on_login(): void
    {
        $user = User::where('email', 'sales@example.com')->firstOrFail();
        PasswordPolicy::query()->firstOrFail()->update(['max_password_age_days' => 30]);
        DB::table('user_credentials')
            ->where('user_id', $user->id)
            ->update(['password_changed_at' => now()->subDays(31)]);

        $loginResponse = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $loginResponse->assertOk()
            ->assertJson([
                'password_change_required' => true,
                'password_change_reason' => 'password_expired',
            ])
            ->assertCookieExpired('access_token');

        $sessionId = $loginResponse->getCookie('session_id', false)->getValue();

        // Session-only renewal succeeds, resets password_changed_at, and issues live cookies
        $changeResponse = $this->withHeader('X-Session-ID', $sessionId)
            ->postJson('/api/me/password', [
                'current_password' => 'password',
                'new_password' => 'RenewedPass123!',
                'new_password_confirmation' => 'RenewedPass123!',
            ]);

        $changeResponse->assertOk()
            ->assertCookie('access_token')
            ->assertCookie('refresh_token')
            ->assertJsonPath('user.password_expired', false);

        // Next login with renewed password does NOT require password change
        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'RenewedPass123!',
        ])->assertOk()
            ->assertJson([
                'password_change_required' => false,
                'password_change_reason' => null,
            ])
            ->assertJsonPath('user.password_expired', false)
            ->assertCookie('access_token');
    }

    public function test_password_history_and_cooldown_are_enforced_on_voluntary_change(): void
    {
        $user = User::where('email', 'sales@example.com')->firstOrFail();
        $headers = $this->sessionHeadersFor($user);

        PasswordPolicy::query()->firstOrFail()->update([
            'password_history_count' => 3,
            'change_cooldown_hours' => 24,
        ]);

        // Set last change outside cooldown and store a historical password
        DB::table('user_credentials')
            ->where('user_id', $user->id)
            ->update(['password_changed_at' => now()->subDays(5)]);

        PasswordHistory::create([
            'user_id' => $user->id,
            'password_hash' => Hash::make('PreviousPass123!', ['rounds' => 4]),
            'created_at' => now()->subDays(10),
        ]);

        // Attempt to reuse historical password -> blocked
        $this->actingAs($user, 'api')
            ->withHeaders($headers)
            ->postJson('/api/me/password', [
                'current_password' => 'password',
                'new_password' => 'PreviousPass123!',
                'new_password_confirmation' => 'PreviousPass123!',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['new_password']);

        // Valid change -> succeeds and records history
        $this->actingAs($user, 'api')
            ->withHeaders($headers)
            ->postJson('/api/me/password', [
                'current_password' => 'password',
                'new_password' => 'BrandNewPass123!',
                'new_password_confirmation' => 'BrandNewPass123!',
            ])
            ->assertOk();

        $this->assertEquals(2, PasswordHistory::where('user_id', $user->id)->count());

        // Second voluntary change immediately -> blocked by 24h cooldown
        $this->actingAs($user, 'api')
            ->withHeaders($headers)
            ->postJson('/api/me/password', [
                'current_password' => 'BrandNewPass123!',
                'new_password' => 'AnotherNewPass123!',
                'new_password_confirmation' => 'AnotherNewPass123!',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['new_password']);
    }

    public function test_oaep_rsa_padding_is_supported_on_password_change(): void
    {
        $user = User::where('email', 'sales@example.com')->firstOrFail();
        $headers = $this->sessionHeadersFor($user);
        DB::table('user_credentials')
            ->where('user_id', $user->id)
            ->update(['password_changed_at' => now()->subDays(5)]);

        $key = $this->getJson('/api/encryption-key')->assertOk()->json();
        $sealOaep = static function (string $plain, string $publicKey): string {
            openssl_public_encrypt($plain, $encrypted, $publicKey, OPENSSL_PKCS1_OAEP_PADDING);

            return base64_encode($encrypted);
        };

        $this->actingAs($user, 'api')
            ->withHeaders(array_merge($headers, [
                'X-Key-Id' => $key['key_id'],
                'X-Key-Padding' => 'oaep',
            ]))
            ->postJson('/api/me/password', [
                'current_password' => $sealOaep('password', $key['public_key']),
                'new_password' => $sealOaep('OaepSecurePass123!', $key['public_key']),
                'new_password_confirmation' => $sealOaep('OaepSecurePass123!', $key['public_key']),
            ])
            ->assertOk();
    }
}
