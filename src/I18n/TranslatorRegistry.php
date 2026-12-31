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
namespace Cake\I18n;

use Cake\Cache\CacheEngineInterface;
use Closure;
use InvalidArgumentException;
use Psr\SimpleCache\CacheInterface;

/**
 * Constructs and stores instances of translators that can be
 * retrieved by name and locale.
 */
class TranslatorRegistry
{
    /**
     * Fallback loader name.
     */
    public const string FALLBACK_LOADER = '_fallback';

    /**
     * Bucket key used for in-memory lookups when no cache key prefix is set.
     *
     * @var string
     */
    protected const DEFAULT_BUCKET = '_default_';

    /**
     * Pattern of characters allowed in a cache key prefix.
     *
     * Restricted to the subset that every built-in CakePHP cache engine
     * accepts and that never collides with PSR-16 reserved characters.
     *
     * @var string
     */
    protected const PREFIX_PATTERN = '/^[A-Za-z0-9._-]+\z/';

    /**
     * A registry to retain translator objects, keyed by prefix bucket, name and locale.
     *
     * @var array<string, array<string, array<string, \Cake\I18n\Translator>>>
     */
    protected array $registry = [];

    /**
     * Cache key prefix segment used to isolate translations, e.g. per tenant.
     *
     * A string is applied as-is. A Closure is invoked on every get() call and
     * must return a string. An empty result disables prefixing and restores
     * the legacy cache key format.
     */
    protected Closure|string $cacheKeyPrefix = '';

    /**
     * The current locale code.
     */
    protected string $locale;

    /**
     * A list of loader functions indexed by domain name. Loaders are
     * callables that are invoked as a default for building translation
     * packages where none can be found for the combination of translator
     * name and locale.
     *
     * @var array<callable>
     */
    protected array $loaders = [];

    /**
     * The name of the default formatter to use for newly created
     * translators from the fallback loader
     */
    protected string $defaultFormatter = 'default';

    /**
     * Use fallback-domain for translation loaders.
     */
    protected bool $useFallback = true;

    /**
     * A CacheEngine object that is used to remember translator across
     * requests.
     */
    protected (CacheInterface&CacheEngineInterface)|null $cacher = null;

    /**
     * @param \Cake\I18n\PackageLocator $packages The package locator.
     * @param \Cake\I18n\FormatterLocator $formatters The formatter locator.
     * @param string $locale The default locale code to use.
     */
    public function __construct(
        protected PackageLocator $packages,
        protected FormatterLocator $formatters,
        string $locale,
    ) {
        $this->setLocale($locale);

        $this->registerLoader(static::FALLBACK_LOADER, function ($name, $locale): Package {
            $loader = new ChainMessagesLoader([
                new MessagesFileLoader($name, $locale, 'mo'),
                new MessagesFileLoader($name, $locale, 'po'),
            ]);

            $formatter = $name === 'cake' ? 'default' : $this->defaultFormatter;
            $package = $loader();
            $package->setFormatter($formatter);

            return $package;
        });
    }

    /**
     * Capture the loaders, packages and settings and return a callback that restores them.
     *
     * @return \Closure(): void
     */
    public function requestResetter(): Closure
    {
        $registry = $this->registry;
        $packages = clone $this->packages;
        $formatters = clone $this->formatters;
        $loaders = $this->loaders;
        $locale = $this->locale;
        $defaultFormatter = $this->defaultFormatter;
        $useFallback = $this->useFallback;
        $cacheKeyPrefix = $this->cacheKeyPrefix;
        $cacher = $this->cacher;

        return function () use (
            $registry,
            $packages,
            $formatters,
            $loaders,
            $locale,
            $defaultFormatter,
            $useFallback,
            $cacheKeyPrefix,
            $cacher,
        ): void {
            $this->registry = $registry;
            $this->packages = $packages;
            $this->formatters = $formatters;
            $this->loaders = $loaders;
            $this->locale = $locale;
            $this->defaultFormatter = $defaultFormatter;
            $this->useFallback = $useFallback;
            $this->cacheKeyPrefix = $cacheKeyPrefix;
            $this->cacher = $cacher;
        };
    }

    /**
     * Sets the default locale code.
     *
     * @param string $locale The new locale code.
     */
    public function setLocale(string $locale): void
    {
        $this->locale = $locale;
    }

    /**
     * Returns the default locale code.
     */
    public function getLocale(): string
    {
        return $this->locale;
    }

    /**
     * Returns the translator packages
     */
    public function getPackages(): PackageLocator
    {
        return $this->packages;
    }

    /**
     * An object of type FormatterLocator
     */
    public function getFormatters(): FormatterLocator
    {
        return $this->formatters;
    }

    /**
     * Sets the CacheEngine instance used to remember translators across
     * requests.
     *
     * @param \Psr\SimpleCache\CacheInterface&\Cake\Cache\CacheEngineInterface $cacher The cacher instance.
     */
    public function setCacher(CacheInterface&CacheEngineInterface $cacher): void
    {
        $this->cacher = $cacher;
    }

    /**
     * Sets a prefix segment added to translator cache keys and in-memory
     * lookup buckets.
     *
     * Intended for isolating translations in multi-tenant applications where
     * dynamic loaders may produce different messages for the same domain and
     * locale per tenant.
     *
     * Accepts either a string (static prefix) or a Closure that returns a
     * string. Closures are resolved on every {@see get()} call so the current
     * tenant identifier can be pulled from user-land without pushing state
     * into this class. An empty result disables prefixing and keeps the
     * legacy cache key format `translations.{domain}.{locale}`.
     *
     * The Closure receives the requested package name and resolved locale
     * (`function (string $name, string $locale): string`), so callers may
     * vary the prefix per package (e.g. skip prefixing for shared packages)
     * or per locale. Each distinct resolved prefix produces its own
     * in-memory bucket, so closures that vary by `$name`/`$locale` will
     * fragment the registry accordingly.
     *
     * Prefix values must match `[A-Za-z0-9._-]+` to stay safe across every
     * built-in cache engine.
     *
     * Unrelated to the gettext message context used by {@see __x()}.
     *
     * @param \Closure|string $prefix Static prefix or a Closure returning one.
     * @throws \InvalidArgumentException If a non-empty string prefix contains invalid characters.
     */
    public function setCacheKeyPrefix(Closure|string $prefix): void
    {
        if (is_string($prefix) && $prefix !== '') {
            $this->assertValidPrefix($prefix);
        }

        $this->cacheKeyPrefix = $prefix;
    }

    /**
     * Drops all in-memory translator instances.
     *
     * Does not touch the persistent cache or any configured prefix/cacher.
     * Intended for long-running workers that switch tenants between jobs
     * and want to bound memory growth.
     */
    public function clear(): void
    {
        $this->registry = [];
    }

    /**
     * Resolves the current cache key prefix value.
     *
     * @param string $name The translator package name being resolved.
     * @param string $locale The locale being resolved.
     * @return string The resolved prefix or an empty string when none is set.
     * @throws \InvalidArgumentException If a Closure prefix returns an invalid value.
     */
    protected function resolveCacheKeyPrefix(string $name, string $locale): string
    {
        if ($this->cacheKeyPrefix instanceof Closure) {
            $value = ($this->cacheKeyPrefix)($name, $locale);
            if ($value === '') {
                return '';
            }
            $this->assertValidPrefix($value);

            return $value;
        }

        return $this->cacheKeyPrefix;
    }

    /**
     * Validates a prefix string.
     *
     * @param string $prefix The value to check.
     * @throws \InvalidArgumentException When the value does not match the allowed pattern.
     */
    protected function assertValidPrefix(string $prefix): void
    {
        if (!preg_match(static::PREFIX_PATTERN, $prefix)) {
            throw new InvalidArgumentException(sprintf(
                'Translator cache key prefix `%s` contains invalid characters. Allowed: A-Z, a-z, 0-9, `.`, `_`, `-`.',
                $prefix,
            ));
        }
    }

    /**
     * Gets a translator from the registry by package for a locale.
     *
     * @param string $name The translator package to retrieve.
     * @param string|null $locale The locale to use; if empty, uses the default
     * locale.
     * @return \Cake\I18n\Translator|null A translator object.
     * @throws \Cake\I18n\Exception\I18nException If no translator with that name could be found
     * for the given locale.
     */
    public function get(string $name, ?string $locale = null): ?Translator
    {
        $locale ??= $this->getLocale();

        $prefix = $this->resolveCacheKeyPrefix($name, $locale);
        $bucket = $prefix === '' ? static::DEFAULT_BUCKET : $prefix;

        if (isset($this->registry[$bucket][$name][$locale])) {
            return $this->registry[$bucket][$name][$locale];
        }

        if ($this->cacher === null) {
            return $this->registry[$bucket][$name][$locale] = $this->getTranslator($name, $locale);
        }

        // Cache keys cannot contain / if they go to file engine.
        $keyName = str_replace('/', '.', $name);
        $key = $prefix === ''
            ? "translations.{$keyName}.{$locale}"
            : "translations.{$prefix}.{$keyName}.{$locale}";
        /** @var \Cake\I18n\Translator|null $translator */
        $translator = $this->cacher->get($key);

        if (!$translator) {
            $translator = $this->getTranslator($name, $locale);
            $this->cacher->set($key, $translator);
        }

        return $this->registry[$bucket][$name][$locale] = $translator;
    }

    /**
     * Gets a translator from the registry by package for a locale.
     *
     * @param string $name The translator package to retrieve.
     * @param string $locale The locale to use; if empty, uses the default
     * locale.
     * @return \Cake\I18n\Translator A translator object.
     */
    protected function getTranslator(string $name, string $locale): Translator
    {
        if ($this->packages->has($name, $locale)) {
            return $this->createInstance($name, $locale);
        }

        if (isset($this->loaders[$name])) {
            $package = $this->loaders[$name]($name, $locale);
        } else {
            $package = $this->loaders[static::FALLBACK_LOADER]($name, $locale);
        }

        assert($package instanceof Package, 'Loader must return a Cake\I18n\Package instance.');

        $package = $this->setFallbackPackage($name, $package);
        $this->packages->set($name, $locale, $package);

        return $this->createInstance($name, $locale);
    }

    /**
     * Create translator instance.
     *
     * @param string $name The translator package to retrieve.
     * @param string $locale The locale to use; if empty, uses the default locale.
     * @return \Cake\I18n\Translator A translator object.
     */
    protected function createInstance(string $name, string $locale): Translator
    {
        $package = $this->packages->get($name, $locale);
        $fallback = $package->getFallback();
        if ($fallback !== null) {
            $fallback = $this->get($fallback, $locale);
        }
        $formatter = $this->formatters->get($package->getFormatter());

        return new Translator($locale, $package, $formatter, $fallback);
    }

    /**
     * Registers a loader function for a package name that will be used as a fallback
     * in case no package with that name can be found.
     *
     * Loader callbacks will get as first argument the package name and the locale as
     * the second argument.
     *
     * @param string $name The name of the translator package to register a loader for
     * @param callable $loader A callable object that should return a Package
     */
    public function registerLoader(string $name, callable $loader): void
    {
        $this->loaders[$name] = $loader;
    }

    /**
     * Sets the name of the default messages formatter to use for future
     * translator instances.
     *
     * If called with no arguments, it will return the currently configured value.
     *
     * @param string|null $name The name of the formatter to use.
     * @return string The name of the formatter.
     */
    public function defaultFormatter(?string $name = null): string
    {
        if ($name === null) {
            return $this->defaultFormatter;
        }

        return $this->defaultFormatter = $name;
    }

    /**
     * Set if the default domain fallback is used.
     *
     * @param bool $enable flag to enable or disable fallback
     */
    public function useFallback(bool $enable = true): void
    {
        $this->useFallback = $enable;
    }

    /**
     * Set fallback domain for package.
     *
     * @param string $name The name of the package.
     * @param \Cake\I18n\Package $package Package instance
     */
    public function setFallbackPackage(string $name, Package $package): Package
    {
        if ($package->getFallback()) {
            return $package;
        }

        $fallbackDomain = null;
        if ($this->useFallback && $name !== 'default') {
            $fallbackDomain = 'default';
        }

        $package->setFallback($fallbackDomain);

        return $package;
    }

    /**
     * Set domain fallback for loader.
     *
     * @param string $name The name of the loader domain
     * @param callable $loader invokable loader
     * @return callable loader
     */
    public function setLoaderFallback(string $name, callable $loader): callable
    {
        $fallbackDomain = 'default';
        if (!$this->useFallback || $name === $fallbackDomain) {
            return $loader;
        }

        return function () use ($loader, $fallbackDomain) {
            /** @var \Cake\I18n\Package|false $package */
            $package = $loader();
            if (!$package) {
                $package = new Package();
            }
            if (!$package->getFallback()) {
                $package->setFallback($fallbackDomain);
            }

            return $package;
        };
    }
}
