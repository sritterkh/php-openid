<?php

declare(strict_types=1);

namespace Authwerk\Typo3\Authentication;

use Authwerk\Typo3\Configuration\LoginContext;
use Authwerk\Typo3\Http\LoginRequest;
use Authwerk\Typo3\Provisioning\ProvisioningException;
use Authwerk\Typo3\Provisioning\RecordValue;
use Authwerk\Typo3\Provisioning\UserProvisioner;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Authentication\AbstractAuthenticationService;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Authenticates frontend and backend users whose OpenID Connect authentication was validated by an Authwerk endpoint
 * in this request. It never looks at submitted form data: without a {@see LoginRequest} attribute it does nothing.
 */
final class AuthwerkAuthenticationService extends AbstractAuthenticationService
{
    /** Not responsible: let other services decide. */
    private const NOT_RESPONSIBLE = 100;

    /** Authenticated: no further services needed. */
    private const AUTHENTICATED = 200;

    /** Authentication failed. */
    private const FAILED = 0;

    /**
     * @return array<string, mixed>|false
     */
    public function getUser(): array|false
    {
        $login = $this->loginRequest();
        if ($login === null) {
            return false;
        }

        try {
            $user = GeneralUtility::makeInstance(UserProvisioner::class)->provision($login);
        } catch (ProvisioningException $exception) {
            $login->fail($exception->reason);
            $this->logger?->notice('No user for the login with provider "{provider}": {message}', ['provider' => $login->provider->identifier, 'message' => $exception->getMessage()]);

            return false;
        }

        $login->resolvedUser(RecordValue::int($user, 'uid'));

        return $user;
    }

    /**
     * @param array<string, mixed> $user
     */
    public function authUser(array $user): int
    {
        $login = $this->loginRequest();
        if ($login === null) {
            return self::NOT_RESPONSIBLE;
        }

        return RecordValue::int($user, 'uid') === $login->userUid() ? self::AUTHENTICATED : self::FAILED;
    }

    private function loginRequest(): ?LoginRequest
    {
        $request = $this->authInfo['request'] ?? null;
        $login = $request instanceof ServerRequestInterface ? $request->getAttribute(LoginRequest::ATTRIBUTE) : null;
        $expected = $this->mode === 'getUserBE' || $this->mode === 'authUserBE' ? LoginContext::Backend : LoginContext::Frontend;

        return $login instanceof LoginRequest && $login->context === $expected ? $login : null;
    }
}
