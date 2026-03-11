<?php

use Admin9\OidcClient\Auth\SessionAuthenticator;
use Admin9\OidcClient\Tests\Fixtures\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

describe('SessionAuthenticator', function () {
    it('logs in the user via Auth guard', function () {
        $user = new User;
        $user->id = 1;

        $guard = Mockery::mock(\Illuminate\Contracts\Auth\StatefulGuard::class);
        $guard->shouldReceive('login')->once()->with($user);
        Auth::shouldReceive('guard')->with('web')->andReturn($guard);

        $request = Request::create('/auth/callback');
        $request->setLaravelSession(app('session.store'));

        $authenticator = new SessionAuthenticator;
        $authenticator->authenticate($request, $user, ['access_token' => 'tok'], ['sub' => '123']);
    });

    it('regenerates the session', function () {
        $user = new User;
        $user->id = 1;

        $guard = Mockery::mock(\Illuminate\Contracts\Auth\StatefulGuard::class);
        $guard->shouldReceive('login');
        Auth::shouldReceive('guard')->andReturn($guard);

        $session = Mockery::mock(\Illuminate\Session\Store::class);
        $session->shouldReceive('regenerate')->once();

        $request = Request::create('/auth/callback');
        $request->setLaravelSession($session);

        $authenticator = new SessionAuthenticator;
        $authenticator->authenticate($request, $user, ['access_token' => 'tok'], ['sub' => '123']);
    });

    it('returns a redirect response', function () {
        $user = new User;
        $user->id = 1;

        $guard = Mockery::mock(\Illuminate\Contracts\Auth\StatefulGuard::class);
        $guard->shouldReceive('login');
        Auth::shouldReceive('guard')->andReturn($guard);

        $request = Request::create('/auth/callback');
        $request->setLaravelSession(app('session.store'));

        $authenticator = new SessionAuthenticator;
        $response = $authenticator->authenticate($request, $user, ['access_token' => 'tok'], ['sub' => '123']);

        expect($response)->toBeInstanceOf(\Illuminate\Http\RedirectResponse::class);
        expect($response->getTargetUrl())->toContain('/dashboard');
    });
});
