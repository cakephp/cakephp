#!/usr/bin/php -q
<?php
declare(strict_types=1);

/*
 * Validate split packages through PHPStan.
 */

$root = dirname(__DIR__);
$packages = [];
$names = [];
$manifests = [];
$versions = [];
foreach (glob($root . '/src/*/composer.json') ?: [] as $file) {
    $path = dirname($file) . '/';
    $contents = file_get_contents($file);
    if ($contents === false) {
        throw new RuntimeException(sprintf('Cannot read package manifest `%s`.', $file));
    }

    /** @var array{name: string, extra?: array{'branch-alias'?: array<string, string>}} $manifest */
    $manifest = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
    $packages[$path] = basename(dirname($file));
    $names[$path] = $manifest['name'];
    $manifests[$path] = $contents;
    $aliases = $manifest['extra']['branch-alias'] ?? [];
    if ($aliases !== []) {
        $versions[$manifest['name']] = array_values($aliases)[0];
    }
}
ksort($packages);

$phpstan = $root . '/tools/phpstan';
if (!is_file($phpstan)) {
    throw new RuntimeException('PHPStan is missing, run `composer tools-setup` first.');
}

// Usage: validate-split-packages-phpstan.php [--generate-baseline] [Package ...]
$arguments = array_slice($argv, 1);
$generateBaseline = in_array('--generate-baseline', $arguments, true);
$only = array_values(array_diff($arguments, ['--generate-baseline']));

// Resolve sibling packages from this checkout, including APIs not yet published.
$repository = json_encode([
    'type' => 'path',
    'url' => '../*',
    'options' => ['versions' => $versions, 'symlink' => false],
], JSON_THROW_ON_ERROR);
// Install without require-dev: a suggested package listed there would hide unguarded uses of it.
$composerCommand = 'composer config repositories.monorepo ' . escapeshellarg($repository)
    . ' && composer config minimum-stability dev'
    . ' && composer config prefer-stable false'
    . ' && composer update --no-dev --no-interaction --no-progress --quiet';

$issues = [];
$code = 0;
foreach ($packages as $path => $package) {
    if ($only && !in_array($package, $only, true)) {
        continue;
    }
    if (!file_exists($path . 'phpstan.neon.dist')) {
        $code = 1;
        $issues[] = $package . ': missing phpstan.neon.dist';

        continue;
    }

    $command = 'cd ' . escapeshellarg($path);
    // A path repository cannot satisfy a dependency on the root package itself (core <-> utility).
    if (isset($versions[$names[$path]])) {
        $command .= ' && export COMPOSER_ROOT_VERSION=' . escapeshellarg($versions[$names[$path]]);
    }
    $command .= ' && ' . $composerCommand . ' && ' . escapeshellarg($phpstan) . ' analyze --no-progress --memory-limit=1G';
    if ($generateBaseline) {
        $command .= ' --allow-empty-baseline --generate-baseline phpstan-baseline.neon';
    }

    $output = [];
    $exitCode = null;
    try {
        exec($command, $output, $exitCode);
        if ($exitCode !== 0) {
            $code = $exitCode;
            $issues[] = $package . ': ' . PHP_EOL . implode(PHP_EOL, $output);
        }
    } finally {
        file_put_contents($path . 'composer.json', $manifests[$path]);
        exec('cd ' . escapeshellarg($path) . ' && rm -f composer.lock && rm -rf vendor');
    }
}

echo implode(PHP_EOL . PHP_EOL, $issues);

exit($code);
