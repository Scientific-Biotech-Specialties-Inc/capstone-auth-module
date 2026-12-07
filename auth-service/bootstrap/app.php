<?php

use App\Http\Middleware\AuthenticatePasswordChangeSession;
use App\Http\Middleware\CheckActiveSession;
use App\Http\Middleware\DecryptRsaPayload;
use App\Http\Middleware\EnsureEmailVerified;
use App\Http\Middleware\PayloadSecurityMiddleware;
use App\Http\Middleware\RequirePasswordChange;
use App\Http\Middleware\UrlDecodeBearerToken;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->append(PayloadSecurityMiddleware::class);
        $middleware->append(UrlDecodeBearerToken::class);
        $middleware->alias([
            'active.session' => CheckActiveSession::class,
            'password.change.session' => AuthenticatePasswordChangeSession::class,
            'verified' => EnsureEmailVerified::class,
            'decrypt.rsa' => DecryptRsaPayload::class,
            'require.password.change' => RequirePasswordChange::class,
        ]);
        $middleware->encryptCookies(except: [
            'access_token',
            'refresh_token',
            'session_id',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Unauthenticated. Please log in.'], 401);
            }
        });
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Too Many Attempts.',
                ], 429, $e->getHeaders());
            }
        });
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            if ((! $response->isClientError() && ! $response->isServerError())
                || $request->isMethod('HEAD')
                || $request->expectsJson()
                || $request->is('api', 'api/*', 'oauth', 'oauth/*')
                || $request->routeIs('passport.*')
                || ! is_string($response->getContent())
                || ! str_starts_with($response->headers->get('Content-Type', ''), 'text/html')) {
                return $response;
            }

            $response->setContent(view('errors.portal', ['status' => $response->getStatusCode()])->render());
            $response->headers->remove('Content-Length');

            return $response;
        });
    })->create();
