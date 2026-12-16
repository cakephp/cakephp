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
 * @since         3.0.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Http\Client;

use Cake\Http\Client\Request;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * HTTP request test.
 */
class RequestTest extends TestCase
{
    /**
     * test string ata, header and constructor
     */
    public function testConstructorStringData(): void
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer valid-token',
        ];
        $data = ['a' => 'b', 'c' => 'd'];
        $request = new Request('http://example.com', 'POST', $headers, json_encode($data));

        $this->assertSame('http://example.com', (string)$request->getUri());
        $this->assertStringContainsString('POST', $request->getMethod());
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame(json_encode($data), $request->getBody()->__toString());
    }

    public static function newlineValueProvider(): array
    {
        return [
            ["one\ntwo\n", 'onetwo'],
            ["one\rtwo\r", 'onetwo'],
            ["one\r\ntwo\r\n", 'onetwo'],
            ["one\r two\r\n three", 'one two three'],
        ];
    }

    /**
     * test header values are stripped of newlines
     */
    #[DataProvider('newlineValueProvider')]
    public function testConstructorStripNewlines(string $value, string $expected): void
    {
        $headers = [
            'Content-Type' => 'application/json',
            'X-inject' => $value,
        ];
        $request = new Request('http://example.com', 'POST', $headers);

        $this->assertSame('http://example.com', (string)$request->getUri());
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame($expected, $request->getHeaderLine('X-inject'));
    }

    public static function invalidKeyProvider(): array
    {
        return [
            ["part-\ntwo"],
            ["part-\rtwo"],
            ["part-\r\ntwo"],
            ["part-two\n"],
            ["part-\ttwo"],
            ['part two'],
        ];
    }

    /**
     * test invalid header keys are rejected by the constructor.
     */
    #[DataProvider('invalidKeyProvider')]
    public function testConstructorRejectInvalidKey(string $key): void
    {
        $headers = [
            'Content-Type' => 'application/json',
            $key => 'value',
        ];
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($key . '` is not a valid header key');
        new Request('http://example.com', 'POST', $headers);
    }

    /**
     * @param array $headers The HTTP headers to set.
     * @param array|string|null $data The request body to use.
     * @param string $method The HTTP method to use.
     */
    #[DataProvider('additionProvider')]
    public function testMethods(array $headers, $data, $method): void
    {
        $request = new Request('http://example.com', $method, $headers, $data);

        $this->assertSame($request->getMethod(), $method);
        $this->assertSame('http://example.com', (string)$request->getUri());
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame(json_encode($data), $request->getBody()->__toString());
    }

    public static function additionProvider(): array
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Authorization' => 'Bearer valid-token',
        ];
        $data = ['a' => 'b', 'c' => 'd'];

        return [
            [$headers, $data, Request::METHOD_POST],
            [$headers, $data, Request::METHOD_GET],
            [$headers, $data, Request::METHOD_PUT],
            [$headers, $data, Request::METHOD_DELETE],
        ];
    }

    /**
     * test array data, header and constructor
     */
    public function testConstructorArrayData(): void
    {
        $headers = [
            'Authorization' => 'Bearer valid-token',
        ];
        $data = ['a' => 'b', 'c' => 'd'];
        $request = new Request('http://example.com', 'POST', $headers, $data);

        $this->assertSame('http://example.com', (string)$request->getUri());
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
        $this->assertSame('a=b&c=d', $request->getBody()->__toString());

        $headers = [
            'Content-Type' => 'application/xml',
        ];
        $data = ['tag' => 'value'];
        $request = new Request('http://example.com', 'POST', $headers, $data);

        $this->assertSame('application/xml', $request->getHeaderLine('Content-Type'));
        $this->assertSame('value', $request->getBody()->__toString());
    }

    /**
     * test nested array data for encoding of brackets, header and constructor
     */
    public function testConstructorArrayNestedData(): void
    {
        $headers = [
            'Authorization' => 'Bearer valid-token',
        ];
        $data = ['a' => 'b', 'c' => ['foo', 'bar']];
        $request = new Request('http://example.com', 'POST', $headers, $data);

        $this->assertSame('http://example.com', (string)$request->getUri());
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
        $this->assertSame('a=b&c%5B0%5D=foo&c%5B1%5D=bar', $request->getBody()->__toString());
    }

    /**
     * test body method.
     */
    public function testBody(): void
    {
        $data = '{"json":"data"}';
        $request = new Request('', Request::METHOD_GET, [], $data);

        $this->assertSame($data, $request->getBody()->__toString());
    }

    /**
     * test body method with array payload
     */
    public function testBodyArray(): void
    {
        $data = [
            'a' => 'b',
            'c' => 'd',
            'e' => ['f', 'g'],
        ];
        $request = new Request('', Request::METHOD_GET, [], $data);
        $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('content-type'));
        $this->assertSame(
            'a=b&c=d&e%5B0%5D=f&e%5B1%5D=g',
            $request->getBody()->__toString(),
            'Body should be serialized',
        );
    }

    /**
     * Test that body() modifies the PSR7 stream
     */
    public function testBodyInteroperability(): void
    {
        $request = new Request();
        $this->assertSame('', $request->getBody()->__toString());

        $data = '{"json":"data"}';
        $request = new Request('', Request::METHOD_GET, [], $data);
        $this->assertSame($data, $request->getBody()->__toString());
    }

    /**
     * Test the default headers
     */
    public function testDefaultHeaders(): void
    {
        $request = new Request();
        $this->assertSame('CakePHP', $request->getHeaderLine('User-Agent'));
        $this->assertSame('close', $request->getHeaderLine('Connection'));
    }
}
