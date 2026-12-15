<?php

declare(strict_types=1);

namespace Authwerk\Typo3\Http;

use Authwerk\OpenIdConnect\AuthenticationResult;
use Authwerk\Typo3\Configuration\LoginContext;
use Authwerk\Typo3\Configuration\ProviderDefinition;

/**
 * A validated OpenID Connect authentication on its way through the TYPO3 login, carried as request attribute from the
 * callback endpoint to the authentication service and on to the login completion.
 */
final class LoginRequest
{
    public const ATTRIBUTE = 'authwerk.login';

    private ?int $userUid = null;
    private ?string $failure = null;

    public function __construct(
        public readonly ProviderDefinition $provider,
        public readonly LoginContext $context,
        public readonly AuthenticationResult $result,
        public readonly string $returnUrl,
    ) {}

    /**
     * Records the user the authentication service resolved; only this user may be authenticated by the login.
     */
    public function resolvedUser(int $uid): void
    {
        $this->userUid = $uid;
    }

    public function userUid(): ?int
    {
        return $this->userUid;
    }

    /**
     * Records why no user could be logged in (e.g. "user_not_linked"), for the error response.
     */
    public function fail(string $reason): void
    {
        $this->failure = $reason;
    }

    public function failure(): ?string
    {
        return $this->failure;
    }
}
