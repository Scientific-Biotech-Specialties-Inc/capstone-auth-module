<?php

namespace App\Http\Middleware;

use App\Models\User;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class CheckActiveSession
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next)
    {
        $sessionId = $request->cookie('session_id') ?: $request->header('X-Session-ID');

        if (empty($sessionId)) {
            Log::error('CheckActiveSession: No session ID');

            return response()->json(['message' => 'Unauthenticated or session missing.'], 401);
        }

        $session = DB::table('user_sessions')
            ->where('session_id', $sessionId)
            ->first();

        $user = $request->user();
        $isPasswordChangeRoute = $request->is('api/me/password');

        if ($user && $user->isDeactivated()) {
            Log::error('CheckActiveSession: User deactivated', ['user' => $user]);

            return response()->json([
                'message' => 'Your account has been deactivated. Please contact your administrator.',
                'code' => 'ACCOUNT_INACTIVE',
            ], 401);
        }

        if (! $session || ! $session->is_active) {
            if ($session) {
                $sessionOwner = User::find($session->user_id);
                if ($sessionOwner && $sessionOwner->isDeactivated()) {
                    Log::error('CheckActiveSession: Session invalidated due to account deactivation', ['user_id' => $sessionOwner->id]);

                    return response()->json([
                        'message' => 'Your account has been deactivated. Please contact your administrator.',
                        'code' => 'ACCOUNT_INACTIVE',
                    ], 401);
                }
            }

            Log::error('CheckActiveSession: Session inactive or invalid', ['session' => $session]);

            return response()->json(['message' => 'Session is inactive or invalid.'], 401);
        }

        // Check for 2-hour inactivity (120 minutes)
        $lastActive = Carbon::parse($session->last_active_at);
        if ($lastActive->diffInMinutes(now()) > 120) {
            Log::error('CheckActiveSession: Session expired due to inactivity', ['last_active' => $lastActive, 'now' => now()]);
            DB::table('user_sessions')->where('session_id', $sessionId)->update(['is_active' => false]);

            return response()->json(['message' => 'Session expired due to inactivity.'], 401);
        }

        // Update last active timestamp
        DB::table('user_sessions')->where('session_id', $sessionId)->update(['last_active_at' => now()]);

        if (! $user) {
            Log::error('CheckActiveSession: Authenticated user missing after session lookup');

            return response()->json(['message' => 'Unauthenticated. Please log in.'], 401);
        }

        // Allow first-login / forced-password-change users to reach the password update
        // endpoint even if their account is not active yet. The password change flow
        // itself will activate the account after a successful update.
        if (! $user->is_active && ! $isPasswordChangeRoute) {
            Log::error('CheckActiveSession: User inactive', ['user' => $user]);

            return response()->json([
                'message' => 'User account is inactive.',
                'code' => 'ACCOUNT_INACTIVE',
            ], 401);
        }

        // Eager load relationships used by authorization checks globally
        $user->loadMissing(['profile.role', 'profile.department']);

        return $next($request);
    }
}
