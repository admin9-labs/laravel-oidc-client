<?php

namespace Admin9\OidcClient\Auth;

use Admin9\OidcClient\Contracts\OidcAuthenticator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SessionAuthenticator implements OidcAuthenticator
{
    public function authenticate(Request $request, mixed $user, array $tokens, array $userInfo): Response
    {
        Auth::guard(config('oidc-client.auth.guard', 'web'))->login($user);
        $request->session()->regenerate();

        return redirect()->intended(config('oidc-client.redirect_url', '/dashboard'));
    }
}
