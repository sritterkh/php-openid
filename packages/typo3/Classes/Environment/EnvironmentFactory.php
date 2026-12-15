<?php

declare(strict_types=1);

namespace Authwerk\Typo3\Environment;

use Authwerk\Jose\WebToken\WebTokenJoseProvider;
use Authwerk\OAuth\Http\Environment;
use Psr\Http\Client\ClientInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use TYPO3\CMS\Core\Http\Client\GuzzleClientFactory;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\StreamFactory;

/**
 * Builds the Authwerk {@see Environment} from TYPO3 services: the core's Guzzle client (honouring HTTP settings
 * such as proxies), PSR-17 factories, the "authwerk" cache and the logging framework.
 */
final class EnvironmentFactory
{
    private ?Environment $environment = null;

    public function __construct(
        private readonly GuzzleClientFactory $clientFactory,
        private readonly RequestFactory $requestFactory,
        private readonly StreamFactory $streamFactory,
        private readonly Typo3Cache $cache,
        private readonly Typo3KeyProvider $keys,
        private readonly LoggerInterface $logger,
    ) {}

    public function create(): Environment
    {
        if ($this->environment !== null) {
            return $this->environment;
        }

        $client = $this->clientFactory->getClient();
        if (!$client instanceof ClientInterface) {
            throw new RuntimeException('The TYPO3 HTTP client does not implement PSR-18.'); // @codeCoverageIgnore
        }

        return $this->environment = new Environment(
            $client,
            $this->requestFactory,
            $this->streamFactory,
            $this->cache,
            new WebTokenJoseProvider(),
            keys: $this->keys,
            logger: $this->logger,
        );
    }
}
