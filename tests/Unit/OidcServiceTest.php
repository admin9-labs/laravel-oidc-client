<?php

use Admin9\OidcClient\Exceptions\OidcException;
use Admin9\OidcClient\Exceptions\OidcServerException;
use Admin9\OidcClient\Services\OidcService;
use Admin9\OidcClient\Tests\Fixtures\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->service = app(OidcService::class);
});

describe('exchangeCodeForTokens', function () {
    it('exchanges code for tokens successfully', function () {
        Http::fake([
            'auth.example.com/oauth/token' => Http::response([
                'access_token' => 'test-access-token',
                'refresh_token' => 'test-refresh-token',
                'token_type' => 'Bearer',
                'expires_in' => 3600,
            ]),
        ]);

        $tokens = $this->service->exchangeCodeForTokens('test-code', 'test-verifier');

        expect($tokens)
            ->toHaveKey('access_token', 'test-access-token')
            ->toHaveKey('refresh_token', 'test-refresh-token');
    });

    it('throws exception when token exchange fails', function () {
        Http::fake([
            'auth.example.com/oauth/token' => Http::response([
                'error' => 'invalid_grant',
                'error_description' => 'The authorization code has expired',
            ], 400),
        ]);

        expect(fn () => $this->service->exchangeCodeForTokens('expired-code', 'test-verifier'))
            ->toThrow(OidcServerException::class);
    });

    it('throws exception when access_token is missing', function () {
        Http::fake([
            'auth.example.com/oauth/token' => Http::response([
                'token_type' => 'Bearer',
            ]),
        ]);

        expect(fn () => $this->service->exchangeCodeForTokens('test-code', 'test-verifier'))
            ->toThrow(OidcException::class, 'Token response missing access_token');
    });
});

describe('fetchUserInfo', function () {
    it('fetches user info successfully', function () {
        Http::fake([
            'auth.example.com/api/oauth/userinfo' => Http::response([
                'sub' => 'user-123',
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]),
        ]);

        $userInfo = $this->service->fetchUserInfo('test-access-token');

        expect($userInfo)
            ->toHaveKey('sub', 'user-123')
            ->toHaveKey('name', 'Test User')
            ->toHaveKey('email', 'test@example.com');
    });

    it('throws exception when userinfo request fails', function () {
        Http::fake([
            'auth.example.com/api/oauth/userinfo' => Http::response('Unauthorized', 401),
        ]);

        expect(fn () => $this->service->fetchUserInfo('invalid-token'))
            ->toThrow(OidcServerException::class);
    });

    it('throws exception when identifier claim is missing', function () {
        Http::fake([
            'auth.example.com/api/oauth/userinfo' => Http::response([
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]),
        ]);

        expect(fn () => $this->service->fetchUserInfo('test-access-token'))
            ->toThrow(OidcException::class, 'missing required claim');
    });
});

describe('getSsoLogoutUrl', function () {
    it('generates correct SSO logout URL', function () {
        $url = $this->service->getSsoLogoutUrl();

        expect($url)
            ->toContain('https://auth.example.com/oauth/logout')
            ->toContain('post_logout_redirect_uri=');
    });
});

describe('isOidcUser', function () {
    it('returns true for user with oidc_sub', function () {
        $user = new User;
        $user->oidc_sub = 'user-123';

        expect($this->service->isOidcUser($user))->toBeTrue();
    });

    it('returns false for user without oidc_sub', function () {
        $user = new User;
        $user->oidc_sub = null;

        expect($this->service->isOidcUser($user))->toBeFalse();
    });

    it('returns false for null user', function () {
        expect($this->service->isOidcUser(null))->toBeFalse();
    });

    it('works with custom identifier_column', function () {
        config()->set('oidc-client.user_mapping.identifier_column', 'custom_oidc_id');

        $user = new User;
        $user->custom_oidc_id = 'user-789';

        expect($this->service->isOidcUser($user))->toBeTrue();
    });
});

describe('URL trailing slash handling', function () {
    it('handles host with trailing slash correctly', function () {
        config()->set('oidc-client.auth_server.host', 'https://auth.example.com/');

        Http::fake([
            'auth.example.com/oauth/token' => Http::response([
                'access_token' => 'test-access-token',
                'refresh_token' => 'test-refresh-token',
                'token_type' => 'Bearer',
                'expires_in' => 3600,
            ]),
        ]);

        $tokens = $this->service->exchangeCodeForTokens('test-code', 'test-verifier');

        expect($tokens)
            ->toHaveKey('access_token', 'test-access-token');
    });
});

describe('findOrCreateUser', function () {
    beforeEach(function () {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('oidc_sub')->nullable()->unique();
            $table->text('auth_server_refresh_token')->nullable();
            $table->timestamps();
        });
    });

    it('creates a new user from userinfo data', function () {
        $userData = [
            'sub' => 'user-new',
            'name' => 'New User',
            'email' => 'new@example.com',
        ];

        $user = $this->service->findOrCreateUser($userData, 'refresh-tok');

        expect($user->oidc_sub)->toBe('user-new');
        expect($user->name)->toBe('New User');
        expect($user->email)->toBe('new@example.com');
        expect($user->wasRecentlyCreated)->toBeTrue();
    });

    it('updates an existing user on subsequent calls', function () {
        $userData = [
            'sub' => 'user-existing',
            'name' => 'Original Name',
            'email' => 'exist@example.com',
        ];

        $this->service->findOrCreateUser($userData);

        $userData['name'] = 'Updated Name';
        $user = $this->service->findOrCreateUser($userData);

        expect($user->name)->toBe('Updated Name');
        expect($user->wasRecentlyCreated)->toBeFalse();
        expect(User::where('oidc_sub', 'user-existing')->count())->toBe(1);
    });

    it('wraps attribute mapping exception in OidcException', function () {
        config()->set('oidc-client.user_mapping.attributes', [
            'name' => fn ($userinfo) => throw new RuntimeException('mapping error'),
            'email' => fn ($userinfo) => $userinfo['email'],
        ]);

        $userData = [
            'sub' => 'user-456',
            'name' => 'Test User',
            'email' => 'test@example.com',
        ];

        expect(fn () => $this->service->findOrCreateUser($userData))
            ->toThrow(OidcException::class, 'Failed to resolve attribute');
    });

    it('creates user without refresh token when null is passed', function () {
        $userData = [
            'sub' => 'user-no-refresh',
            'name' => 'No Refresh User',
            'email' => 'norefresh@example.com',
        ];

        $user = $this->service->findOrCreateUser($userData, null);

        expect($user->oidc_sub)->toBe('user-no-refresh');
        expect($user->auth_server_refresh_token)->toBeNull();
        expect($user->wasRecentlyCreated)->toBeTrue();
    });
});
