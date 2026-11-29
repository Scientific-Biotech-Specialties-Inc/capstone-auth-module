<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->append(\App\Http\Middleware\PayloadSecurityMiddleware::class);
        $middleware->append(\App\Http\Middleware\UrlDecodeBearerToken::class);
        $middleware->alias([
            'active.session' => \App\Http\Middleware\CheckActiveSession::class,
            'password.change.session' => \App\Http\Middleware\AuthenticatePasswordChangeSession::class,
            'verified' => \App\Http\Middleware\EnsureEmailVerified::class,
            'decrypt.rsa' => \App\Http\Middleware\DecryptRsaPayload::class,
            'require.password.change' => \App\Http\Middleware\RequirePasswordChange::class,
        ]);
        $middleware->encryptCookies(except: [
            'access_token',
            'refresh_token',
            'session_id',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (\Illuminate\Http\Request $request, \Throwable $e) => $request->is('api/*') || $request->expectsJson());
        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, \Illuminate\Http\Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Unauthenticated. Please log in.'], 401);
            }
        });
        $exceptions->render(function (\Illuminate\Http\Exceptions\ThrottleRequestsException $e, \Illuminate\Http\Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Too Many Attempts.'
                ], 429, $e->getHeaders());
            }
        });
    })->create();
