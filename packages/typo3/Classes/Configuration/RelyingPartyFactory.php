<?php

declare(strict_types=1);

namespace Authwerk\Typo3\Configuration;

use Authwerk\OAuth\Exception\AuthwerkException;
use Authwerk\OpenIdConnect\RelyingParty;
use Authwerk\Typo3\Environment\EnvironmentFactory;

/**
 * Creates the relying party of a provider for a redirect URI (which depends on the site or on the backend URL).
 */
final class RelyingPartyFactory
{
    /** @var array<string, RelyingParty> */
    private array $relyingParties = [];

    public function __construct(private readonly EnvironmentFactory $environmentFactory) {}

    /**
     * @throws AuthwerkException
     */
    public function create(ProviderDefinition $provider, string $redirectUri): RelyingParty
    {
        return $this->relyingParties[$provider->identifier . "\n" . $redirectUri] ??= RelyingParty::create(
            $provider->relyingPartyConfiguration($redirectUri),
            $this->environmentFactory->create(),
        );
    }
}
