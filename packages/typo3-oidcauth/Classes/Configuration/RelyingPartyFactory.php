<?php

declare(strict_types=1);

namespace Sritterkh\OidcAuth\Configuration;

use Sritterkh\OAuth\Exception\OAuthException;
use Sritterkh\OidcAuth\Environment\EnvironmentFactory;
use Sritterkh\OpenIdConnect\RelyingParty;

/**
 * Creates the relying party of a provider for a redirect URI (which depends on the site or on the backend URL).
 */
final class RelyingPartyFactory
{
    /** @var array<string, RelyingParty> */
    private array $relyingParties = [];

    public function __construct(private readonly EnvironmentFactory $environmentFactory) {}

    /**
     * @throws OAuthException
     */
    public function create(ProviderDefinition $provider, string $redirectUri): RelyingParty
    {
        return $this->relyingParties[$provider->identifier . "\n" . $redirectUri] ??= RelyingParty::create(
            $provider->relyingPartyConfiguration($redirectUri),
            $this->environmentFactory->create(),
        );
    }
}
