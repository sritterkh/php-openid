<?php

declare(strict_types=1);

namespace Authwerk\Typo3\Http;

use Authwerk\OAuth\Exception\AuthwerkException;
use Authwerk\OAuth\Exception\ErrorCode;
use Authwerk\OpenIdConnect\Request\AuthenticationRequest;
use Authwerk\OpenIdConnect\Request\EapAcr;
use Authwerk\Typo3\Configuration\LoginContext;
use Authwerk\Typo3\Configuration\ProviderDefinition;
use Authwerk\Typo3\Configuration\ProviderRepository;
use Authwerk\Typo3\Configuration\RelyingPartyFactory;
use Authwerk\Typo3\Environment\SecretEncryption;
use Authwerk\Typo3\LoginProvider\OpenIdConnectLoginProvider;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Http\HtmlResponse;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Routing\BackendEntryPointResolver;

/**
 * The backend endpoints "{entry point}/authwerk/{provider}/login" and ".../callback".
 *
 * They are handled before backend routing, which knows no path parameters. A validated callback continues as login
 * request on TYPO3's public "login" route, so TYPO3's own backend login (rate limiting, MFA, session handling)
 * applies; {@see BackendLoginCompletion} then redirects into the backend.
 */
final class BackendLoginEndpoint implements MiddlewareInterface
{
    public const PATH_PATTERN = '#^/authwerk/(?<provider>[a-z0-9][a-z0-9_-]{0,63})/(?<action>login|callback)$#';

    public function __construct(
        private readonly ProviderRepository $providers,
        private readonly RelyingPartyFactory $relyingParties,
        private readonly BackendEntryPointResolver $entryPoint,
        private readonly UriBuilder $uriBuilder,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $path = $this->entryPoint->getBackendRoutePath($request);
        if ($path === null || preg_match(self::PATH_PATTERN, $path, $match) !== 1) {
            return $handler->handle($request);
        }

        $provider = $this->providers->find($match['provider']);
        if ($provider === null || !$provider->enabled || !$provider->supports(LoginContext::Backend)) {
            return new HtmlResponse('The login provider is not available.', 404);
        }

        $store = CookieTransactionStore::fromRequest($request, SecretEncryption::forTransactions(), $this->clock->now()->getTimestamp());
        $redirectUri = (string) $this->entryPoint->getUriFromRequest($request, '/authwerk/' . $provider->identifier . '/callback');
        $secure = $request->getUri()->getScheme() === 'https';

        if ($match['action'] === 'callback') {
            return $store->applyTo($this->callback($request, $handler, $provider, $store, $redirectUri), $secure);
        }

        try {
            $authenticationRequest = new AuthenticationRequest();
            if ($provider->backendRequiredAcr !== []) {
                $authenticationRequest = $authenticationRequest->withRequiredAcr(...$provider->backendRequiredAcr);
            }
            $redirect = $this->relyingParties->create($provider, $redirectUri)->authorize($authenticationRequest);
        } catch (AuthwerkException $exception) {
            $this->logger->error('Starting the backend login with provider "{provider}" failed: {message}', ['provider' => $provider->identifier, 'message' => $exception->getMessage(), 'exception' => $exception]);

            return new RedirectResponse($this->loginUrl($exception->errorCode()->value), 303);
        }

        // Backend URLs carry tokens bound to the session; the target is determined after the login.
        $store->saveWithReturnUrl($redirect->transaction, '');

        return $store->applyTo(new RedirectResponse($redirect->url, 303)->withHeader('Cache-Control', 'no-store'), $secure);
    }

    private function callback(ServerRequestInterface $request, RequestHandlerInterface $handler, ProviderDefinition $provider, CookieTransactionStore $store, string $redirectUri): ResponseInterface
    {
        try {
            $result = $this->relyingParties->create($provider, $redirectUri)->handleCallback($request, $store);
        } catch (AuthwerkException $exception) {
            $this->logger->warning('Backend login with provider "{provider}" failed: {message}', ['provider' => $provider->identifier, 'message' => $exception->getMessage(), 'code' => $exception->errorCode()->value]);

            return new RedirectResponse($this->loginUrl($exception->errorCode()->value), 303);
        }

        // A transaction started for another endpoint (e.g. a frontend login without the backend's authentication
        // requirements) must not complete a backend login.
        if ($result->transaction?->redirectUri !== $redirectUri) {
            $this->logger->warning('Backend login with provider "{provider}" used a transaction of another endpoint.', ['provider' => $provider->identifier]);

            return new RedirectResponse($this->loginUrl(ErrorCode::InvalidResponse->value), 303);
        }
        if ($provider->backendRequiredAcr !== [] && !EapAcr::satisfies($result->idToken->acr(), $provider->backendRequiredAcr)) {
            return new RedirectResponse($this->loginUrl(ErrorCode::AuthenticationRequirementNotMet->value), 303);
        }

        $login = new LoginRequest($provider, LoginContext::Backend, $result, '');

        // Continue on TYPO3's login route as login request, with a fresh session and the validated result.
        $cookies = $request->getCookieParams();
        unset($cookies[self::sessionCookieName()]);
        $loginRoute = $this->entryPoint->getUriFromRequest($request, '/login');
        $request = $request
            ->withUri($request->getUri()->withPath($loginRoute->getPath())->withQuery(''))
            ->withCookieParams($cookies)
            ->withQueryParams(['login_status' => 'login', 'loginProvider' => OpenIdConnectLoginProvider::IDENTIFIER])
            ->withParsedBody(null)
            ->withAttribute(LoginRequest::ATTRIBUTE, $login);

        return $handler->handle($request);
    }

    /**
     * The login screen showing the Authwerk login provider with an error code.
     */
    private function loginUrl(string $error): string
    {
        return (string) $this->uriBuilder->buildUriFromRoute('login', ['loginProvider' => OpenIdConnectLoginProvider::IDENTIFIER, 'authwerk_error' => $error]);
    }

    private static function sessionCookieName(): string
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $backend = \is_array($configuration) ? $configuration['BE'] ?? null : null;
        $configured = \is_array($backend) ? $backend['cookieName'] ?? null : null;

        return \is_string($configured) && trim($configured) !== '' ? trim($configured) : 'be_typo_user';
    }
}
