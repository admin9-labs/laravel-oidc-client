<?php

use Admin9\OidcClient\Auth\SessionAuthenticator;
use Admin9\OidcClient\Contracts\OidcAuthenticator;
use Admin9\OidcClient\Tests\Fixtures\TestAuthenticator;

describe('authenticator binding', function () {
    it('resolves to SessionAuthenticator by default', function () {
        $authenticator = app(OidcAuthenticator::class);

        expect($authenticator)->toBeInstanceOf(SessionAuthenticator::class);
    });

    it('resolves to custom authenticator when configured', function () {
        config()->set('oidc-client.auth.authenticator', TestAuthenticator::class);

        $authenticator = app(OidcAuthenticator::class);

        expect($authenticator)->toBeInstanceOf(TestAuthenticator::class);
    });
});
