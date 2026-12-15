<?php

declare(strict_types=1);

namespace Authwerk\Typo3\Http;

use Authwerk\Typo3\Provisioning\RecordValue;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Http\RedirectResponse;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * Runs after TYPO3's frontend authentication on callbacks: redirects to the return URL if exactly the user resolved
 * for the authentication is logged in, or back with an error code otherwise.
 */
final class FrontendLoginCompletion implements MiddlewareInterface
{
    public const SESSION_KEY = 'authwerk';

    public function __construct(private readonly LoggerInterface $logger) {}

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $login = $request->getAttribute(LoginRequest::ATTRIBUTE);
        if (!$login instanceof LoginRequest) {
            return $handler->handle($request);
        }

        $user = $request->getAttribute('frontend.user');
        $uid = $user instanceof FrontendUserAuthentication && \is_array($user->user) ? RecordValue::int($user->user, 'uid') : 0;
        if ($uid === 0 || $uid !== $login->userUid()) {
            $reason = $login->failure() ?? 'login_failed';
            $this->logger->notice('Frontend login with provider "{provider}" failed: {reason}', ['provider' => $login->provider->identifier, 'reason' => $reason]);

            return new RedirectResponse(ReturnUrl::withError($login->returnUrl, $reason), 303);
        }

        \assert($user instanceof FrontendUserAuthentication);
        // Kept with the session for logout support (RP-initiated, front- and back-channel logout).
        $user->setKey('ses', self::SESSION_KEY, [
            'provider' => $login->provider->identifier,
            'binding' => $login->result->sessionBinding()->toArray(),
        ]);

        return new RedirectResponse($login->returnUrl, 303)->withHeader('Cache-Control', 'no-store');
    }
}
