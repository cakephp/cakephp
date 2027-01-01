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
namespace Cake\Test\TestCase\Http;

use Cake\Core\Exception\CakeException;
use Cake\Http\Client;
use Cake\Http\Client\Adapter\Curl;
use Cake\Http\Client\Adapter\Mock;
use Cake\Http\Client\Adapter\Stream;
use Cake\Http\Client\AdapterInterface;
use Cake\Http\Client\ClientEvent;
use Cake\Http\Client\Exception\MissingResponseException;
use Cake\Http\Client\Exception\RequestException;
use Cake\Http\Client\Request;
use Cake\Http\Client\Response;
use Cake\Http\Cookie\Cookie;
use Cake\Http\Cookie\CookieCollection;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * HTTP client test.
 */
class ClientTest extends TestCase
{
    public function testCustomAdapterOptionsArePreserved(): void
    {
        $adapter = new class () implements AdapterInterface {
            /**
             * @var array<string, mixed>
             */
            public array $options = [];

            public function send(RequestInterface $request, array $options): array
            {
                $this->options = $options;

                return [new Response(['HTTP/1.1 200 OK'])];
            }
        };
        $client = new Client(['adapter' => $adapter, 'timeout' => 0.5, 'custom' => ['enabled' => true]]);
        $client->get('http://example.com', options: ['readTimeout' => 0]);

        $this->assertSame(['enabled' => true], $adapter->options['custom']);
        $this->assertSame(0.5, $adapter->options['timeout']);
        $this->assertSame(0, $adapter->options['readTimeout']);
    }

    public function testEmptyAdapterResponseIsRejected(): void
    {
        $adapter = new class () implements AdapterInterface {
            public function send(RequestInterface $request, array $options): array
            {
                return [];
            }
        };
        $client = new Client(['adapter' => $adapter]);
        $this->expectException(RequestException::class);
        $client->get('http://example.com');
    }

    public function testSendRequestPreservesPsrExceptionContract(): void
    {
        $adapter = new class () implements AdapterInterface {
            public function send(RequestInterface $request, array $options): array
            {
                return [new Response(['Invalid Header Name: value'])];
            }
        };
        $client = new Client(['adapter' => $adapter]);
        $this->expectException(ClientExceptionInterface::class);
        $client->sendRequest(new Request('http://example.com'));
    }

    public function testAuthenticationRequiresInterface(): void
    {
        $client = new Client();
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('must implement');
        $client->get('http://example.com', options: ['auth' => ['type' => '\\stdClass']]);
    }

    public function testProxyAuthenticationRequiresCapability(): void
    {
        $client = new Client();
        $this->expectException(CakeException::class);
        $this->expectExceptionMessage('does not support proxy authentication');
        $client->get('http://example.com', options: ['proxy' => ['type' => 'Digest']]);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        Client::clearMockResponses();
    }

    /**
     * Test storing config options and modifying them.
     */
    public function testConstructConfig(): void
    {
        $config = [
            'scheme' => 'http',
            'host' => 'example.org',
            'basePath' => '/api/v1',
        ];
        $http = new Client($config);
        $result = $http->getConfig();
        foreach ($config as $key => $val) {
            $this->assertEquals($val, $result[$key]);
        }

        $result = $http->setConfig([
            'auth' => ['username' => 'mark', 'password' => 'secret'],
        ]);
        $this->assertSame($result, $http);

        $result = $http->getConfig();
        $expected = [
            'scheme' => 'http',
            'host' => 'example.org',
            'auth' => ['username' => 'mark', 'password' => 'secret'],
            'protocolVersion' => '1.1',
        ];
        foreach ($expected as $key => $val) {
            $this->assertEquals($val, $result[$key]);
        }
    }

    /**
     * Data provider for buildUrl() tests
     */
    public static function urlProvider(): array
    {
        return [
            [
                'http://example.com/test.html',
                'http://example.com/test.html',
                [],
                null,
                'Null options',
            ],
            [
                'http://example.com/test.html',
                'http://example.com/test.html',
                [],
                [],
                'Simple string',
            ],
            [
                'http://example.com/test.html',
                '/test.html',
                [],
                ['host' => 'example.com'],
                'host name option',
            ],
            [
                'https://example.com/test.html',
                '/test.html',
                [],
                ['host' => 'example.com', 'scheme' => 'https'],
                'HTTPS',
            ],
            [
                'https://example.com/api/v1/foo/test.html',
                '/foo/test.html',
                [],
                ['host' => 'example.com', 'scheme' => 'https', 'basePath' => '/api/v1'],
                'Base path included',
            ],
            [
                'https://example.com/api/v1/foo/test.html',
                '/foo/test.html',
                [],
                ['host' => 'example.com', 'scheme' => 'https', 'basePath' => '/api/v1/'],
                'Base path with trailing forward slash',
            ],
            [
                'https://example.com/api/v1/foo/test.html',
                '/foo/test.html',
                [],
                ['host' => 'example.com', 'scheme' => 'https', 'basePath' => 'api/v1/'],
                'Base path with no prepended forward slash',
            ],
            [
                'http://example.com:8080/test.html',
                '/test.html',
                [],
                ['host' => 'example.com', 'port' => '8080'],
                'Non standard port',
            ],
            [
                'http://example.com/test.html',
                '/test.html',
                [],
                ['host' => 'example.com', 'port' => '80'],
                'standard port, does not display',
            ],
            [
                'https://example.com/test.html',
                '/test.html',
                [],
                ['host' => 'example.com', 'scheme' => 'https', 'port' => '443'],
                'standard port, does not display',
            ],
            [
                'http://example.com/test.html',
                'http://example.com/test.html',
                [],
                ['host' => 'example.com', 'scheme' => 'https'],
                'options do not duplicate',
            ],
            [
                'http://example.com/search?q=hi%20there&cat%5Bid%5D%5B0%5D=2&cat%5Bid%5D%5B1%5D=3',
                'http://example.com/search',
                ['q' => 'hi there', 'cat' => ['id' => [2, 3]]],
                [],
                'query string data.',
            ],
            [
                'http://example.com/search?q=hi+there&id=12',
                'http://example.com/search?q=hi+there',
                ['id' => '12'],
                [],
                'query string data with some already on the url.',
            ],
            [
                'http://example.com/test.html',
                '//test.html',
                [],
                [
                    'scheme' => 'http',
                    'host' => 'example.com',
                    'protocolRelative' => false,
                ],
                'url with a double slash',
            ],
            [
                'http://example.com/test.html',
                '//example.com/test.html',
                [],
                [
                    'scheme' => 'http',
                    'protocolRelative' => true,
                ],
                'protocol relative url',
            ],
            [
                'https://example.com/operations?%24filter=operation_id%20eq%2012',
                'https://example.com/operations',
                ['$filter' => 'operation_id eq 12'],
                [],
                'check the RFC 3986 query encoding',
            ],
        ];
    }

    #[DataProvider('urlProvider')]
    public function testBuildUrl(string $expected, string $url, array $query, ?array $opts, string $type): void
    {
        $http = new Client();

        $result = $http->buildUrl($url, $query, (array)$opts);
        $this->assertSame($expected, $result);
    }

    /**
     * test simple get request with headers & cookies.
     */
    public function testGetSimpleWithHeadersAndCookies(): void
    {
        $response = new Response();

        $headers = [
            'User-Agent' => 'Cake',
            'Connection' => 'close',
            'Content-Type' => 'application/x-www-form-urlencoded',
        ];
        $cookies = [
            'split' => 'value',
        ];

        $mock = Mockery::mock(Stream::class);
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(function ($request) use ($headers): bool {
                $this->assertInstanceOf(Request::class, $request);
                $this->assertSame(Request::METHOD_GET, $request->getMethod());
                $this->assertSame('2', $request->getProtocolVersion());
                $this->assertSame('http://cakephp.org/test.html', $request->getUri() . '');
                $this->assertSame('split=value', $request->getHeaderLine('Cookie'));
                $this->assertSame($headers['Content-Type'], $request->getHeaderLine('content-type'));
                $this->assertSame($headers['Connection'], $request->getHeaderLine('connection'));

                return true;
            })
            ->andReturn([$response]);

        $http = new Client(['adapter' => $mock, 'protocolVersion' => '2']);
        $result = $http->get('http://cakephp.org/test.html', [], [
            'headers' => $headers,
            'cookies' => $cookies,
        ]);
        $this->assertSame($result, $response);
    }

    public static function invalidNewlineValueProvider(): array
    {
        return [
            ["one\ntwo\n"],
            ["one\rtwo\r"],
            ["one\r\ntwo\r\n"],
            ["one\r two\r\n three"],
        ];
    }

    /**
     * Newlines in header values are rejected to prevent header injection.
     */
    #[DataProvider('invalidNewlineValueProvider')]
    public function testGetWithHeadersRejectsNewlines(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        $http = new Client(['adapter' => Mockery::mock(Stream::class)]);
        $http->get('http://cakephp.org/test.html', [], [
            'headers' => ['X-inject' => $value],
        ]);
    }

    /**
     * test get request with no data
     */
    public function testGetNoData(): void
    {
        $response = new Response();

        $mock = Mockery::mock(Stream::class);
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(function ($request): bool {
                $this->assertSame(Request::METHOD_GET, $request->getMethod());
                $this->assertEmpty($request->getHeaderLine('Content-Type'), 'Should have no content-type set');
                $this->assertSame(
                    'http://cakephp.org/search',
                    $request->getUri() . '',
                );

                return true;
            })
            ->andReturn([$response]);

        $http = new Client([
            'host' => 'cakephp.org',
            'adapter' => $mock,
        ]);
        $result = $http->get('/search');
        $this->assertSame($result, $response);
    }

    /**
     * test get request with querystring data
     */
    public function testGetQuerystring(): void
    {
        $response = new Response();

        $mock = Mockery::mock(Stream::class);
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(function ($request): bool {
                $this->assertSame(Request::METHOD_GET, $request->getMethod());
                $this->assertSame(
                    'http://cakephp.org/search?q=hi%20there&Category%5Bid%5D%5B0%5D=2&Category%5Bid%5D%5B1%5D=3',
                    $request->getUri() . '',
                );

                return true;
            })
            ->andReturn([$response]);

        $http = new Client([
            'host' => 'cakephp.org',
            'adapter' => $mock,
        ]);
        $result = $http->get('/search', [
            'q' => 'hi there',
            'Category' => ['id' => [2, 3]],
        ]);
        $this->assertSame($result, $response);
    }

    /**
     * test get request with string of query data.
     */
    public function testGetQuerystringString(): void
    {
        $response = new Response();

        $mock = Mockery::mock(Stream::class);
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(function ($request): bool {
                $this->assertSame(
                    'http://cakephp.org/search?q=hi+there&Category%5Bid%5D%5B0%5D=2&Category%5Bid%5D%5B1%5D=3',
                    $request->getUri() . '',
                );

                return true;
            })
            ->andReturn([$response]);

        $http = new Client([
            'host' => 'cakephp.org',
            'adapter' => $mock,
        ]);
        $data = [
            'q' => 'hi there',
            'Category' => ['id' => [2, 3]],
        ];
        $result = $http->get('/search', http_build_query($data));
        $this->assertSame($response, $result);
    }

    /**
     * Test a GET with a request body. Services like
     * elasticsearch use this feature.
     */
    public function testGetWithContent(): void
    {
        $response = new Response();

        $mock = Mockery::mock(Stream::class);
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(function ($request): bool {
                $this->assertSame(Request::METHOD_GET, $request->getMethod());
                $this->assertSame('http://cakephp.org/search', '' . $request->getUri());
                $this->assertSame('some data', '' . $request->getBody());

                return true;
            })
            ->andReturn([$response]);

        $http = new Client([
            'host' => 'cakephp.org',
            'adapter' => $mock,
        ]);
        $result = $http->get('/search', [
            '_content' => 'some data',
        ]);
        $this->assertSame($result, $response);
    }

    /**
     * Test invalid authentication types throw exceptions.
     */
    public function testInvalidAuthenticationType(): void
    {
        $this->expectException(CakeException::class);
        $mock = Mockery::mock(Stream::class);
        $mock->shouldReceive('send')->never();

        $http = new Client([
            'host' => 'cakephp.org',
            'adapter' => $mock,
        ]);
        $http->get('/', [], [
            'auth' => ['type' => 'horribly broken'],
        ]);
    }

    /**
     * Test setting basic authentication with get
     */
    public function testGetWithAuthenticationAndProxy(): void
    {
        $response = new Response();

        $mock = Mockery::mock(Stream::class);
        $headers = [
            'Authorization' => 'Basic ' . base64_encode('mark:secret'),
            'Proxy-Authorization' => 'Basic ' . base64_encode('mark:pass'),
        ];
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(function ($request) use ($headers): bool {
                $this->assertSame(Request::METHOD_GET, $request->getMethod());
                $this->assertSame('http://cakephp.org/', '' . $request->getUri());
                $this->assertSame($headers['Authorization'], $request->getHeaderLine('Authorization'));
                $this->assertSame($headers['Proxy-Authorization'], $request->getHeaderLine('Proxy-Authorization'));

                return true;
            })
            ->andReturn([$response]);

        $http = new Client([
            'host' => 'cakephp.org',
            'adapter' => $mock,
        ]);
        $result = $http->get('/', [], [
            'auth' => ['username' => 'mark', 'password' => 'secret'],
            'proxy' => ['username' => 'mark', 'password' => 'pass'],
        ]);
        $this->assertSame($result, $response);
    }

    /**
     * Return a list of HTTP methods.
     */
    public static function methodProvider(): array
    {
        return [
            [Request::METHOD_GET],
            [Request::METHOD_POST],
            [Request::METHOD_PUT],
            [Request::METHOD_DELETE],
            [Request::METHOD_PATCH],
            [Request::METHOD_OPTIONS],
            [Request::METHOD_TRACE],
        ];
    }

    /**
     * test simple POST request.
     */
    #[DataProvider('methodProvider')]
    public function testMethodsSimple(string $method): void
    {
        $response = new Response();

        $mock = Mockery::mock(Stream::class);
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(function ($request) use ($method): bool {
                $this->assertInstanceOf(Request::class, $request);
                $this->assertSame($method, $request->getMethod());
                $this->assertSame('http://cakephp.org/projects/add', '' . $request->getUri());

                return true;
            })
            ->andReturn([$response]);

        $http = new Client([
            'host' => 'cakephp.org',
            'adapter' => $mock,
        ]);
        $result = $http->{$method}('/projects/add');
        $this->assertSame($result, $response);
    }

    /**
     * Provider for testing the type option.
     */
    public static function typeProvider(): array
    {
        return [
            ['application/json', 'application/json'],
            ['json', 'application/json'],
            ['xml', 'application/xml'],
            ['application/xml', 'application/xml'],
        ];
    }

    /**
     * Test that using the 'type' option sets the correct headers
     */
    #[DataProvider('typeProvider')]
    public function testPostWithTypeKey(string $type, string $mime): void
    {
        $response = new Response();
        $data = 'some data';
        $headers = [
            'Content-Type' => $mime,
            'Accept' => $mime,
        ];

        $mock = Mockery::mock(Stream::class);
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(function ($request) use ($headers): bool {
                $this->assertSame(Request::METHOD_POST, $request->getMethod());
                $this->assertEquals($headers['Content-Type'], $request->getHeaderLine('Content-Type'));
                $this->assertEquals($headers['Accept'], $request->getHeaderLine('Accept'));

                return true;
            })
            ->andReturn([$response]);

        $http = new Client([
            'host' => 'cakephp.org',
            'adapter' => $mock,
        ]);
        $http->post('/projects/add', $data, ['type' => $type]);
    }

    public function testPostWithContentType(): void
    {
        $response = new Response();
        $headers = [
            'Content-Type' => 'application/octet-stream',
        ];

        $mock = Mockery::mock(Stream::class);
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(function ($request) use ($headers): bool {
                $this->assertSame(Request::METHOD_POST, $request->getMethod());
                $this->assertEquals($headers['Content-Type'], $request->getHeaderLine('Content-Type'));
                $this->assertSame('', (string)$request->getBody());

                return true;
            })
            ->andReturn([$response]);

        $http = new Client([
            'adapter' => $mock,
        ]);
        $http->post(
            'https://example.org/2/files/upload',
            [],
            [
                'headers' => [
                    'Content-Type' => 'application/octet-stream',
                ],
            ],
        );
    }

    public function testPostWithZero(): void
    {
        $response = new Response();
        $headers = [
            'Content-Type' => 'application/octet-stream',
        ];

        $mock = Mockery::mock(Stream::class);
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(function ($request) use ($headers): bool {
                $this->assertSame(Request::METHOD_POST, $request->getMethod());
                $this->assertEquals($headers['Content-Type'], $request->getHeaderLine('Content-Type'));
                $this->assertEquals('0', (string)$request->getBody());

                return true;
            })
            ->andReturn([$response]);

        $http = new Client([
            'adapter' => $mock,
        ]);
        $http->post(
            'https://example.org/2/files/upload',
            '0',
            [
                'headers' => [
                    'Content-Type' => 'application/octet-stream',
                ],
            ],
        );
    }

    /**
     * Test that string payloads with no content type have a default content-type set.
     */
    public function testPostWithStringDataDefaultsToFormEncoding(): void
    {
        $response = new Response();
        $data = 'some=value&more=data';

        $mock = Mockery::mock(Stream::class);
        $mock->shouldReceive('send')
            ->times(3)
            ->withArgs(function ($request) use ($data): bool {
                $this->assertSame($data, '' . $request->getBody());
                $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('content-type'));

                return true;
            })
            ->andReturn([$response]);

        $http = new Client([
            'host' => 'cakephp.org',
            'adapter' => $mock,
        ]);
        $http->post('/projects/add', $data);
        $http->put('/projects/add', $data);
        $http->delete('/projects/add', $data);
    }

    /**
     * Test that exceptions are raised on invalid types.
     */
    public function testExceptionOnUnknownType(): void
    {
        $this->expectException(CakeException::class);
        $mock = Mockery::mock(Stream::class);
        $mock->shouldReceive('send')->never();

        $http = new Client([
            'host' => 'cakephp.org',
            'adapter' => $mock,
        ]);
        $http->post('/projects/add', 'it works', ['type' => 'invalid']);
    }

    /**
     * Test that Client stores cookies
     */
    public function testCookieStorage(): void
    {
        $adapter = Mockery::mock(Stream::class);

        $headers = [
            'HTTP/1.0 200 Ok',
            'Set-Cookie: first=1',
            'Set-Cookie: expiring=now; Expires=Wed, 09-Jun-1999 10:18:14 GMT',
        ];
        $response = new Response($headers, '');
        $adapter->shouldReceive('send')
            ->once()
            ->andReturn([$response]);

        $http = new Client([
            'host' => 'cakephp.org',
            'adapter' => $adapter,
        ]);

        $http->get('/projects');
        $cookies = $http->cookies();
        $this->assertCount(1, $cookies);
        $this->assertTrue($cookies->has('first'));
        $this->assertFalse($cookies->has('expiring'));
    }

    /**
     * Test cookieJar config option.
     */
    public function testCookieJar(): void
    {
        $jar = new CookieCollection();
        $http = new Client([
            'cookieJar' => $jar,
        ]);

        $this->assertSame($jar, $http->cookies());
    }

    /**
     * Test addCookie() method.
     */
    public function testAddCookie(): void
    {
        $client = new Client();
        $cookie = new Cookie('foo', '', null, '/', 'example.com');

        $this->assertFalse($client->cookies()->has('foo'));

        $client->addCookie($cookie);
        $this->assertTrue($client->cookies()->has('foo'));
    }

    /**
     * Test addCookie() method without a domain.
     */
    public function testAddCookieWithoutDomain(): void
    {
        $client = new Client();
        $cookie = new Cookie('foo', '', null, '/', '');

        $this->assertFalse($client->cookies()->has('foo'));

        try {
            $client->addCookie($cookie);
            $this->fail('A cookie without a domain and a path should be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Cookie must have a domain and a path set.', $e->getMessage());
        }
        $this->assertFalse($client->cookies()->has('foo'));
    }

    /**
     * Test addCookie() method without a path.
     */
    public function testAddCookieWithoutPath(): void
    {
        $client = new Client();
        $cookie = new Cookie('foo', '', null, '', 'example.com');

        $this->assertFalse($client->cookies()->has('foo'));

        try {
            $client->addCookie($cookie);
            $this->fail('A cookie without a domain and a path should be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Cookie must have a domain and a path set.', $e->getMessage());
        }
        $this->assertFalse($client->cookies()->has('foo'));
    }

    /**
     * test head request with querystring data
     */
    public function testHeadQuerystring(): void
    {
        $response = new Response();

        $mock = Mockery::mock(Stream::class);
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(function ($request): bool {
                $this->assertInstanceOf(Request::class, $request);
                $this->assertSame(Request::METHOD_HEAD, $request->getMethod());
                $this->assertSame('http://cakephp.org/search?q=hi%20there', '' . $request->getUri());

                return true;
            })
            ->andReturn([$response]);

        $http = new Client([
            'host' => 'cakephp.org',
            'adapter' => $mock,
        ]);
        $result = $http->head('/search', [
            'q' => 'hi there',
        ]);
        $this->assertSame($result, $response);
    }

    /**
     * test redirects
     */
    #[DataProvider('relativeRedirects')]
    public function testRedirectsResolveAgainstRequestUri(string $location, string $expected): void
    {
        $adapter = Mockery::mock(Stream::class);
        $adapter->shouldReceive('send')->once()->ordered()->andReturn([
            new Response(['HTTP/1.1 302 Found', 'Location: ' . $location]),
        ]);
        $adapter->shouldReceive('send')->once()->ordered()
            ->withArgs(function (RequestInterface $request, array $options) use ($expected): bool {
                $this->assertSame($expected, (string)$request->getUri());

                return true;
            })
            ->andReturn([new Response(['HTTP/1.1 200 OK'])]);

        $client = new Client(['adapter' => $adapter, 'basePath' => '/scoped']);
        $client->send(new Request('https://example.com/a/b?original=1'), ['redirect' => 1]);
    }

    public function testRedirectRejectsInvalidUri(): void
    {
        $adapter = Mockery::mock(Stream::class);
        $adapter->shouldReceive('send')->once()->andReturn([
            new Response(['HTTP/1.1 302 Found', 'Location: http://[invalid]/']),
        ]);
        $client = new Client(['adapter' => $adapter]);

        $this->expectException(InvalidArgumentException::class);
        $client->send(new Request('https://example.com/a/b'), ['redirect' => 1]);
    }

    public static function relativeRedirects(): array
    {
        return [
            'sibling' => ['next', 'https://example.com/a/next'],
            'parent' => ['../next', 'https://example.com/next'],
            'query' => ['?page=2', 'https://example.com/a/b?page=2'],
            'fragment' => ['#section', 'https://example.com/a/b?original=1#section'],
            'root' => ['/next', 'https://example.com/next'],
            'authority' => ['//other.example/next', 'https://other.example/next'],
            'absolute' => ['http://other.example/next', 'http://other.example/next'],
            'encoded path' => ['../a%2Fb', 'https://example.com/a%2Fb'],
            'normalized absolute' => ['HTTPS://OTHER.example:443/a/../b', 'https://other.example/b'],
            'space' => ['next page', 'https://example.com/a/next%20page'],
            'unicode' => ['https://bücher.example/ä', 'https://xn--bcher-kva.example/%C3%A4'],
            'punycode' => ['https://xn--bcher-kva.example/ä', 'https://xn--bcher-kva.example/%C3%A4'],
        ];
    }

    public function testRedirects(): void
    {
        $url = 'http://cakephp.org';

        $adapter = Mockery::mock(Stream::class);

        $redirect = new Response([
            'HTTP/1.0 301',
            'Location: http://cakephp.org/redirect1?foo=bar',
            'Set-Cookie: redirect1=true;path=/',
        ]);

        $redirect2 = new Response([
            'HTTP/1.0 301',
            'Location: /redirect2#foo',
            'Set-Cookie: redirect2=true;path=/',
        ]);

        $response = new Response([
            'HTTP/1.0 200',
        ]);

        $adapter->shouldReceive('send')
            ->withArgs(function (Request $request, $options) use ($url): bool {
                $this->assertSame($url, (string)$request->getUri());
                $this->assertArrayNotHasKey('redirect', $options);

                return true;
            })
            ->andReturn([$redirect])
            ->once();

        $adapter->shouldReceive('send')
            ->withArgs(function (Request $request, $options) use ($url): bool {
                $this->assertSame($url . '/redirect1?foo=bar', (string)$request->getUri());
                $this->assertArrayNotHasKey('redirect', $options);

                return true;
            })
            ->andReturn([$redirect2])
            ->once();

        $adapter->shouldReceive('send')
            ->withArgs(function (Request $request, $options) use ($url): bool {
                $this->assertSame($url . '/redirect2#foo', (string)$request->getUri());
                $this->assertSame([], $options);

                return true;
            })
            ->andReturn([$response])
            ->once();

        $client = new Client([
            'adapter' => $adapter,
        ]);

        $result = $client->send(new Request($url), [
            'redirect' => 10,
        ]);

        $this->assertInstanceOf(Response::class, $result);
        $this->assertTrue($result->isOk());
        $cookies = $client->cookies();

        $this->assertTrue($cookies->has('redirect1'));
        $this->assertTrue($cookies->has('redirect2'));
    }

    /**
     * Test that a relative Location is resolved against the URL of the request.
     */
    #[DataProvider('relativeRedirectProvider')]
    public function testRedirectsRelativeLocation(string $url, string $location, string $expected): void
    {
        $adapter = Mockery::mock(Stream::class);
        $adapter->shouldReceive('send')
            ->andReturn([new Response(['HTTP/1.0 302', 'Location: ' . $location])])
            ->once();
        $adapter->shouldReceive('send')
            ->withArgs(function (Request $request) use ($expected): bool {
                $this->assertSame($expected, (string)$request->getUri());

                return true;
            })
            ->andReturn([new Response(['HTTP/1.0 200'])])
            ->once();

        $client = new Client(['adapter' => $adapter]);
        $result = $client->get($url, [], ['redirect' => 1]);
        $this->assertTrue($result->isSuccess());
    }

    /**
     * @return array<string, array<string>>
     */
    public static function relativeRedirectProvider(): array
    {
        $url = 'http://cakephp.org/a/b/c?q=1';

        return [
            'same directory' => [$url, 'd', 'http://cakephp.org/a/b/d'],
            'current directory' => [$url, './d', 'http://cakephp.org/a/b/d'],
            'current directory only' => [$url, '.', 'http://cakephp.org/a/b/'],
            'parent directory' => [$url, '../d', 'http://cakephp.org/a/d'],
            'parent directory only' => [$url, '..', 'http://cakephp.org/a/'],
            'above the root' => [$url, '../../../d', 'http://cakephp.org/d'],
            'double slash' => [$url, '../..//d', 'http://cakephp.org//d'],
            'query only' => [$url, '?q=2', 'http://cakephp.org/a/b/c?q=2'],
            'fragment only' => [$url, '#top', 'http://cakephp.org/a/b/c?q=1#top'],
            'fragment only, no query' => ['http://cakephp.org/a', '#top', 'http://cakephp.org/a#top'],
            'dots in the query' => [$url, 'd?to=/x/../y', 'http://cakephp.org/a/b/d?to=/x/../y'],
            'directory url' => ['http://cakephp.org/a/b/', 'd', 'http://cakephp.org/a/b/d'],
            'dots in the url' => ['http://cakephp.org/a/b/../c', '../d', 'http://cakephp.org/d'],
            'double slash in the url' => ['http://cakephp.org//a/b', '?q=2', 'http://cakephp.org//a/b?q=2'],
            'url with user info' => ['http://user:pass@cakephp.org/a', 'd', 'http://cakephp.org/d'],
            'url with fragment' => ['http://cakephp.org/a#top', 'd', 'http://cakephp.org/d#top'],
            'url with fragment, absolute path' => ['http://cakephp.org/a#top', '/d', 'http://cakephp.org/d#top'],
            'url with fragment, other host' => ['http://cakephp.org/a#top', '//example.org/d', 'http://example.org/d#top'],
            'fragment in both' => ['http://cakephp.org/a#top', 'd#end', 'http://cakephp.org/d#end'],
            'url without path' => ['https://cakephp.org:8443', 'd', 'https://cakephp.org:8443/d'],
            'absolute path' => [$url, '/d', 'http://cakephp.org/d'],
            'other host' => [$url, '//example.org/d', 'http://example.org/d'],
        ];
    }

    /**
     * Test the method, the body and its headers after a redirect.
     */
    #[TestWith([301, 'POST', 'POST'])]
    #[TestWith([302, 'POST', 'POST'])]
    #[TestWith([303, 'POST', 'GET'])]
    #[TestWith([307, 'POST', 'POST'])]
    #[TestWith([308, 'POST', 'POST'])]
    #[TestWith([302, 'PUT', 'PUT'])]
    #[TestWith([303, 'PUT', 'GET'])]
    #[TestWith([303, 'DELETE', 'GET'])]
    #[TestWith([303, 'HEAD', 'HEAD'])]
    public function testRedirectsMethod(int $status, string $method, string $expected): void
    {
        $adapter = Mockery::mock(Stream::class);
        $adapter->shouldReceive('send')
            ->andReturn([new Response(["HTTP/1.1 {$status}", 'Location: /articles/view/1'])])
            ->once();
        $adapter->shouldReceive('send')
            ->withArgs(function (Request $request) use ($method, $expected): bool {
                $this->assertSame($expected, $request->getMethod());
                $this->assertSame('test', $request->getHeaderLine('X-Custom'));

                $keepsBody = $method === $expected;
                $this->assertSame($keepsBody ? '{"title":"New"}' : '', (string)$request->getBody());
                $this->assertSame($keepsBody, $request->hasHeader('Content-Type'));
                $this->assertSame($keepsBody, $request->hasHeader('Content-Length'));

                return true;
            })
            ->andReturn([new Response(['HTTP/1.1 200'])])
            ->once();

        $request = new Request('http://cakephp.org/articles/add', $method, [
            'Content-Type' => 'application/json',
            'Content-Length' => '15',
            'X-Custom' => 'test',
        ], '{"title":"New"}');
        $client = new Client(['adapter' => $adapter]);
        $this->assertTrue($client->send($request, ['redirect' => 1])->isSuccess());
    }

    /**
     * test that redirects that change domains drop cookies and authorization
     * headers from the original domain, and add matching cookies from the target domain.
     */
    public function testRedirectsAcrossDomainsRemoveAuthorizationAndCookie(): void
    {
        $url = 'http://cakephp.org';

        $adapter = Mockery::mock(Stream::class);

        $redirect = new Response([
            'HTTP/1.0 301',
            'Location: http://notcakephp.org/redirect1?foo=bar',
            'Set-Cookie: redirect1=true;path=/',
        ]);

        $response = new Response([
            'HTTP/1.0 200',
            'Set-Cookie: target=true; path=/',
        ]);

        $adapter->shouldReceive('send')
            ->withArgs(function (Request $request, $options) use ($url): bool {
                $this->assertSame($url, (string)$request->getUri());
                $this->assertArrayNotHasKey('redirect', $options);
                $this->assertSame('Bearer abc123', $request->getHeaderLine('Authorization'));

                $cookie = $request->getHeaderLine('Cookie');
                $this->assertStringContainsString('match-cake', $cookie, 'cookies added');
                $this->assertStringContainsString('sessionid', $cookie, 'target domain cookies added');
                $this->assertStringNotContainsString('second-domain', $cookie, 'target domain cookies added');

                return true;
            })
            ->andReturn([$redirect])
            ->once();

        $adapter->shouldReceive('send')
            ->withArgs(function (Request $request, $options): bool {
                $this->assertSame('http://notcakephp.org/redirect1?foo=bar', (string)$request->getUri());
                $this->assertArrayNotHasKey('redirect', $options);

                $this->assertFalse(
                    $request->hasHeader('Authorization'),
                    'cross domain redirect must remove authorization',
                );
                $cookie = $request->getHeaderLine('Cookie');
                $this->assertStringContainsString('second-domain', $cookie, 'target domain cookies should be added');
                $this->assertStringNotContainsString('match-cake', $cookie, 'original domain cookie should be removed');
                $this->assertStringNotContainsString('sessionid', $cookie, 'original domain cookie should be removed');

                return true;
            })
            ->andReturn([$response])
            ->once();

        $client = new Client([
            'adapter' => $adapter,
        ]);
        // Add cookies to the jar for both domains.
        $client->addCookie(Cookie::create('second-domain', 'not-cake', ['domain' => 'notcakephp.org']));
        $client->addCookie(Cookie::create('match-cake', '1', ['domain' => 'cakephp.org']));

        $result = $client->get($url, [], [
            'headers' => ['Authorization' => 'Bearer abc123'],
            'cookies' => ['sessionid' => 'cakephp-session'],
            'redirect' => 2,
        ]);

        $this->assertInstanceOf(Response::class, $result);
        $this->assertTrue($result->isOk());
        $cookies = $client->cookies();

        $this->assertTrue($cookies->has('target'));
    }

    /**
     * test that redirects that change domains drop cookies and authorization
     * headers from the original domain, and add matching cookies from the target domain.
     */
    public function testRedirectsAcrossSchemeRemoveAuthorization(): void
    {
        $url = 'https://cakephp.org';

        $adapter = Mockery::mock(Stream::class);

        $redirect = new Response([
            'HTTP/1.0 301',
            'Location: http://cakephp.org/redirect1?foo=bar',
            'Set-Cookie: redirect1=true;path=/',
        ]);

        $response = new Response([
            'HTTP/1.0 200',
            'Set-Cookie: target=true; path=/',
        ]);

        $adapter->shouldReceive('send')
            ->withArgs(function (Request $request, $options) use ($url): bool {
                $this->assertSame($url, (string)$request->getUri());
                $this->assertArrayNotHasKey('redirect', $options);
                $this->assertSame('Bearer abc123', $request->getHeaderLine('Authorization'));

                $cookie = $request->getHeaderLine('Cookie');
                $this->assertStringContainsString('match-cake', $cookie, 'cookies added');
                $this->assertStringContainsString('sessionid', $cookie, 'cookies added');
                $this->assertStringContainsString('secure', $cookie, 'secure domain cookies added');

                return true;
            })
            ->andReturn([$redirect])
            ->once();

        $adapter->shouldReceive('send')
            ->withArgs(function (Request $request, $options): bool {
                $this->assertSame('http://cakephp.org/redirect1?foo=bar', (string)$request->getUri());
                $this->assertArrayNotHasKey('redirect', $options);

                $this->assertFalse(
                    $request->hasHeader('Authorization'),
                    'cross scheme redirect must remove authorization',
                );
                $cookie = $request->getHeaderLine('Cookie');
                $this->assertStringNotContainsString('secure', $cookie, 'secure domain cookies should be removed');
                $this->assertStringNotContainsString('session', $cookie, 'secure domain cookie should be removed');
                $this->assertStringContainsString('match-cake', $cookie, 'original domain cookie should be present');

                return true;
            })
            ->andReturn([$response])
            ->once();

        $client = new Client([
            'adapter' => $adapter,
        ]);
        // Add cookies to the jar for both domains.
        $client->addCookie(Cookie::create('secure', 'secure-cake', ['secure' => true, 'domain' => 'cakephp.org']));
        $client->addCookie(Cookie::create('match-cake', '1', ['domain' => 'cakephp.org']));

        $result = $client->get($url, [], [
            'headers' => ['Authorization' => 'Bearer abc123'],
            'cookies' => ['sessionid' => 'cakephp-session'],
            'redirect' => 2,
        ]);

        $this->assertInstanceOf(Response::class, $result);
        $this->assertTrue($result->isOk());
        $cookies = $client->cookies();

        $this->assertTrue($cookies->has('target'));
    }

    public function testSendRequest(): void
    {
        $response = new Response();

        $headers = [
            'User-Agent' => 'Cake',
            'Connection' => 'close',
            'Content-Type' => 'application/x-www-form-urlencoded',
        ];

        $mock = Mockery::mock(Stream::class);
        $mock->shouldReceive('send')
            ->once()
            ->withArgs(function ($request) use ($headers): bool {
                $this->assertInstanceOf(Request::class, $request);
                $this->assertSame(Request::METHOD_GET, $request->getMethod());
                $this->assertSame('http://cakephp.org/test.html', $request->getUri() . '');
                $this->assertSame($headers['Content-Type'], $request->getHeaderLine('content-type'));
                $this->assertSame($headers['Connection'], $request->getHeaderLine('connection'));

                return true;
            })
            ->andReturn([$response]);

        $http = new Client(['adapter' => $mock]);
        $request = new Request(
            'http://cakephp.org/test.html',
            Request::METHOD_GET,
            $headers,
        );
        $result = $http->sendRequest($request);

        $this->assertSame($result, $response);
    }

    public function testBeforeSend(): void
    {
        $eventTriggered = false;
        $client = new Client();
        $client->getEventManager()->on(
            'HttpClient.beforeSend',
            function (ClientEvent $event, Request $request, array $adapterOptions, int $redirects) use (&$eventTriggered): void {
                $eventTriggered = true;
            },
        );

        Client::addMockResponse('GET', 'http://foo.test', new Response(body: 'test'));

        $response = $client->get('http://foo.test', options: ['some' => 'thing']);
        $this->assertSame('test', $response->getStringBody());
        $this->assertTrue($eventTriggered);
    }

    public function testBeforeSendModifyRequest(): void
    {
        $client = new Client();

        $client->getEventManager()->on(
            'HttpClient.beforeSend',
            function (ClientEvent $event, Request $request, array $adapterOptions, int $redirects): void {
                $event->setRequest(new Request('http://bar.test'));
                $event->setAdapterOptions(['some' => 'value']);
            },
        );

        Client::addMockResponse(
            'GET',
            'http://bar.test',
            new Response(body: 'other'),
            ['match' => function (Request $request, array $options): bool {
                $this->assertSame(['some' => 'value'], $options);

                return true;
            }],
        );

        $response = $client->get('http://foo.test');
        $this->assertSame('other', $response->getStringBody());
    }

    public function testBeforeSendReturnResponse(): void
    {
        $client = new Client();

        $client->getEventManager()->on(
            'HttpClient.beforeSend',
            function (ClientEvent $event, Request $request, array $adapterOptions, int $redirects): void {
                $event->setResult(new Response(body: 'short circuit'));
            },
        );

        $client->getEventManager()->on(
            'HttpClient.afterSend',
            function (ClientEvent $event, Request $request, array $adapterOptions, int $redirects): void {
                $this->assertFalse($event->getData('requestSent'));
            },
        );

        $response = $client->get('http://foo.test');
        $this->assertSame('short circuit', $response->getStringBody());
    }

    public function testAfterSendModifyResponse(): void
    {
        $client = new Client();

        $client->getEventManager()->on(
            'HttpClient.afterSend',
            function (ClientEvent $event, Request $request, array $adapterOptions, int $redirects): void {
                $event->setResult(new Response(body: 'modified response'));
            },
        );

        Client::addMockResponse('GET', 'http://foo.test', new Response(body: 'response text'));

        $response = $client->get('http://foo.test');
        $this->assertSame('modified response', $response->getStringBody());
    }

    /**
     * test redirect across sub domains
     */
    public function testRedirectDifferentSubDomains(): void
    {
        $adapter = Mockery::mock(Stream::class);

        $url = 'http://auth.example.org';

        $redirect = new Response([
            'HTTP/1.0 301',
            'Location: http://backstage.example.org',
        ]);
        $response = new Response([
            'HTTP/1.0 200',
        ]);

        $adapter->shouldReceive('send')
            ->andReturn([$redirect])
            ->once();

        $adapter->shouldReceive('send')
            ->withArgs(function ($request): bool {
                $this->assertSame('http://backstage.example.org/', (string)$request->getUri());
                $this->assertSame('session=backend', $request->getHeaderLine('Cookie'));

                return true;
            })
            ->andReturn([$response])
            ->once();

        $client = new Client([
            'adapter' => $adapter,
        ]);
        $client->addCookie(new Cookie('session', 'backend', null, '/', 'backstage.example.org'));
        $client->addCookie(new Cookie('session', 'authz', null, '/', 'auth.example.org'));

        $result = $client->send(new Request($url), [
            'redirect' => 10,
        ]);

        $this->assertInstanceOf(Response::class, $result);
        $this->assertSame($response, $result);
    }

    /**
     * Scheme is set when passed to client in string
     */
    public function testCreateFromUrlSetsScheme(): void
    {
        $client = Client::createFromUrl('https://example.co/');
        $this->assertSame('https', $client->getConfig('scheme'));
    }

    /**
     * Host is set when passed to client in string
     */
    public function testCreateFromUrlSetsHost(): void
    {
        $client = Client::createFromUrl('https://example.co/');
        $this->assertSame('example.co', $client->getConfig('host'));
    }

    /**
     * basePath is set when passed to client in string
     */
    public function testCreateFromUrlNormalizesComponents(): void
    {
        $client = Client::createFromUrl('HTTP://Example.com:80/a%2Fb/../c');

        $this->assertSame('http', $client->getConfig('scheme'));
        $this->assertSame('example.com', $client->getConfig('host'));
        $this->assertNull($client->getConfig('port'));
        $this->assertSame('/c', $client->getConfig('basePath'));
    }

    public function testCreateFromUrlBuildsPathsAtRoot(): void
    {
        $client = Client::createFromUrl('https://example.com');

        $this->assertSame('/', $client->getConfig('basePath'));
        $this->assertSame('https://example.com/next', $client->buildUrl('next', [], $client->getConfig()));
    }

    #[DataProvider('unicodeUrls')]
    public function testCreateFromUrlNormalizesUnicode(string $url): void
    {
        $client = Client::createFromUrl($url);

        $this->assertSame('bücher.example', $client->getConfig('host'));
        $this->assertSame('/%C3%A4%20b', $client->getConfig('basePath'));
    }

    public static function unicodeUrls(): array
    {
        return [
            ['https://bücher.example/ä b'],
            ['https://xn--bcher-kva.example/ä b'],
        ];
    }

    #[DataProvider('unsupportedUrls')]
    public function testCreateFromUrlRejectsUnsupportedScheme(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        Client::createFromUrl($url);
    }

    #[DataProvider('unsupportedUrls')]
    public function testRedirectRejectsUnsupportedScheme(string $url): void
    {
        $adapter = Mockery::mock(Stream::class);
        $adapter->shouldReceive('send')->once()->andReturn([
            new Response(['HTTP/1.1 302 Found', 'Location: ' . $url]),
        ]);
        $client = new Client(['adapter' => $adapter]);

        $this->expectException(InvalidArgumentException::class);
        $client->send(new Request('https://example.com/'), ['redirect' => 1]);
    }

    public static function unsupportedUrls(): array
    {
        return [
            ['ftp://example.com/file'],
            ['file:///tmp/file'],
            ['mailto:user@example.com'],
        ];
    }

    public function testCreateFromUrlRejectsInvalidUri(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Client::createFromUrl('https://[invalid]/');
    }

    public function testCreateFromUrlSetsBasePath(): void
    {
        $client = Client::createFromUrl('https://example.co/api/v1');
        $this->assertSame('/api/v1', $client->getConfig('basePath'));
    }

    /**
     * Test exception is thrown when URL cannot be parsed
     */
    public function testCreateFromUrlThrowsInvalidExceptionWhenUrlCannotBeParsed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('String `htps://` did not parse.');
        Client::createFromUrl('htps://');
    }

    /**
     * Port is set when passed to client in string
     */
    public function testCreateFromUrlSetsPort(): void
    {
        $client = Client::createFromUrl('https://example.co:8765/');
        $this->assertSame(8765, $client->getConfig('port'));
    }

    /**
     * Test exception is throw when no scheme is provided.
     */
    public function testCreateFromUrlThrowsInvalidUrlExceptionWhenNoSchemeProvided(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('String `example.co` did not parse.');
        Client::createFromUrl('example.co');
    }

    /**
     * Test exception is thrown if passed URL has no domain
     */
    public function testCreateFromUrlThrowsInvalidUrlExceptionWhenNoDomainProvided(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('String `/api/v1` did not parse.');
        Client::createFromUrl('/api/v1');
    }

    /**
     * Test that the passed parsed URL parts won't override other constructor defaults
     * or add undefined configuration
     */
    public function testCreateFromUrlOnlySetSchemePortHostBasePath(): void
    {
        $client = Client::createFromUrl('http://example.co:8080/some/uri/?foo=bar');
        $config = $client->getConfig();
        $expected = [
            'auth' => null,
            'adapter' => null,
            'host' => 'example.co',
            'port' => 8080,
            'scheme' => 'http',
            'basePath' => '/some/uri/',
            'timeout' => 30,
            'stream' => false,
            'ssl_verify_peer' => true,
            'ssl_verify_peer_name' => true,
            'ssl_verify_depth' => 5,
            'ssl_verify_host' => true,
            'redirect' => false,
            'protocolVersion' => '1.1',
        ];
        $this->assertSame($expected, $config);
    }

    /**
     * Test adding and sending to a mocked URL.
     */
    public function testAddMockResponseSimpleMatch(): void
    {
        $stub = new Response(['HTTP/1.0 200'], 'hello world');
        Client::addMockResponse('POST', 'http://example.com/path', $stub);

        $client = new Client();
        $response = $client->post('http://example.com/path');
        $this->assertSame($stub, $response);
    }

    /**
     * When there are multiple matches for a URL the responses should
     * be used in a cycle.
     */
    public function testAddMockResponseMultipleMatches(): void
    {
        $one = new Response(['HTTP/1.0 200'], 'one');
        Client::addMockResponse('GET', 'http://example.com/info', $one);

        $two = new Response(['HTTP/1.0 200'], 'two');
        Client::addMockResponse('GET', 'http://example.com/info', $two);

        $client = new Client();

        $response = $client->get('http://example.com/info');
        $this->assertSame($one, $response);

        $response = $client->get('http://example.com/info');
        $this->assertSame($two, $response);

        $response = $client->get('http://example.com/info');
        $this->assertSame($one, $response);
    }

    /**
     * When there are multiple matches with custom match functions
     */
    public function testAddMockResponseMultipleMatchesCustom(): void
    {
        $one = new Response(['HTTP/1.0 200'], 'one');
        Client::addMockResponse('GET', 'http://example.com/info', $one, [
            'match' => fn($request): bool => false,
        ]);

        $two = new Response(['HTTP/1.0 200'], 'two');
        Client::addMockResponse('GET', 'http://example.com/info', $two);

        $client = new Client();

        $response = $client->get('http://example.com/info');
        $this->assertSame($two, $response);

        $response = $client->get('http://example.com/info');
        $this->assertSame($two, $response);
    }

    /**
     * Mock match failures should result in the request being sent
     */
    public function testAddMockResponseMethodMatchFailure(): void
    {
        $stub = new Response(['HTTP/1.0 200'], 'hello world');
        Client::addMockResponse('POST', 'http://example.com/path', $stub);

        $client = new Client();
        $this->expectException(MissingResponseException::class);
        $this->expectExceptionMessage('Unable to find a mock');

        $client->get('http://example.com/path');
    }

    /**
     * Trailing /* patterns should work
     */
    public function testAddMockResponseGlobMatch(): void
    {
        $stub = new Response(['HTTP/1.0 200'], 'hello world');
        Client::addMockResponse('POST', 'http://example.com/path/*', $stub);

        $client = new Client();
        $response = $client->post('http://example.com/path/more/thing');
        $this->assertSame($stub, $response);

        $client = new Client();
        $response = $client->post('http://example.com/path/?query=value');
        $this->assertSame($stub, $response);
    }

    /**
     * Custom match methods must be closures
     */
    public function testAddMockResponseInvalidMatch(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('The `match` option must be a `Closure`.');

        $stub = new Response(['HTTP/1.0 200'], 'hello world');
        Client::addMockResponse('POST', 'http://example.com/path', $stub, [
            'match' => 'oops',
        ]);
    }

    /**
     * Custom matchers should get a request.
     */
    public function testAddMockResponseCustomMatch(): void
    {
        $stub = new Response(['HTTP/1.0 200'], 'hello world');
        Client::addMockResponse('POST', 'http://example.com/path', $stub, [
            'match' => function ($request): bool {
                $this->assertInstanceOf(Request::class, $request);
                $uri = $request->getUri();
                $this->assertSame('/path', $uri->getPath());
                $this->assertSame('example.com', $uri->getHost());

                return true;
            },
        ]);

        $client = new Client();
        $response = $client->post('http://example.com/path');

        $this->assertSame($stub, $response);
    }

    /**
     * Custom matchers can fail the match
     */
    public function testAddMockResponseCustomNoMatch(): void
    {
        $stub = new Response(['HTTP/1.0 200'], 'hello world');
        Client::addMockResponse('POST', 'http://example.com/path', $stub, [
            'match' => fn(): bool => false,
        ]);

        $client = new Client();
        $this->expectException(MissingResponseException::class);
        $this->expectExceptionMessage('Unable to find a mock');

        $client->post('http://example.com/path');
    }

    /**
     * Custom matchers must return a boolean
     */
    public function testAddMockResponseCustomInvalidDecision(): void
    {
        $stub = new Response(['HTTP/1.0 200'], 'hello world');
        Client::addMockResponse('POST', 'http://example.com/path', $stub, [
            'match' => fn($request): string => 'invalid',
        ]);

        $client = new Client();
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Match callback must');

        $client->post('http://example.com/path');
    }

    public function testIdnRedirectPreservesSameOriginCredentials(): void
    {
        $adapter = Mockery::mock(Stream::class);
        $adapter->shouldReceive('send')->once()->ordered()->andReturn([
            new Response(['HTTP/1.1 302 Found', 'Location: /next']),
        ]);
        $adapter->shouldReceive('send')->once()->ordered()
            ->withArgs(function (RequestInterface $request, array $options): bool {
                $this->assertSame('https://xn--bcher-kva.example/next', (string)$request->getUri());
                $this->assertSame('Bearer secret', $request->getHeaderLine('Authorization'));
                $this->assertSame('session=secret', $request->getHeaderLine('Cookie'));

                return true;
            })->andReturn([new Response(['HTTP/1.1 200 OK'])]);
        $client = new Client(['adapter' => $adapter]);
        $client->send(new Request('https://xn--bcher-kva.example/start', 'GET', [
            'Authorization' => 'Bearer secret',
            'Cookie' => 'session=secret',
        ]), ['redirect' => 1]);
    }

    public static function requestBodyAdapters(): array
    {
        return ['stream' => [Stream::class], 'curl' => [Curl::class]];
    }

    #[DataProvider('requestBodyAdapters')]
    public function testSendRequestWrapsBodyFailures(string $adapter): void
    {
        if (str_ends_with($adapter, 'Curl') && !extension_loaded('curl')) {
            $this->markTestSkipped('cURL is not available.');
        }
        $failure = new RuntimeException('Cannot rewind this body');
        $body = Mockery::mock(StreamInterface::class);
        $body->shouldReceive('rewind')->once()->andThrow($failure);
        $request = new Request('https://example.com', 'POST')->withBody($body);
        try {
            new Client(['adapter' => $adapter])->sendRequest($request);
            $this->fail('A body error must be a request exception.');
        } catch (RequestException $exception) {
            $this->assertSame($request, $exception->getRequest());
            $this->assertSame($failure, $exception->getPrevious());
        }
    }

    public function testSendRequestPreservesClientException(): void
    {
        $request = new Request('https://example.com');
        $failure = new RequestException('request failed', $request);
        $adapter = Mockery::mock(AdapterInterface::class);
        $adapter->shouldReceive('send')->once()->andThrow($failure);
        try {
            new Client(['adapter' => $adapter])->sendRequest($request);
            $this->fail('The adapter failure must propagate.');
        } catch (ClientExceptionInterface $exception) {
            $this->assertSame($failure, $exception);
        }
    }

    public static function mockWildcardBoundaries(): array
    {
        return [
            'sibling path' => ['https://example.com/api/*', 'https://example.com/api/item', 'https://example.com/api2'],
            'sibling domain' => ['https://example.com/*', 'https://example.com/item', 'https://example.com.evil/'],
            'encoded wildcard' => ['https://example.com/api/%2A', 'https://example.com/api/item', 'https://example.com/api2'],
        ];
    }

    #[DataProvider('mockWildcardBoundaries')]
    public function testMockWildcardDoesNotMatchSiblingPathsOrDomains(string $pattern, string $match, string $miss): void
    {
        $adapter = new Mock();
        $response = new Response(['HTTP/1.1 200 OK']);
        $adapter->addResponse(new Request($pattern), $response, []);
        $this->assertSame([$response], $adapter->send(new Request($match), []));
        $this->expectException(MissingResponseException::class);
        $adapter->send(new Request($miss), []);
    }

    public static function idnRedirectCookies(): array
    {
        return [
            'unicode origin' => ['https://bücher.example/start', 'session=abc; Path=/'],
            'punycode origin' => ['https://xn--bcher-kva.example/start', 'session=abc; Path=/'],
            'unicode domain' => ['https://bücher.example/start', 'session=abc; Path=/; Domain=bücher.example'],
            'punycode domain' => ['https://bücher.example/start', 'session=abc; Path=/; Domain=xn--bcher-kva.example'],
        ];
    }

    #[DataProvider('idnRedirectCookies')]
    public function testIdnRedirectRetainsResponseCookies(string $url, string $cookie): void
    {
        $adapter = Mockery::mock(Stream::class);
        $adapter->shouldReceive('send')->once()->ordered()->andReturn([
            new Response(['HTTP/1.1 302 Found', 'Location: /next', 'Set-Cookie: ' . $cookie]),
        ]);
        $adapter->shouldReceive('send')->once()->ordered()
            ->withArgs(function (RequestInterface $request, array $options): bool {
                $this->assertSame('session=abc', $request->getHeaderLine('Cookie'));
                $this->assertSame('https://xn--bcher-kva.example/next', (string)$request->getUri());

                return true;
            })->andReturn([new Response(['HTTP/1.1 200 OK'])]);
        new Client(['adapter' => $adapter])->send(new Request($url), ['redirect' => 1]);
    }

    public static function redirectRetrievalMethods(): array
    {
        return [[303, 'GET', ''], [307, 'POST', 'payload'], [308, 'POST', 'payload'], [302, 'POST', 'payload']];
    }

    #[DataProvider('redirectRetrievalMethods')]
    public function testRedirectMethodAndBodySemantics(int $status, string $method, string $body): void
    {
        $adapter = Mockery::mock(Stream::class);
        $adapter->shouldReceive('send')->once()->ordered()->andReturn([
            new Response(['HTTP/1.1 ' . $status . ' Redirect', 'Location: /next']),
        ]);
        $adapter->shouldReceive('send')->once()->ordered()
            ->withArgs(function (RequestInterface $request, array $options) use ($method, $body, $status): bool {
                $this->assertSame($method, $request->getMethod());
                $this->assertSame($body, (string)$request->getBody());
                $this->assertSame($status !== 303, $request->hasHeader('Content-Type'));
                $this->assertSame($status !== 303, $request->hasHeader('Content-Length'));

                return true;
            })->andReturn([new Response(['HTTP/1.1 200 OK'])]);
        new Client(['adapter' => $adapter])->send(new Request('https://example.com/start', 'POST', [
            'Content-Type' => 'text/plain', 'Content-Length' => '7',
        ], 'payload'), ['redirect' => 1]);
    }
}
