<?php

namespace Admin9\OidcClient\Services;

use Admin9\OidcClient\Exceptions\OidcException;
use Admin9\OidcClient\Exceptions\OidcServerException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OidcService
{
    /**
     * Revoke Auth Server token for a user.
     * Call this during logout to ensure complete session termination.
     *
     * @param  mixed  $user  User model with auth_server_refresh_token field
     * @return bool Whether revocation was successful
     */
    public function revokeAuthServerToken(mixed $user): bool
    {
        $refreshTokenColumn = config('oidc-client.user_mapping.refresh_token_column', 'auth_server_refresh_token');

        if (! $user || ! $user->{$refreshTokenColumn}) {
            return true; // Nothing to revoke
        }

        try {
            $httpConfig = config('oidc-client.http');
            $revokeUrl = $this->buildUrl('revoke');

            $response = Http::timeout($httpConfig['timeout'] ?? 10)
                ->withBasicAuth(
                    config('oidc-client.auth_server.client_id'),
                    config('oidc-client.auth_server.client_secret')
                )
                ->acceptJson()
                ->asForm()
                ->post($revokeUrl, [
                    'token' => $user->{$refreshTokenColumn},
                    'token_type_hint' => 'refresh_token',
                ]);

            if ($response->successful()) {
                $user->update([$refreshTokenColumn => null]);

                return true;
            }

            Log::warning('OIDC: Token revocation failed', ['status' => $response->status()]);

            return false;

        } catch (ConnectionException $e) {
            Log::warning('OIDC: Token revocation failed - server unreachable');

            return false;
        }
    }

    /**
     * Get the SSO logout URL for redirect.
     */
    public function getSsoLogoutUrl(): string
    {
        return $this->buildUrl('logout').'?'.http_build_query([
            'post_logout_redirect_uri' => config('oidc-client.post_logout_redirect_url', '/'),
        ]);
    }

    /**
     * Check if user authenticated via OIDC.
     */
    public function isOidcUser(mixed $user): bool
    {
        $identifierColumn = config('oidc-client.user_mapping.identifier_column', 'oidc_sub');

        return $user && ! empty($user->{$identifierColumn});
    }

    /**
     * Exchange authorization code for tokens via the Auth Server token endpoint.
     *
     * @throws OidcServerException If the token endpoint returns an error response
     * @throws OidcException If the response is missing access_token
     */
    public function exchangeCodeForTokens(string $code, string $codeVerifier): array
    {
        $httpConfig = config('oidc-client.http');
        $tokenUrl = $this->buildUrl('token');

        Log::debug('OIDC: Exchanging authorization code for tokens');

        $response = Http::timeout($httpConfig['timeout'])
            ->retry($httpConfig['retry_times'], $httpConfig['retry_delay'], throw: false)
            ->asForm()
            ->post($tokenUrl, [
                'grant_type' => 'authorization_code',
                'client_id' => config('oidc-client.auth_server.client_id'),
                'client_secret' => config('oidc-client.auth_server.client_secret'),
                'redirect_uri' => config('oidc-client.auth_server.redirect_uri'),
                'code' => $code,
                'code_verifier' => $codeVerifier,
            ]);

        if ($response->failed()) {
            throw new OidcServerException(
                'Token exchange failed: '.($response->json('error_description') ?? $response->json('error') ?? 'Unknown error'),
                $response->status()
            );
        }

        $tokens = $response->json();

        if (empty($tokens['access_token'])) {
            throw new OidcException('Token response missing access_token');
        }

        Log::debug('OIDC: Token exchange successful');

        return $tokens;
    }

    /**
     * Fetch user info from the Auth Server userinfo endpoint.
     *
     * @throws OidcServerException If the userinfo endpoint returns an error response
     * @throws OidcException If the response is missing the identifier claim
     */
    public function fetchUserInfo(string $accessToken): array
    {
        $httpConfig = config('oidc-client.http');
        $userinfoUrl = $this->buildUrl('userinfo');

        Log::debug('OIDC: Fetching user info from OIDC provider');

        $response = Http::timeout(max(5, $httpConfig['timeout'] - 5))
            ->retry($httpConfig['retry_times'], $httpConfig['retry_delay'], throw: false)
            ->withToken($accessToken)
            ->get($userinfoUrl);

        if ($response->failed()) {
            throw new OidcServerException('Failed to fetch user info', $response->status());
        }

        $userData = $response->json();
        $identifierClaim = config('oidc-client.user_mapping.identifier_claim', 'sub');

        Log::debug('OIDC: User info retrieved', ['sub' => $userData[$identifierClaim] ?? null]);

        if (empty($userData[$identifierClaim])) {
            throw new OidcException("UserInfo response missing required claim: {$identifierClaim}");
        }

        return $userData;
    }

    /**
     * Find or create a local user from OIDC userinfo data.
     *
     * @param  array  $userData  Userinfo claims from the Auth Server
     * @param  string|null  $refreshToken  Auth Server refresh token to store
     * @return Authenticatable&Model
     *
     * @throws OidcException If attribute mapping fails
     */
    public function findOrCreateUser(array $userData, ?string $refreshToken = null)
    {
        $userModel = config('oidc-client.user_model');
        $mapping = config('oidc-client.user_mapping');
        $identifierColumn = $mapping['identifier_column'] ?? 'oidc_sub';
        $identifierClaim = $mapping['identifier_claim'] ?? 'sub';
        $refreshTokenColumn = $mapping['refresh_token_column'] ?? 'auth_server_refresh_token';

        $attributes = [];
        foreach ($mapping['attributes'] ?? [] as $column => $resolver) {
            try {
                $attributes[$column] = is_callable($resolver)
                    ? $resolver($userData)
                    : ($userData[$resolver] ?? null);
            } catch (\Throwable $e) {
                throw new OidcException("Failed to resolve attribute '{$column}': {$e->getMessage()}", 0, $e);
            }
        }

        $user = $userModel::updateOrCreate(
            [$identifierColumn => $userData[$identifierClaim]],
            $attributes
        );

        if ($refreshToken) {
            $user->update([$refreshTokenColumn => $refreshToken]);
        }

        Log::debug('OIDC: User resolved', ['id' => $user->getKey(), 'created' => $user->wasRecentlyCreated]);

        return $user;
    }

    public function buildUrl(string $endpoint): string
    {
        return rtrim((string) config('oidc-client.auth_server.host'), '/')
            .'/'.ltrim((string) config('oidc-client.endpoints.'.$endpoint), '/');
    }
}
