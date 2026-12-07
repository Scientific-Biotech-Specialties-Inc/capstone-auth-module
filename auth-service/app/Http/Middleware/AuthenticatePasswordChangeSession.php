<?php

namespace App\Http\Middleware;

use App\Repositories\Contracts\SessionRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Services\PasswordPolicyService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticatePasswordChangeSession
{
    public function __construct(
        private readonly SessionRepositoryInterface $sessionRepo,
        private readonly UserRepositoryInterface $userRepo,
        private readonly PasswordPolicyService $policyService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $apiUser = auth('api')->user();
        if ($apiUser) {
            if ($apiUser->isDeactivated()) {
                return response()->json([
                    'message' => 'Your account has been deactivated. Please contact your administrator.',
                    'code' => 'ACCOUNT_INACTIVE',
                ], 403);
            }

            $request->setUserResolver(fn () => $apiUser);

            return $next($request);
        }

        $sessionId = $request->cookie('session_id') ?: $request->header('X-Session-ID');
        if (! $sessionId) {
            return response()->json(['message' => 'Unauthenticated or session missing.'], 401);
        }

        $session = $this->sessionRepo->findSessionById($sessionId);
        if (! $session || ! $session->is_active) {
            if ($session) {
                $sessionOwner = $this->userRepo->findById((int) $session->user_id);
                if ($sessionOwner && $sessionOwner->isDeactivated()) {
                    return response()->json([
                        'message' => 'Your account has been deactivated. Please contact your administrator.',
                        'code' => 'ACCOUNT_INACTIVE',
                    ], 403);
                }
            }

            return response()->json(['message' => 'Session is inactive or invalid.'], 401);
        }

        if ($this->policyService->isForceChangeWindowExpired($session->created_at ?? null)) {
            $this->sessionRepo->invalidateSession($sessionId);

            return response()->json([
                'message' => 'Your password update session has timed out. Please sign in again to continue.',
                'code' => 'PASSWORD_CHANGE_WINDOW_EXPIRED',
            ], 401);
        }

        $user = $this->userRepo->findById($session->user_id, ['profile.role', 'profile.department', 'credentials']);
        $needsPasswordChange = $user && (! $user->is_password_changed || $this->policyService->isPasswordExpired($user));

        if ($user && $user->isDeactivated()) {
            return response()->json([
                'message' => 'Your account has been deactivated. Please contact your administrator.',
                'code' => 'ACCOUNT_INACTIVE',
            ], 403);
        }

        if (! $user || ! $needsPasswordChange) {
            return response()->json(['message' => 'Unauthenticated. Please log in.'], 401);
        }

        $request->setUserResolver(fn () => $user);

        return $next($request);
    }
}
