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
 * @since         5.3.0
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Http\Middleware;

use Cake\Cache\Cache;
use Cake\Chronos\Chronos;
use Cake\Http\Exception\TooManyRequestsException;
use Cake\Http\Middleware\RateLimitMiddleware;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\I18n\DateTime;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use Mockery;
use Psr\Http\Server\RequestHandlerInterface;
use stdClass;

/**
 * RateLimitMiddleware test case
 */
class RateLimitMiddlewareTest extends TestCase
{
    /**
     * @var \Psr\Http\Server\RequestHandlerInterface
     */
    protected $handler;

    /**
     * @var \Cake\Chronos\Chronos|null
     */
    protected ?Chronos $testNow;

    /**
     * setUp method
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();

        $this->testNow = DateTime::getTestNow();
        Cache::setConfig('rate_limit_test', [
            'className' => 'Array',
        ]);

        $this->handler = Mockery::mock(RequestHandlerInterface::class);
        $this->handler->shouldReceive('handle')
            ->andReturn(new Response());
    }

    /**
     * tearDown method
     *
     * @return void
     */
    public function tearDown(): void
    {
        parent::tearDown();
        DateTime::setTestNow($this->testNow);
        Cache::drop('rate_limit_test');
    }

    /**
     * Test basic rate limiting
     *
     * @return void
     */
    public function testBasicRateLimit(): void
    {
        $middleware = new RateLimitMiddleware([
            'limit' => 2,
            'window' => 60,
            'cache' => 'rate_limit_test',
        ]);

        $request = new ServerRequest([
            'environment' => ['REMOTE_ADDR' => '127.0.0.1'],
        ]);

        // First request should pass
        $response = $middleware->process($request, $this->handler);
        $this->assertInstanceOf(Response::class, $response);
        $this->assertEquals('2', $response->getHeaderLine('X-RateLimit-Limit'));
        $this->assertEquals('1', $response->getHeaderLine('X-RateLimit-Remaining'));

        // Second request should pass
        $response = $middleware->process($request, $this->handler);
        $this->assertInstanceOf(Response::class, $response);
        $this->assertEquals('0', $response->getHeaderLine('X-RateLimit-Remaining'));

        // Third request should fail
        $this->expectException(TooManyRequestsException::class);
        $this->expectExceptionMessage('Rate limit exceeded. Please try again later.');
        $middleware->process($request, $this->handler);
    }

    /**
     * Test IP-based identification
     *
     * @return void
     */
    public function testIpIdentification(): void
    {
        $middleware = new RateLimitMiddleware([
            'limit' => 1,
            'window' => 60,
            'identifier' => 'ip',
            'cache' => 'rate_limit_test',
        ]);

        $request1 = new ServerRequest([
            'environment' => ['REMOTE_ADDR' => '192.168.1.1'],
        ]);
        $request2 = new ServerRequest([
            'environment' => ['REMOTE_ADDR' => '192.168.1.2'],
        ]);

        // Different IPs should have separate limits
        $middleware->process($request1, $this->handler);
        $middleware->process($request2, $this->handler);

        // Second request from first IP should fail
        $this->expectException(TooManyRequestsException::class);
        $middleware->process($request1, $this->handler);
    }

    /**
     * Test skip check callback
     *
     * @return void
     */
    public function testSkipCheck(): void
    {
        $middleware = new RateLimitMiddleware([
            'limit' => 1,
            'window' => 60,
            'cache' => 'rate_limit_test',
            'skipCheck' => function ($request) {
                return $request->getParam('action') === 'health';
            },
        ]);

        $request = new ServerRequest([
            'environment' => ['REMOTE_ADDR' => '127.0.0.1'],
            'params' => ['action' => 'health'],
        ]);

        // Should not be rate limited
        $middleware->process($request, $this->handler);
        $middleware->process($request, $this->handler);
        $middleware->process($request, $this->handler);

        // No exception thrown
        $this->assertTrue(true);
    }

    /**
     * Test custom identifier callback
     *
     * @return void
     */
    public function testCustomIdentifier(): void
    {
        $middleware = new RateLimitMiddleware([
            'limit' => 1,
            'window' => 60,
            'cache' => 'rate_limit_test',
            'identifierCallback' => function ($request) {
                return $request->getHeaderLine('X-API-Key');
            },
        ]);

        $request1 = new ServerRequest()->withHeader('X-API-Key', 'key1');
        $request2 = new ServerRequest()->withHeader('X-API-Key', 'key2');

        // Different API keys should have separate limits
        $middleware->process($request1, $this->handler);
        $middleware->process($request2, $this->handler);

        // Second request with same key should fail
        $this->expectException(TooManyRequestsException::class);
        $middleware->process($request1, $this->handler);
    }

    /**
     * Test cost callback
     *
     * @return void
     */
    public function testCostCallback(): void
    {
        $middleware = new RateLimitMiddleware([
            'limit' => 10,
            'window' => 60,
            'cache' => 'rate_limit_test',
            'costCallback' => function ($request) {
                return $request->getMethod() === 'POST' ? 5 : 1;
            },
        ]);

        $getRequest = new ServerRequest([
            'environment' => ['REMOTE_ADDR' => '127.0.0.1', 'REQUEST_METHOD' => 'GET'],
        ]);
        $postRequest = new ServerRequest([
            'environment' => ['REMOTE_ADDR' => '127.0.0.1', 'REQUEST_METHOD' => 'POST'],
        ]);

        // GET request costs 1
        $response = $middleware->process($getRequest, $this->handler);
        $this->assertEquals('9', $response->getHeaderLine('X-RateLimit-Remaining'));

        // POST request costs 5
        $response = $middleware->process($postRequest, $this->handler);
        $this->assertEquals('4', $response->getHeaderLine('X-RateLimit-Remaining'));
    }

    /**
     * Test a window below one second is rejected
     *
     * @return void
     */
    public function testInvalidWindow(): void
    {
        $middleware = new RateLimitMiddleware([
            'window' => 0,
            'cache' => 'rate_limit_test',
        ]);
        $request = new ServerRequest([
            'environment' => ['REMOTE_ADDR' => '127.0.0.1'],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Rate limit window must be at least 1 second, `0` given.');
        $middleware->process($request, $this->handler);
    }

    /**
     * Test a negative cost is rejected instead of refunding the counter
     *
     * @return void
     */
    public function testNegativeCost(): void
    {
        $middleware = new RateLimitMiddleware([
            'cache' => 'rate_limit_test',
            'costCallback' => fn($request) => -1,
        ]);
        $request = new ServerRequest([
            'environment' => ['REMOTE_ADDR' => '127.0.0.1'],
        ]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Rate limit cost must not be negative, `-1` given.');
        $middleware->process($request, $this->handler);
    }

    /**
     * Test headers are not added when disabled
     *
     * @return void
     */
    public function testNoHeaders(): void
    {
        $middleware = new RateLimitMiddleware([
            'limit' => 10,
            'window' => 60,
            'cache' => 'rate_limit_test',
            'headers' => false,
        ]);

        $request = new ServerRequest([
            'environment' => ['REMOTE_ADDR' => '127.0.0.1'],
        ]);

        $response = $middleware->process($request, $this->handler);
        $this->assertFalse($response->hasHeader('X-RateLimit-Limit'));
        $this->assertFalse($response->hasHeader('X-RateLimit-Remaining'));
        $this->assertFalse($response->hasHeader('X-RateLimit-Reset'));
    }

    /**
     * Test user-based identification
     *
     * @return void
     */
    public function testUserIdentification(): void
    {
        $middleware = new RateLimitMiddleware([
            'limit' => 1,
            'window' => 60,
            'identifier' => 'user',
            'cache' => 'rate_limit_test',
        ]);

        $identity = new stdClass();
        $identity->id = '123';

        $request = new ServerRequest([
            'environment' => ['REMOTE_ADDR' => '127.0.0.1'],
        ])->withAttribute('identity', $identity);

        $response = $middleware->process($request, $this->handler);
        $this->assertEquals('0', $response->getHeaderLine('X-RateLimit-Remaining'));

        // Second request should fail
        $this->expectException(TooManyRequestsException::class);
        $middleware->process($request, $this->handler);
    }

    /**
     * Test route-based identification
     *
     * @return void
     */
    public function testRouteIdentification(): void
    {
        $middleware = new RateLimitMiddleware([
            'limit' => 1,
            'window' => 60,
            'identifier' => 'route',
            'cache' => 'rate_limit_test',
        ]);

        $request = new ServerRequest([
            'environment' => ['REMOTE_ADDR' => '127.0.0.1'],
        ])->withAttribute('params', [
            'controller' => 'Users',
            'action' => 'login',
        ]);

        $response = $middleware->process($request, $this->handler);
        $this->assertEquals('0', $response->getHeaderLine('X-RateLimit-Remaining'));

        // Different route should work
        $request2 = new ServerRequest([
            'environment' => ['REMOTE_ADDR' => '127.0.0.1'],
        ])->withAttribute('params', [
            'controller' => 'Users',
            'action' => 'logout',
        ]);

        $middleware->process($request2, $this->handler);

        // Same route should fail
        $this->expectException(TooManyRequestsException::class);
        $middleware->process($request, $this->handler);
    }

    /**
     * Test proxy headers for IP detection
     *
     * @return void
     */
    public function testProxyHeadersWithTrustProxy(): void
    {
        $middleware = new RateLimitMiddleware([
            'limit' => 1,
            'window' => 60,
            'cache' => 'rate_limit_test',
            'ipHeader' => 'x-forwarded-for',
        ]);
        // Prime the ratelimiter for the client (left-most entry of the chain).
        $request = new ServerRequest([
            'environment' => [
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_X_FORWARDED_FOR' => '192.168.1.101, 10.0.0.1',
            ],
        ]);
        $resp = $middleware->process($request, $this->handler);
        $this->assertSame(200, $resp->getStatusCode());

        // Same client IP, different downstream proxy hop must resolve to the same
        // identifier and exceed the limit. Guards against keying on the full chain,
        // which an attacker could vary to bypass the limit.
        $request = new ServerRequest([
            'environment' => [
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_X_FORWARDED_FOR' => '192.168.1.101, 10.9.9.9',
            ],
        ]);
        try {
            $middleware->process($request, $this->handler);
            $this->fail('should raise');
        } catch (TooManyRequestsException $e) {
            $this->assertStringContainsString('limit exceeded', $e->getMessage());
        }
    }

    /**
     * Test proxy headers for IP detection
     *
     * @return void
     */
    public function testProxyHeadersNoTrustProxy(): void
    {
        $middleware = new RateLimitMiddleware([
            'limit' => 1,
            'window' => 60,
            'cache' => 'rate_limit_test',
        ]);
        // Prime the ratelimiter
        $request = new ServerRequest([
            'environment' => [
                'REMOTE_ADDR' => '127.0.0.1',
            ],
        ]);
        $resp = $middleware->process($request, $this->handler);
        $this->assertSame(200, $resp->getStatusCode());

        // X-Forwarded-For is not considered by default as it can be spoofed trivially.
        $request = new ServerRequest([
            'environment' => [
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_X_FORWARDED_FOR' => '192.168.1.101, 10.0.0.1',
            ],
        ]);
        try {
            $middleware->process($request, $this->handler);
            $this->fail('should raise');
        } catch (TooManyRequestsException $e) {
            $this->assertStringContainsString('limit exceeded', $e->getMessage());
        }

        // Remote-Addr as a header is also ignored.
        $request = new ServerRequest([
            'environment' => [
                'REMOTE_ADDR' => '127.0.0.1',
                'HTTP_REMOTE_ADDR' => '192.168.1.101',
            ],
        ]);
        try {
            $middleware->process($request, $this->handler);
            $this->fail('should raise');
        } catch (TooManyRequestsException $e) {
            $this->assertStringContainsString('limit exceeded', $e->getMessage());
        }
    }

    /**
     * Test that Retry-After is computed from the frozen clock
     *
     * @return void
     */
    public function testRetryAfterUsesTestNow(): void
    {
        // A multiple of the window, so the fixed window starts here.
        DateTime::setTestNow(DateTime::createFromTimestamp(1800000000 + 10));

        $middleware = new RateLimitMiddleware([
            'limit' => 1,
            'window' => 120,
            'strategy' => RateLimitMiddleware::STRATEGY_FIXED_WINDOW,
            'cache' => 'rate_limit_test',
        ]);
        $request = new ServerRequest([
            'environment' => ['REMOTE_ADDR' => '127.0.0.1'],
        ]);

        $middleware->process($request, $this->handler);
        try {
            $middleware->process($request, $this->handler);
            $this->fail('should raise');
        } catch (TooManyRequestsException $e) {
            $this->assertSame('110', $e->getHeaders()['Retry-After']);
        }
    }
}
