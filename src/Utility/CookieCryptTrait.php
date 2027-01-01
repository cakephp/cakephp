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
 * @since         3.1.6
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Utility;

use InvalidArgumentException;
use function Cake\Core\deprecationWarning;

/**
 * Cookie Crypt Trait.
 *
 * Provides the encrypt/decrypt logic for the CookieComponent.
 */
trait CookieCryptTrait
{
    /**
     * Valid cipher names for encrypted cookies.
     *
     * @var array<string>
     */
    protected array $_validCiphers = ['aes'];

    /**
     * Returns the encryption key to be used.
     */
    abstract protected function _getCookieEncryptionKey(): string;

    /**
     * Encrypts $value using public $type method in Security class
     *
     * @param array|string $value Value to encrypt
     * @param string|false $encrypt Encryption mode to use. False
     *   disabled encryption.
     * @param string|null $key Used as the security salt if specified.
     * @param string|null $name The cookie name used to prevent swapping opaque cookies.
     * @return string Encoded values
     */
    protected function _encrypt(
        array|string $value,
        string|false $encrypt,
        ?string $key = null,
        ?string $name = null,
    ): string {
        if (is_array($value)) {
            $value = $this->_implode($value);
        }
        if ($encrypt === false) {
            return $value;
        }
        $this->_checkCipher($encrypt);
        $prefix = 'Q2FrZQ==.';
        $cipher = '';
        $key ??= $this->_getCookieEncryptionKey();
        if ($name !== null) {
            $value = $this->_cookieNamePrefix($name, $key) . $value;
        }
        if ($encrypt === 'aes') {
            $cipher = Security::encrypt($value, $key);
        }

        return $prefix . base64_encode($cipher);
    }

    /**
     * Generate a cookiename prefix hash for a cookie.
     *
     * The cookie's name appended to cookie values to prevent cookie values
     * being portable between cookie names.
     *
     * @param string $name The name of the cookie.
     * @param string $key The key to hash with.
     * @return string The cookie name prefix
     */
    protected function _cookieNamePrefix(string $name, string $key): string
    {
        return hash_hmac('sha256', $name, $key) . '|';
    }

    /**
     * Helper method for validating encryption cipher names.
     *
     * @param string $encrypt The cipher name.
     * @throws \RuntimeException When an invalid cipher is provided.
     */
    protected function _checkCipher(string $encrypt): void
    {
        if (!in_array($encrypt, $this->_validCiphers, true)) {
            $msg = sprintf(
                'Invalid encryption cipher. Must be one of %s or false.',
                implode(', ', $this->_validCiphers),
            );
            throw new InvalidArgumentException($msg);
        }
    }

    /**
     * Decrypts $value using public $type method in Security class
     *
     * @param array<string>|string $values Values to decrypt
     * @param string|false $mode Encryption mode
     * @param string|null $key Used as the security salt if specified.
     * @params string|null $name The name of the cookie.
     * @return array|string Decrypted values
     */
    protected function _decrypt(
        array|string $values,
        string|false $mode,
        ?string $key = null,
        ?string $name = null,
    ): array|string {
        if (is_string($values)) {
            return $this->_decode($values, $mode, $key, $name);
        }

        deprecationWarning('5.4.7', 'Passing array values to _decrypt is deprecated. Only pass individual values.');
        $decrypted = [];
        foreach ($values as $name => $value) {
            $decrypted[$name] = $this->_decode($value, $mode, $key, $name);
        }

        return $decrypted;
    }

    /**
     * Decodes and decrypts a single value.
     *
     * @param string $value The value to decode & decrypt.
     * @param string|false $encrypt The encryption cipher to use.
     * @param string|null $key Used as the security salt if specified.
     * @params string|null $name The name of the cookie.
     * @return array|string Decoded values.
     */
    protected function _decode(string $value, string|false $encrypt, ?string $key, ?string $name = null): array|string
    {
        if ($encrypt === false) {
            return $this->_explode($value);
        }
        $this->_checkCipher($encrypt);
        $prefix = 'Q2FrZQ==.';
        $prefixLength = strlen($prefix);

        if (strncmp($value, $prefix, $prefixLength) !== 0) {
            return '';
        }

        $value = base64_decode(substr($value, $prefixLength), true);

        if ($value === false || $value === '') {
            return '';
        }
        $key ??= $this->_getCookieEncryptionKey();

        if ($encrypt === 'aes') {
            $value = Security::decrypt($value, $key);
        }
        if ($value === null) {
            return '';
        }

        // If name is provided and there is a name segment present, ensure it matches.
        if ($name !== null) {
            $namePrefix = $this->_cookieNamePrefix($name, $key);
            $hasPrefix = preg_match('/^[A-Fa-f0-9]{64}\|/', $value);
            if ($hasPrefix && str_starts_with($value, $namePrefix)) {
                $value = substr($value, strlen($namePrefix));
            } elseif ($hasPrefix) {
                $value = '';
            }
        }

        return $this->_explode($value);
    }

    /**
     * Implode method to keep keys in multidimensional arrays
     *
     * @param array $array Map of key and values
     * @return string A JSON encoded string.
     */
    protected function _implode(array $array): string
    {
        return json_encode($array, JSON_THROW_ON_ERROR);
    }

    /**
     * Explode method to return array from string set in CookieComponent::_implode()
     * Maintains reading backwards compatibility with 1.x CookieComponent::_implode().
     *
     * @param string $string A string containing JSON encoded data, or a bare string.
     * @return array|string Map of key and values
     */
    protected function _explode(string $string): array|string
    {
        $first = substr($string, 0, 1);
        if ($first === '{' || $first === '[') {
            return json_decode($string, true) ?? $string;
        }
        $array = [];
        foreach (explode(',', $string) as $pair) {
            $key = explode('|', $pair);
            if (!isset($key[1])) {
                return $key[0];
            }
            $array[$key[0]] = $key[1];
        }

        return $array;
    }
}
