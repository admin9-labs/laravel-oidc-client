<?php

namespace Admin9\OidcClient\Tests\Fixtures;

use Admin9\OidcClient\Contracts\OidcAuthenticator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TestAuthenticator implements OidcAuthenticator
{
    public function authenticate(Request $request, mixed $user, array $tokens, array $userInfo): Response
    {
        return new JsonResponse([
            'user_id' => $user->getKey(),
            'access_token' => $tokens['access_token'] ?? null,
        ]);
    }
}
