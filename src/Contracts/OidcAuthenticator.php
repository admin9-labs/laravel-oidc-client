<?php

namespace Admin9\OidcClient\Contracts;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

interface OidcAuthenticator
{
    /**
     * Authenticate the user after successful OIDC callback.
     *
     * @param  Request  $request  The current HTTP request
     * @param  mixed  $user  The local user model instance
     * @param  array  $tokens  Token response from the OIDC provider (access_token, refresh_token, etc.)
     * @param  array  $userInfo  UserInfo claims from the OIDC provider
     */
    public function authenticate(Request $request, mixed $user, array $tokens, array $userInfo): Response;
}
