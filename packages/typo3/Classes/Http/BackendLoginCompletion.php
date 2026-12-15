<?php

declare(strict_types=1);

namespace Authwerk\Typo3\Http;

use Authwerk\Typo3\LoginProvider\OpenIdConnectLoginProvider;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Http\RedirectResponse;

/**
 * Runs after TYPO3's backend authentication on callbacks: redirects into the backend if a session for exactly the
 * resolved user was created (TYPO3 continues with multi-factor authentication if the user has it configured), or
 * back to the login screen with an error code.
 */
final class BackendLoginCompletion implements MiddlewareInterface
{
    public function __construct(
        private readonly UriBuilder $uriBuilder,
        private readonly LoggerInterface $logger,
    ) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $login = $request->getAttribute(LoginRequest::ATTRIBUTE);
        if (!$login instanceof LoginRequest) {
            return $handler->handle($request);
        }

        $user = $GLOBALS['BE_USER'] ?? null;
        $uid = $user instanceof BackendUserAuthentication ? $user->getSession()->getUserId() : 0;
        if ($uid === 0 || $uid !== $login->userUid()) {
            $reason = $login->failure() ?? 'login_failed';
            $this->logger->notice('Backend login with provider "{provider}" failed: {reason}', ['provider' => $login->provider->identifier, 'reason' => $reason]);

            return new RedirectResponse((string) $this->uriBuilder->buildUriFromRoute('login', ['loginProvider' => OpenIdConnectLoginProvider::IDENTIFIER, 'authwerk_error' => $reason]), 303);
        }

        \assert($user instanceof BackendUserAuthentication);
        $user->setAndSaveSessionData(FrontendLoginCompletion::SESSION_KEY, [
            'provider' => $login->provider->identifier,
            'binding' => $login->result->sessionBinding()->toArray(),
        ]);

        return new RedirectResponse((string) $this->uriBuilder->buildUriFromRoute('main'), 303)->withHeader('Cache-Control', 'no-store');
    }
}
