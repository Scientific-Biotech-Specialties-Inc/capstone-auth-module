<?php

namespace App\Services;

use App\Contracts\EmailNotificationServiceInterface;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use App\Repositories\Contracts\SessionRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    protected UserRepositoryInterface $userRepo;

    protected SessionRepositoryInterface $sessionRepo;

    protected AuditLogRepositoryInterface $auditLogRepo;

    protected InternalAuditService $internalAuditService;

    protected EmailNotificationServiceInterface $emailNotificationService;

    protected PasswordPolicyService $policyService;

    public function __construct(
        UserRepositoryInterface $userRepo,
        SessionRepositoryInterface $sessionRepo,
        AuditLogRepositoryInterface $auditLogRepo,
        InternalAuditService $internalAuditService,
        EmailNotificationServiceInterface $emailNotificationService,
        PasswordPolicyService $policyService
    ) {
        $this->userRepo = $userRepo;
        $this->sessionRepo = $sessionRepo;
        $this->auditLogRepo = $auditLogRepo;
        $this->internalAuditService = $internalAuditService;
        $this->emailNotificationService = $emailNotificationService;
        $this->policyService = $policyService;
    }

    public function attemptLogin(string $email, string $password, string $ip, string $userAgent): array
    {
        $throttleKey = 'login:'.Str::lower($email).'|'.$ip;

        if (RateLimiter::tooManyAttempts($throttleKey, 3)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw new HttpResponseException(
                response()->json([
                    'message' => 'Too many login attempts. Please try again in '.ceil($seconds / 60).' minutes.',
                    'errors' => ['email' => ['Account temporarily locked.']],
                ], 429)
            );
        }

        $user = $this->userRepo->findByEmail($email, ['profile.role', 'profile.department', 'credentials']);

        if (! $user || ! $user->credentials || ! Hash::check($password, $user->credentials->password_hash)) {
            RateLimiter::hit($throttleKey, 900); // 15 minutes lockout

            $this->auditLogRepo->log(
                $user ? $user->id : null,
                'LOGIN_FAILED',
                'Failed login attempt for email: '.$email,
                $ip,
                $userAgent
            );

            throw ValidationException::withMessages([
                'email' => ['Invalid email or password.'],
            ]);
        }

        RateLimiter::clear($throttleKey);

        // Block accounts manually deactivated by an admin (whether active previously or deactivated pre-activation).
        if ($user->isDeactivated()) {
            $this->auditLogRepo->log(
                $user->id,
                'LOGIN_BLOCKED_INACTIVE',
                'Inactive account attempted login: '.$email,
                $ip,
                $userAgent
            );

            throw new HttpResponseException(
                response()->json([
                    'message' => 'Your account has been deactivated. Please contact your administrator.',
                    'code' => 'ACCOUNT_INACTIVE',
                ], 403)
            );
        }

        $policy = $this->policyService->getPolicy();

        if ($this->policyService->isTempPasswordExpired($user)) {
            $this->auditLogRepo->log(
                $user->id,
                'TEMP_PASSWORD_EXPIRED',
                'Expired temporary password login attempt: '.$email,
                $ip,
                $userAgent
            );

            throw new HttpResponseException(
                response()->json([
                    'message' => "Your temporary password has expired after {$policy->temp_password_expiry_hours} hours. Please use Forgot Password or contact an administrator.",
                    'code' => 'TEMP_PASSWORD_EXPIRED',
                ], 403)
            );
        }

        $isPasswordExpired = $this->policyService->isPasswordExpired($user);
        $passwordChangeRequired = ! $user->is_password_changed || $isPasswordExpired;
        $shouldIssueTokens = ! $passwordChangeRequired;
        $accessToken = null;
        $refreshTokenPlain = null;
        $sessionId = (string) Str::uuid();

        $this->sessionRepo->createSession($user->id, $sessionId, $ip, $userAgent);

        if ($shouldIssueTokens) {
            $accessToken = $user->createToken('auth_token')->accessToken;
            $refreshTokenPlain = Str::random(128);
            $refreshTokenHash = hash('sha256', $refreshTokenPlain);
            $this->sessionRepo->createRefreshToken($user->id, $refreshTokenHash, $ip, $userAgent);
        }

        // Log login success synchronously — defer() does not fire reliably under
        // the PHP built-in CLI server (php artisan serve) used in development.
        $this->auditLogRepo->log(
            $user->id,
            'LOGIN_SUCCESS',
            'Successful login for email: '.$email,
            $ip,
            $userAgent
        );

        if ($user->profile?->department?->name === 'Sales & Marketing') {
            $this->internalAuditService->pushEvent(
                'Login Success',
                'Session',
                $user->id,
                [
                    'email' => $email,
                    'ip_address' => $ip,
                    'user_agent' => $userAgent,
                ],
                $user
            );
        }

        $permissions = $user->profile?->role?->permissions()
            ?->pluck('slug') ?? collect();

        Cache::put("user_permissions:{$user->id}", $permissions->toArray(), 86400);

        $user->unsetRelation('credentials');

        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshTokenPlain,
            'session_id' => $sessionId,
            'password_change_required' => $passwordChangeRequired,
            'password_change_reason' => ! $user->is_password_changed ? 'temporary_password' : ($isPasswordExpired ? 'password_expired' : null),
            'password_change_expires_at' => $passwordChangeRequired && $policy->force_change_window_minutes > 0
                ? now()->addMinutes($policy->force_change_window_minutes)->toIso8601String()
                : null,
            'force_change_window_minutes' => $policy->force_change_window_minutes,
            'min_password_length' => $policy->min_length,
            'user' => $this->formatUserForFrontend($user),
            'user_model' => $user,
            'permissions' => $permissions,
        ];
    }

    public function refreshSession(string $refreshTokenPlain, string $ip, string $userAgent): array
    {
        $tokenHash = hash('sha256', $refreshTokenPlain);
        $tokenRecord = $this->sessionRepo->findRefreshToken($tokenHash);

        if (! $tokenRecord || now()->greaterThan($tokenRecord->expires_at)) {
            throw ValidationException::withMessages([
                'refresh_token' => ['Invalid or expired refresh token.'],
            ]);
        }

        $user = $this->userRepo->findById($tokenRecord->user_id);

        if ($user && $user->isDeactivated()) {
            $this->sessionRepo->invalidateAllSessions($user->id);
            $this->sessionRepo->revokeAllRefreshTokens($user->id);

            throw new HttpResponseException(
                response()->json([
                    'message' => 'Your account has been deactivated. Please contact your administrator.',
                    'code' => 'ACCOUNT_INACTIVE',
                ], 403)
            );
        }

        // Reuse Detection
        if ($tokenRecord->is_revoked) {
            $this->sessionRepo->revokeAllRefreshTokens($tokenRecord->user_id);
            throw ValidationException::withMessages([
                'refresh_token' => ['Token compromise detected. All sessions revoked.'],
            ]);
        }

        if (! $user || ! $user->is_active) {
            throw ValidationException::withMessages([
                'refresh_token' => ['User is inactive or not found.'],
            ]);
        }

        // Rotation
        $this->sessionRepo->revokeRefreshToken($tokenHash);

        $newRefreshTokenPlain = Str::random(128);
        $newRefreshTokenHash = hash('sha256', $newRefreshTokenPlain);

        $this->sessionRepo->createRefreshToken($tokenRecord->user_id, $newRefreshTokenHash, $ip, $userAgent);

        $accessToken = $user->createToken('auth_token')->accessToken;

        return [
            'access_token' => $accessToken,
            'refresh_token' => $newRefreshTokenPlain,
            'user' => $this->formatUserForFrontend($user),
            'user_model' => $user,
        ];
    }

    public function formatUserForFrontend(User $user): array
    {
        return [
            'id' => $user->id,
            'email' => $user->email,
            'is_active' => (bool) $user->is_active,
            'is_password_changed' => (bool) $user->is_password_changed,
            'password_expired' => $this->policyService->isPasswordExpired($user),
            'profile' => $user->profile ? [
                'first_name' => $user->profile->first_name,
                'middle_name' => $user->profile->middle_name,
                'last_name' => $user->profile->last_name,
                'phone' => $user->profile->phone,
                'address' => $user->profile->address,
                'role' => $user->profile->role ? [
                    'name' => $user->profile->role->name,
                    // nav_group drives CMS's route gating (admin/manager/
                    // staff) — must be included here or a freshly logged-in
                    // user has no nav_group until refreshPermissions() runs,
                    // which blocks every route and can loop (see CMS
                    // router's not-found fallback).
                    'nav_group' => $user->profile->role->nav_group,
                ] : null,
                'department' => $user->profile->department ? [
                    'name' => $user->profile->department->name,
                ] : null,
                'branch' => $user->profile->branch ? [
                    'id' => $user->profile->branch->id,
                    'name' => $user->profile->branch->name,
                    'address' => $user->profile->branch->address,
                ] : null,
            ] : null,
        ];
    }

    public function logout(?string $refreshTokenPlain, ?string $sessionId, ?User $user, ?string $ip = null, ?string $userAgent = null): void
    {
        if ($refreshTokenPlain) {
            $tokenHash = hash('sha256', $refreshTokenPlain);
            $this->sessionRepo->revokeRefreshToken($tokenHash);
        }

        if ($user && $user->token()) {
            $tokenId = $user->token()->id;
            Cache::put("jwt_blacklist:{$tokenId}", true, 120 * 60);
            Cache::forget("user_permissions:{$user->id}");
            $user->token()->revoke();
        }

        if ($sessionId) {
            $this->sessionRepo->invalidateSession($sessionId);
        }

        if ($user) {
            $ipAddress = $ip ?? request()->ip() ?? '';
            $ua = $userAgent ?? request()->userAgent() ?? '';

            $this->auditLogRepo->log(
                $user->id,
                'Logout',
                'User logged out: '.$user->email,
                $ipAddress,
                $ua
            );

            $user->loadMissing(['profile.department', 'profile.role']);
            if ($user->profile?->department?->name === 'Sales & Marketing') {
                $this->internalAuditService->pushEvent(
                    'Logout',
                    'Session',
                    $user->id,
                    [
                        'email' => $user->email,
                        'ip_address' => $ipAddress,
                        'user_agent' => $ua,
                    ],
                    $user
                );
            }
        }
    }

    public function sendPasswordReset(string $email, string $ip): void
    {
        $rateLimitKey = "pwd_reset:{$ip}";
        $windowStart = now()->subHour();

        $hits = $this->sessionRepo->getRateLimitCount($rateLimitKey, $windowStart);

        if ($hits >= 3) {
            throw new HttpResponseException(
                response()->json(['message' => 'Too many password reset attempts. Please try again later.'], 429)
                    ->header('Retry-After', 3600)
            );
        }

        $this->sessionRepo->logRateLimit($rateLimitKey);

        $user = $this->userRepo->findByEmail($email);

        if ($user) {
            $tokenPlain = Str::random(64);
            $tokenHash = hash('sha256', $tokenPlain);

            $this->sessionRepo->createPasswordResetToken($user->id, $tokenHash);

            $this->emailNotificationService->queueNotification(
                'password_reset',
                $user->email,
                [
                    'email' => $user->email,
                    'reset_url' => rtrim((string) config('app.frontend_url', 'http://localhost:5173'), '/').'/reset-password?token='.urlencode($tokenPlain),
                    'app_name' => config('app.name'),
                ],
                $user->id,
                'Reset Your Password'
            );
        }
    }

    public function resetPassword(string $tokenPlain, string $password): void
    {
        $tokenHash = hash('sha256', $tokenPlain);
        $tokenRecord = $this->sessionRepo->findPasswordResetToken($tokenHash);

        if (! $tokenRecord) {
            throw ValidationException::withMessages([
                'token' => ['Invalid or expired password reset token.'],
            ]);
        }

        $user = $this->userRepo->findById($tokenRecord->user_id);

        if (! $user) {
            throw ValidationException::withMessages([
                'token' => ['User not found.'],
            ]);
        }

        $this->policyService->assertPasswordNotReused($user, $password, 'password');

        DB::transaction(function () use ($user, $tokenRecord, $password) {
            $newHash = Hash::make($password, ['rounds' => 12]);
            $updated = $this->userRepo->savePasswordCredentials(
                $user->id,
                $newHash,
                false
            );

            if (! $updated) {
                throw ValidationException::withMessages([
                    'password' => ['Unable to update password credentials for this account.'],
                ]);
            }

            $this->policyService->recordPasswordHistory($user->id, $newHash);

            $updates = [
                'is_password_changed' => true,
            ];
            if (! $user->is_active && ! $user->is_password_changed && $user->deactivated_at === null) {
                $updates['is_active'] = true;
            }

            $this->userRepo->update($user->id, $updates);

            $this->sessionRepo->usePasswordResetToken($tokenRecord->id);
            $this->sessionRepo->invalidateAllSessions($user->id);
            $this->sessionRepo->revokeAllRefreshTokens($user->id);
        });
    }

    public function sendVerificationEmail(User $user): void
    {
        if ($user->email_verified) {
            throw ValidationException::withMessages([
                'email' => ['Email already verified.'],
            ]);
        }

        $rateLimitKey = "email_verify:{$user->id}";
        $windowStart = now()->subHours(24);

        $hits = $this->sessionRepo->getRateLimitCount($rateLimitKey, $windowStart);

        if ($hits >= 3) {
            throw new HttpResponseException(
                response()->json(['message' => 'Too many verification attempts. Please try again later.'], 429)
            );
        }

        $this->sessionRepo->logRateLimit($rateLimitKey);

        $tokenPlain = Str::random(64);
        $tokenHash = hash('sha256', $tokenPlain);

        $this->sessionRepo->createEmailVerificationToken($user->id, $tokenHash);

        $url = config('app.frontend_url', 'http://localhost:5173').'/verify-email?token='.$tokenPlain;
        $this->emailNotificationService->queueNotification(
            'email_verification',
            $user->email,
            [
                'email' => $user->email,
                'verification_url' => $url,
                'app_name' => config('app.name'),
            ],
            $user->id,
            'Verify Your Email Address'
        );
    }

    public function verifyEmail(string $tokenPlain): void
    {
        $tokenHash = hash('sha256', $tokenPlain);
        $tokenRecord = $this->sessionRepo->findEmailVerificationToken($tokenHash);

        if (! $tokenRecord) {
            throw ValidationException::withMessages([
                'token' => ['Invalid or expired verification token.'],
            ]);
        }

        $user = $this->userRepo->findById($tokenRecord->user_id);

        if (! $user) {
            throw ValidationException::withMessages([
                'token' => ['User not found.'],
            ]);
        }

        if ($user->email_verified) {
            return;
        }

        DB::transaction(function () use ($user, $tokenRecord) {
            $this->userRepo->update($user->id, [
                'email_verified' => true,
                'email_verified_at' => now(),
            ]);

            $this->sessionRepo->useEmailVerificationToken($tokenRecord->id);
        });
    }

    public function verifyAccessToken(string $token): array
    {
        if (str_contains($token, '|')) {
            $token = explode('|', $token)[1];
        }

        $accessToken = PersonalAccessToken::findToken($token);

        if (! $accessToken || ($accessToken->expires_at && $accessToken->expires_at->isPast())) {
            throw new HttpResponseException(
                response()->json(['valid' => false, 'message' => 'Invalid or expired token.'], 401)
            );
        }

        $user = $accessToken->tokenable->load(['profile.role.permissions', 'profile.department']);

        return [
            'valid' => true,
            'user' => [
                'id' => $user->id,
                'email' => $user->email,
                'first_name' => $user->profile->first_name,
                'last_name' => $user->profile->last_name,
                'role' => $user->profile->role->name,
                'department' => $user->profile->department->name,
                'permissions' => $user->profile->role->permissions->pluck('slug'),
            ],
        ];
    }

    public function changePassword(User $user, string $currentPassword, string $newPassword, string $ip, string $userAgent, bool $issueSessionTokens = false): array
    {
        if ($user->isDeactivated()) {
            throw new HttpResponseException(
                response()->json([
                    'message' => 'Your account has been deactivated. Please contact your administrator.',
                    'code' => 'ACCOUNT_INACTIVE',
                ], 403)
            );
        }

        $throttleKey = 'pwd_change:'.$user->id;
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            throw new HttpResponseException(
                response()->json([
                    'message' => 'Too many failed password attempts. Please try again in '.ceil($seconds / 60).' minutes.',
                ], 429)
            );
        }

        $user->load(['credentials', 'profile.role', 'profile.department', 'profile.branch']);
        if (! $user->credentials) {
            throw ValidationException::withMessages([
                'current_password' => ['Password credentials are missing for this account.'],
            ]);
        }

        if (! Hash::check($currentPassword, $user->credentials->password_hash)) {
            RateLimiter::hit($throttleKey, 900);
            throw ValidationException::withMessages([
                'current_password' => ['The provided current password is incorrect.'],
            ]);
        }

        RateLimiter::clear($throttleKey);

        $isForcedChange = ! $user->is_password_changed
            || (bool) $user->credentials->must_change_password
            || $this->policyService->isPasswordExpired($user);

        $this->policyService->assertCooldownElapsed($user, $isForcedChange);
        $this->policyService->assertPasswordNotReused($user, $newPassword, 'new_password');

        DB::transaction(function () use ($user, $newPassword): void {
            $newHash = Hash::make($newPassword);
            $updated = $this->userRepo->savePasswordCredentials(
                $user->id,
                $newHash,
                false
            );

            if (! $updated) {
                throw ValidationException::withMessages([
                    'new_password' => ['Unable to update password credentials for this account.'],
                ]);
            }

            $this->policyService->recordPasswordHistory($user->id, $newHash);

            $updates = ['is_password_changed' => true];
            if (! $user->is_active && ! $user->is_password_changed && $user->deactivated_at === null) {
                $updates['is_active'] = true;
            }

            $this->userRepo->update($user->id, $updates);
        });

        $user->refresh()->load(['profile.role', 'profile.department', 'profile.branch']);

        $accessToken = null;
        $refreshTokenPlain = null;
        if ($issueSessionTokens || $isForcedChange) {
            $accessToken = $user->createToken('auth_token')->accessToken;
            $refreshTokenPlain = Str::random(128);
            $this->sessionRepo->createRefreshToken($user->id, hash('sha256', $refreshTokenPlain), $ip, $userAgent);
        }

        $this->auditLogRepo->log(
            $user->id,
            'PASSWORD_CHANGED',
            'User changed password: '.$user->email,
            $ip,
            $userAgent
        );

        $this->internalAuditService->pushEvent(
            'password_changed',
            'User',
            $user->id,
            [
                'email' => $user->email,
            ],
            $user
        );

        $this->emailNotificationService->queueNotification(
            'password_changed_confirmation',
            $user->email,
            [
                'email' => $user->email,
                'first_name' => $user->profile?->first_name,
                'app_name' => config('app.name'),
                'changed_at' => now()->toDateTimeString(),
            ],
            $user->id,
            'Your Password Was Changed'
        );

        return [
            'user' => $this->formatUserForFrontend($user),
            'access_token' => $accessToken,
            'refresh_token' => $refreshTokenPlain,
        ];
    }
}
