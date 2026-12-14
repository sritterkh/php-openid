<?php

declare(strict_types=1);

namespace Authwerk\TestKit;

use Authwerk\Jose\WebToken\WebTokenJoseProvider;
use Authwerk\OAuth\Credential\DefaultKeyProvider;
use Authwerk\OAuth\Http\Environment;
use Authwerk\TestKit\Cache\ArrayCache;
use Authwerk\TestKit\Clock\FrozenClock;
use Authwerk\TestKit\Http\MockHttpClient;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Http\Client\ClientInterface;

/**
 * An {@see Environment} built from test doubles, which remain accessible for assertions.
 */
final class TestEnvironment
{
    public readonly MockHttpClient $http;
    public readonly ArrayCache $cache;
    public readonly FrozenClock $clock;
    public readonly Environment $environment;

    /**
     * @param ClientInterface|null $httpClient another PSR-18 client, e.g. a {@see Provider\FakeOpenIdProvider}
     */
    public function __construct(?ClientInterface $httpClient = null, ?FrozenClock $clock = null)
    {
        $this->http = new MockHttpClient();
        $this->cache = new ArrayCache();
        $this->clock = $clock ?? new FrozenClock();
        $factory = new Psr17Factory();
        $this->environment = new Environment(
            $httpClient ?? $this->http,
            $factory,
            $factory,
            $this->cache,
            new WebTokenJoseProvider(),
            $this->clock,
            new DefaultKeyProvider(),
        );
    }
}
