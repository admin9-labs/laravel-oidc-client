<?php

use Admin9\OidcClient\Services\OidcService;
use Admin9\OidcClient\Tests\Fixtures\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->service = app(OidcService::class);
});

describe('revokeAuthServerToken', function () {
    it('returns true when user has no refresh token', function () {
        $user = new User;
        $user->auth_server_refresh_token = null;

        expect($this->service->revokeAuthServerToken($user))->toBeTrue();
    });

    it('returns true for null user', function () {
        expect($this->service->revokeAuthServerToken(null))->toBeTrue();
    });

    it('revokes token successfully and clears refresh token', function () {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->nullable();
            $table->string('oidc_sub')->nullable()->unique();
            $table->text('auth_server_refresh_token')->nullable();
            $table->timestamps();
        });

        $user = User::create([
            'name' => 'Test User',
            'email' => 'test@example.com',
            'oidc_sub' => 'user-123',
            'auth_server_refresh_token' => 'old-refresh-token',
        ]);

        Http::fake([
            'auth.example.com/oauth/revoke' => Http::response('', 200),
        ]);

        $result = $this->service->revokeAuthServerToken($user);

        expect($result)->toBeTrue();
        expect($user->fresh()->auth_server_refresh_token)->toBeNull();
    });

    it('returns false when revocation endpoint returns error', function () {
        Http::fake([
            'auth.example.com/oauth/revoke' => Http::response('Server Error', 500),
        ]);

        $user = new User;
        $user->id = 1;
        $user->auth_server_refresh_token = 'some-token';

        expect($this->service->revokeAuthServerToken($user))->toBeFalse();
    });

    it('returns false when auth server is unreachable', function () {
        Http::fake([
            'auth.example.com/oauth/revoke' => fn () => throw new ConnectionException('Connection refused'),
        ]);

        $user = new User;
        $user->id = 1;
        $user->auth_server_refresh_token = 'some-token';

        expect($this->service->revokeAuthServerToken($user))->toBeFalse();
    });
});
