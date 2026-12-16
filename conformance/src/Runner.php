<?php

declare(strict_types=1);

namespace Sritterkh\Conformance;

use ReflectionClass;
use Throwable;

/**
 * Runs test plans module by module and compares the verdicts of the suite with the expectations.
 */
final class Runner
{
    /** Seconds the suite waits for further requests before it decides negative tests. */
    private const WAIT_TIMEOUT = 5;

    /** @var list<array{plan: string, module: string, result: string, expected: string, ok: bool, notes: list<string>}> */
    private array $results = [];

    public function __construct(
        private readonly Suite $suite,
        private readonly Scenarios $scenarios,
        private readonly string $stateFile,
        private readonly string $runId,
    ) {}

    /**
     * @param array{plan: string, variant: array<string, string>, client?: array<string, string|bool>, registration?: array<string, array<string, mixed>>, request_objects?: bool, fapi?: bool, expected: array<string, array{string, string}>} $definition
     * @param list<string>                                                                                                                       $onlyModules
     */
    public function runPlan(string $name, array $definition, array $onlyModules = []): void
    {
        $alias = 'php-oauth-oidc-' . $this->runId . '-' . $name;
        $plan = $this->suite->createPlan($definition['plan'], $definition['variant'], [
            'alias' => $alias,
            'description' => 'sritterkh/openid-connect ' . $name,
            'waitTimeoutSeconds' => self::WAIT_TIMEOUT,
            'client' => ($definition['fapi'] ?? false)
                ? ['client_id' => RelyingParties::CLIENT_ID, 'redirect_uri' => RelyingParties::REDIRECT_URI, 'scope' => 'openid', 'jwks' => RelyingParties::fapiJwks()]
                : [...RelyingParties::registration(), ...($definition['client'] ?? [])],
        ]);
        $this->line(\sprintf("\n== %s (%s, plan %s)", $name, $definition['plan'], $plan['id']));

        foreach ($plan['modules'] as $module) {
            $moduleName = $module['testModule'];
            if ($onlyModules !== [] && !\in_array($moduleName, $onlyModules, true)) {
                continue;
            }
            $variant = $module['variant'] ?? [];
            $test = $this->suite->createTest($plan['id'], $moduleName, $variant);
            $issuer = rtrim($test['url'], '/') . '/';
            $this->suite->awaitWaiting($test['id']);
            file_put_contents($this->stateFile, json_encode(['issuer' => $issuer, 'test' => $test['id']], \JSON_THROW_ON_ERROR));

            $notes = [];
            try {
                $notes = $this->scenarios->run(new TestContext(
                    $moduleName,
                    $issuer,
                    $alias,
                    [...$definition['variant'], ...$variant],
                    ($definition['variant']['client_registration'] ?? 'dynamic_client') === 'dynamic_client',
                    $definition['registration'][$moduleName] ?? [],
                    fn(): array => $this->suite->visitBrowserUrls($test['id']),
                    ($definition['variant']['request_type'] ?? null) === 'request_uri' || ($definition['request_objects'] ?? false)
                        ? RelyingParties::requestObjects(str_contains($moduleName, 'signed-none'))
                        : null,
                    $definition['fapi'] ?? false,
                ));
            } catch (Throwable $e) {
                $notes[] = \sprintf('rejected: %s: %s', new ReflectionClass($e)->getShortName(), $e->getMessage());
            }

            $info = $this->suite->awaitResult($test['id'], self::WAIT_TIMEOUT + 15);
            $result = $info['status'] === 'FINISHED' ? (string) $info['result'] : $info['status'];
            [$expected, $reason] = $definition['expected'][$moduleName] ?? ['PASSED', ''];
            $ok = $result === $expected;
            if (!$ok || $result !== 'PASSED') {
                foreach ($this->suite->problems($test['id']) as $problem) {
                    $notes[] = 'suite: ' . $problem;
                }
            }
            if ($reason !== '') {
                $notes[] = 'expected ' . $expected . ': ' . $reason;
            }

            $this->results[] = ['plan' => $name, 'module' => $moduleName, 'result' => $result, 'expected' => $expected, 'ok' => $ok, 'notes' => $notes];
            $this->line(\sprintf('%s %-58s %s%s', $ok ? '✔' : '✘', $moduleName, $result, $ok ? '' : ' (expected ' . $expected . ')'));
            foreach ($notes as $note) {
                $this->line('    ' . $note);
            }
        }
    }

    public function failed(): bool
    {
        return \in_array(false, array_column($this->results, 'ok'), true);
    }

    /**
     * A Markdown summary, e.g. for $GITHUB_STEP_SUMMARY.
     */
    public function markdown(): string
    {
        $lines = ['| Plan | Module | Result | Expected |', '|---|---|---|---|'];
        foreach ($this->results as $row) {
            $lines[] = \sprintf('| %s | `%s` | %s %s | %s |', $row['plan'], $row['module'], $row['ok'] ? '✅' : '❌', $row['result'], $row['expected']);
        }

        return implode("\n", $lines) . "\n";
    }

    private function line(string $text): void
    {
        fwrite(\STDOUT, $text . "\n");
    }
}
