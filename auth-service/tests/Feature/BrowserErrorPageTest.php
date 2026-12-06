<?php

namespace Tests\Feature;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BrowserErrorPageTest extends TestCase
{
    public function test_missing_browser_page_shows_the_mascot_and_portal_back_link(): void
    {
        config(['app.frontend_url' => 'https://portal.example.test/']);

        $this->get('/missing-browser-page')->assertNotFound()
            ->assertSee('Page not found')
            ->assertSee('src="https://portal.example.test/sbsi-mascot.png"', false)
            ->assertSee('href="https://portal.example.test/">Go back', false);
    }

    public function test_unexpected_browser_exception_shows_safe_copy(): void
    {
        config(['app.debug' => false]);
        Route::get('/browser-failure', static function (): never {
            throw new \RuntimeException('Private exception details');
        });

        $this->get('/browser-failure')->assertInternalServerError()
            ->assertSee('Something went wrong')
            ->assertDontSee('Private exception details');
    }

    public function test_browser_error_preserves_http_status_and_headers(): void
    {
        Route::get('/browser-throttled', fn () => abort(429, '', ['Retry-After' => '15']));

        $this->get('/browser-throttled')->assertTooManyRequests()
            ->assertHeader('Retry-After', '15')
            ->assertSee('Too many requests');
    }

    public function test_json_api_and_oauth_errors_keep_existing_rendering(): void
    {
        $this->getJson('/missing-browser-page')->assertNotFound()->assertJsonStructure(['message']);

        foreach (['/api/unknown', '/oauth/unknown'] as $path) {
            $this->get($path, ['Accept' => 'text/html'])->assertNotFound()->assertDontSee('sbsi-mascot.png');
            $this->getJson($path)->assertNotFound()->assertJsonStructure(['message']);
        }
    }

    public function test_api_auth_and_throttle_contracts_take_precedence_over_browser_html(): void
    {
        Route::get('/api/require-auth', static function (): never {
            throw new AuthenticationException;
        });
        Route::get('/api/throttled', static function (): never {
            throw new ThrottleRequestsException(headers: ['Retry-After' => '15']);
        });

        $this->get('/api/require-auth', ['Accept' => 'text/html'])->assertUnauthorized()
            ->assertExactJson(['message' => 'Unauthenticated. Please log in.']);
        $this->get('/api/throttled', ['Accept' => 'text/html'])->assertTooManyRequests()
            ->assertHeader('Retry-After', '15')
            ->assertExactJson(['message' => 'Too Many Attempts.']);
    }
}
