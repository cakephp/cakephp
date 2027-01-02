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
 * @since         3.3.0
 * @license       https://www.opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Http\Middleware;

use Cake\Http\Cookie\Cookie;
use Cake\Http\Cookie\CookieCollection;
use Cake\Http\Middleware\EncryptedCookieMiddleware;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\TestSuite\LogTestTrait;
use Cake\TestSuite\TestCase;
use Cake\Utility\CookieCryptTrait;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Message\MessageInterface;
use TestApp\Http\TestRequestHandler;

/**
 * Test for EncryptedCookieMiddleware
 */
class EncryptedCookieMiddlewareTest extends TestCase
{
    use CookieCryptTrait;
    use LogTestTrait;

    protected EncryptedCookieMiddleware $middleware;

    protected static string $encryptedString = '';

    protected function getCookieEncryptionKey(): string
    {
        return 'super secret key that no one can guess';
    }

    protected function setUp(): void
    {
        parent::setup();

        static::$encryptedString = $this->encrypt('secret data', 'aes');

        $this->middleware = new EncryptedCookieMiddleware(
            ['secret', 'ninja'],
            $this->getCookieEncryptionKey(),
            'aes',
        );
    }

    /**
     * Test decoding request cookies
     */
    public function testDecodeRequestCookies(): void
    {
        $request = new ServerRequest(['url' => '/cookies/nom']);
        $request = $request->withCookieParams([
            'plain' => 'always plain',
            'secret' => $this->encrypt('decoded', 'aes'),
        ]);
        $this->assertNotSame('decoded', $request->getCookie('secret'));

        $handler = new TestRequestHandler(function ($req): MessageInterface {
            $this->assertSame('decoded', $req->getCookie('secret'));
            $this->assertSame('always plain', $req->getCookie('plain'));

            return new Response()->withHeader('called', 'yes');
        });
        $response = $this->middleware->process($request, $handler);
        $this->assertSame('yes', $response->getHeaderLine('called'), 'Inner middleware not invoked');
    }

    /**
     * Test decoding request cookies with an empty cipher type.
     */
    public function testDecodeRequestCookiesWithEmptyCipherType(): void
    {
        $request = new ServerRequest(['url' => '/cookies/nom']);
        $request = $request->withCookieParams([
            'secret' => $this->encrypt('decoded', 'aes'),
        ]);
        $middleware = new EncryptedCookieMiddleware(
            ['secret'],
            $this->getCookieEncryptionKey(),
            '',
        );
        $handler = new TestRequestHandler(fn($req): Response => new Response());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid encryption cipher. Must be one of aes or false.');

        $middleware->process($request, $handler);
    }

    /**
     * Test decoding malformed cookies
     */
    #[DataProvider('malformedCookies')]
    public function testDecodeMalformedCookies(array|string $cookie): void
    {
        $request = new ServerRequest(['url' => '/cookies/nom']);
        $request = $request->withCookieParams(['secret' => $cookie]);

        $handler = new TestRequestHandler(function ($req): Response {
            $this->assertSame('', $req->getCookie('secret'));

            return new Response();
        });
        $middleware = new EncryptedCookieMiddleware(
            ['secret'],
            $this->getCookieEncryptionKey(),
            'aes',
        );
        $middleware->process($request, $handler);
    }

    /**
     * Data provider for malformed cookies.
     */
    public static function malformedCookies(): array
    {
        return [
            'empty' => [''],
            'array' => [['not', 'a string']],
            'wrong prefix' => [substr_replace(static::$encryptedString, 'foo', 0, 3)],
            'altered' => [str_replace('M', 'A', static::$encryptedString)],
            'invalid chars' => [str_replace('M', 'M#', static::$encryptedString)],
        ];
    }

    /**
     * Test decoding malformed cookies does not log by default.
     */
    public function testDecodeMalformedCookiesDoesNotLogByDefault(): void
    {
        $this->setupLog('warning');
        $request = new ServerRequest(['url' => '/cookies/nom']);
        $request = $request->withCookieParams(['secret' => 'malformed']);

        $handler = new TestRequestHandler(function ($req): Response {
            $this->assertSame('', $req->getCookie('secret'));

            return new Response();
        });
        $this->middleware->process($request, $handler);

        $this->assertLogAbsent('warning');
    }

    /**
     * Test decoding malformed cookies logs failures when enabled.
     */
    #[DataProvider('malformedCookies')]
    public function testDecodeMalformedCookiesLogsFailuresWhenEnabled(array|string $cookie): void
    {
        $this->setupLog('warning');
        $request = new ServerRequest(['url' => '/cookies/nom']);
        $request = $request->withCookieParams(['secret' => $cookie]);

        $handler = new TestRequestHandler(function ($req): Response {
            $this->assertSame('', $req->getCookie('secret'));

            return new Response();
        });
        $middleware = new EncryptedCookieMiddleware(
            ['secret'],
            $this->getCookieEncryptionKey(),
            'aes',
            logDecryptionFailures: true,
        );
        $middleware->process($request, $handler);

        $this->assertLogMessage('warning', 'Failed to decrypt cookie `secret`.');
    }

    /**
     * Test cookie name mismatches log failures when enabled.
     */
    public function testDecodeRejectedCookieNameLogsFailureWhenEnabled(): void
    {
        $this->setupLog('warning');
        $request = new ServerRequest(['url' => '/cookies/nom']);
        $request = $request->withCookieParams([
            'secret' => $this->encrypt('decoded', 'aes', name: 'ninja'),
        ]);

        $handler = new TestRequestHandler(function ($req): Response {
            $this->assertSame('', $req->getCookie('secret'));

            return new Response();
        });
        $middleware = new EncryptedCookieMiddleware(
            ['secret'],
            $this->getCookieEncryptionKey(),
            'aes',
            logDecryptionFailures: true,
        );
        $middleware->process($request, $handler);

        $this->assertLogMessage('warning', 'Failed to decrypt cookie `secret`.');
    }

    /**
     * Test valid cookies, including encrypted empty values, do not log when enabled.
     */
    public function testDecodeValidCookiesDoesNotLogWhenEnabled(): void
    {
        $this->setupLog('warning');
        $request = new ServerRequest(['url' => '/cookies/nom']);
        $request = $request->withCookieParams([
            'secret' => $this->encrypt('decoded', 'aes'),
            'empty' => $this->encrypt('', 'aes'),
        ]);

        $handler = new TestRequestHandler(function ($req): Response {
            $this->assertSame('decoded', $req->getCookie('secret'));
            $this->assertSame('', $req->getCookie('empty'));

            return new Response();
        });
        $middleware = new EncryptedCookieMiddleware(
            ['secret', 'empty'],
            $this->getCookieEncryptionKey(),
            'aes',
            logDecryptionFailures: true,
        );
        $middleware->process($request, $handler);

        $this->assertLogAbsent('warning');
    }

    /**
     * Test decoding fails when the names of cookies are swapped.
     */
    public function testDecodeRejectValueFromAnotherCookie(): void
    {
        $request = new ServerRequest(['url' => '/cookies/nom']);
        $secretValue = $this->encrypt('decoded', 'aes', name: 'secret');
        $request = $request->withCookieParams([
            'plain' => 'always plain',
            'secret' => $secretValue,
            'ninja' => $secretValue,
        ]);

        $handler = new TestRequestHandler(function ($req): Response {
            $this->assertSame('decoded', $req->getCookie('secret'));
            $this->assertEmpty($req->getCookie('ninja'));
            $this->assertSame('always plain', $req->getCookie('plain'));

            return (new Response())->withHeader('called', 'yes');
        });
        $response = $this->middleware->process($request, $handler);
        $this->assertSame('yes', $response->getHeaderLine('called'), 'Inner middleware not invoked');
    }

    /**
     * Test decoding works on tokens without the encoded name scope
     * for backwards compatibility.
     */
    public function testDecodeCompatiblityWithNamelessTokens(): void
    {
        $request = new ServerRequest(['url' => '/cookies/nom']);
        // No name encoded which matches historical tokens
        $secretValue = $this->encrypt('decoded', 'aes');
        $request = $request->withCookieParams([
            'plain' => 'always plain',
            'secret' => $secretValue,
            'ninja' => $secretValue,
        ]);

        $handler = new TestRequestHandler(function ($req): Response {
            $this->assertSame('decoded', $req->getCookie('secret'));
            $this->assertSame('decoded', $req->getCookie('ninja'));
            $this->assertSame('always plain', $req->getCookie('plain'));

            return (new Response())->withHeader('called', 'yes');
        });
        $response = $this->middleware->process($request, $handler);
        $this->assertSame('yes', $response->getHeaderLine('called'), 'Inner middleware not invoked');
    }

    /**
     * Test encoding cookies in the set-cookie header.
     */
    public function testEncodeResponseSetCookieHeader(): void
    {
        $request = new ServerRequest(['url' => '/cookies/nom']);
        $handler = new TestRequestHandler(
            fn($req): MessageInterface => new Response()->withAddedHeader('Set-Cookie', 'secret=be%20quiet')
                ->withAddedHeader('Set-Cookie', 'plain=in%20clear')
                ->withAddedHeader('Set-Cookie', 'ninja=shuriken'),
        );
        $response = $this->middleware->process($request, $handler);
        $this->assertStringNotContainsString('ninja=shuriken', $response->getHeaderLine('Set-Cookie'));
        $this->assertStringContainsString('plain=in%20clear', $response->getHeaderLine('Set-Cookie'));

        $cookies = CookieCollection::createFromHeader($response->getHeader('Set-Cookie'));
        $this->assertTrue($cookies->has('ninja'));
        $this->assertSame(
            'shuriken',
            $this->decrypt($cookies->get('ninja')->getValue(), 'aes', name: 'ninja'),
        );
    }

    /**
     * Test encoding cookies in the cookie collection.
     */
    public function testEncodeResponseCookieData(): void
    {
        $request = new ServerRequest(['url' => '/cookies/nom']);
        $handler = new TestRequestHandler(fn($req): Response => new Response()->withCookie(new Cookie(
            'secret',
            'be quiet',
        ))
            ->withCookie(new Cookie('plain', 'in clear'))
            ->withCookie(new Cookie('ninja', 'shuriken')));
        $response = $this->middleware->process($request, $handler);
        $this->assertNotSame('shuriken', $response->getCookie('ninja'));
        $this->assertSame(
            'shuriken',
            $this->decrypt($response->getCookie('ninja')['value'], 'aes', name: 'ninja'),
        );
    }
}
