<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * Licensed under The MIT License
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright     Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link          https://cakephp.org CakePHP(tm) Project
 * @since         3.5.0
 * @license       https://www.opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Http\Cookie;

use Cake\Http\Client\Request as ClientRequest;
use Cake\Http\Client\Response as ClientResponse;
use Cake\Http\Cookie\Cookie;
use Cake\Http\Cookie\CookieCollection;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\TestSuite\TestCase;
use Cake\Utility\Security;
use DateTime;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Cookie collection test.
 */
class CookieCollectionTest extends TestCase
{
    public function testConstructorWithEmptyArray(): void
    {
        $collection = new CookieCollection([]);
        $this->assertCount(0, $collection);
    }

    /**
     * Test valid cookies
     */
    public function testConstructorWithCookieArray(): void
    {
        $cookies = [
            new Cookie('one', 'one'),
            new Cookie('two', 'two'),
        ];

        $collection = new CookieCollection($cookies);
        $this->assertCount(2, $collection);
    }

    public function testIteration(): void
    {
        $cookies = [
            new Cookie('remember_me', 'a'),
            new Cookie('gtm', 'b'),
            new Cookie('three', 'tree'),
        ];

        $collection = new CookieCollection($cookies);
        $names = [];
        foreach ($collection as $cookie) {
            $names[] = $cookie->getName();
        }
        $this->assertSame(['remember_me', 'gtm', 'three'], $names);
    }

    /**
     * Test adding cookies
     */
    public function testAdd(): void
    {
        $cookies = [];

        $collection = new CookieCollection($cookies);
        $this->assertCount(0, $collection);

        $remember = new Cookie('remember_me', 'a');
        $new = $collection->add($remember);
        $this->assertNotSame($new, $collection->add($remember));
        $this->assertCount(0, $collection, 'Original instance not modified');
        $this->assertCount(1, $new);
        $this->assertFalse($collection->has('remember_me'), 'Original instance not modified');
        $this->assertTrue($new->has('remember_me'));
        $this->assertSame($remember, $new->get('remember_me'));
    }

    /**
     * Cookie collections need to support duplicate cookie names because
     * of use cases in Http\Client
     */
    public function testAddDuplicates(): void
    {
        $remember = new Cookie('remember_me', 'yes');
        $rememberNo = new Cookie('remember_me', 'no', null, '/path2');
        $this->assertNotSame($remember->getId(), $rememberNo->getId(), 'Cookies should have different ids');

        $collection = new CookieCollection([]);
        $new = $collection->add($remember)->add($rememberNo);

        $this->assertCount(2, $new, 'Cookies with different ids create duplicates.');
        $this->assertNotSame($new, $collection);
        $this->assertSame($remember, $new->get('remember_me'), 'get() fetches first cookie');
    }

    /**
     * Test has()
     */
    public function testHas(): void
    {
        $cookies = [
            new Cookie('remember_me', 'a'),
            new Cookie('gtm', 'b'),
        ];

        $collection = new CookieCollection($cookies);
        $this->assertFalse($collection->has('nope'));
        $this->assertTrue($collection->has('remember_me'));
        $this->assertTrue($collection->has('REMEMBER_me'), 'case insensitive cookie names');
    }

    /**
     * Tests the magic __isset() and  __get() methods
     */
    public function testMagicIssetAndGet(): void
    {
        $cookies = [
            new Cookie('remember_me', 'a'),
            new Cookie('gtm', 'b'),
        ];

        $collection = new CookieCollection($cookies);

        $this->assertFalse(isset($collection->nope));
        $this->assertTrue(isset($collection->remember_me));
        $this->assertTrue(isset($collection->REMEMBER_me));

        $this->assertSame('a', $collection->remember_me->getValue());
        $this->assertSame('b', $collection->GTM->getValue());
        $this->assertNull($collection->nope);
    }

    /**
     * Test removing cookies
     */
    public function testRemove(): void
    {
        $cookies = [
            new Cookie('remember_me', 'a'),
            new Cookie('gtm', 'b'),
        ];

        $collection = new CookieCollection($cookies);
        $this->assertInstanceOf(Cookie::class, $collection->get('REMEMBER_me'), 'case insensitive cookie names');
        $new = $collection->remove('remember_me');
        $this->assertTrue($collection->has('remember_me'), 'old instance not modified');

        $this->assertNotSame($new, $collection);
        $this->assertFalse($new->has('remember_me'), 'should be removed');

        $this->expectException(InvalidArgumentException::class);
        $new->get('remember_me');
    }

    /**
     * Test getting cookies by name
     */
    public function testGetByName(): void
    {
        $cookies = [
            new Cookie('remember_me', 'a'),
            new Cookie('gtm', 'b'),
        ];

        $collection = new CookieCollection($cookies);
        $this->assertFalse($collection->has('nope'));
        $this->assertInstanceOf(Cookie::class, $collection->get('REMEMBER_me'), 'case insensitive cookie names');
        $this->assertInstanceOf(Cookie::class, $collection->get('remember_me'));
        $this->assertSame($cookies[0], $collection->get('remember_me'));
    }

    /**
     * Test that the constructor takes only an array of objects implementing
     * the CookieInterface
     */
    public function testConstructorWithInvalidCookieObjects(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Expected `Cake\Http\Cookie\CookieCollection[]` as $cookies but instead got `array` at index 1');
        $array = [
            new Cookie('one', 'one'),
            [],
        ];

        new CookieCollection($array);
    }

    /**
     * Test adding cookies from a response.
     */
    public function testAddFromResponse(): void
    {
        $collection = new CookieCollection();
        $request = new ServerRequest([
            'url' => '/app',
            'environment' => [
                'HTTP_HOST' => 'example.com',
            ],
        ]);
        $response = new Response()
            ->withAddedHeader('Set-Cookie', 'test=value')
            ->withAddedHeader('Set-Cookie', 'expiring=soon; Expires=Mon, 09-Jun-2031 10:18:14 GMT; Path=/; HttpOnly; Secure;')
            ->withAddedHeader('Set-Cookie', 'session=123abc; Domain=example.com')
            ->withAddedHeader('Set-Cookie', 'maxage=value; Max-Age=60; Expires=Mon, 09-Jun-2031 10:18:14 GMT;');
        $new = $collection->addFromResponse($response, $request);
        $this->assertNotSame($new, $collection, 'Should clone collection');

        $this->assertTrue($new->has('test'));
        $this->assertTrue($new->has('session'));
        $this->assertTrue($new->has('expiring'));
        $this->assertSame('value', $new->get('test')->getValue());
        $this->assertSame('123abc', $new->get('session')->getValue());
        $this->assertSame('soon', $new->get('expiring')->getValue());
        $this->assertSame('value', $new->get('maxage')->getValue());

        $this->assertSame('/', $new->get('test')->getPath(), 'cookies should inherit the directory of the request path');
        $this->assertSame('/', $new->get('expiring')->getPath(), 'path attribute should be used.');

        $this->assertNull($new->get('test')->getExpiry(), 'No expiry');
        $this->assertSame(
            '2031-06-09 10:18:14',
            $new->get('expiring')->getExpiry()->format('Y-m-d H:i:s'),
            'Has expiry',
        );
        $session = $new->get('session');
        $this->assertNull($session->getExpiry(), 'No expiry');
        $this->assertSame('example.com', $session->getDomain(), 'Has domain');

        $maxage = $new->get('maxage');
        $this->assertLessThanOrEqual(
            new DateTime('60 seconds')->format('Y-m-d H:i:s'),
            $maxage->getExpiry()->format('Y-m-d H:i:s'),
            'Has max age',
        );
    }

    /**
     * @return array<array<string>>
     */
    public static function defaultPathProvider(): array
    {
        return [
            ['', '/'],
            ['/', '/'],
            ['/login', '/'],
            ['/users/login', '/users'],
            ['/users/login/', '/users/login'],
        ];
    }

    /**
     * Test the path of cookies without a path attribute
     *
     * @link https://datatracker.ietf.org/doc/html/rfc6265#section-5.1.4
     */
    #[DataProvider('defaultPathProvider')]
    public function testAddFromResponseDefaultPath(string $requestPath, string $expected): void
    {
        $response = new ClientResponse(['Set-Cookie: test=value']);
        $collection = (new CookieCollection())->addFromResponse($response, new ClientRequest('http://example.com' . $requestPath));

        $this->assertSame($expected, $collection->get('test')->getPath());
    }

    /**
     * Test that a cookie set on login is sent to the other pages
     */
    public function testAddFromResponseThenAddToRequest(): void
    {
        $response = new ClientResponse(['Set-Cookie: session=abc']);
        $collection = (new CookieCollection())->addFromResponse($response, new ClientRequest('http://example.com/users/login'));

        $request = $collection->addToRequest(new ClientRequest('http://example.com/users/profile'));
        $this->assertSame('session=abc', $request->getHeaderLine('Cookie'));

        $request = $collection->addToRequest(new ClientRequest('http://example.com/'));
        $this->assertFalse($request->hasHeader('Cookie'));
    }

    /**
     * @return array<array<mixed>>
     */
    public static function pathMatchProvider(): array
    {
        return [
            ['/app', '/app', true],
            ['/app', '/app/', true],
            ['/app', '/app/articles', true],
            ['/app/', '/app/articles', true],
            ['/', '/app', true],
            ['/app', '/application', false],
            ['/app/', '/app', false],
            ['/app', '/', false],
        ];
    }

    /**
     * Test that cookies are only sent to their path and the paths below it
     */
    #[DataProvider('pathMatchProvider')]
    public function testAddToRequestPathMatch(string $cookiePath, string $requestPath, bool $expected): void
    {
        $collection = new CookieCollection([new Cookie('test', 'value', null, $cookiePath, 'example.com')]);
        $request = $collection->addToRequest(new ClientRequest('http://example.com' . $requestPath));

        $this->assertSame($expected, $request->hasHeader('Cookie'));
    }

    /**
     * Test adding cookies that contain URL encoded data
     */
    public function testAddFromResponseValueUrldecodeData(): void
    {
        $collection = new CookieCollection();
        $request = new ServerRequest([
            'url' => '/app',
        ]);
        $response = new Response()
            ->withAddedHeader('Set-Cookie', 'test=val%3Bue; Path=/example; Secure;');
        $new = $collection->addFromResponse($response, $request);
        $this->assertTrue($new->has('test'));

        $test = $new->get('test');
        $this->assertSame('val;ue', $test->getValue());
        $this->assertSame('/example', $test->getPath());
    }

    /**
     * Test adding cookies from a response ignores empty headers
     */
    public function testAddFromResponseIgnoreEmpty(): void
    {
        $collection = new CookieCollection();
        $request = new ServerRequest([
            'url' => '/app',
        ]);
        $response = new Response()
            ->withAddedHeader('Set-Cookie', '');
        $new = $collection->addFromResponse($response, $request);
        $this->assertCount(0, $new, 'no cookies parsed');
    }

    /**
     * Test adding cookies from a response ignores expired cookies
     */
    public function testAddFromResponseIgnoreExpired(): void
    {
        $collection = new CookieCollection();
        $request = new ServerRequest([
            'url' => '/app',
        ]);
        $response = new Response()
            ->withAddedHeader('Set-Cookie', 'test=value')
            ->withAddedHeader('Set-Cookie', 'expired=soon; Expires=Wed, 09-Jun-2012 10:18:14 GMT; Path=/;');
        $new = $collection->addFromResponse($response, $request);
        $this->assertFalse($new->has('expired'), 'Should drop expired cookies');
    }

    /**
     * Test adding cookies from a response removes existing cookies if
     * the new response marks them as expired.
     */
    public function testAddFromResponseRemoveExpired(): void
    {
        $collection = new CookieCollection([
            new Cookie('expired', 'not yet', null, '/', 'example.com'),
        ]);
        $request = new ServerRequest([
            'url' => '/app',
            'environment' => [
                'HTTP_HOST' => 'example.com',
            ],
        ]);
        $response = new Response()
            ->withAddedHeader('Set-Cookie', 'test=value')
            ->withAddedHeader('Set-Cookie', 'expired=soon; Expires=Wed, 09-Jun-2012 10:18:14 GMT; Path=/;');
        $new = $collection->addFromResponse($response, $request);
        $this->assertFalse($new->has('expired'), 'Should drop expired cookies');
    }

    /**
     * Test adding cookies from a response with bad expires values
     */
    public function testAddFromResponseInvalidExpires(): void
    {
        $collection = new CookieCollection();
        $request = new ServerRequest([
            'url' => '/app',
        ]);
        $response = new Response()
            ->withAddedHeader('Set-Cookie', 'test=value')
            ->withAddedHeader('Set-Cookie', 'expired=no; Expires=1w; Path=/; HttpOnly; Secure;');
        $new = $collection->addFromResponse($response, $request);
        $this->assertTrue($new->has('test'));
        $this->assertTrue($new->has('expired'));
        $expired = $new->get('expired');
        $this->assertNull($expired->getExpiry());
    }

    /**
     * Test adding cookies from responses updates cookie values.
     */
    public function testAddFromResponseUpdateExisting(): void
    {
        $collection = new CookieCollection([
            new Cookie('key', 'old value', null, '/', 'example.com'),
        ]);
        $request = new ServerRequest([
            'url' => '/',
            'environment' => [
                'HTTP_HOST' => 'example.com',
            ],
        ]);
        $response = new Response()->withAddedHeader('Set-Cookie', 'key=new value');
        $new = $collection->addFromResponse($response, $request);
        $this->assertTrue($new->has('key'));
        $this->assertSame('new value', $new->get('key')->getValue());
    }

    /**
     * Test adding cookies from a response requires domain matches
     */
    public function testAddFromResponseDomainMatch(): void
    {
        $collection = new CookieCollection();
        $request = new ServerRequest([
            'url' => '/app',
            'environment' => [
                'HTTP_HOST' => 'foo.example.com',
            ],
        ]);
        $response = new Response()
            ->withAddedHeader('Set-Cookie', 'match=yes; Domain=example.com')
            ->withAddedHeader('Set-Cookie', 'nope=nope; Domain=evil.com');
        $new = $collection->addFromResponse($response, $request);
        $this->assertNotSame($new, $collection, 'Should clone collection');

        $this->assertTrue($new->has('match'), 'should contain matching domain');
        $this->assertFalse($new->has('nope'), 'should not contain cookie from evil.com');

        $collection = new CookieCollection();
        $request = new ServerRequest([
            'url' => '/app',
            'environment' => [
                'HTTP_HOST' => 'example.com',
            ],
        ]);
        $response = new Response()
            ->withAddedHeader('Set-Cookie', 'match=yes; Domain=foo.example.com')
            ->withAddedHeader('Set-Cookie', 'nope=nope; Domain=badexample.com');
        $new = $collection->addFromResponse($response, $request);
        $this->assertNotSame($new, $collection, 'Should clone collection');

        $this->assertFalse($new->has('match'), 'parent hosts cannot set child-domain cookies');
        $this->assertFalse($new->has('nope'), 'should not contain cookie from badexample.com');
    }

    /**
     * Test that a leading dot in the domain attribute doesn't prevent the cookie from being stored
     */
    public function testAddFromResponseDomainLeadingDot(): void
    {
        $request = new ClientRequest('http://www.example.com/login');
        $response = (new Response())
            ->withAddedHeader('Set-Cookie', 'match=yes; Domain=.example.com; Path=/')
            ->withAddedHeader('Set-Cookie', 'other=no; Domain=.other.example.com; Path=/')
            ->withAddedHeader('Set-Cookie', 'suffix=no; Domain=.ample.com; Path=/')
            ->withAddedHeader('Set-Cookie', 'evil=no; Domain=.evil.com; Path=/');

        $collection = (new CookieCollection())->addFromResponse($response, $request);
        $this->assertCount(1, $collection);
        $this->assertTrue($collection->has('match'));

        $request = $collection->addToRequest(new ClientRequest('http://api.example.com/users'));
        $this->assertSame('match=yes', $request->getHeaderLine('Cookie'));
    }

    /**
     * Test that a domain attribute with only a dot doesn't match a host with a trailing dot
     */
    public function testAddFromResponseDomainOnlyDot(): void
    {
        $request = new ClientRequest('http://www.example.com./login');
        $response = (new Response())
            ->withAddedHeader('Set-Cookie', 'dot=no; Domain=.; Path=/');

        $collection = (new CookieCollection())->addFromResponse($response, $request);
        $this->assertCount(0, $collection);
    }

    /**
     * Test adding cookies from the collection to request.
     */
    public function testAddToRequest(): void
    {
        $collection = new CookieCollection();
        $collection = $collection
            ->add(new Cookie('default', '1', null, '/', 'example.com'))
            ->add(new Cookie('api', 'A', null, '/api', 'example.com'))
            ->add(new Cookie('blog', 'b', null, '/blog', 'blog.example.com'))
            ->add(new Cookie('expired', 'ex', new DateTime('-2 seconds'), '/', 'example.com'));
        $request = new ClientRequest('http://example.com/api');
        $request = $collection->addToRequest($request);
        $this->assertSame('default=1; api=A', $request->getHeaderLine('Cookie'));

        $request = new ClientRequest('http://example.com/');
        $request = $collection->addToRequest($request);
        $this->assertSame('default=1', $request->getHeaderLine('Cookie'));

        $request = new ClientRequest('http://example.com');
        $request = $collection->addToRequest($request);
        $this->assertSame('default=1', $request->getHeaderLine('Cookie'));

        $request = new ClientRequest('http://example.com/blog');
        $request = $collection->addToRequest($request);
        $this->assertSame('default=1', $request->getHeaderLine('Cookie'), 'domain matching should apply');

        $request = new ClientRequest('http://foo.blog.example.com/blog');
        $request = $collection->addToRequest($request);
        $this->assertSame('default=1; blog=b', $request->getHeaderLine('Cookie'));
    }

    /**
     * Test adding cookies from the collection to request.
     */
    public function testAddToRequestSubdomain(): void
    {
        $collection = new CookieCollection();
        $collection = $collection
            ->add(new Cookie('bad', '1', null, '/', 'example.com'))
            ->add(new Cookie('include', 'A', null, '/', 'notexample.com'));
        $request = new ClientRequest('http://notexample.com/api');
        $request = $collection->addToRequest($request);
        $this->assertSame('include=A', $request->getHeaderLine('Cookie'));

        $collection = new CookieCollection();
        $collection = $collection
            ->add(new Cookie('bad', '1', null, '/', 'notapi.example.com'))
            ->add(new Cookie('include', 'A', null, '/', 'api.example.com'));
        $request = new ClientRequest('http://api.example.com/api');
        $request = $collection->addToRequest($request);
        $this->assertSame('include=A', $request->getHeaderLine('Cookie'));
    }

    /**
     * Test adding no cookies
     */
    public function testAddToRequestNoCookies(): void
    {
        $collection = new CookieCollection();
        $request = new ClientRequest('http://example.com/api');
        $request = $collection->addToRequest($request);
        $this->assertFalse($request->hasHeader('Cookie'), 'No header should be set.');
    }

    /**
     * Testing the cookie size limit warning
     */
    public function testCookieSizeWarning(): void
    {
        $this->expectWarningMessageMatches('/The cookie `default` exceeds the recommended maximum cookie length of 4096 bytes.*/', function (): void {
            $string = Security::insecureRandomBytes(9000);
            $collection = new CookieCollection();
            $collection = $collection
                ->add(new Cookie('default', $string, null, '/', 'example.com'));
            $request = new ClientRequest('http://example.com/api');
            $collection->addToRequest($request);
        });
    }

    /**
     * Test adding cookies from the collection to request.
     */
    public function testAddToRequestExtraCookies(): void
    {
        $collection = new CookieCollection();
        $collection = $collection
            ->add(new Cookie('api', 'A', null, '/api', 'example.com'))
            ->add(new Cookie('blog', 'b', null, '/blog', 'blog.example.com'))
            ->add(new Cookie('expired', 'ex', new DateTime('-2 seconds'), '/', 'example.com'));
        $request = new ClientRequest('http://example.com/api');
        $request = $collection->addToRequest($request, ['b' => 'B']);
        $this->assertSame('b=B; api=A', $request->getHeaderLine('Cookie'));

        $request = new ClientRequest('http://example.com/api');
        $request = $collection->addToRequest($request, ['api' => 'custom']);
        $this->assertSame('api=custom', $request->getHeaderLine('Cookie'), 'Extra cookies overwrite values in jar');
    }

    /**
     * Test adding cookies ignores leading dot
     */
    public function testAddToRequestLeadingDot(): void
    {
        $collection = new CookieCollection();
        $collection = $collection
            ->add(new Cookie('public', 'b', null, '/', '.example.com'));
        $request = new ClientRequest('http://example.com/blog');
        $request = $collection->addToRequest($request);
        $this->assertSame('public=b', $request->getHeaderLine('Cookie'));
    }

    /**
     * Test adding cookies checks the secure crumb
     */
    public function testAddToRequestSecureCrumb(): void
    {
        $collection = new CookieCollection();
        $collection = $collection
            ->add(new Cookie('secret', 'A', null, '/', 'example.com', true))
            ->add(new Cookie('public', 'b', null, '/', '.example.com', false));
        $request = new ClientRequest('https://example.com/api');
        $request = $collection->addToRequest($request);
        $this->assertSame('secret=A; public=b', $request->getHeaderLine('Cookie'));

        // no HTTPS set.
        $request = new ClientRequest('http://example.com/api');
        $request = $collection->addToRequest($request);
        $this->assertSame('public=b', $request->getHeaderLine('Cookie'));
    }

    /**
     * test createFromHeader() building cookies from a header string.
     */
    public function testCreateFromHeader(): void
    {
        $header = [
            'http=name; HttpOnly; Secure;',
            'expires=expiring; Expires=Mon, 17-Apr-2023 10:22:22; Path=/api; HttpOnly; Secure;',
            'expired=expired; version=1; Expires=Wed, 15-Jun-2015 10:22:22;',
            'secure=value; Expires=Mon, 17-Apr-2023 10:22:22; Secure=true; SameSite=none',
            '=invalid-name; Path=/',
            '7=numeric',
        ];
        $cookies = CookieCollection::createFromHeader($header);
        $this->assertCount(5, $cookies, 'Cookies with an invalid name should not be present');
        $this->assertTrue($cookies->has('http'));
        $this->assertTrue($cookies->has('expires'));
        $this->assertFalse($cookies->has('version'));
        $this->assertTrue($cookies->has('expired'), 'Expired cookies should be present');
        $this->assertTrue($cookies->get('secure')->isSecure());
        $this->assertTrue($cookies->has('7'));
    }

    /**
     * test createFromServerRequest() building cookies from a header string.
     */
    public function testCreateFromServerRequest(): void
    {
        $request = new ServerRequest([
            'cookies' => [
                'name' => 'val',
                'cakephp' => 'rocks',
                '123' => 'a integer key cookie',
            ],
        ]);
        $cookies = CookieCollection::createFromServerRequest($request);
        $this->assertCount(3, $cookies);
        $this->assertTrue($cookies->has('name'));
        $this->assertTrue($cookies->has('cakephp'));
        $this->assertTrue($cookies->has('123'));

        $cookie = $cookies->get('name');
        $this->assertSame('val', $cookie->getValue());
        $this->assertSame('/', $cookie->getPath());
        $this->assertSame('', $cookie->getDomain(), 'No domain on request cookies');

        $cookie = $cookies->get('123');
        $this->assertSame('a integer key cookie', $cookie->getValue());
    }

    public function testHostOnlyCookiesStayOnTheirOriginalHost(): void
    {
        $source = new ClientRequest('https://example.com/');
        $jar = new CookieCollection()->addFromResponse(
            new Response()->withHeader('Set-Cookie', 'session=secret; Path=/'),
            $source,
        );
        $this->assertSame('session=secret', $jar->addToRequest($source, [])->getHeaderLine('Cookie'));
        $child = new ClientRequest('https://child.example.com/');
        $this->assertSame('', $jar->addToRequest($child, [])->getHeaderLine('Cookie'));
        $jar = $jar->addFromResponse(
            new Response()->withHeader('Set-Cookie', 'session=shared; Domain=example.com; Path=/'),
            $source,
        );
        $this->assertSame('session=shared', $jar->addToRequest($child, [])->getHeaderLine('Cookie'));
        $jar = $jar->addFromResponse(new Response()->withHeader('Set-Cookie', 'session=private; Path=/'), $source);
        $this->assertSame('', $jar->addToRequest($child, [])->getHeaderLine('Cookie'));
        $this->assertSame('', $jar->remove('session')->addToRequest($source, [])->getHeaderLine('Cookie'));
    }

    public function testCookiePathsRespectDirectoryBoundaries(): void
    {
        $jar = new CookieCollection()->addFromResponse(
            new Response()->withHeader('Set-Cookie', 'session=secret; Path=/account'),
            new ClientRequest('https://example.com/'),
        );
        foreach (['/account', '/account/item'] as $path) {
            $this->assertSame('session=secret', $jar->addToRequest(new ClientRequest('https://example.com' . $path), [])
                ->getHeaderLine('Cookie'));
        }
        $this->assertSame('', $jar->addToRequest(new ClientRequest('https://example.com/accounting'), [])
            ->getHeaderLine('Cookie'));
    }

    public function testDefaultCookiePathUsesRequestDirectory(): void
    {
        $jar = new CookieCollection()->addFromResponse(
            new Response()->withHeader('Set-Cookie', ['session=secret', 'other=value; Path=relative']),
            new ClientRequest('https://example.com/folder/page'),
        );
        $this->assertSame('/folder', $jar->get('session')->getPath());
        $this->assertSame('/folder', $jar->get('other')->getPath());
        $this->assertSame('session=secret; other=value', $jar->addToRequest(new ClientRequest('https://example.com/folder/next'), [])
            ->getHeaderLine('Cookie'));
        $this->assertSame('', $jar->addToRequest(new ClientRequest('https://example.com/other'), [])->getHeaderLine('Cookie'));
    }

    public function testClientCookieParsingDoesNotInheritServerCookieDomainDefaults(): void
    {
        $domain = new Cookie('default')->getDomain();
        Cookie::setDefaults(['domain' => 'global.example']);
        try {
            $jar = new CookieCollection()->addFromResponse(
                new Response()->withHeader('Set-Cookie', 'session=secret; Path=/'),
                new ClientRequest('https://example.com/'),
            );
            $this->assertTrue($jar->has('session'));
            $this->assertSame('example.com', $jar->get('session')->getDomain());
            $this->assertSame('', $jar->addToRequest(new ClientRequest('https://child.example.com/'), [])->getHeaderLine('Cookie'));
        } finally {
            Cookie::setDefaults(['domain' => $domain]);
        }
    }
}
