<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['email', 'is_active', 'deactivated_at', 'email_verified', 'is_password_changed'])]
#[Hidden(['remember_token', 'credentials'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, \Laravel\Passport\HasApiTokens, Notifiable;

    public function emailVerificationTokens()
    {
        return $this->hasMany(EmailVerificationToken::class);
    }

    public function credentials()
    {
        return $this->hasOne(UserCredential::class);
    }

    public function passwordHistories()
    {
        return $this->hasMany(PasswordHistory::class);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'email_verified' => 'boolean',
            'is_active' => 'boolean',
            'password' => 'hashed',
            'is_password_changed' => 'boolean',
        ];
    }

    /**
     * Distinguish admin-deactivated accounts from newly provisioned accounts
     * awaiting their first temporary-password change.
     */
    public function isDeactivated(): bool
    {
        return ! $this->is_active && ($this->deactivated_at !== null || $this->is_password_changed);
    }

    public function profile()
    {
        return $this->hasOne(UserProfile::class);
    }

    public function scopeFilterByRole($query, $roleId)
    {
        return $query->whereHas('profile', function ($q) use ($roleId) {
            $q->where('role_id', $roleId);
        });
    }

    public function scopeFilterByDepartment($query, $departmentId)
    {
        return $query->whereHas('profile', function ($q) use ($departmentId) {
            $q->where('department_id', $departmentId);
        });
    }

    public function scopeFilterByStatus($query, $isActive)
    {
        return $query->where('is_active', $isActive);
    }
}
