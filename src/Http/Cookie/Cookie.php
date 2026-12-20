<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         3.5.0
 * @license       https://www.opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Http\Cookie;

use Cake\Http\Cookie\Enum\SameSite;
use Cake\Utility\Hash;
use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;
use NoDiscard;
use ValueError;

/**
 * Cookie object to build a cookie and turn it into a header value
 *
 * An HTTP cookie (also called web cookie, Internet cookie, browser cookie or
 * simply cookie) is a small piece of data sent from a website and stored on
 * the user's computer by the user's web browser while the user is browsing.
 *
 * Cookies were designed to be a reliable mechanism for websites to remember
 * stateful information (such as items added in the shopping cart in an online
 * store) or to record the user's browsing activity (including clicking
 * particular buttons, logging in, or recording which pages were visited in
 * the past). They can also be used to remember arbitrary pieces of information
 * that the user previously entered into form fields such as names, and preferences.
 *
 * Cookie objects are immutable, and you must re-assign variables when modifying
 * cookie objects:
 *
 * ```
 * $cookie = $cookie->withValue('0');
 * ```
 *
 * @link https://tools.ietf.org/html/draft-ietf-httpbis-rfc6265bis-03
 * @link https://en.wikipedia.org/wiki/HTTP_cookie
 * @see \Cake\Http\Cookie\CookieCollection for working with collections of cookies.
 * @see \Cake\Http\Response::getCookieCollection() for working with response cookies.
 * @phpstan-consistent-constructor
 */
class Cookie implements CookieInterface
{
    /**
     * Cookie name
     */
    protected string $name = '';

    /**
     * Raw Cookie value.
     */
    protected array|string $value = '';

    /**
     * Whether a JSON value has been expanded into an array.
     */
    protected bool $isExpanded = false;

    /**
     * Expiration time
     */
    protected ?DateTimeInterface $expiresAt = null;

    /**
     * Path
     */
    protected string $path = '/';

    /**
     * Domain
     */
    protected string $domain = '';

    /**
     * Secure
     */
    protected bool $secure = false;

    /**
     * HTTP only
     */
    protected bool $httpOnly = false;

    /**
     * Samesite
     */
    protected ?SameSite $sameSite = null;

    /**
     * Default attributes for a cookie.
     *
     * @var array<string, mixed>
     * @see \Cake\Http\Cookie\Cookie::setDefaults()
     */
    protected static array $defaults = [
        'expires' => null,
        'path' => '/',
        'domain' => '',
        'secure' => false,
        'httponly' => false,
        'samesite' => null,
    ];

    /**
     * The constructors args are similar to the native PHP `setcookie()` method.
     * The only difference is the 3rd argument which excepts null or an
     * DateTime or DateTimeImmutable object instead an integer.
     *
     * @link https://php.net/manual/en/function.setcookie.php
     * @param string $name Cookie name
     * @param array|string|float|int|bool $value Value of the cookie
     * @param \DateTimeInterface|null $expiresAt Expiration time and date
     * @param string|null $path Path
     * @param string|null $domain Domain
     * @param bool|null $secure Is secure
     * @param bool|null $httpOnly HTTP Only
     * @param \Cake\Http\Cookie\Enum\SameSite|string|null $sameSite Samesite
     */
    public function __construct(
        string $name,
        array|string|float|int|bool $value = '',
        ?DateTimeInterface $expiresAt = null,
        ?string $path = null,
        ?string $domain = null,
        ?bool $secure = null,
        ?bool $httpOnly = null,
        SameSite|string|null $sameSite = null,
    ) {
        $this->validateName($name);
        $this->name = $name;

        $this->setValue($value);

        $this->domain = $domain ?? static::$defaults['domain'];
        $this->httpOnly = $httpOnly ?? static::$defaults['httponly'];
        $this->path = $path ?? static::$defaults['path'];
        $this->secure = $secure ?? static::$defaults['secure'];
        $this->sameSite = static::resolveSameSite($sameSite ?? static::$defaults['samesite']);

        if ($expiresAt) {
            if ($expiresAt instanceof DateTime) {
                $expiresAt = clone $expiresAt;
            }
            $expiresAt = $expiresAt->setTimezone(new DateTimeZone('GMT'));
        } else {
            $expiresAt = static::$defaults['expires'];
        }
        $this->expiresAt = $expiresAt;
    }

    /**
     * Set default options for the cookies.
     *
     * Valid option keys are:
     *
     * - `expires`: Can be a UNIX timestamp or `strtotime()` compatible string or `DateTimeInterface` instance or `null`.
     * - `path`: A path string. Defaults to `'/'`.
     * - `domain`: Domain name string. Defaults to `''`.
     * - `httponly`: Boolean. Defaults to `false`.
     * - `secure`: Boolean. Defaults to `false`.
     * - `samesite`: Can be one of `CookieInterface::SAMESITE_LAX`, `CookieInterface::SAMESITE_STRICT`,
     *    `CookieInterface::SAMESITE_NONE` or `null`. Defaults to `null`.
     *
     * @param array<string, mixed> $options Default options.
     */
    public static function setDefaults(array $options): void
    {
        if (isset($options['expires'])) {
            $options['expires'] = static::dateTimeInstance($options['expires']);
        }
        if (isset($options['samesite'])) {
            $options['samesite'] = static::resolveSameSite($options['samesite']);
        }

        static::$defaults = $options + static::$defaults;
    }

    /**
     * Factory method to create Cookie instances.
     *
     * @param string $name Cookie name
     * @param array|string|float|int|bool $value Value of the cookie
     * @param array<string, mixed> $options Cookies options.
     * @see \Cake\Http\Cookie\Cookie::setDefaults()
     */
    public static function create(string $name, array|string|float|int|bool $value, array $options = []): static
    {
        $options += static::$defaults;
        $options['expires'] = static::dateTimeInstance($options['expires']);

        return new static(
            $name,
            $value,
            $options['expires'],
            $options['path'],
            $options['domain'],
            $options['secure'],
            $options['httponly'],
            $options['samesite'],
        );
    }

    /**
     * Converts non null expiry value into DateTimeInterface instance.
     *
     * @param \DateTimeInterface|string|int|null $expires Expiry value.
     */
    protected static function dateTimeInstance(DateTimeInterface|string|int|null $expires): ?DateTimeInterface
    {
        if ($expires === null) {
            return null;
        }

        if ($expires instanceof DateTimeInterface) {
            /**
             * @phpstan-ignore-next-line
             */
            return $expires->setTimezone(new DateTimeZone('GMT'));
        }

        if (!is_numeric($expires)) {
            $expires = strtotime($expires) ?: null;
        }

        if ($expires !== null) {
            return new DateTimeImmutable('@' . $expires);
        }

        return null;
    }

    /**
     * Create Cookie instance from "set-cookie" header string.
     *
     * @param string $cookie Cookie header string.
     * @param array<string, mixed> $defaults Default attributes.
     * @see \Cake\Http\Cookie\Cookie::setDefaults()
     */
    public static function createFromHeaderString(string $cookie, array $defaults = []): static
    {
        if (str_contains($cookie, '";"')) {
            $cookie = str_replace('";"', '{__cookie_replace__}', $cookie);
            $parts = str_replace('{__cookie_replace__}', '";"', explode(';', $cookie));
        } else {
            $parts = preg_split('/\;[ \t]*/', $cookie) ?: [];
        }

        $nameValue = explode('=', (string)array_shift($parts), 2);
        $name = array_shift($nameValue);
        $value = array_shift($nameValue) ?? '';

        $data = [
                'name' => urldecode(trim($name)),
                'value' => urldecode(trim($value)),
            ] + $defaults;

        // Attributes with an invalid value are ignored.
        // https://datatracker.ietf.org/doc/html/rfc6265#section-5.2
        foreach ($parts as $part) {
            $attribute = explode('=', $part, 2);
            $key = strtolower(trim($attribute[0]));
            $value = trim($attribute[1] ?? '');

            switch ($key) {
                case 'secure':
                case 'httponly':
                    $data[$key] = true;
                    break;
                case 'path':
                    if (str_starts_with($value, '/')) {
                        $data[$key] = $value;
                    }
                    break;
                case 'domain':
                    if ($value !== '') {
                        $data[$key] = strtolower($value);
                    }
                    break;
                case 'max-age':
                    if (preg_match('/^-?\d+$/', $value)) {
                        $data[$key] = $value;
                    }
                    break;
                case 'expires':
                case 'samesite':
                    $data[$key] = $value;
                    break;
            }
        }

        if (isset($data['max-age'])) {
            $data['expires'] = time() + (int)$data['max-age'];
            unset($data['max-age']);
        }

        // Ignore invalid value when parsing headers
        // https://tools.ietf.org/html/draft-west-first-party-cookies-07#section-4.1
        if (isset($data['samesite'])) {
            try {
                $data['samesite'] = static::resolveSameSite($data['samesite']);
            } catch (ValueError) {
                unset($data['samesite']);
            }
        }

        $name = $data['name'];
        $value = $data['value'];
        unset($data['name'], $data['value']);

        return self::create(
            $name,
            $value,
            $data,
        );
    }

    /**
     * Returns a header value as string
     */
    public function toHeaderValue(): string
    {
        $value = $this->value;
        if ($this->isExpanded) {
            assert(is_array($value), '$value is not an array');

            $value = $this->flatten($value);
        }

        $headerValue = [];
        /** @var string $value */
        $headerValue[] = sprintf('%s=%s', $this->name, rawurlencode($value));

        if ($this->expiresAt) {
            $headerValue[] = sprintf('expires=%s', $this->getFormattedExpires());
        }
        if ($this->path !== '') {
            $headerValue[] = sprintf('path=%s', $this->path);
        }
        if ($this->domain !== '') {
            $headerValue[] = sprintf('domain=%s', $this->domain);
        }
        if ($this->sameSite) {
            $headerValue[] = sprintf('samesite=%s', $this->sameSite->value);
        }
        if ($this->secure) {
            $headerValue[] = 'secure';
        }
        if ($this->httpOnly) {
            $headerValue[] = 'httponly';
        }

        return implode('; ', $headerValue);
    }

    /**
     * @inheritDoc
     */
    #[NoDiscard('HTTP cookies are immutable. You must consume the returned instance.')]
    public function withName(string $name): static
    {
        $this->validateName($name);

        return clone($this, ['name' => $name]);
    }

    /**
     * @inheritDoc
     */
    public function getId(): string
    {
        return "{$this->name};{$this->domain};{$this->path}";
    }

    /**
     * @inheritDoc
     */
    public function getName(): string
    {
        return $this->name;
    }

    /**
     * Validates the cookie name
     *
     * @param string $name Name of the cookie
     * @throws \InvalidArgumentException
     * @link https://tools.ietf.org/html/rfc2616#section-2.2 Rules for naming cookies.
     */
    protected function validateName(string $name): void
    {
        if (preg_match("/[=,;\t\r\n\013\014]/", $name)) {
            throw new InvalidArgumentException(
                sprintf('The cookie name `%s` contains invalid characters.', $name),
            );
        }

        if (!$name) {
            throw new InvalidArgumentException('The cookie name cannot be empty.');
        }
    }

    /**
     * @inheritDoc
     */
    public function getValue(): array|string
    {
        return $this->value;
    }

    /**
     * @inheritDoc
     */
    public function getScalarValue(): string
    {
        if ($this->isExpanded) {
            assert(is_array($this->value), '$value is not an array');

            return $this->flatten($this->value);
        }

        assert(is_string($this->value), '$value is not a string');

        return $this->value;
    }

    /**
     * @inheritDoc
     */
    #[NoDiscard('HTTP cookies are immutable. You must consume the returned instance.')]
    public function withValue(array|string|float|int|bool $value): static
    {
        $new = clone $this;
        $new->setValue($value);

        return $new;
    }

    /**
     * Setter for the value attribute.
     *
     * @param array|string|float|int|bool $value The value to store.
     */
    protected function setValue(array|string|float|int|bool $value): void
    {
        $this->isExpanded = is_array($value);
        $this->value = is_array($value) ? $value : (string)$value;
    }

    /**
     * @inheritDoc
     */
    #[NoDiscard('HTTP cookies are immutable. You must consume the returned instance.')]
    public function withPath(string $path): static
    {
        return clone($this, ['path' => $path]);
    }

    /**
     * @inheritDoc
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * @inheritDoc
     */
    #[NoDiscard('HTTP cookies are immutable. You must consume the returned instance.')]
    public function withDomain(string $domain): static
    {
        return clone($this, ['domain' => $domain]);
    }

    /**
     * @inheritDoc
     */
    public function getDomain(): string
    {
        return $this->domain;
    }

    /**
     * @inheritDoc
     */
    public function isSecure(): bool
    {
        return $this->secure;
    }

    /**
     * @inheritDoc
     */
    #[NoDiscard('HTTP cookies are immutable. You must consume the returned instance.')]
    public function withSecure(bool $secure): static
    {
        return clone($this, ['secure' => $secure]);
    }

    /**
     * @inheritDoc
     */
    #[NoDiscard('HTTP cookies are immutable. You must consume the returned instance.')]
    public function withHttpOnly(bool $httpOnly): static
    {
        return clone($this, ['httpOnly' => $httpOnly]);
    }

    /**
     * @inheritDoc
     */
    public function isHttpOnly(): bool
    {
        return $this->httpOnly;
    }

    /**
     * @inheritDoc
     */
    #[NoDiscard('HTTP cookies are immutable. You must consume the returned instance.')]
    public function withExpiry(DateTimeInterface $dateTime): static
    {
        if ($dateTime instanceof DateTime) {
            $dateTime = clone $dateTime;
        }

        $new = clone $this;
        $new->expiresAt = $dateTime->setTimezone(new DateTimeZone('GMT'));

        return $new;
    }

    /**
     * @inheritDoc
     */
    public function getExpiry(): ?DateTimeInterface
    {
        return $this->expiresAt;
    }

    /**
     * @inheritDoc
     */
    public function getExpiresTimestamp(): ?int
    {
        if (!$this->expiresAt) {
            return null;
        }

        return (int)$this->expiresAt->format('U');
    }

    /**
     * @inheritDoc
     */
    public function getFormattedExpires(): string
    {
        if (!$this->expiresAt) {
            return '';
        }

        return $this->expiresAt->format(static::EXPIRES_FORMAT);
    }

    /**
     * @inheritDoc
     */
    public function isExpired(?DateTimeInterface $time = null): bool
    {
        $time = $time ?: new DateTimeImmutable('now', new DateTimeZone('UTC'));
        if ($time instanceof DateTime) {
            $time = clone $time;
        }

        if (!$this->expiresAt) {
            return false;
        }

        return $this->expiresAt < $time;
    }

    /**
     * @inheritDoc
     */
    #[NoDiscard('HTTP cookies are immutable. You must consume the returned instance.')]
    public function withNeverExpire(): static
    {
        $new = clone $this;
        $new->expiresAt = new DateTimeImmutable('2038-01-01');

        return $new;
    }

    /**
     * @inheritDoc
     */
    #[NoDiscard('HTTP cookies are immutable. You must consume the returned instance.')]
    public function withExpired(): static
    {
        $new = clone $this;
        $new->expiresAt = new DateTimeImmutable('@1');

        return $new;
    }

    /**
     * @inheritDoc
     */
    public function getSameSite(): ?SameSite
    {
        return $this->sameSite;
    }

    /**
     * @inheritDoc
     */
    #[NoDiscard('HTTP cookies are immutable. You must consume the returned instance.')]
    public function withSameSite(SameSite|string|null $sameSite): static
    {
        $new = clone $this;
        $new->sameSite = static::resolveSameSite($sameSite);

        return $new;
    }

    /**
     * Create SameSite instance.
     *
     * @param \Cake\Http\Cookie\Enum\SameSite|string|null $sameSite SameSite value
     */
    protected static function resolveSameSite(SameSite|string|null $sameSite): ?SameSite
    {
        return match (true) {
            $sameSite === null => $sameSite,
            $sameSite instanceof SameSite => $sameSite,
            default => SameSite::from(ucfirst(strtolower($sameSite))),
        };
    }

    /**
     * Checks if a value exists in the cookie data.
     *
     * This method will expand serialized complex data,
     * on first use.
     *
     * @param string $path Path to check
     */
    public function check(string $path): bool
    {
        if ($this->isExpanded === false) {
            assert(is_string($this->value), '$value is not a string');
            $this->value = $this->expand($this->value);
        }

        assert(is_array($this->value), '$value is not an array');

        return Hash::check($this->value, $path);
    }

    /**
     * Create a new cookie with updated data.
     *
     * @param string $path Path to write to
     * @param mixed $value Value to write
     */
    #[NoDiscard('HTTP cookies are immutable. You must consume the returned instance.')]
    public function withAddedValue(string $path, mixed $value): static
    {
        $new = clone $this;
        if ($new->isExpanded === false) {
            assert(is_string($new->value), '$value is not a string');
            $new->value = $new->expand($new->value);
        }

        assert(is_array($new->value), '$value is not an array');
        $new->value = Hash::insert($new->value, $path, $value);

        return $new;
    }

    /**
     * Create a new cookie without a specific path
     *
     * @param string $path Path to remove
     */
    #[NoDiscard('HTTP cookies are immutable. You must consume the returned instance.')]
    public function withoutAddedValue(string $path): static
    {
        $new = clone $this;
        if ($new->isExpanded === false) {
            assert(is_string($new->value), '$value is not a string');
            $new->value = $new->expand($new->value);
        }

        assert(is_array($new->value), '$value is not an array');

        $new->value = Hash::remove($new->value, $path);

        return $new;
    }

    /**
     * Read data from the cookie
     *
     * This method will expand serialized complex data,
     * on first use.
     *
     * @param string|null $path Path to read the data from
     */
    public function read(?string $path = null): mixed
    {
        if ($this->isExpanded === false) {
            assert(is_string($this->value), '$value is not a string');

            $this->value = $this->expand($this->value);
        }

        if ($path === null) {
            return $this->value;
        }

        assert(is_array($this->value), '$value is not an array');

        return Hash::get($this->value, $path);
    }

    /**
     * Checks if the cookie value was expanded
     */
    public function isExpanded(): bool
    {
        return $this->isExpanded;
    }

    /**
     * @inheritDoc
     */
    public function getOptions(): array
    {
        $options = [
            'expires' => (int)$this->getExpiresTimestamp(),
            'path' => $this->path,
            'domain' => $this->domain,
            'secure' => $this->secure,
            'httponly' => $this->httpOnly,
        ];

        if ($this->sameSite !== null) {
            $options['samesite'] = $this->sameSite->value;
        }

        return $options;
    }

    /**
     * @inheritDoc
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'value' => $this->getScalarValue(),
        ] + $this->getOptions();
    }

    /**
     * Implode method to keep keys are multidimensional arrays
     *
     * @param array $array Map of key and values
     * @return string A JSON encoded string.
     */
    protected function flatten(array $array): string
    {
        return json_encode($array, JSON_THROW_ON_ERROR);
    }

    /**
     * Explode method to return array from string set in CookieComponent::_flatten()
     *
     * @param string $string A string containing JSON encoded data, or a bare string.
     * @return array|string Map of key and values
     */
    protected function expand(string $string): array|string
    {
        $this->isExpanded = true;
        $first = substr($string, 0, 1);
        if ($first === '{' || $first === '[') {
            return json_decode($string, true) ?? $string;
        }

        return $string;
    }
}
