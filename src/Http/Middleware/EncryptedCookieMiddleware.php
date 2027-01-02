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
 * @since         3.5.0
 * @license       https://www.opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Http\Middleware;

use Cake\Core\Exception\CakeException;
use Cake\Http\Cookie\CookieCollection;
use Cake\Http\Response;
use Cake\Log\Log;
use Cake\Utility\CookieCryptTrait;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Middleware for encrypting & decrypting cookies.
 *
 * This middleware layer will encrypt/decrypt the named cookies with the given key
 * and cipher type. To support multiple keys/cipher types use this middleware multiple
 * times.
 *
 * Cookies in request data will be decrypted, while cookies in response headers will
 * be encrypted automatically. If the response is a {@link \Cake\Http\Response}, the cookie
 * data set with `withCookie()` and `cookie()` will also be encrypted.
 *
 * The encryption types and padding are compatible with those used by CookieComponent
 * for backwards compatibility.
 */
class EncryptedCookieMiddleware implements MiddlewareInterface
{
    use CookieCryptTrait;

    /**
     * @param array<string> $cookieNames The list of cookie names that should have their values encrypted.
     * @param string $key The encryption key to use.
     * @param string $cipherType The cipher type to use. Defaults to 'aes'.
     * @param bool $logDecryptionFailures Whether to log cookie decryption failures. Defaults to false.
     */
    public function __construct(
        protected array $cookieNames,
        protected string $key,
        protected string $cipherType = 'aes',
        protected bool $logDecryptionFailures = false,
    ) {
        if ($this->logDecryptionFailures && !class_exists(Log::class)) {
            throw new CakeException(
                'The `cakephp/log` package is required to log cookie decryption failures. '
                . 'Install it with `composer require cakephp/log`.',
            );
        }
    }

    /**
     * Apply cookie encryption/decryption.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request The request.
     * @param \Psr\Http\Server\RequestHandlerInterface $handler The request handler.
     * @return \Psr\Http\Message\ResponseInterface A response.
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($request->getCookieParams()) {
            $request = $this->decodeCookies($request);
        }

        $response = $handler->handle($request);
        if ($response->hasHeader('Set-Cookie')) {
            $response = $this->encodeSetCookieHeader($response);
        }
        if ($response instanceof Response) {
            return $this->encodeCookies($response);
        }

        return $response;
    }

    /**
     * Fetch the cookie encryption key.
     *
     * Part of the CookieCryptTrait implementation.
     */
    protected function getCookieEncryptionKey(): string
    {
        return $this->key;
    }

    /**
     * Decode cookies from the request.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request The request to decode cookies from.
     * @return \Psr\Http\Message\ServerRequestInterface Updated request with decoded cookies.
     */
    protected function decodeCookies(ServerRequestInterface $request): ServerRequestInterface
    {
        $cookies = $request->getCookieParams();
        foreach ($this->cookieNames as $name) {
            if (isset($cookies[$name])) {
                if (!is_string($cookies[$name])) {
                    $cookies[$name] = '';
                    $this->logDecryptionFailure($name);
                    continue;
                }
                $value = $this->decryptWithStatus($cookies[$name], $this->cipherType, $this->key, name: $name);
                if ($value === false) {
                    $cookies[$name] = '';
                    $this->logDecryptionFailure($name);
                    continue;
                }
                $cookies[$name] = $value;
            }
        }

        return $request->withCookieParams($cookies);
    }

    /**
     * Log a cookie decryption failure when logging is enabled.
     *
     * @param string $name The name of the cookie that could not be decrypted.
     */
    protected function logDecryptionFailure(string $name): void
    {
        if (!$this->logDecryptionFailures) {
            return;
        }
        Log::warning(sprintf('Failed to decrypt cookie `%s`.', $name));
    }

    /**
     * Encode cookies from a response's CookieCollection.
     *
     * @param \Cake\Http\Response $response The response to encode cookies in.
     * @return \Cake\Http\Response Updated response with encoded cookies.
     */
    protected function encodeCookies(Response $response): Response
    {
        foreach ($response->getCookieCollection() as $cookie) {
            $name = $cookie->getName();
            if (in_array($name, $this->cookieNames, true)) {
                $value = $this->encrypt($cookie->getValue(), $this->cipherType, name: $name);
                $response = $response->withCookie($cookie->withValue($value));
            }
        }

        return $response;
    }

    /**
     * Encode cookies from a response's Set-Cookie header
     *
     * @param \Psr\Http\Message\ResponseInterface $response The response to encode cookies in.
     * @return \Psr\Http\Message\ResponseInterface Updated response with encoded cookies.
     */
    protected function encodeSetCookieHeader(ResponseInterface $response): ResponseInterface
    {
        $cookies = CookieCollection::createFromHeader($response->getHeader('Set-Cookie'));
        $header = [];
        foreach ($cookies as $cookie) {
            $name = $cookie->getName();
            if (in_array($name, $this->cookieNames, true)) {
                $value = $this->encrypt($cookie->getValue(), $this->cipherType, name: $name);
                $cookie = $cookie->withValue($value);
            }
            $header[] = $cookie->toHeaderValue();
        }

        return $response->withHeader('Set-Cookie', $header);
    }
}
