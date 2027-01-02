<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         3.0.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Core;

use BadMethodCallException;
use Closure;
use InvalidArgumentException;
use LogicException;

/**
 * A trait that provides a set of static methods to manage configuration
 * for classes that provide an adapter facade or need to have sets of
 * configuration data registered and manipulated.
 */
trait StaticConfigTrait
{
    /**
     * Configuration sets.
     *
     * @var array<string|int, array<string, mixed>>
     */
    protected static array $config = [];

    /**
     * Map of short class name to fully qualified class name for DSN parsing.
     *
     * @var array<string, class-string>|null
     */
    protected static ?array $dsnClassMap = null;

    /**
     * This method can be used to define configuration adapters for an application.
     *
     * To change an adapter's configuration at runtime, first drop the adapter and then
     * reconfigure it.
     *
     * Adapters will not be constructed until the first operation is done.
     *
     * ### Usage
     *
     * Assuming that the class' name is `Cache` the following scenarios
     * are supported:
     *
     * Setting a cache engine up.
     *
     * ```
     * Cache::setConfig('default', $settings);
     * ```
     *
     * Injecting a constructed adapter in:
     *
     * ```
     * Cache::setConfig('default', $instance);
     * ```
     *
     * Configure multiple adapters at once:
     *
     * ```
     * Cache::setConfig($arrayOfConfig);
     * ```
     *
     * @param array<string, mixed>|string $key The name of the configuration, or an array of multiple configs.
     * @param mixed $config Configuration value. Generally an array of name => configuration data for adapter.
     * @throws \BadMethodCallException When trying to modify an existing config.
     * @throws \LogicException When trying to store an invalid structured config array.
     */
    public static function setConfig(array|string $key, mixed $config = null): void
    {
        if ($config === null) {
            if (!is_array($key)) {
                throw new LogicException('If config is null, key must be an array.');
            }
            foreach ($key as $name => $settings) {
                static::setConfig((string)$name, $settings);
            }

            return;
        }
        if (!is_string($key)) {
            throw new LogicException('If config is not null, key must be a string.');
        }

        if (isset(static::$config[$key])) {
            throw new BadMethodCallException(sprintf('Cannot reconfigure existing key `%s`.', $key));
        }

        if (is_object($config)) {
            $config = ['className' => $config];
        }

        if (is_array($config) && isset($config['url'])) {
            $parsed = static::parseDsn($config['url']);
            unset($config['url']);
            $config = $parsed + $config;
        }

        if (isset($config['engine']) && empty($config['className'])) {
            $config['className'] = $config['engine'];
            unset($config['engine']);
        }

        static::$config[$key] = $config;
    }

    /**
     * Reads existing configuration.
     *
     * @param string $key The name of the configuration.
     * @return mixed|null Configuration data at the named key or null if the key does not exist.
     */
    public static function getConfig(string $key): mixed
    {
        return static::$config[$key] ?? null;
    }

    /**
     * Reads existing configuration for a specific key.
     *
     * The config value for this key must exist, it can never be null.
     *
     * @param string $key The name of the configuration.
     * @return mixed Configuration data at the named key.
     * @throws \InvalidArgumentException If value does not exist.
     */
    public static function getConfigOrFail(string $key): mixed
    {
        if (!isset(static::$config[$key])) {
            throw new InvalidArgumentException(sprintf('Expected configuration `%s` not found.', $key));
        }

        return static::$config[$key];
    }

    /**
     * Drops a constructed adapter.
     *
     * If you wish to modify an existing configuration, you should drop it,
     * change configuration and then re-add it.
     *
     * If the implementing class defines a `$registry` property, the named configuration
     * will also be unloaded from the registry.
     *
     * @param string $config An existing configuration you wish to remove.
     * @return bool Success of the removal, returns false when the config does not exist.
     */
    public static function drop(string $config): bool
    {
        if (!isset(static::$config[$config])) {
            return false;
        }
        /** @phpstan-ignore staticProperty.notFound */
        if (isset(static::$registry)) {
            /** @phpstan-ignore staticProperty.notFound */
            static::$registry->unload($config);
        }
        unset(static::$config[$config]);

        return true;
    }

    /**
     * Capture the current configuration and return a callback that restores it.
     *
     * Adapters built from unchanged configuration stay loaded so their connections can be reused.
     * Adapters that were added or reconfigured in the meantime are unloaded.
     *
     * @return \Closure(): void
     * @psalm-suppress UndefinedPropertyAssignment Only classes with a registry assign it.
     */
    public static function requestResetter(): Closure
    {
        $config = static::$config;
        $dsnClassMap = static::$dsnClassMap;
        if (method_exists(static::class, 'setRegistry')) {
            // Create the default registry now, otherwise an injected one could not be told apart from it.
            /** @phpstan-ignore staticMethod.notFound */
            static::getRegistry();
        }
        /** @phpstan-ignore staticProperty.notFound */
        $registry = static::$registry ?? null;
        $loaded = $registry === null ? [] : iterator_to_array($registry);

        return static function () use ($config, $dsnClassMap, $registry, $loaded): void {
            $current = static::$config;
            static::$config = $config;
            static::$dsnClassMap = $dsnClassMap;
            if ($registry !== null) {
                /** @phpstan-ignore staticProperty.notFound */
                static::$registry = $registry;
            }
            /** @phpstan-ignore staticProperty.notFound */
            if (!isset(static::$registry)) {
                return;
            }

            /** @phpstan-ignore staticProperty.notFound */
            foreach (static::$registry as $name => $instance) {
                $unchanged = isset($config[$name]) && $config[$name] === ($current[$name] ?? null);
                if (($loaded[$name] ?? null) !== $instance && (isset($loaded[$name]) || !$unchanged)) {
                    /** @phpstan-ignore staticProperty.notFound */
                    static::$registry->unload((string)$name);
                }
            }
            foreach ($loaded as $name => $instance) {
                /** @phpstan-ignore staticProperty.notFound */
                if (!static::$registry->has((string)$name)) {
                    /** @phpstan-ignore staticProperty.notFound */
                    static::$registry->set((string)$name, $instance);
                }
            }
        };
    }

    /**
     * Returns an array containing the named configurations
     *
     * @return array<string> Array of configurations.
     */
    public static function configured(): array
    {
        $configurations = array_keys(static::$config);

        return array_map(fn(int|string $key): string => (string)$key, $configurations);
    }

    /**
     * Parses a DSN into a valid connection configuration
     *
     * This method allows setting a DSN using formatting similar to that used by PEAR::DB.
     * The following is an example of its usage:
     *
     * ```
     * $dsn = 'mysql://user:pass@localhost/database?';
     * $config = ConnectionManager::parseDsn($dsn);
     *
     * $dsn = 'Cake\Log\Engine\FileLog://?types=notice,info,debug&file=debug&path=LOGS';
     * $config = Log::parseDsn($dsn);
     *
     * $dsn = 'smtp://user:secret@localhost:25?timeout=30&client=null&tls=null';
     * $config = Email::parseDsn($dsn);
     *
     * $dsn = 'file:///?className=\My\Cache\Engine\FileEngine';
     * $config = Cache::parseDsn($dsn);
     *
     * $dsn = 'File://?prefix=myapp_cake_translations_&serialize=true&duration=+2 minutes&path=/tmp/persistent/';
     * $config = Cache::parseDsn($dsn);
     * ```
     *
     * For all classes, the value of `scheme` is set as the value of both the `className`
     * unless they have been otherwise specified.
     *
     * Note that querystring arguments are also parsed and set as values in the returned configuration.
     *
     * @param string $dsn The DSN string to convert to a configuration array
     * @return array<int|string, array|bool|string|null> The configuration array to be stored after parsing the DSN
     * @throws \InvalidArgumentException If not passed a string, or passed an invalid string
     */
    public static function parseDsn(string $dsn): array
    {
        if (!$dsn) {
            return [];
        }

        $pattern = <<<'REGEXP'
{
    ^
    (?P<_scheme>
        (?P<scheme>[\w\\\\]+)://
    )
    (?P<_username>
        (?P<username>.*?)
        (?P<_password>
            :(?P<password>.*?)
        )?
        @
    )?
    (?P<_host>
        (?P<host>\[[^]]+]|[^?#/:@]+)
        (?P<_port>
            :(?P<port>\d+)
        )?
    )?
    (?P<_path>
        (?P<path>/[^?#]*)
    )?
    (?P<_query>
        \?(?P<query>[^#]*)
    )?
    (?P<_fragment>
        \#(?P<fragment>.*)
    )?
    $
}x
REGEXP;

        preg_match($pattern, $dsn, $parsed);

        if (!$parsed) {
            throw new InvalidArgumentException(sprintf('The DSN string `%s` could not be parsed.', $dsn));
        }

        $exists = [];
        /**
         * @var string|int $k
         */
        foreach ($parsed as $k => $v) {
            if (is_int($k)) {
                unset($parsed[$k]);
            } elseif (str_starts_with($k, '_')) {
                $exists[substr($k, 1)] = ($v !== '');
                unset($parsed[$k]);
            } elseif ($v === '' && !$exists[$k]) {
                unset($parsed[$k]);
            }
        }

        $query = '';

        if (isset($parsed['query'])) {
            $query = $parsed['query'];
            unset($parsed['query']);
        }

        foreach ($parsed as $key => $value) {
            $parsed[$key] = rawurldecode($value);
        }

        parse_str($query, $queryArgs);

        /**
         * @var string $key
         */
        foreach ($queryArgs as $key => $value) {
            if ($value === 'true') {
                $queryArgs[$key] = true;
            } elseif ($value === 'false') {
                $queryArgs[$key] = false;
            } elseif ($value === 'null') {
                $queryArgs[$key] = null;
            }
        }

        $parsed = $queryArgs + $parsed;

        if (empty($parsed['className'])) {
            $classMap = static::getDsnClassMap();

            /** @var string $scheme */
            $scheme = $parsed['scheme'];
            $parsed['className'] = $scheme;
            if (isset($classMap[$scheme])) {
                $parsed['className'] = $classMap[$scheme];
            }
        }

        return $parsed;
    }

    /**
     * Updates the DSN class map for this class.
     *
     * @param array<string, class-string> $map Additions/edits to the class map to apply.
     */
    public static function setDsnClassMap(array $map): void
    {
        static::$dsnClassMap = $map + static::getDsnClassMap();
    }

    /**
     * Returns the DSN class map for this class.
     *
     * @return array<string, class-string>
     */
    public static function getDsnClassMap(): array
    {
        return static::$dsnClassMap ??= static::initDsnClassMap();
    }

    /**
     * Returns the default DSN class map.
     *
     * Override this method in implementing classes to provide a class-specific map.
     *
     * @return array<string, class-string>
     */
    protected static function initDsnClassMap(): array
    {
        return [];
    }
}
