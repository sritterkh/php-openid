<?php

declare(strict_types=1);

namespace Sritterkh\Conformance;

use RuntimeException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Minimal client for the REST API of the OpenID Foundation conformance suite.
 */
final class Suite
{
    /** States in which a test module no longer changes. */
    private const FINAL_STATES = ['FINISHED', 'INTERRUPTED'];

    public function __construct(
        private readonly HttpClientInterface $http,
        public readonly string $baseUrl,
    ) {}

    /**
     * @param array<string, string> $variant
     * @param array<string, mixed>  $configuration
     *
     * @return array{id: string, modules: list<array{testModule: string, variant?: array<string, string>}>}
     */
    public function createPlan(string $name, array $variant, array $configuration): array
    {
        /** @var array{id: string, modules: list<array{testModule: string, variant?: array<string, string>}>} */
        return $this->json('POST', '/api/plan', 201, [
            'query' => ['planName' => $name, 'variant' => json_encode($variant, \JSON_THROW_ON_ERROR)],
            'json' => $configuration,
        ]);
    }

    /**
     * Creates a test module of a plan; the suite then waits for the relying party.
     *
     * @param array<string, string> $variant
     *
     * @return array{id: string, url: string}
     */
    public function createTest(string $planId, string $module, array $variant = []): array
    {
        $query = ['test' => $module, 'plan' => $planId];
        if ($variant !== []) {
            $query['variant'] = json_encode($variant, \JSON_THROW_ON_ERROR);
        }

        /** @var array{id: string, url: string} */
        return $this->json('POST', '/api/runner', 201, ['query' => $query, 'headers' => ['Content-Type' => 'application/json']]);
    }

    /**
     * @return array{status: string, result: string|null}
     */
    public function info(string $testId): array
    {
        /** @var array{status: string, result: string|null} */
        return $this->json('GET', '/api/info/' . $testId, 200);
    }

    /**
     * The URLs the module asks the user to open (e.g. the initiate_login_uri of the client), marked as visited.
     *
     * @return list<string>
     */
    public function visitBrowserUrls(string $testId): array
    {
        /** @var array{urls?: list<string>} $browser */
        $browser = $this->json('GET', '/api/runner/browser/' . $testId, 200);
        foreach ($browser['urls'] ?? [] as $url) {
            $response = $this->http->request('POST', $this->baseUrl . '/api/runner/browser/' . $testId . '/visit', ['query' => ['url' => $url], 'headers' => ['Content-Type' => 'application/json']]);
            if ($response->getStatusCode() >= 300) {
                throw new RuntimeException(\sprintf('Marking %s as visited failed with HTTP %d', $url, $response->getStatusCode()));
            }
        }

        return $browser['urls'] ?? [];
    }

    /**
     * Waits until the module accepts requests of the relying party.
     */
    public function awaitWaiting(string $testId, float $timeout = 30): void
    {
        $deadline = microtime(true) + $timeout;
        while (($status = $this->info($testId)['status']) !== 'WAITING') {
            if (\in_array($status, self::FINAL_STATES, true) || microtime(true) > $deadline) {
                throw new RuntimeException(\sprintf('Test %s did not start, status %s', $testId, $status));
            }
            usleep(100_000);
        }
    }

    /**
     * Waits until the module has reached a final state or the timeout is over, and returns the last info.
     *
     * @return array{status: string, result: string|null}
     */
    public function awaitResult(string $testId, float $timeout): array
    {
        $deadline = microtime(true) + $timeout;
        do {
            $info = $this->info($testId);
            if (\in_array($info['status'], self::FINAL_STATES, true)) {
                return $info;
            }
            usleep(250_000);
        } while (microtime(true) < $deadline);

        return $info;
    }

    /**
     * The failures and warnings the suite logged, for the report.
     *
     * @return list<string>
     */
    public function problems(string $testId): array
    {
        /** @var list<array<string, mixed>> $log */
        $log = $this->json('GET', '/api/log/' . $testId, 200);
        $problems = [];
        foreach ($log as $entry) {
            $result = $entry['result'] ?? null;
            if (\in_array($result, ['FAILURE', 'WARNING', 'REVIEW'], true)) {
                $problems[] = \sprintf('%s: %s%s', $result, \is_string($entry['msg'] ?? null) ? $entry['msg'] : '', \is_string($entry['src'] ?? null) ? ' (' . $entry['src'] . ')' : '');
            }
        }

        return $problems;
    }

    /**
     * @param array<string, mixed> $options
     */
    private function json(string $method, string $path, int $expectedStatus, array $options = []): mixed
    {
        $response = $this->http->request($method, $this->baseUrl . $path, $options);
        if ($response->getStatusCode() !== $expectedStatus) {
            throw new RuntimeException(\sprintf('%s %s returned HTTP %d: %s', $method, $path, $response->getStatusCode(), substr($response->getContent(false), 0, 500)));
        }

        return json_decode($response->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
