<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PasswordHistory;
use App\Models\PasswordPolicy;
use App\Models\User;
use App\Repositories\Contracts\AuditLogRepositoryInterface;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

final class PasswordPolicyService
{
    public const DEFAULTS = [
        'min_length' => 12,
        'temp_password_expiry_hours' => 48,
        'max_password_age_days' => 90,
        'password_history_count' => 5,
        'change_cooldown_hours' => 24,
        'force_change_window_minutes' => 15,
    ];

    public function __construct(
        private readonly AuditLogRepositoryInterface $auditLogRepo,
        private readonly InternalAuditService $internalAuditService,
    ) {}

    public function getPolicy(): PasswordPolicy
    {
        return PasswordPolicy::query()->first() ?? new PasswordPolicy(self::DEFAULTS);
    }

    public function updatePolicy(array $data, User $actor, string $ip, string $userAgent): PasswordPolicy
    {
        $policy = PasswordPolicy::query()->first() ?? new PasswordPolicy(self::DEFAULTS);
        $policy->fill([
            'min_length' => (int) $data['min_length'],
            'temp_password_expiry_hours' => (int) $data['temp_password_expiry_hours'],
            'max_password_age_days' => (int) $data['max_password_age_days'],
            'password_history_count' => (int) $data['password_history_count'],
            'change_cooldown_hours' => (int) $data['change_cooldown_hours'],
            'force_change_window_minutes' => (int) $data['force_change_window_minutes'],
            'updated_by' => $actor->id,
        ]);
        $policy->save();

        $this->auditLogRepo->log(
            $actor->id,
            'PASSWORD_POLICY_UPDATED',
            "Super Admin updated password policy (max_age={$policy->max_password_age_days}d, history={$policy->password_history_count}, temp_expiry={$policy->temp_password_expiry_hours}h)",
            $ip,
            $userAgent
        );

        $this->internalAuditService->pushEvent(
            'password_policy_updated',
            'PasswordPolicy',
            $policy->id,
            $this->toPublicArray($policy),
            $actor
        );

        return $policy->fresh(['updatedBy.profile']) ?? $policy;
    }

    public function passwordRule(): Password
    {
        $policy = $this->getPolicy();

        return Password::min(max(8, $policy->min_length))
            ->letters()
            ->mixedCase()
            ->numbers()
            ->symbols();
    }

    public function isTempPasswordExpired(User $user): bool
    {
        $user->loadMissing('credentials');
        $credentials = $user->credentials;
        if (! $credentials || ! $credentials->must_change_password) {
            return false;
        }

        $policy = $this->getPolicy();
        if ($policy->temp_password_expiry_hours <= 0) {
            return false;
        }

        $issuedAt = $credentials->password_changed_at ?? $credentials->created_at;
        if (! $issuedAt) {
            return false;
        }

        return Carbon::parse($issuedAt)->addHours($policy->temp_password_expiry_hours)->isPast();
    }

    public function isPasswordExpired(User $user): bool
    {
        $user->loadMissing('credentials');
        $credentials = $user->credentials;
        if (! $user->is_password_changed || ! $credentials || $credentials->must_change_password) {
            return false;
        }

        $policy = $this->getPolicy();
        if ($policy->max_password_age_days <= 0) {
            return false;
        }

        $changedAt = $credentials->password_changed_at ?? $credentials->created_at;
        if (! $changedAt) {
            return false;
        }

        return Carbon::parse($changedAt)->addDays($policy->max_password_age_days)->isPast();
    }

    public function isForceChangeWindowExpired(?string $sessionCreatedAt): bool
    {
        if (! $sessionCreatedAt) {
            return false;
        }

        $policy = $this->getPolicy();
        if ($policy->force_change_window_minutes <= 0) {
            return false;
        }

        return Carbon::parse($sessionCreatedAt)->addMinutes($policy->force_change_window_minutes)->isPast();
    }

    public function assertPasswordNotReused(User $user, string $plainPassword, string $errorField = 'new_password'): void
    {
        $user->loadMissing('credentials');
        if ($user->credentials && Hash::check($plainPassword, $user->credentials->password_hash)) {
            throw ValidationException::withMessages([
                $errorField => ['New password must be different from your current password.'],
            ]);
        }

        $policy = $this->getPolicy();
        if ($policy->password_history_count <= 0) {
            return;
        }

        $recentHashes = PasswordHistory::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($policy->password_history_count)
            ->pluck('password_hash');

        foreach ($recentHashes as $historicalHash) {
            if (Hash::check($plainPassword, (string) $historicalHash)) {
                throw ValidationException::withMessages([
                    $errorField => ["You cannot reuse any of your last {$policy->password_history_count} passwords."],
                ]);
            }
        }
    }

    public function assertCooldownElapsed(User $user, bool $isForcedChange): void
    {
        if ($isForcedChange) {
            return;
        }

        $policy = $this->getPolicy();
        if ($policy->change_cooldown_hours <= 0) {
            return;
        }

        $user->loadMissing('credentials');
        $lastChangedAt = $user->credentials?->password_changed_at;
        if (! $lastChangedAt) {
            return;
        }

        $nextAllowedAt = Carbon::parse($lastChangedAt)->addHours($policy->change_cooldown_hours);
        if ($nextAllowedAt->isFuture()) {
            $remaining = $nextAllowedAt->diffForHumans(null, true);
            throw ValidationException::withMessages([
                'new_password' => ["You recently changed your password. Please wait {$remaining} before changing it again."],
            ]);
        }
    }

    public function recordPasswordHistory(int $userId, string $passwordHash): void
    {
        PasswordHistory::create([
            'user_id' => $userId,
            'password_hash' => $passwordHash,
            'created_at' => now(),
        ]);

        $keepCount = max($this->getPolicy()->password_history_count, 24);
        $idsToDelete = PasswordHistory::query()
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->skip($keepCount)
            ->take(100)
            ->pluck('id');

        if ($idsToDelete->isNotEmpty()) {
            PasswordHistory::query()->whereIn('id', $idsToDelete)->delete();
        }
    }

    /**
     * @return array<string, int|string|null>
     */
    public function toPublicArray(?PasswordPolicy $policy = null): array
    {
        $policy ??= $this->getPolicy();

        return [
            'min_length' => $policy->min_length,
            'temp_password_expiry_hours' => $policy->temp_password_expiry_hours,
            'max_password_age_days' => $policy->max_password_age_days,
            'password_history_count' => $policy->password_history_count,
            'change_cooldown_hours' => $policy->change_cooldown_hours,
            'force_change_window_minutes' => $policy->force_change_window_minutes,
            'updated_at' => $policy->updated_at?->toIso8601String(),
        ];
    }
}
