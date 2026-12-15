<?php

declare(strict_types=1);

namespace Authwerk\TestKit\Provider;

use Authwerk\Jose\Algorithm\SignatureAlgorithm;
use Authwerk\Jose\Exception\JoseException;
use Authwerk\Jose\Jwk\Jwk;
use Authwerk\Jose\Jwk\JwkSet;
use Authwerk\Jose\Serialization\Base64Url;
use Authwerk\Jose\Serialization\CompactJws;
use Authwerk\Jose\WebToken\WebTokenJwsVerifier;
use Authwerk\TestKit\Clock\FrozenClock;
use Authwerk\TestKit\Http\RoutingHttpClient;
use Authwerk\TestKit\Token\TokenFactory;
use LogicException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * An in-process OpenID Provider for end-to-end tests, used as PSR-18 HTTP client of the relying party.
 *
 * It checks requests like a strict provider (redirect URI, PKCE verifier, client authentication incl. JWT
 * assertions, single-use codes and pushed request URIs) and issues signed tokens. {@see authorize()} plays the role of the user agent and the
 * login page: it takes the authorization URL and returns the callback URL.
 *
 *     $provider = new FakeOpenIdProvider();
 *     $provider->registerClient('rp', secret: 'secret', redirectUris: ['https://rp.test/callback']);
 *     $provider->addUser('alice', ['email' => 'alice@example.org']);
 *     $test = new TestEnvironment($provider, $provider->clock);
 */
final class FakeOpenIdProvider implements ClientInterface
{
    public readonly TokenFactory $tokens;
    public readonly FrozenClock $clock;

    /** @var list<RequestInterface> */
    public array $requests = [];

    /** @var array<string, array{secret: string|null, redirect_uris: list<string>, keys: JwkSet|null}> */
    private array $clients = [];

    /** @var array<string, array<string, mixed>> */
    private array $users = [];

    /** @var array<string, array{client_id: string, redirect_uri: string, code_challenge: string, nonce: string|null, scope: string, sub: string, auth_time: int, expires: int}> */
    private array $codes = [];

    /** @var array<string, array{client_id: string, sub: string, scope: string, exp: int}> */
    private array $accessTokens = [];

    /** @var array<string, array{client_id: string, sub: string, scope: string, auth_time: int}> */
    private array $refreshTokens = [];

    /** @var array<string, true> */
    private array $usedAssertionIds = [];

    /** @var array<string, array{client_id: string, parameters: array<string, string>, expires: int}> */
    private array $pushedRequests = [];

    private bool $requirePushedAuthorizationRequests = false;

    /** @var array<string, mixed> */
    private array $metadataOverrides = [];

    private SignatureAlgorithm $signingAlgorithm = SignatureAlgorithm::ES256;
    private ?string $acr = null;
    private int $counter = 0;

    public function __construct(public readonly string $issuer = 'https://op.test', ?FrozenClock $clock = null)
    {
        $this->tokens = new TokenFactory();
        $this->clock = $clock ?? new FrozenClock();
    }

    /**
     * @param list<string> $redirectUris
     * @param JwkSet|null  $keys public keys for private_key_jwt
     */
    public function registerClient(string $clientId, ?string $secret = null, array $redirectUris = [], ?JwkSet $keys = null): self
    {
        $this->clients[$clientId] = ['secret' => $secret, 'redirect_uris' => $redirectUris, 'keys' => $keys];

        return $this;
    }

    /**
     * @param array<string, mixed> $claims user claims returned in ID tokens (profile scope) and UserInfo
     */
    public function addUser(string $subject, array $claims = []): self
    {
        $this->users[$subject] = ['sub' => $subject] + $claims;

        return $this;
    }

    /**
     * @param array<string, mixed> $overrides null removes a member
     */
    public function withMetadata(array $overrides): self
    {
        $this->metadataOverrides = $overrides + $this->metadataOverrides;

        return $this;
    }

    /**
     * Rejects authorization requests that were not pushed (RFC 9126, section 5).
     */
    public function requirePushedAuthorizationRequests(bool $require = true): self
    {
        $this->requirePushedAuthorizationRequests = $require;

        return $this;
    }

    public function signWith(SignatureAlgorithm $algorithm): self
    {
        $this->signingAlgorithm = $algorithm;

        return $this;
    }

    /**
     * The authentication context class the next logins achieve.
     */
    public function achieveAcr(?string $acr): self
    {
        $this->acr = $acr;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function metadata(): array
    {
        return array_filter($this->metadataOverrides + [
            'issuer' => $this->issuer,
            'authorization_endpoint' => $this->issuer . '/authorize',
            'token_endpoint' => $this->issuer . '/token',
            'userinfo_endpoint' => $this->issuer . '/userinfo',
            'jwks_uri' => $this->issuer . '/jwks',
            'revocation_endpoint' => $this->issuer . '/revoke',
            'pushed_authorization_request_endpoint' => $this->issuer . '/par',
            'require_pushed_authorization_requests' => $this->requirePushedAuthorizationRequests,
            'introspection_endpoint' => $this->issuer . '/introspect',
            'response_types_supported' => ['code'],
            'response_modes_supported' => ['query', 'form_post'],
            'grant_types_supported' => ['authorization_code', 'refresh_token'],
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['ES256', 'PS256', 'RS256', 'EdDSA'],
            'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post', 'client_secret_jwt', 'private_key_jwt', 'none'],
            'token_endpoint_auth_signing_alg_values_supported' => ['ES256', 'PS256', 'RS256', 'EdDSA', 'HS256', 'HS512'],
            'code_challenge_methods_supported' => ['S256'],
            'authorization_response_iss_parameter_supported' => true,
            'claims_parameter_supported' => true,
            'prompt_values_supported' => ['none', 'login', 'consent', 'select_account', 'create'],
            'acr_values_supported' => ['phr', 'phrh'],
            'scopes_supported' => ['openid', 'profile', 'email', 'offline_access'],
        ], static fn(mixed $value): bool => $value !== null);
    }

    /**
     * Plays user agent and login page: validates the authorization request, logs the user in and returns the
     * callback URL with code, state and iss.
     */
    public function authorize(string $authorizationUrl, ?string $subject = null): string
    {
        [$parameters, $pushed] = $this->resolveRequest($authorizationUrl);

        $clientId = $parameters['client_id'] ?? '';
        $client = $this->clients[$clientId] ?? throw new LogicException('Unknown client.');
        $redirectUri = $parameters['redirect_uri'] ?? '';
        if (!\in_array($redirectUri, $client['redirect_uris'], true)) {
            throw new LogicException(\sprintf('The redirect URI "%s" is not registered.', $redirectUri));
        }
        if (!$pushed && $this->requirePushedAuthorizationRequests) {
            return $this->callback($redirectUri, ['error' => 'invalid_request', 'error_description' => 'Pushed authorization requests are required.', 'state' => $parameters['state'] ?? '', 'iss' => $this->issuer]);
        }
        if (($parameters['response_type'] ?? null) !== 'code') {
            throw new LogicException('Only response_type=code is supported.');
        }
        if (($parameters['code_challenge_method'] ?? null) !== 'S256' || !isset($parameters['code_challenge'])) {
            return $this->callback($redirectUri, ['error' => 'invalid_request', 'error_description' => 'PKCE with S256 is required.', 'state' => $parameters['state'] ?? '']);
        }

        $subject ??= array_key_first($this->users) ?? throw new LogicException('No user registered.');
        $code = $this->id('code');
        $this->codes[$code] = [
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'code_challenge' => $parameters['code_challenge'],
            'nonce' => $parameters['nonce'] ?? null,
            'scope' => $parameters['scope'] ?? '',
            'sub' => $subject,
            'auth_time' => $this->clock->now()->getTimestamp(),
            'expires' => $this->clock->now()->getTimestamp() + 60,
        ];

        return $this->callback($redirectUri, ['code' => $code, 'state' => $parameters['state'] ?? '', 'iss' => $this->issuer]);
    }

    /**
     * Plays a user who declines: returns the callback URL with an error.
     */
    public function deny(string $authorizationUrl, string $error = 'access_denied'): string
    {
        [$parameters] = $this->resolveRequest($authorizationUrl);

        return $this->callback($parameters['redirect_uri'] ?? '', ['error' => $error, 'state' => $parameters['state'] ?? '', 'iss' => $this->issuer]);
    }

    /**
     * The parameters of an authorization request, resolving (and consuming) a pushed request URI.
     *
     * @return array{0: array<string, string>, 1: bool} the parameters and whether they were pushed
     */
    private function resolveRequest(string $authorizationUrl): array
    {
        $parameters = self::query($authorizationUrl);
        if (!isset($parameters['request_uri'])) {
            return [$parameters, false];
        }

        $request = $this->pushedRequests[$parameters['request_uri']] ?? throw new LogicException('The request_uri is unknown or was already used.');
        unset($this->pushedRequests[$parameters['request_uri']]);
        if ($request['client_id'] !== ($parameters['client_id'] ?? null) || $request['expires'] <= $this->clock->now()->getTimestamp()) {
            throw new LogicException('The request_uri belongs to another client or has expired.');
        }

        return [$request['parameters'], true];
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        $path = (string) $request->getUri()->withQuery('');

        return match (strtoupper($request->getMethod()) . ' ' . $path) {
            'GET ' . $this->issuer . '/.well-known/openid-configuration' => RoutingHttpClient::response(200, $this->metadata()),
            'GET ' . $this->issuer . '/jwks' => RoutingHttpClient::response(200, $this->tokens->publicKeys()->toArray()),
            'POST ' . $this->issuer . '/token' => $this->token($request),
            'POST ' . $this->issuer . '/par' => $this->pushAuthorizationRequest($request),
            'GET ' . $this->issuer . '/userinfo' => $this->userInfo($request),
            'POST ' . $this->issuer . '/revoke' => $this->revoke($request),
            'POST ' . $this->issuer . '/introspect' => $this->introspect($request),
            default => RoutingHttpClient::response(404, ''),
        };
    }

    /**
     * RFC 9126, section 2.
     */
    private function pushAuthorizationRequest(RequestInterface $request): ResponseInterface
    {
        $parameters = self::form($request);
        $clientId = $this->authenticateClient($request, $parameters);
        if ($clientId === null) {
            return self::error(401, 'invalid_client');
        }
        unset($parameters['client_secret'], $parameters['client_assertion'], $parameters['client_assertion_type']);
        $parameters['client_id'] = $clientId;

        if (isset($parameters['request_uri']) || ($parameters['response_type'] ?? null) !== 'code' || !\in_array($parameters['redirect_uri'] ?? '', $this->clients[$clientId]['redirect_uris'] ?? [], true)) {
            return self::error(400, 'invalid_request');
        }

        $requestUri = 'urn:ietf:params:oauth:request_uri:' . $this->id('par');
        $this->pushedRequests[$requestUri] = ['client_id' => $clientId, 'parameters' => $parameters, 'expires' => $this->clock->now()->getTimestamp() + 60];

        return RoutingHttpClient::response(201, ['request_uri' => $requestUri, 'expires_in' => 60], ['Cache-Control' => 'no-store']);
    }

    private function token(RequestInterface $request): ResponseInterface
    {
        $parameters = self::form($request);
        $clientId = $this->authenticateClient($request, $parameters);
        if ($clientId === null) {
            return self::error(401, 'invalid_client');
        }

        return match ($parameters['grant_type'] ?? null) {
            'authorization_code' => $this->redeemCode($clientId, $parameters),
            'refresh_token' => $this->refresh($clientId, $parameters),
            default => self::error(400, 'unsupported_grant_type'),
        };
    }

    /**
     * @param array<string, string> $parameters
     */
    private function redeemCode(string $clientId, array $parameters): ResponseInterface
    {
        $code = $this->codes[$parameters['code'] ?? ''] ?? null;
        unset($this->codes[$parameters['code'] ?? '']);

        if (
            $code === null
            || $code['client_id'] !== $clientId
            || $code['redirect_uri'] !== ($parameters['redirect_uri'] ?? null)
            || $code['expires'] <= $this->clock->now()->getTimestamp()
            || Base64Url::encode(hash('sha256', $parameters['code_verifier'] ?? '', true)) !== $code['code_challenge']
        ) {
            return self::error(400, 'invalid_grant');
        }

        return $this->issueTokens($clientId, $code['sub'], $code['scope'], $code['auth_time'], $code['nonce']);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function refresh(string $clientId, array $parameters): ResponseInterface
    {
        $grant = $this->refreshTokens[$parameters['refresh_token'] ?? ''] ?? null;
        if ($grant === null || $grant['client_id'] !== $clientId) {
            return self::error(400, 'invalid_grant');
        }
        unset($this->refreshTokens[$parameters['refresh_token'] ?? '']);

        return $this->issueTokens($clientId, $grant['sub'], $grant['scope'], $grant['auth_time'], null);
    }

    private function issueTokens(string $clientId, string $subject, string $scope, int $authTime, ?string $nonce): ResponseInterface
    {
        $accessToken = $this->id('at');
        $refreshToken = $this->id('rt');
        $scopes = explode(' ', $scope);
        $now = $this->clock->now()->getTimestamp();

        $this->accessTokens[$accessToken] = ['client_id' => $clientId, 'sub' => $subject, 'scope' => $scope, 'exp' => $now + 300];
        $this->refreshTokens[$refreshToken] = ['client_id' => $clientId, 'sub' => $subject, 'scope' => $scope, 'auth_time' => $authTime];

        $claims = array_filter([
            'iss' => $this->issuer,
            'sub' => $subject,
            'aud' => $clientId,
            'exp' => $now + 300,
            'iat' => $now,
            'auth_time' => $authTime,
            'nonce' => $nonce,
            'acr' => $this->acr,
            'sid' => 'sid-' . $subject,
            'at_hash' => TokenFactory::accessTokenHash($accessToken, $this->signingAlgorithm),
        ], static fn(mixed $value): bool => $value !== null);
        if (\in_array('profile', $scopes, true) || \in_array('email', $scopes, true)) {
            $claims += array_diff_key($this->users[$subject] ?? [], ['sub' => true]);
        }

        return RoutingHttpClient::response(200, [
            'access_token' => $accessToken,
            'token_type' => 'Bearer',
            'expires_in' => 300,
            'refresh_token' => $refreshToken,
            'scope' => $scope,
            'id_token' => $this->tokens->sign($claims, $this->signingAlgorithm),
        ], ['Cache-Control' => 'no-store']);
    }

    private function userInfo(RequestInterface $request): ResponseInterface
    {
        $token = $this->accessTokens[substr($request->getHeaderLine('Authorization'), 7)] ?? null;
        if (!str_starts_with($request->getHeaderLine('Authorization'), 'Bearer ') || $token === null || $token['exp'] <= $this->clock->now()->getTimestamp()) {
            return RoutingHttpClient::response(401, '', ['WWW-Authenticate' => 'Bearer error="invalid_token"']);
        }

        return RoutingHttpClient::response(200, $this->users[$token['sub']] ?? ['sub' => $token['sub']]);
    }

    private function revoke(RequestInterface $request): ResponseInterface
    {
        $parameters = self::form($request);
        if ($this->authenticateClient($request, $parameters) === null) {
            return self::error(401, 'invalid_client');
        }
        unset($this->accessTokens[$parameters['token'] ?? ''], $this->refreshTokens[$parameters['token'] ?? '']);

        return RoutingHttpClient::response(200, '');
    }

    private function introspect(RequestInterface $request): ResponseInterface
    {
        $parameters = self::form($request);
        if ($this->authenticateClient($request, $parameters) === null) {
            return self::error(401, 'invalid_client');
        }
        $token = $this->accessTokens[$parameters['token'] ?? ''] ?? null;

        return RoutingHttpClient::response(200, $token === null ? ['active' => false] : ['active' => true, 'sub' => $token['sub'], 'client_id' => $token['client_id'], 'scope' => $token['scope'], 'exp' => $token['exp']]);
    }

    /**
     * @param array<string, string> $parameters
     */
    private function authenticateClient(RequestInterface $request, array $parameters): ?string
    {
        $authorization = $request->getHeaderLine('Authorization');
        if (str_starts_with($authorization, 'Basic ')) {
            [$id, $secret] = explode(':', (string) base64_decode(substr($authorization, 6), true), 2) + ['', ''];
            $id = urldecode($id);

            return ($this->clients[$id]['secret'] ?? null) !== null && hash_equals((string) $this->clients[$id]['secret'], urldecode($secret)) ? $id : null;
        }

        $id = $parameters['client_id'] ?? '';
        $client = $this->clients[$id] ?? null;
        if ($client === null) {
            return null;
        }

        if (isset($parameters['client_assertion'])) {
            return ($parameters['client_assertion_type'] ?? null) === 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer'
                && $this->verifyAssertion($parameters['client_assertion'], $id, $client) ? $id : null;
        }
        if (isset($parameters['client_secret'])) {
            return $client['secret'] !== null && hash_equals($client['secret'], $parameters['client_secret']) ? $id : null;
        }

        return $client['secret'] === null && $client['keys'] === null ? $id : null;
    }

    /**
     * @param array{secret: string|null, redirect_uris: list<string>, keys: JwkSet|null} $client
     */
    private function verifyAssertion(string $assertion, string $clientId, array $client): bool
    {
        try {
            $algorithm = SignatureAlgorithm::fromHeader(CompactJws::fromString($assertion)->header);
            $keys = $algorithm->isSymmetric()
                ? ($client['secret'] === null ? null : new JwkSet(Jwk::fromArray(['kty' => 'oct', 'k' => Base64Url::encode($client['secret'])])))
                : $client['keys'];
            if ($keys === null) {
                return false;
            }
            $claims = new WebTokenJwsVerifier()->verify($assertion, $keys, [$algorithm])->claims();
        } catch (JoseException) {
            return false;
        }

        $jti = \is_string($claims['jti'] ?? null) ? $claims['jti'] : null;
        $valid = ($claims['iss'] ?? null) === $clientId
            && ($claims['sub'] ?? null) === $clientId
            && \in_array($claims['aud'] ?? null, [$this->issuer, $this->issuer . '/token'], true)
            && \is_int($claims['exp'] ?? null) && $claims['exp'] > $this->clock->now()->getTimestamp()
            && $jti !== null && !isset($this->usedAssertionIds[$jti]);
        if ($valid) {
            $this->usedAssertionIds[(string) $jti] = true;
        }

        return $valid;
    }

    /**
     * @param array<string, string> $parameters
     */
    private function callback(string $redirectUri, array $parameters): string
    {
        return $redirectUri . (str_contains($redirectUri, '?') ? '&' : '?') . http_build_query($parameters);
    }

    private function id(string $prefix): string
    {
        return $prefix . '-' . ++$this->counter . '-' . bin2hex(random_bytes(8));
    }

    /**
     * @return array<string, string>
     */
    private static function query(string $url): array
    {
        parse_str((string) parse_url($url, \PHP_URL_QUERY), $query);

        return self::strings($query);
    }

    /**
     * @return array<string, string>
     */
    private static function form(RequestInterface $request): array
    {
        parse_str((string) $request->getBody(), $parameters);

        return self::strings($parameters);
    }

    /**
     * @param array<array-key, mixed> $values
     *
     * @return array<string, string>
     */
    private static function strings(array $values): array
    {
        $strings = [];
        foreach ($values as $key => $value) {
            if (\is_string($key) && \is_string($value)) {
                $strings[$key] = $value;
            }
        }

        return $strings;
    }

    private static function error(int $status, string $error): ResponseInterface
    {
        return RoutingHttpClient::response($status, ['error' => $error]);
    }
}
