<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\PasswordPolicyService;
use Illuminate\Foundation\Http\FormRequest;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(PasswordPolicyService $policyService): array
    {
        return [
            'current_password' => ['required', 'string', 'max:255'],
            'new_password' => [
                'required',
                'string',
                'max:128',
                'confirmed',
                $policyService->passwordRule(),
            ],
        ];
    }
}
