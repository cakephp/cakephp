<?php
declare(strict_types=1);

/**
 * Loads phpstan/phpstan-phpunit when it is installed.
 *
 * The extension is not a dev dependency of CakePHP; CI installs it with
 * `composer require --dev --no-update phpstan/phpstan-phpunit`. Run the same
 * locally (without committing the composer.json change) to match CI results.
 */
$dir = dirname(__DIR__) . '/vendor/phpstan/phpstan-phpunit';
if (!is_dir($dir)) {
    return [];
}

return [
    'includes' => [
        $dir . '/extension.neon',
        $dir . '/rules.neon',
    ],
];
