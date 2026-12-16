<?php

declare(strict_types=1);

namespace Sritterkh\Conformance;

use Closure;
use Sritterkh\OAuth\Jar\Jar;
use Sritterkh\OAuth\Registration\RegisteredClient;
use Sritterkh\OpenIdConnect\RelyingParty;

/**
 * One running test module of the suite, as seen by the scenarios.
 */
final class TestContext
{
    private ?RegisteredClient $registered = null;

    /**
     * @param array<string, string>    $variant
     * @param array<string, mixed>     $registrationMetadata further client metadata for dynamic registration
     * @param Closure(): list<string> $browserUrls          the URLs the suite sends the user to (marks them visited)
     */
    public function __construct(
        public readonly string $module,
        public readonly string $issuer,
        public readonly string $alias,
        public readonly array $variant,
        public readonly bool $dynamicRegistration,
        public readonly array $registrationMetadata,
        private readonly Closure $browserUrls,
        public readonly ?Jar $jar = null,
        public readonly bool $fapi = false,
    ) {}

    /**
     * A relying party with fresh caches. With dynamic registration, the client registers once per module.
     *
     * @param bool $fetchUserInfo false for modules that end before the UserInfo request
     * @param bool $register      false to only read the provider configuration
     */
    public function relyingParty(bool $fetchUserInfo = true, ?string $issuer = null, bool $register = true): RelyingParty
    {
        $issuer ??= $this->issuer;
        if ($this->fapi) {
            return RelyingParties::fapi($issuer);
        }
        if ($this->dynamicRegistration && $register) {
            $this->registered ??= RelyingParties::register($issuer, $this->registrationMetadata, $this->jar);
        }

        return RelyingParties::create($issuer, fetchUserInfo: $fetchUserInfo, client: $this->registered, jar: $this->jar);
    }

    /**
     * @return list<string>
     */
    public function browserUrls(): array
    {
        return ($this->browserUrls)();
    }

    public function registeredClient(): ?RegisteredClient
    {
        return $this->registered;
    }
}
