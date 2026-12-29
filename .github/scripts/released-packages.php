<?php

/**
 * Which packages a release tag releases: those that changed since the previous release tag, and those that require
 * (directly or through other packages, "require" only) a package that changed. Changes of documentation, tests and
 * development tooling do not count, nor changes of composer.json that only concern development (require-dev,
 * scripts, config, branch alias) or the version constraints of other packages of the monorepository.
 *
 *     php .github/scripts/released-packages.php <tag>            # JSON list of package directories
 *     php .github/scripts/released-packages.php <tag> <package>  # "true" or "false"
 *
 * Without a previous release tag, every package is released.
 */

declare(strict_types=1);

const IGNORED = [
    '~\.(md|rst)$~',
    '~^(Documentation|docs|tests|Tests|Build/phpunit)/~',
    '~^(phpunit\.xml\.dist|phpstan\.neon\.dist|\.php-cs-fixer\.dist\.php|infection\.json5\.dist)$~',
];

[$tag, $only] = [$argv[1] ?? '', $argv[2] ?? null];
if ($tag === '') {
    fwrite(STDERR, "Usage: released-packages.php <tag> [<package>]\n");
    exit(2);
}
$root = dirname(__DIR__, 2);

$git = static function (string ...$arguments) use ($root): ?string {
    $command = 'git -C ' . escapeshellarg($root) . ' ' . implode(' ', array_map(escapeshellarg(...), $arguments)) . ' 2>/dev/null';
    exec($command, $output, $status);

    return $status === 0 ? implode("\n", $output) : null;
};

// package name => directory, and the packages of the monorepository each one requires
$directories = [];
$requires = [];
foreach (glob($root . '/packages/*/composer.json') ?: [] as $manifest) {
    $composer = json_decode((string) file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
    $directories[$composer['name']] = basename(dirname($manifest));
    $requires[$composer['name']] = array_keys($composer['require'] ?? []);
}
foreach ($requires as $name => $dependencies) {
    $requires[$name] = array_values(array_filter($dependencies, static fn(string $dependency): bool => isset($directories[$dependency])));
}

/**
 * The parts of a composer.json that matter to installations of the released package.
 *
 * @param array<string, string> $directories
 */
$manifest = static function (string $json, array $directories): array {
    $composer = json_decode($json, true) ?? [];
    unset($composer['require-dev'], $composer['autoload-dev'], $composer['scripts'], $composer['scripts-descriptions'], $composer['config'], $composer['extra']['branch-alias'], $composer['minimum-stability'], $composer['prefer-stable']);
    foreach (array_keys($composer['require'] ?? []) as $dependency) {
        if (isset($directories[$dependency])) {
            $composer['require'][$dependency] = '*';
        }
    }
    if (($composer['extra'] ?? null) === []) {
        unset($composer['extra']);
    }
    ksort($composer);

    return $composer;
};

$previous = $git('describe', '--tags', '--abbrev=0', '--match', 'v[0-9]*', $tag . '^');
$released = [];
foreach ($directories as $name => $directory) {
    if ($previous === null) {
        $released[$name] = true;
        continue;
    }
    $files = $git('diff', '--name-only', $previous, $tag, '--', 'packages/' . $directory);
    foreach (array_filter(explode("\n", (string) $files)) as $file) {
        $relative = substr($file, strlen('packages/' . $directory . '/'));
        $ignored = array_filter(IGNORED, static fn(string $pattern): bool => preg_match($pattern, $relative) === 1);
        if ($relative === 'composer.json') {
            $before = $git('show', $previous . ':' . $file);
            $after = $git('show', $tag . ':' . $file);
            $ignored = $before !== null && $after !== null && $manifest($before, $directories) === $manifest($after, $directories);
        }
        if ($ignored === [] || $ignored === false) {
            $released[$name] = true;
            break;
        }
    }
}
// dependents of released packages are released too
do {
    $added = false;
    foreach ($requires as $name => $dependencies) {
        if (!isset($released[$name]) && array_intersect($dependencies, array_keys($released)) !== []) {
            $released[$name] = true;
            $added = true;
        }
    }
} while ($added);

$list = array_values(array_map(static fn(string $name): string => $directories[$name], array_keys($released)));
sort($list);
fwrite(STDERR, sprintf("Changes since %s: %s\n", $previous ?? 'the beginning', $list === [] ? 'none' : implode(', ', $list)));
echo $only === null ? json_encode($list) : (in_array($only, $list, true) ? 'true' : 'false'), "\n";
