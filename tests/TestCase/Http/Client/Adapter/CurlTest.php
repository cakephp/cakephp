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
 * @since         3.7.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Http\Client\Adapter;

use Cake\Http\Client\Adapter\Curl;
use Cake\Http\Client\Auth\Basic;
use Cake\Http\Client\Exception\ClientException;
use Cake\Http\Client\Exception\NetworkException;
use Cake\Http\Client\Request;
use Cake\Http\Client\Response;
use Cake\TestSuite\TestCase;
use Composer\CaBundle\CaBundle;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * HTTP curl adapter test.
 */
class CurlTest extends TestCase
{
    /**
     * @var \Cake\Http\Client\Adapter\Curl
     */
    protected $curl;

    /**
     * @var string
     */
    protected $caFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->skipIf(!function_exists('curl_init'), 'Skipping as ext/curl is not installed.');

        $this->curl = new Curl();
        // Mirror the adapter default: an explicit `curl.cainfo` (php.ini) wins,
        // otherwise the bundled CA file is used.
        $this->caFile = ini_get('curl.cainfo') ?: CaBundle::getBundledCaBundlePath();
    }

    /**
     * Streaming must not silently fall back to buffering.
     */
    public function testStreamingUnsupported(): void
    {
        $this->expectException(ClientException::class);
        $this->expectExceptionMessage('Live response streaming requires');
        $this->curl->send(new Request('http://localhost'), ['stream' => true]);
    }

    /**
     * Test the send method
     */
    public function testSendLive(): void
    {
        $responses = $this->sendToLocalServer([
            'User-Agent' => 'CakePHP TestSuite',
            'Cookie' => 'testing=value',
        ]);
        $this->assertCount(1, $responses);

        /** @var \Cake\Http\Response $response */
        $response = $responses[0];
        $this->assertInstanceOf(Response::class, $response);
        $this->assertNotEmpty($response->getHeaders());
    }

    /**
     * Test the send method
     */
    public function testSendLiveResponseCheck(): void
    {
        $responses = $this->sendToLocalServer(['User-Agent' => 'CakePHP TestSuite']);
        $this->assertCount(1, $responses);

        /** @var \Cake\Http\Response $response */
        $response = $responses[0];
        $this->assertInstanceOf(Response::class, $response);
        $this->skipIf($response->getStatusCode() >= 500, 'api.cakephp.org is unavailable, skipping');
        $this->assertTrue($response->hasHeader('Date'));
        $this->assertTrue($response->hasHeader('Content-type'));
        $this->assertStringContainsString('<html', $response->getBody()->getContents());
    }

    /**
     * Test converting client options into curl ones.
     */
    public function testBuildOptionsGet(): void
    {
        $options = [
            'timeout' => 5,
        ];
        $request = new Request(
            'http://localhost/things',
            'GET',
            ['Cookie' => 'testing=value'],
        );
        $result = $this->curl->buildOptions($request, $options);
        $expected = [
            CURLOPT_URL => 'http://localhost/things',
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => [
                'Connection: close',
                'User-Agent: CakePHP',
                'Cookie: testing=value',
                'Host: localhost',
            ],
            CURLOPT_HTTPGET => true,
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CAINFO => $this->caFile,
        ];
        $this->assertSame($expected, $result);
    }

    /**
     * An explicitly passed `ssl_cafile` must take precedence over both the
     * `curl.cainfo` php.ini setting and the bundled CA file.
     */
    public function testBuildOptionsExplicitCafileWins(): void
    {
        $options = [
            'ssl_cafile' => '/custom/ca-bundle.pem',
        ];
        $request = new Request('http://localhost/things', 'GET');
        $result = $this->curl->buildOptions($request, $options);

        $this->assertSame('/custom/ca-bundle.pem', $result[CURLOPT_CAINFO]);
    }

    /**
     * Test converting client options into curl ones.
     */
    public function testBuildOptionsGetWithBody(): void
    {
        $options = [
            'timeout' => 5,
        ];
        $request = new Request(
            'http://localhost/things',
            'GET',
            ['Cookie' => 'testing=value'],
            '{"some":"body"}',
        );
        $result = $this->curl->buildOptions($request, $options);
        $expected = [
            CURLOPT_URL => 'http://localhost/things',
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => [
                'Connection: close',
                'User-Agent: CakePHP',
                'Cookie: testing=value',
                'Host: localhost',
            ],
            CURLOPT_HTTPGET => true,
            CURLOPT_POSTFIELDS => '{"some":"body"}',
            CURLOPT_CUSTOMREQUEST => 'GET',
            CURLOPT_TIMEOUT => 5,
            CURLOPT_CAINFO => $this->caFile,
        ];
        $this->assertSame($expected, $result);
    }

    /**
     * Test converting client options into curl ones.
     */
    public function testBuildOptionsPost(): void
    {
        $options = [];
        $request = new Request(
            'http://localhost/things',
            'POST',
            ['Cookie' => 'testing=value'],
            ['name' => 'cakephp', 'yes' => 1],
        );
        $result = $this->curl->buildOptions($request, $options);
        $expected = [
            CURLOPT_URL => 'http://localhost/things',
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => [
                'Connection: close',
                'User-Agent: CakePHP',
                'Cookie: testing=value',
                'Host: localhost',
                'Content-Type: application/x-www-form-urlencoded',
            ],
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => 'name=cakephp&yes=1',
            CURLOPT_CAINFO => $this->caFile,
        ];
        $this->assertSame($expected, $result);
    }

    /**
     * Test converting client options into curl ones.
     */
    public function testBuildOptionsPut(): void
    {
        $options = [];
        $request = new Request(
            'http://localhost/things',
            'PUT',
            ['Cookie' => 'testing=value'],
        );
        $result = $this->curl->buildOptions($request, $options);
        $expected = [
            CURLOPT_URL => 'http://localhost/things',
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => [
                'Connection: close',
                'User-Agent: CakePHP',
                'Cookie: testing=value',
                'Host: localhost',
            ],
            CURLOPT_POST => true,
            CURLOPT_CUSTOMREQUEST => 'PUT',
            CURLOPT_POSTFIELDS => '',
            CURLOPT_CAINFO => $this->caFile,
        ];
        $this->assertSame($expected, $result);
    }

    /**
     * Requests without a body must tell curl that the body is empty.
     */
    #[TestWith(['POST'])]
    #[TestWith(['PATCH'])]
    #[TestWith(['DELETE'])]
    #[TestWith(['OPTIONS'])]
    public function testBuildOptionsEmptyBody(string $method): void
    {
        $request = new Request('http://localhost/things', $method);
        $result = $this->curl->buildOptions($request, []);

        $this->assertTrue($result[CURLOPT_POST]);
        $this->assertSame('', $result[CURLOPT_POSTFIELDS]);
    }

    /**
     * CURLOPT_POSTFIELDS would replace a body that is streamed with curl options.
     */
    public function testBuildOptionsStreamedBody(): void
    {
        $request = new Request('http://localhost/things', 'POST');

        $file = fopen(__FILE__, 'rb');
        $result = $this->curl->buildOptions($request, ['curl' => [CURLOPT_INFILE => $file]]);
        $this->assertArrayNotHasKey(CURLOPT_POSTFIELDS, $result);
        $this->assertSame($file, $result[CURLOPT_INFILE]);
        fclose($file);

        $callback = fn(): string => '';
        $result = $this->curl->buildOptions($request, ['curl' => [CURLOPT_READFUNCTION => $callback]]);
        $this->assertArrayNotHasKey(CURLOPT_POSTFIELDS, $result);
    }

    /**
     * Test converting client options into curl ones.
     */
    public function testBuildOptionsJsonPost(): void
    {
        $options = [];
        $content = json_encode(['a' => 1, 'b' => 2]);
        $request = new Request(
            'http://localhost/things',
            'POST',
            ['Content-type' => 'application/json'],
            $content,
        );
        $result = $this->curl->buildOptions($request, $options);
        $expected = [
            CURLOPT_URL => 'http://localhost/things',
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => [
                'Connection: close',
                'User-Agent: CakePHP',
                'Content-type: application/json',
                'Host: localhost',
            ],
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $content,
            CURLOPT_CAINFO => $this->caFile,
        ];
        $this->assertSame($expected, $result);
    }

    /**
     * Test converting client options into curl ones.
     */
    public function testBuildOptionsSsl(): void
    {
        $options = [
            'ssl_verify_host' => true,
            'ssl_verify_peer' => true,
            'ssl_verify_peer_name' => true,
            // These options do nothing in curl.
            'ssl_verify_depth' => 9000,
            'ssl_allow_self_signed' => false,
        ];
        $request = new Request('http://localhost/things', 'GET');
        $result = $this->curl->buildOptions($request, $options);
        $expected = [
            CURLOPT_URL => 'http://localhost/things',
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => [
                'Connection: close',
                'User-Agent: CakePHP',
                'Host: localhost',
            ],
            CURLOPT_HTTPGET => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CAINFO => $this->caFile,
        ];
        $this->assertSame($expected, $result);
    }

    /**
     * Test converting client options into curl ones.
     */
    public function testBuildOptionsProxy(): void
    {
        $options = [
            'proxy' => [
                'proxy' => '127.0.0.1:8080',
                'username' => 'frodo',
                'password' => 'one_ring',
            ],
        ];
        $request = new Request('http://localhost/things', 'GET');
        $result = $this->curl->buildOptions($request, $options);
        $expected = [
            CURLOPT_URL => 'http://localhost/things',
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => [
                'Connection: close',
                'User-Agent: CakePHP',
                'Host: localhost',
            ],
            CURLOPT_HTTPGET => true,
            CURLOPT_CAINFO => $this->caFile,
            CURLOPT_PROXY => '127.0.0.1:8080',
            CURLOPT_PROXYUSERPWD => 'frodo:one_ring',
        ];
        $this->assertSame($expected, $result);
    }

    /**
     * Test that the proxy credentials are not sent to the destination server.
     */
    public function testBuildOptionsProxyCredentialsNotInHeaders(): void
    {
        $options = [
            'proxy' => [
                'proxy' => '127.0.0.1:8080',
                'username' => 'frodo',
                'password' => 'one_ring',
            ],
        ];
        $request = new Request('https://localhost/things', 'GET');
        $request = (new Basic())->proxyAuthentication($request, $options['proxy']);
        $this->assertTrue($request->hasHeader('Proxy-Authorization'));

        $result = $this->curl->buildOptions($request, $options);
        $this->assertSame(['Connection: close', 'User-Agent: CakePHP', 'Host: localhost'], $result[CURLOPT_HTTPHEADER]);
        $this->assertSame('frodo:one_ring', $result[CURLOPT_PROXYUSERPWD]);
    }

    /**
     * Test that a Proxy-Authorization header with other credentials is kept.
     */
    public function testBuildOptionsProxyCustomHeader(): void
    {
        $options = [
            'proxy' => [
                'proxy' => '127.0.0.1:8080',
                'username' => 'frodo',
                'password' => 'one_ring',
            ],
        ];
        $request = new Request('http://localhost/things', 'GET', ['Proxy-Authorization' => 'Bearer token']);
        $result = $this->curl->buildOptions($request, $options);

        $this->assertContains('Proxy-Authorization: Bearer token', $result[CURLOPT_HTTPHEADER]);
        $this->assertSame('frodo:one_ring', $result[CURLOPT_PROXYUSERPWD]);
    }

    /**
     * Test converting client options into curl ones.
     */
    public function testBuildOptionsHead(): void
    {
        $options = [];
        $request = new Request(
            'http://localhost/things',
            'HEAD',
            ['Cookie' => 'testing=value'],
        );
        $result = $this->curl->buildOptions($request, $options);
        $expected = [
            CURLOPT_URL => 'http://localhost/things',
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => [
                'Connection: close',
                'User-Agent: CakePHP',
                'Cookie: testing=value',
                'Host: localhost',
            ],
            CURLOPT_NOBODY => true,
            CURLOPT_CAINFO => $this->caFile,
        ];
        $this->assertSame($expected, $result);
    }

    /**
     * Test converting client options into curl ones.
     */
    public function testBuildOptionsCurlOptions(): void
    {
        $options = [
            'curl' => [
                CURLOPT_USERAGENT => 'Super-secret',
            ],
        ];
        $request = new Request('http://localhost/things', 'GET');
        $request = $request->withProtocolVersion('1.0');

        $result = $this->curl->buildOptions($request, $options);
        $expected = [
            CURLOPT_URL => 'http://localhost/things',
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_0,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_HTTPHEADER => [
                'Connection: close',
                'User-Agent: CakePHP',
                'Host: localhost',
            ],
            CURLOPT_HTTPGET => true,
            CURLOPT_CAINFO => $this->caFile,
            CURLOPT_USERAGENT => 'Super-secret',
        ];
        $this->assertSame($expected, $result);
    }

    /**
     * Test that an exception is raised when timed out.
     */
    public function testNetworkException(): void
    {
        $this->expectException(NetworkException::class);
        $this->expectExceptionMessageMatches('/(Could not resolve|Resolving timed out)/');

        $request = new Request('http://dummy/?sleep');
        $options = [
            'timeout' => 2,
        ];

        $this->curl->send($request, $options);
    }

    /**
     * Test converting client options into curl ones.
     */
    public function testBuildOptionsProtocolVersion(): void
    {
        $this->skipIf(!defined('CURL_HTTP_VERSION_2TLS'), 'Requires libcurl 7.42');
        $options = [];
        $request = new Request('http://localhost/things', 'GET');
        $request = $request->withProtocolVersion('2');

        $result = $this->curl->buildOptions($request, $options);
        $this->assertSame(CURL_HTTP_VERSION_2TLS, $result[CURLOPT_HTTP_VERSION]);
    }

    /**
     * Test converting HTTP/3 protocol version into curl options.
     */
    public function testBuildOptionsHttp3ProtocolVersion(): void
    {
        $this->skipIf(
            !defined('CURL_HTTP_VERSION_3'),
            'Requires PHP 8.4 and libcurl 7.66',
        );

        $request = $this->getMockBuilder(Request::class)
            ->setConstructorArgs(['https://localhost/things', 'GET'])
            ->onlyMethods(['getProtocolVersion'])
            ->getMock();

        $request
            ->expects($this->once())
            ->method('getProtocolVersion')
            ->willReturn('3');

        $result = $this->curl->buildOptions($request, []);

        $this->assertSame(
            CURL_HTTP_VERSION_3,
            $result[CURLOPT_HTTP_VERSION],
        );
    }

    /**
     * Exercise the cURL transport without relying on an external server.
     *
     * @param array<string, string> $headers Request headers.
     * @return non-empty-list<\Cake\Http\Client\Response>
     */
    protected function sendToLocalServer(array $headers): array
    {
        if (!function_exists('proc_open')) {
            $this->markTestSkipped('proc_open is required for the local HTTP server.');
        }
        $process = proc_open([PHP_BINARY, TEST_APP . 'TestApp/Http/Client/http_server.php'], [
            ['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w'],
        ], $pipes);
        $this->assertIsResource($process);
        try {
            stream_set_blocking($pipes[1], false);
            $deadline = microtime(true) + 5;
            $address = false;
            do {
                $address = fgets($pipes[1]);
                if ($address !== false || !proc_get_status($process)['running']) {
                    break;
                }
                usleep(10_000);
            } while (microtime(true) < $deadline);
            $this->assertIsString($address, 'Local HTTP server did not start.');

            return $this->curl->send(new Request('http://' . trim($address), 'GET', $headers), ['timeout' => 5]);
        } finally {
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            proc_terminate($process);
            proc_close($process);
        }
    }
}
