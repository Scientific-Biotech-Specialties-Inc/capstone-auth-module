<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PasswordPolicy extends Model
{
    protected $fillable = [
        'min_length',
        'temp_password_expiry_hours',
        'max_password_age_days',
        'password_history_count',
        'change_cooldown_hours',
        'force_change_window_minutes',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'min_length' => 'integer',
            'temp_password_expiry_hours' => 'integer',
            'max_password_age_days' => 'integer',
            'password_history_count' => 'integer',
            'change_cooldown_hours' => 'integer',
            'force_change_window_minutes' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
