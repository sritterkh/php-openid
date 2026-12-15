<?php

declare(strict_types=1);

namespace Authwerk\Typo3\Http;

use Authwerk\OAuth\Exception\AuthwerkException;
use Authwerk\OAuth\Exception\ErrorCode;
use Authwerk\OpenIdConnect\Request\AuthenticationRequest;
use Authwerk\Typo3\Configuration\LoginContext;
use Authwerk\Typo3\Configuration\ProviderDefinition;
use Authwerk\Typo3\Configuration\ProviderRepository;
use Authwerk\Typo3\Configuration\RelyingPartyFactory;
use Authwerk\Typo3\Environment\SecretEncryption;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Controller\ErrorController;
use TYPO3\CMS\Frontend\Page\PageAccessFailureReasons;

/**
 * The frontend endpoints below a site: "_authwerk/{provider}/login", ".../callback" and ".../initiate".
 *
 * Login and initiate redirect to the provider. The callback validates the authentication response completely and
 * hands the result to the TYPO3 login as a request attribute ({@see LoginRequest}); TYPO3's authentication middleware
 * then logs the user in through {@see \Authwerk\Typo3\Authentication\AuthwerkAuthenticationService}, and
 * {@see FrontendLoginCompletion} redirects to the return URL.
 */
final class FrontendLoginEndpoint implements MiddlewareInterface
{
    public const PATH_PATTERN = '#/_authwerk/(?<provider>[a-z0-9][a-z0-9_-]{0,63})/(?<action>login|callback|initiate)$#';

    public function __construct(
        private readonly ProviderRepository $providers,
        private readonly RelyingPartyFactory $relyingParties,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (preg_match(self::PATH_PATTERN, $request->getUri()->getPath(), $match) !== 1) {
            return $handler->handle($request);
        }

        $site = $request->getAttribute('site');
        $provider = $this->providers->find($match['provider']);
        if (!$site instanceof Site || $provider === null || !self::isAvailable($provider, $site)) {
            return GeneralUtility::makeInstance(ErrorController::class)->pageNotFoundAction($request, 'The login provider is not available.', ['code' => PageAccessFailureReasons::PAGE_NOT_FOUND]);
        }

        $store = CookieTransactionStore::fromRequest($request, SecretEncryption::forTransactions(), $this->clock->now()->getTimestamp());
        $redirectUri = self::redirectUri($request, $site, $provider);
        $fallback = (string) $site->getBase();
        $secure = $request->getUri()->getScheme() === 'https';

        if ($match['action'] === 'callback') {
            return $store->applyTo($this->callback($request, $handler, $provider, $store, $redirectUri, $fallback), $secure);
        }

        try {
            $relyingParty = $this->relyingParties->create($provider, $redirectUri);
            $query = $request->getQueryParams();
            if ($match['action'] === 'initiate') {
                $login = $relyingParty->initiateLogin($request, [rtrim($fallback, '/') . '/']);
                $authenticationRequest = $login->authenticationRequest();
                $returnUrl = ReturnUrl::sanitize($login->targetLinkUri, $request->getUri(), $fallback);
            } else {
                $authenticationRequest = new AuthenticationRequest();
                if (($query['register'] ?? null) === '1') {
                    $authenticationRequest = $authenticationRequest->forRegistration();
                }
                $returnUrl = ReturnUrl::sanitize(\is_string($query['return_url'] ?? null) ? $query['return_url'] : null, $request->getUri(), $fallback);
            }

            $redirect = $relyingParty->authorize($authenticationRequest);
        } catch (AuthwerkException $exception) {
            $this->logger->error('Starting the login with provider "{provider}" failed: {message}', ['provider' => $provider->identifier, 'message' => $exception->getMessage(), 'exception' => $exception]);

            return new RedirectResponse(ReturnUrl::withError($fallback, $exception->errorCode()->value), 303);
        }

        $store->saveWithReturnUrl($redirect->transaction, $returnUrl);

        return $store->applyTo(new RedirectResponse($redirect->url, 303)->withHeader('Cache-Control', 'no-store'), $secure);
    }

    /**
     * The one redirect URI of a provider on a site: below the base of the site's default language.
     */
    public static function redirectUri(ServerRequestInterface $request, Site $site, ProviderDefinition $provider): string
    {
        $base = $site->getDefaultLanguage()->getBase();
        $uri = $base->getHost() !== '' ? $base : $request->getUri()->withPath($base->getPath());

        return (string) $uri->withPath(rtrim($uri->getPath(), '/') . '/_authwerk/' . $provider->identifier . '/callback')->withQuery('')->withFragment('');
    }

    /**
     * Frontend login is opt-in per site (site set "authwerk/frontend") and can be limited to some providers.
     */
    public static function isAvailable(ProviderDefinition $provider, Site $site): bool
    {
        $settings = $site->getSettings();
        if ($settings->get('authwerk.frontend.enabled', false) !== true || !$provider->enabled || !$provider->supports(LoginContext::Frontend)) {
            return false;
        }
        $allowed = $settings->get('authwerk.frontend.providers', []);

        return !\is_array($allowed) || $allowed === [] || \in_array($provider->identifier, $allowed, true);
    }

    private function callback(ServerRequestInterface $request, RequestHandlerInterface $handler, ProviderDefinition $provider, CookieTransactionStore $store, string $redirectUri, string $fallback): ResponseInterface
    {
        $state = $request->getQueryParams()['state'] ?? null;
        try {
            $result = $this->relyingParties->create($provider, $redirectUri)->handleCallback($request, $store);
        } catch (AuthwerkException $exception) {
            $this->logger->warning('Login with provider "{provider}" failed: {message}', ['provider' => $provider->identifier, 'message' => $exception->getMessage(), 'code' => $exception->errorCode()->value]);
            $returnUrl = (\is_string($state) ? $store->returnUrlOf($state) : null) ?? $fallback;

            return new RedirectResponse(ReturnUrl::withError($returnUrl, $exception->errorCode()->value), 303);
        }

        $returnUrl = \is_string($state) ? ($store->returnUrlOf($state) ?? $fallback) : $fallback;
        if ($result->transaction?->redirectUri !== $redirectUri) {
            return new RedirectResponse(ReturnUrl::withError($fallback, ErrorCode::InvalidResponse->value), 303);
        }
        $login = new LoginRequest($provider, LoginContext::Frontend, $result, $returnUrl);

        // Continue as a login request of TYPO3: a fresh session (no fixation, no mix-up with a session of another
        // user), the login status, and the validated result for the authentication service.
        $cookies = $request->getCookieParams();
        unset($cookies[self::sessionCookieName()]);
        $request = $request
            ->withCookieParams($cookies)
            ->withQueryParams(['logintype' => 'login'])
            ->withParsedBody(null)
            ->withAttribute(LoginRequest::ATTRIBUTE, $login);

        return $handler->handle($request);
    }

    private static function sessionCookieName(): string
    {
        $configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $frontend = \is_array($configuration) ? $configuration['FE'] ?? null : null;
        $configured = \is_array($frontend) ? $frontend['cookieName'] ?? null : null;

        return \is_string($configured) && trim($configured) !== '' ? trim($configured) : 'fe_typo_user';
    }
}
