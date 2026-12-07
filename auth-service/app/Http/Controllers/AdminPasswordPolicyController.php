<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePasswordPolicyRequest;
use App\Services\PasswordPolicyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class AdminPasswordPolicyController extends Controller
{
    public function __construct(
        private readonly PasswordPolicyService $policyService,
    ) {}

    public function publicSummary(): JsonResponse
    {
        return response()->json([
            'policy' => $this->policyService->toPublicArray(),
        ]);
    }

    public function show(): JsonResponse
    {
        Gate::authorize('manage-password-policy');

        $policy = $this->policyService->getPolicy();
        $policy->loadMissing('updatedBy.profile');

        return response()->json([
            'policy' => array_merge($this->policyService->toPublicArray($policy), [
                'updated_by' => $policy->updatedBy ? [
                    'id' => $policy->updatedBy->id,
                    'email' => $policy->updatedBy->email,
                    'name' => trim(($policy->updatedBy->profile?->first_name ?? '') . ' ' . ($policy->updatedBy->profile?->last_name ?? '')) ?: $policy->updatedBy->email,
                ] : null,
            ]),
        ]);
    }

    public function update(UpdatePasswordPolicyRequest $request): JsonResponse
    {
        Gate::authorize('manage-password-policy');

        $policy = $this->policyService->updatePolicy(
            $request->validated(),
            $request->user(),
            $request->ip() ?? '127.0.0.1',
            $request->userAgent() ?? ''
        );

        return response()->json([
            'message' => 'Password policy updated successfully.',
            'policy' => array_merge($this->policyService->toPublicArray($policy), [
                'updated_by' => $policy->updatedBy ? [
                    'id' => $policy->updatedBy->id,
                    'email' => $policy->updatedBy->email,
                    'name' => trim(($policy->updatedBy->profile?->first_name ?? '') . ' ' . ($policy->updatedBy->profile?->last_name ?? '')) ?: $policy->updatedBy->email,
                ] : null,
            ]),
        ]);
    }
}
