<?php

namespace App\Http\Middleware;

use App\Services\PasswordPolicyService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePasswordChange
{
    public function __construct(
        private readonly PasswordPolicyService $policyService,
    ) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if ($user && ($user->is_password_changed === false || $this->policyService->isPasswordExpired($user))) {
            return response()->json([
                'message' => 'Password change required.',
                'code' => 'PASSWORD_CHANGE_REQUIRED'
            ], 403);
        }

        return $next($request);
    }
}
