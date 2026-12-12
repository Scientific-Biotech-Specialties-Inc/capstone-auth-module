<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePasswordPolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'min_length' => ['required', 'integer', 'min:8', 'max:64'],
            'temp_password_expiry_hours' => ['required', 'integer', 'min:1', 'max:720'],
            'max_password_age_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'password_history_count' => ['required', 'integer', 'min:0', 'max:24'],
            'change_cooldown_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'force_change_window_minutes' => ['required', 'integer', 'min:5', 'max:120'],
        ];
    }
}
