<?php

namespace Tests\Feature;

use App\Jobs\SendTransactionalEmailJob;
use App\Models\EmailNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
use Illuminate\Support\Str;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        
        // Ensure admin user exists with credentials
        $user = User::firstOrCreate(
            ['email' => 'admin@example.com'],
            ['is_active' => true]
        );
        
        DB::table('user_credentials')->updateOrInsert(
            ['user_id' => $user->id],
            ['password_hash' => Hash::make('password'), 'created_at' => now(), 'updated_at' => now()]
        );
    }

    public function test_forgot_password_generates_token_and_sends_email()
    {
        Queue::fake();

        $response = $this->postJson('/api/forgot-password', [
            'email' => 'admin@example.com'
        ]);

        $response->assertStatus(200)
                 ->assertJson(['message' => 'If an account with that email exists, a password reset link has been sent.']);

        $user = User::where('email', 'admin@example.com')->first();
        
        $this->assertDatabaseCount('password_reset_tokens', 1);
        $this->assertDatabaseHas('email_notifications', [
            'user_id' => $user->id,
            'notification_type' => 'password_reset',
            'recipient_email' => $user->email,
            'template_key' => 'password_reset',
            'status' => 'pending',
        ]);
        Queue::assertPushed(SendTransactionalEmailJob::class);
    }

    public function test_password_reset_notification_payload_uses_frontend_reset_route_with_query_token()
    {
        Queue::fake();
        config(['app.frontend_url' => 'http://localhost:5173']);
        $user = User::where('email', 'admin@example.com')->first();

        $this->postJson('/api/forgot-password', [
            'email' => 'admin@example.com'
        ])->assertStatus(200);

        $notification = EmailNotification::where('user_id', $user->id)
            ->where('notification_type', 'password_reset')
            ->latest('id')
            ->first();

        $this->assertNotNull($notification);
        $this->assertStringStartsWith(
            'http://localhost:5173/reset-password?token=',
            $notification->payload['reset_url']
        );
    }

    public function test_forgot_password_rate_limiting()
    {
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/forgot-password', [
                'email' => 'admin@example.com'
            ]);
        }

        $response = $this->postJson('/api/forgot-password', [
            'email' => 'admin@example.com'
        ]);

        $response->assertStatus(429)
                 ->assertHeader('Retry-After', 3600);
    }

    public function test_reset_password_success()
    {
        $user = User::where('email', 'admin@example.com')->first();
        $tokenPlain = Str::random(64);
        
        DB::table('password_reset_tokens')->insert([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $tokenPlain),
            'expires_at' => now()->addMinutes(15),
            'created_at' => now()
        ]);

        // Create a dummy session and refresh token
        DB::table('user_sessions')->insert([
            'user_id' => $user->id,
            'session_id' => Str::uuid(),
            'is_active' => true,
            'created_at' => now()
        ]);
        
        DB::table('refresh_tokens')->insert([
            'user_id' => $user->id,
            'token_hash' => 'dummy',
            'is_revoked' => false,
            'expires_at' => now()->addDays(30),
            'created_at' => now()
        ]);

        $response = $this->postJson('/api/reset-password', [
            'token' => $tokenPlain,
            'password' => 'NewPass123!@#',
            'password_confirmation' => 'NewPass123!@#',
        ]);

        $response->assertStatus(200);

        // Check token marked as used
        $this->assertDatabaseHas('password_reset_tokens', [
            'token_hash' => hash('sha256', $tokenPlain),
        ]);
        $tokenRecord = DB::table('password_reset_tokens')->where('token_hash', hash('sha256', $tokenPlain))->first();
        $this->assertNotNull($tokenRecord->used_at);

        // Check password policy fields
        $credentials = DB::table('user_credentials')->where('user_id', $user->id)->first();
        $this->assertEquals(0, $credentials->must_change_password);
        $this->assertNotNull($credentials->password_changed_at);
        $this->assertTrue(Hash::check('NewPass123!@#', $credentials->password_hash));

        // Check active sessions revoked
        $this->assertDatabaseMissing('user_sessions', [
            'user_id' => $user->id,
            'is_active' => true
        ]);

        $this->assertDatabaseMissing('refresh_tokens', [
            'user_id' => $user->id,
            'is_revoked' => false
        ]);
    }

    public function test_reset_password_creates_credentials_when_missing()
    {
        $user = User::where('email', 'admin@example.com')->first();
        DB::table('user_credentials')->where('user_id', $user->id)->delete();

        $tokenPlain = Str::random(64);

        DB::table('password_reset_tokens')->insert([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $tokenPlain),
            'expires_at' => now()->addMinutes(15),
            'created_at' => now()
        ]);

        $response = $this->postJson('/api/reset-password', [
            'token' => $tokenPlain,
            'password' => 'BrandNewPass123!@#',
            'password_confirmation' => 'BrandNewPass123!@#',
        ]);

        $response->assertStatus(200);

        $credentials = DB::table('user_credentials')->where('user_id', $user->id)->first();
        $this->assertNotNull($credentials);
        $this->assertEquals(0, $credentials->must_change_password);
        $this->assertNotNull($credentials->password_changed_at);
        $this->assertTrue(Hash::check('BrandNewPass123!@#', $credentials->password_hash));
    }

    public function test_reset_password_fails_with_expired_token()
    {
        $user = User::where('email', 'admin@example.com')->first();
        $tokenPlain = Str::random(64);
        
        DB::table('password_reset_tokens')->insert([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $tokenPlain),
            'expires_at' => now()->subMinutes(1),
            'created_at' => now()
        ]);

        $response = $this->postJson('/api/reset-password', [
            'token' => $tokenPlain,
            'password' => 'NewPass123!@#',
            'password_confirmation' => 'NewPass123!@#',
        ]);

        $response->assertStatus(400);
    }

    public function test_reset_password_fails_with_used_token()
    {
        $user = User::where('email', 'admin@example.com')->first();
        $tokenPlain = Str::random(64);
        
        DB::table('password_reset_tokens')->insert([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $tokenPlain),
            'expires_at' => now()->addMinutes(15),
            'used_at' => now(),
            'created_at' => now()
        ]);

        $response = $this->postJson('/api/reset-password', [
            'token' => $tokenPlain,
            'password' => 'NewPass123!@#',
            'password_confirmation' => 'NewPass123!@#',
        ]);

        $response->assertStatus(400);
    }

    public function test_reset_password_fails_policy()
    {
        $response = $this->postJson('/api/reset-password', [
            'token' => 'dummy',
            'password' => 'weak',
            'password_confirmation' => 'weak',
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['password']);
    }

    public function test_reset_password_activates_never_activated_user(): void
    {
        $user = User::create([
            'email' => 'never-activated@example.com',
            'is_active' => false,
            'is_password_changed' => false,
        ]);

        DB::table('user_credentials')->insert([
            'user_id' => $user->id,
            'password_hash' => Hash::make('TempPass123!'),
            'must_change_password' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tokenPlain = Str::random(64);
        DB::table('password_reset_tokens')->insert([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $tokenPlain),
            'expires_at' => now()->addMinutes(15),
            'created_at' => now(),
        ]);

        $this->postJson('/api/reset-password', [
            'token' => $tokenPlain,
            'password' => 'ActivatedPass123!',
            'password_confirmation' => 'ActivatedPass123!',
        ])->assertStatus(200);

        $user->refresh();
        $this->assertTrue((bool) $user->is_active);
        $this->assertTrue((bool) $user->is_password_changed);
    }

    public function test_reset_password_does_not_reactivate_admin_deactivated_user(): void
    {
        $user = User::create([
            'email' => 'deactivated-by-admin@example.com',
            'is_active' => false,
            'is_password_changed' => true,
        ]);

        DB::table('user_credentials')->insert([
            'user_id' => $user->id,
            'password_hash' => Hash::make('OldPass123!@#'),
            'must_change_password' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $tokenPlain = Str::random(64);
        DB::table('password_reset_tokens')->insert([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $tokenPlain),
            'expires_at' => now()->addMinutes(15),
            'created_at' => now(),
        ]);

        $this->postJson('/api/reset-password', [
            'token' => $tokenPlain,
            'password' => 'NewResetPass123!',
            'password_confirmation' => 'NewResetPass123!',
        ])->assertStatus(200);

        $user->refresh();
        $this->assertFalse((bool) $user->is_active);
    }
}
