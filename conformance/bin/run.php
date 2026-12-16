<?php

declare(strict_types=1);

/*
 * Runs the relying party test plans of the OpenID Foundation conformance suite against sritterkh/openid-connect.
 *
 *   php bin/run.php [--module=<test module> ...] [--summary=<markdown file>] [plan ...]
 *
 * Without plan names, all plans of Plans::all() run. Exit code 1 if any result deviates from the expectations.
 */

use Sritterkh\Conformance\Browser;
use Sritterkh\Conformance\Plans;
use Sritterkh\Conformance\RelyingParties;
use Sritterkh\Conformance\Runner;
use Sritterkh\Conformance\Scenarios;
use Sritterkh\Conformance\Suite;

require __DIR__ . '/../vendor/autoload.php';

$options = getopt('', ['module:', 'summary:', 'suite:'], $rest);
$names = array_slice($argv, $rest);
$plans = Plans::all();
foreach ($names as $name) {
    if (!isset($plans[$name])) {
        fwrite(STDERR, sprintf("Unknown plan \"%s\". Available: %s\n", $name, implode(', ', array_keys($plans))));
        exit(2);
    }
}

$http = RelyingParties::http();
$suite = new Suite($http, is_string($options['suite'] ?? null) ? $options['suite'] : 'https://localhost.emobix.co.uk:8443');
$stateDirectory = __DIR__ . '/../var';
is_dir($stateDirectory) || mkdir($stateDirectory, 0o777, true);

$runner = new Runner($suite, new Scenarios(new Browser($http, RelyingParties::ORIGIN)), $stateDirectory . '/current.json', date('YmdHis'));
$modules = array_values(array_filter((array) ($options['module'] ?? []), 'is_string'));
foreach ($names === [] ? array_keys($plans) : $names as $name) {
    $runner->runPlan($name, $plans[$name], $modules);
}

if (is_string($options['summary'] ?? null)) {
    file_put_contents($options['summary'], "## OpenID Connect conformance (relying party)\n\n" . $runner->markdown(), FILE_APPEND);
}

exit($runner->failed() ? 1 : 0);
