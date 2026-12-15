<?php

declare(strict_types=1);

namespace Authwerk\Typo3\Http;

use Authwerk\OpenIdConnect\AuthenticationResult;
use Authwerk\Typo3\Configuration\LoginContext;
use Authwerk\Typo3\Configuration\ProviderDefinition;

/**
 * A validated step-up or account action response on its way to the session it belongs to; checked and applied after
 * TYPO3's authentication by {@see ContinuationHandler}.
 */
final class ContinuationRequest
{
    public const ATTRIBUTE = 'authwerk.continuation';

    public function __construct(
        public readonly ProviderDefinition $provider,
        public readonly LoginContext $context,
        public readonly PendingTransaction $pending,
        public readonly AuthenticationResult $result,
        public readonly ?string $actionStatus = null,
    ) {}
}
