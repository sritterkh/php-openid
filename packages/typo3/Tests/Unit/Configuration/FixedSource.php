<?php

declare(strict_types=1);

namespace Authwerk\Typo3\Tests\Unit\Configuration;

use Authwerk\OAuth\Exception\ConfigurationException;
use Authwerk\Typo3\Configuration\ProviderDefinition;
use Authwerk\Typo3\Configuration\ProviderSource;

final class FixedSource implements ProviderSource
{
    /**
     * @param array<string, array<string, mixed>> $providers
     */
    public function __construct(
        private readonly string $name,
        public array $providers,
        private readonly ?ConfigurationException $exception = null,
    ) {}

    public function providers(): iterable
    {
        if ($this->exception !== null) {
            throw $this->exception;
        }
        $uid = 0;
        foreach ($this->providers as $identifier => $config) {
            yield $identifier => ['config' => $config, 'uid' => $this->name === ProviderDefinition::SOURCE_RECORD ? ++$uid : null];
        }
    }

    public function name(): string
    {
        return $this->name;
    }
}
