<?php

use Admin9\OidcClient\Events\OidcAuthFailed;
use Admin9\OidcClient\Events\OidcUserAuthenticated;
use Admin9\OidcClient\Tests\Fixtures\TestAuthenticator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Session;

describe('callback', function () {
    it('rejects callback without state in session', function () {
        $this->get('/auth/callback?code=test-code&state=some-state')
            ->assertStatus(403);
    });

    it('rejects callback with mismatched state', function () {
        Session::put('oidc_state', 'correct-state');
        Session::put('oidc_code_verifier', 'test-verifier');

        $this->get('/auth/callback?code=test-code&state=wrong-state')
            ->assertStatus(403);
    });

    it('dispatches OidcAuthFailed event on authorization denial', function () {
        Event::fake([OidcAuthFailed::class]);

        $this->get('/auth/callback?error=access_denied&error_description=User+denied');

        Event::assertDispatched(OidcAuthFailed::class, function ($event) {
            return $event->errorCode === 'access_denied';
        });
    });

    it('sanitizes unknown error codes from auth server', function () {
        Event::fake([OidcAuthFailed::class]);

        $this->get('/auth/callback?error=custom_evil_error&error_description=test');

        Event::assertDispatched(OidcAuthFailed::class, function ($event) {
            return $event->errorCode === 'unknown_error';
        });
    });

    it('handles server_error from auth server', function () {
        $redirectUrl = config('oidc-client.redirect_url');

        $response = $this->get('/auth/callback?error=server_error&error_description=Internal+error');

        $response->assertRedirect($redirectUrl);
        $response->assertSessionHas('oidc_error', 'server_error');
    });

    it('redirects with error on token exchange failure', function () {
        Session::put('oidc_state', 'valid-state');
        Session::put('oidc_code_verifier', 'test-verifier');

        Http::fake([
            'auth.example.com/oauth/token' => Http::response([
                'error' => 'invalid_grant',
            ], 400),
        ]);

        $redirectUrl = config('oidc-client.redirect_url');

        $response = $this->get('/auth/callback?code=test-code&state=valid-state');

        $response->assertRedirect($redirectUrl);
        $response->assertSessionHas('oidc_error', 'auth_failed');
    });

    it('redirects with error when auth server is unreachable', function () {
        Session::put('oidc_state', 'valid-state');
        Session::put('oidc_code_verifier', 'test-verifier');

        Http::fake([
            'auth.example.com/oauth/token' => fn () => throw new ConnectionException('Connection refused'),
        ]);

        Event::fake([OidcAuthFailed::class]);

        $redirectUrl = config('oidc-client.redirect_url');

        $response = $this->get('/auth/callback?code=test-code&state=valid-state');

        $response->assertRedirect($redirectUrl);
        $response->assertSessionHas('oidc_error', 'server_unreachable');

        Event::assertDispatched(OidcAuthFailed::class, function ($event) {
            return $event->errorCode === 'server_unreachable';
        });
    });

    it('prevents state replay after callback consumes the state', function () {
        Session::put('oidc_state', 'valid-state');
        Session::put('oidc_code_verifier', 'test-verifier');

        Http::fake([
            'auth.example.com/oauth/token' => Http::response([
                'error' => 'invalid_grant',
            ], 400),
        ]);

        // First request consumes the state (even though token exchange fails)
        $this->get('/auth/callback?code=test-code&state=valid-state');

        // Second request with the same state should be rejected
        $this->get('/auth/callback?code=test-code&state=valid-state')
            ->assertStatus(403);
    });

    it('rejects callback when code_verifier is missing from session', function () {
        Session::put('oidc_state', 'valid-state');
        // Deliberately NOT setting oidc_code_verifier

        $this->get('/auth/callback?code=test-code&state=valid-state')
            ->assertStatus(403);
    });

    it('rejects callback when authorization code is missing', function () {
        Session::put('oidc_state', 'valid-state');
        Session::put('oidc_code_verifier', 'test-verifier');

        $this->get('/auth/callback?state=valid-state')
            ->assertStatus(403);
    });

    it('dispatches OidcUserAuthenticated event on successful callback', function () {
        config()->set('oidc-client.authenticator', TestAuthenticator::class);

        Event::fake([OidcUserAuthenticated::class]);

        Session::put('oidc_state', 'valid-state');
        Session::put('oidc_code_verifier', 'test-verifier');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('oidc_sub')->nullable()->unique();
            $table->text('auth_server_refresh_token')->nullable();
            $table->timestamps();
        });

        Http::fake([
            'auth.example.com/oauth/token' => Http::response([
                'access_token' => 'test-access-token',
                'refresh_token' => 'test-refresh-token',
                'token_type' => 'Bearer',
            ]),
            'auth.example.com/api/oauth/userinfo' => Http::response([
                'sub' => 'user-new-event',
                'name' => 'Event User',
                'email' => 'event@example.com',
            ]),
        ]);

        $this->get('/auth/callback?code=test-code&state=valid-state');

        Event::assertDispatched(OidcUserAuthenticated::class, function ($event) {
            return $event->isNewUser === true
                && $event->userInfo['sub'] === 'user-new-event';
        });
    });

    it('works with a custom authenticator', function () {
        config()->set('oidc-client.authenticator', TestAuthenticator::class);

        Session::put('oidc_state', 'valid-state');
        Session::put('oidc_code_verifier', 'test-verifier');

        // Set up in-memory users table
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('oidc_sub')->nullable()->unique();
            $table->text('auth_server_refresh_token')->nullable();
            $table->timestamps();
        });

        Http::fake([
            'auth.example.com/oauth/token' => Http::response([
                'access_token' => 'test-access-token',
                'refresh_token' => 'test-refresh-token',
                'token_type' => 'Bearer',
            ]),
            'auth.example.com/api/oauth/userinfo' => Http::response([
                'sub' => 'user-123',
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]),
        ]);

        $response = $this->get('/auth/callback?code=test-code&state=valid-state');

        $response->assertOk();
        $response->assertJson([
            'access_token' => 'test-access-token',
        ]);
    });
});
