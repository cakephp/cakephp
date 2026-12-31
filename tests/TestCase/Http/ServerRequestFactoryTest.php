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
 * @license       https://opensource.org/licenses/mit-license.php MIT License
 */
namespace Cake\Test\TestCase\Http;

use Cake\Core\Configure;
use Cake\Http\Exception\BadRequestException;
use Cake\Http\ServerRequest;
use Cake\Http\ServerRequestFactory;
use Cake\Http\Session;
use Cake\Http\UploadedFile;
use Cake\Http\Uri;
use Cake\TestSuite\TestCase;
use InvalidArgumentException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Uri\Rfc3986\Uri as Rfc3986Uri;

/**
 * Test case for the server factory.
 */
class ServerRequestFactoryTest extends TestCase
{
    public function testReplaceSessionWithoutMergingFilesAgain(): void
    {
        $file = Mockery::mock(UploadedFileInterface::class);
        $files = ['pictures' => [$file]];
        $source = new ServerRequest(['post' => $files, 'files' => $files]);
        $session = new Session();
        $request = ServerRequestFactory::fromPsr7($source, $session);

        $this->assertSame($files, $request->getParsedBody());
        $this->assertSame($session, $request->getSession());
        $this->assertNotSame($source->getFlash(), $request->getFlash());
    }

    public function testPsr7RequestNormalization(): void
    {
        Configure::write('App.base', '/shop');
        $source = Mockery::mock(ServerRequestInterface::class);
        $source->allows([
            'getMethod' => 'POST',
            'getUri' => new Uri(new Rfc3986Uri('https://example.org/shop/articles/42')),
            'getServerParams' => [],
            'getHeaders' => [],
            'getBody' => new ServerRequest(['input' => ''])->getBody(),
            'getParsedBody' => ['_method' => 'DELETE', 'id' => 42],
            'getQueryParams' => [],
            'getCookieParams' => [],
            'getAttributes' => ['base' => '', 'webroot' => '/'],
            'getUploadedFiles' => [],
        ]);
        $source->allows('getRequestTarget')->andReturn('/shop/articles/42', '/shop/articles/42', '*');
        $source->allows('getProtocolVersion')->andReturn('1.1', '2.0', '3.0');
        $server = $_SERVER;
        $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        try {
            foreach (['1.1', '2', '3'] as $protocol) {
                $request = ServerRequestFactory::fromPsr7($source);
                $this->assertSame('DELETE', $request->getMethod());
                $this->assertSame('POST', $request->getEnv('ORIGINAL_REQUEST_METHOD'));
                $this->assertSame(['id' => 42], $request->getParsedBody());
                $this->assertSame('/articles/42', $request->getUri()->getPath());
                $this->assertSame($protocol === '3' ? '*' : '/articles/42', $request->getRequestTarget());
                $this->assertSame('/shop', $request->getAttribute('base'));
                $this->assertSame('/shop/', $request->getAttribute('webroot'));
                $this->assertSame($protocol, $request->getProtocolVersion());
                $this->assertFalse($request->is('ajax'));
                $this->assertFalse($request->hasHeader('X-Requested-With'));
            }
        } finally {
            $_SERVER = $server;
        }
    }

    public function testFromPsr7DoesNotRecreateHostHeader(): void
    {
        $source = Mockery::mock(ServerRequestInterface::class);
        $source->allows([
            'getMethod' => 'GET',
            'getUri' => new Uri(new Rfc3986Uri('https://example.org:8443/path')),
            'getServerParams' => ['HTTP_HOST' => 'example.org:8443'],
            'getProtocolVersion' => '1.1',
            'getRequestTarget' => '/path',
            'getBody' => new ServerRequest(['input' => ''])->getBody(),
            'getParsedBody' => null,
            'getQueryParams' => [],
            'getCookieParams' => [],
            'getAttributes' => [],
            'getUploadedFiles' => [],
        ]);
        $source->allows('getHeaders')->andReturn([], ['Host' => ['proxy.example.com']]);

        $request = ServerRequestFactory::fromPsr7($source);
        $this->assertFalse($request->hasHeader('Host'));
        $this->assertNull($request->host());
        $this->assertSame('example.org', $request->getUri()->getHost());
        $this->assertSame('8443', $request->port());

        $request = ServerRequestFactory::fromPsr7($source);
        $this->assertSame('proxy.example.com', $request->host());
        $this->assertSame('example.org', $request->getUri()->getHost());
    }

    public function testFromPsr7FileOnlyBody(): void
    {
        $file = Mockery::mock(UploadedFileInterface::class);
        $source = Mockery::mock(ServerRequestInterface::class);
        $source->allows([
            'getMethod' => 'PATCH',
            'getUri' => new Uri(new Rfc3986Uri('https://example.org/path')),
            'getServerParams' => [],
            'getProtocolVersion' => '1.1',
            'getHeaders' => [],
            'getRequestTarget' => '/path',
            'getBody' => new ServerRequest(['input' => ''])->getBody(),
            'getParsedBody' => null,
            'getQueryParams' => [],
            'getCookieParams' => [],
            'getAttributes' => [],
        ]);
        $source->allows('getUploadedFiles')->andReturn(['attachment' => $file], []);

        $request = ServerRequestFactory::fromPsr7($source);
        $this->assertSame($file, $request->getUploadedFile('attachment'));
        $this->assertSame($file, $request->getData('attachment'));

        // Without files, an unparsed body stays unparsed.
        $request = ServerRequestFactory::fromPsr7($source);
        $this->assertNull($request->getParsedBody());
    }

    public function testFromPsr7(): void
    {
        $source = Mockery::mock(ServerRequestInterface::class);
        $body = new ServerRequest(['input' => 'raw'])->getBody();
        $file = Mockery::mock(UploadedFileInterface::class);
        $source->allows([
            'getMethod' => 'PATCH',
            'getUri' => new Uri(new Rfc3986Uri('https://example.org:8443/path?q=1')),
            'getServerParams' => ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_AUTHORIZATION' => 'old'],
            'getProtocolVersion' => '2',
            'getHeaders' => ['Host' => ['example.org:8443'], 'X-Test' => ['one', 'two']],
            'getRequestTarget' => '/path?q=1',
            'getBody' => $body,
            'getParsedBody' => ['title' => 'new', 'pictures' => [$file]],
            'getQueryParams' => ['q' => '1'],
            'getCookieParams' => ['key' => 'value'],
            'getAttributes' => ['tenant' => 42],
            'getUploadedFiles' => ['image' => $file, 'pictures' => [$file]],
        ]);

        $session = new Session();
        $request = ServerRequestFactory::fromPsr7($source, $session);
        $this->assertSame($session, $request->getSession());
        $this->assertSame('PATCH', $request->getMethod());
        $this->assertSame('https', $request->scheme());
        $this->assertSame('example.org:8443', $request->host());
        $this->assertSame('8443', $request->port());
        $this->assertSame('127.0.0.1', $request->clientIp());
        $this->assertSame('2', $request->getProtocolVersion());
        $this->assertSame('/path?q=1', $request->getRequestTarget());
        $this->assertSame(['one', 'two'], $request->getHeader('X-Test'));
        $this->assertFalse($request->hasHeader('Authorization'));
        $this->assertSame($body, $request->getBody());
        $this->assertSame('new', $request->getData('title'));
        $this->assertSame('1', $request->getQuery('q'));
        $this->assertSame('value', $request->getCookie('key'));
        $this->assertSame(42, $request->getAttribute('tenant'));
        $this->assertSame([$file], $request->getData('pictures'));
        $this->assertSame($file, $request->getUploadedFile('image'));
        $this->assertSame($file, $request->getData('image'));
    }

    public function testCreateServerRequestWithAdaptedNativeUri(): void
    {
        $request = new ServerRequestFactory()->createServerRequest('GET', new Uri(new Rfc3986Uri('https://example.com/a%2fb')));
        $this->assertSame('https://example.com/a%2fb', (string)$request->getUri());
    }

    /**
     * Test fromGlobals reads super globals
     */
    public function testFromGlobalsSuperGlobals(): void
    {
        $post = [
            'title' => 'custom',
        ];
        $files = [
            'image' => [
                'tmp_name' => __FILE__,
                'error' => 0,
                'name' => 'cats.png',
                'type' => 'image/png',
                'size' => 2112,
            ],
        ];
        $cookies = ['key' => 'value'];
        $query = ['query' => 'string'];
        $res = ServerRequestFactory::fromGlobals([], $query, $post, $cookies, $files);
        $this->assertSame($cookies['key'], $res->getCookie('key'));
        $this->assertSame($query['query'], $res->getQuery('query'));
        $this->assertArrayHasKey('title', $res->getData());
        $this->assertArrayHasKey('image', $res->getData());
        $this->assertCount(1, $res->getUploadedFiles());

        /** @var \Psr\Http\Message\UploadedFileInterface $expected */
        $expected = $res->getData('image');
        $this->assertInstanceOf(UploadedFileInterface::class, $expected);
        $this->assertSame($files['image']['size'], $expected->getSize());
        $this->assertSame($files['image']['error'], $expected->getError());
        $this->assertSame($files['image']['name'], $expected->getClientFilename());
        $this->assertSame($files['image']['type'], $expected->getClientMediaType());
    }

    public function testFromGlobalsUriScheme(): void
    {
        $server = [
            'DOCUMENT_ROOT' => '/cake/repo/webroot',
            'PHP_SELF' => '/index.php',
            'REQUEST_URI' => '/posts/add',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'REMOTE_ADDR' => '8.8.8.8',
        ];
        $request = ServerRequestFactory::fromGlobals($server);

        $this->assertSame('http', $request->scheme());
        $this->assertSame('http', $request->getUri()->getScheme());

        $request->setTrustedProxies(['8.8.8.8']);
        $this->assertSame('https', $request->scheme());
        $this->assertSame('https', $request->getUri()->getScheme());
    }

    /**
     * Test fromGlobals includes the session
     */
    #[PreserveGlobalState(false)]
    #[RunInSeparateProcess]
    public function testFromGlobalsUrlSession(): void
    {
        Configure::write('App.base', '/basedir');
        $server = [
            'DOCUMENT_ROOT' => '/cake/repo/branches/1.2.x.x/webroot',
            'PHP_SELF' => '/index.php',
            'REQUEST_URI' => '/posts/add',
        ];
        $res = ServerRequestFactory::fromGlobals($server);
        $session = $res->getAttribute('session');
        $this->assertInstanceOf(Session::class, $session);
        $this->assertSame('/basedir/', ini_get('session.cookie_path'), 'Needs trailing / for cookie to work');
    }

    /**
     * Test fromGlobals with App.base defined.
     */
    public function testFromGlobalsUrlBaseDefined(): void
    {
        Configure::write('App.base', 'basedir');
        $server = [
            'DOCUMENT_ROOT' => '/cake/repo/branches/1.2.x.x/webroot',
            'PHP_SELF' => '/index.php',
            'REQUEST_URI' => '/posts/add',
        ];
        $res = ServerRequestFactory::fromGlobals($server);
        $this->assertSame('basedir', $res->getAttribute('base'));
        $this->assertSame('basedir/', $res->getAttribute('webroot'));
        $this->assertSame('/posts/add', $res->getUri()->getPath());
    }

    /**
     * Test fromGlobals with urlencoded path separators
     */
    public function testFromGlobalsUrlEncoded(): void
    {
        $server = [
            'DOCUMENT_ROOT' => '/cake/repo/branches/webroot',
            'PHP_SELF' => '/index.php',
            'REQUEST_URI' => '/posts%2fadd',
        ];
        $res = ServerRequestFactory::fromGlobals($server);

        $this->assertSame('', $res->getAttribute('base'));
        $this->assertSame('/', $res->getAttribute('webroot'));
        $this->assertSame('/posts%2fadd', $res->getUri()->getPath());
    }

    /**
     * Test fromGlobals with mod-rewrite server configuration.
     */
    public function testFromGlobalsUrlModRewrite(): void
    {
        Configure::write('App.baseUrl', false);

        $server = [
            'DOCUMENT_ROOT' => '/cake/repo/branches',
            'PHP_SELF' => '/urlencode me/webroot/index.php',
            'REQUEST_URI' => '/posts/view/1',
        ];
        $res = ServerRequestFactory::fromGlobals($server);

        $this->assertSame('/urlencode%20me', $res->getAttribute('base'));
        $this->assertSame('/urlencode%20me/', $res->getAttribute('webroot'));
        $this->assertSame('/posts/view/1', $res->getUri()->getPath());

        $request = ServerRequestFactory::fromGlobals([
            'DOCUMENT_ROOT' => '/cake/repo/branches',
            'PHP_SELF' => '/1.2.x.x/webroot/index.php',
            'REQUEST_URI' => '/posts/view/1',
        ]);
        $this->assertSame('/1.2.x.x', $request->getAttribute('base'));
        $this->assertSame('/1.2.x.x/', $request->getAttribute('webroot'));
        $this->assertSame('/posts/view/1', $request->getRequestTarget());

        $request = ServerRequestFactory::fromGlobals([
            'DOCUMENT_ROOT' => '/cake/repo/branches/1.2.x.x/test/',
            'PHP_SELF' => '/webroot/index.php',
        ]);

        $this->assertSame('', $request->getAttribute('base'));
        $this->assertSame('/', $request->getAttribute('webroot'));

        $request = ServerRequestFactory::fromGlobals([
            'DOCUMENT_ROOT' => '/some/apps/where',
            'PHP_SELF' => '/webroot/index.php',
        ]);

        $this->assertSame('', $request->getAttribute('base'));
        $this->assertSame('/', $request->getAttribute('webroot'));

        Configure::write('App.dir', 'auth');

        $request = ServerRequestFactory::fromGlobals([
            'DOCUMENT_ROOT' => '/cake/repo/branches',
            'PHP_SELF' => '/demos/webroot/index.php',
        ]);

        $this->assertSame('/demos', $request->getAttribute('base'));
        $this->assertSame('/demos/', $request->getAttribute('webroot'));

        Configure::write('App.dir', 'code');

        $request = ServerRequestFactory::fromGlobals([
            'DOCUMENT_ROOT' => '/Library/WebServer/Documents',
            'PHP_SELF' => '/clients/PewterReport/webroot/index.php',
        ]);

        $this->assertSame('/clients/PewterReport', $request->getAttribute('base'));
        $this->assertSame('/clients/PewterReport/', $request->getAttribute('webroot'));
    }

    public function testBaseUrlwithModRewriteAlias(): void
    {
        Configure::write('App.base', '/control');

        $request = ServerRequestFactory::fromGlobals([
            'DOCUMENT_ROOT' => '/home/aplusnur/public_html',
            'PHP_SELF' => '/control/index.php',
        ]);

        $this->assertSame('/control', $request->getAttribute('base'));
        $this->assertSame('/control/', $request->getAttribute('webroot'));

        Configure::write('App.base', false);
        Configure::write('App.dir', 'affiliate');
        Configure::write('App.webroot', 'newaffiliate');

        $request = ServerRequestFactory::fromGlobals([
            'DOCUMENT_ROOT' => '/var/www/abtravaff/html',
            'PHP_SELF' => '/newaffiliate/index.php',
        ]);

        $this->assertSame('', $request->getAttribute('base'));
        $this->assertSame('/', $request->getAttribute('webroot'));
    }

    /**
     * Test base, webroot, URL and here parsing when there is URL rewriting but
     * CakePHP gets called with index.php in URL nonetheless.
     *
     * The request instance generated should not have index.php stripped from its Uri.
     *
     * Tests uri with
     *
     * - index.php/
     * - index.php/apples/
     * - index.php?%3C%3E?
     * - index.php/bananas/eat/tasty_banana
     */
    public function testBaseUrlWithModRewriteAndIndexPhp(): void
    {
        $request = ServerRequestFactory::fromGlobals([
            'DOCUMENT_ROOT' => '/cakephp/webroot',
            'PHP_SELF' => '/cakephp/webroot/index.php',
        ]);

        $this->assertSame('/cakephp', $request->getAttribute('base'));
        $this->assertSame('/cakephp/', $request->getAttribute('webroot'));
        $this->assertSame('/', $request->getRequestTarget());

        $request = ServerRequestFactory::fromGlobals([
            'REQUEST_URI' => '/cakephp/index.php/',
            'PHP_SELF' => '/cakephp/webroot/index.php/',
            'PATH_INFO' => '/',
        ]);

        $this->assertSame('/cakephp', $request->getAttribute('base'));
        $this->assertSame('/cakephp/', $request->getAttribute('webroot'));
        $this->assertSame('/index.php/', $request->getRequestTarget());

        $request = ServerRequestFactory::fromGlobals([
            'REQUEST_URI' => '/cakephp/index.php/apples',
            'PHP_SELF' => '/cakephp/webroot/index.php/apples',
            'PATH_INFO' => '/apples',
        ]);

        $this->assertSame('/cakephp', $request->getAttribute('base'));
        $this->assertSame('/cakephp/', $request->getAttribute('webroot'));
        $this->assertSame('/index.php/apples', $request->getRequestTarget());

        $request = ServerRequestFactory::fromGlobals([
            'QUERY_STRING' => '%3C%3E?',
            'REQUEST_URI' => '/cakephp/index.php?%3C%3E?',
            'PHP_SELF' => '/cakephp/webroot/index.php',
            'SCRIPT_NAME' => '/filepath/cakephp/webroot/index.php',
        ]);

        $this->assertSame('/cakephp', $request->getAttribute('base'));
        $this->assertSame('/cakephp/', $request->getAttribute('webroot'));
        $this->assertSame('/index.php?%3C%3E?', $request->getRequestTarget());
        $this->assertSame('%3C%3E?', $request->getUri()->getQuery());

        $request = ServerRequestFactory::fromGlobals([
            'REQUEST_URI' => '/cakephp/index.php/bananas/eat/tasty_banana',
            'PHP_SELF' => '/cakephp/webroot/index.php/bananas/eat/tasty_banana',
            'PATH_INFO' => '/bananas/eat/tasty_banana',
        ]);

        $this->assertSame('/cakephp', $request->getAttribute('base'));
        $this->assertSame('/cakephp/', $request->getAttribute('webroot'));
        $this->assertSame('/index.php/bananas/eat/tasty_banana', $request->getRequestTarget());
    }

    /**
     * Test fromGlobals with mod-rewrite in the root dir.
     */
    public function testFromGlobalsUrlModRewriteRootDir(): void
    {
        $server = [
            'DOCUMENT_ROOT' => '/cake/repo/branches/1.2.x.x/webroot',
            'PHP_SELF' => '/index.php',
            'REQUEST_URI' => '/posts/add',
        ];
        $res = ServerRequestFactory::fromGlobals($server);

        $this->assertSame('', $res->getAttribute('base'));
        $this->assertSame('/', $res->getAttribute('webroot'));
        $this->assertSame('/posts/add', $res->getUri()->getPath());
    }

    /**
     * Test fromGlobals with App.baseUrl defined implying no
     * mod-rewrite and no virtual path.
     */
    public function testFromGlobalsUrlNoModRewriteWebrootDir(): void
    {
        Configure::write('App', [
            'dir' => 'app',
            'webroot' => 'www',
            'base' => false,
            'baseUrl' => '/cake/index.php',
        ]);
        $server = [
            'DOCUMENT_ROOT' => '/Users/markstory/Sites',
            'SCRIPT_FILENAME' => '/Users/markstory/Sites/cake/www/index.php',
            'PHP_SELF' => '/cake/www/index.php/posts/index',
            'REQUEST_URI' => '/cake/www/index.php',
        ];
        $res = ServerRequestFactory::fromGlobals($server);

        $this->assertSame('/cake/www/', $res->getAttribute('webroot'));
        $this->assertSame('/cake/index.php', $res->getAttribute('base'));
        $this->assertSame('/', $res->getUri()->getPath());
    }

    /**
     * Test fromGlobals with App.baseUrl defined implying no
     * mod-rewrite
     */
    public function testFromGlobalsUrlNoModRewrite(): void
    {
        Configure::write('App', [
            'dir' => 'app',
            'webroot' => 'webroot',
            'base' => false,
            'baseUrl' => '/cake/index.php',
        ]);
        $server = [
            'DOCUMENT_ROOT' => '/Users/markstory/Sites',
            'SCRIPT_FILENAME' => '/Users/markstory/Sites/cake/index.php',
            'PHP_SELF' => '/cake/index.php/posts/index',
            'REQUEST_URI' => '/cake/index.php/posts/index',
        ];
        $res = ServerRequestFactory::fromGlobals($server);

        $this->assertSame('/cake/webroot/', $res->getAttribute('webroot'));
        $this->assertSame('/cake/index.php', $res->getAttribute('base'));
        $this->assertSame('/posts/index', $res->getUri()->getPath());
    }

    /**
     * Test fromGlobals with App.baseUrl defined implying no
     * mod-rewrite in the root dir.
     */
    public function testFromGlobalsUrlNoModRewriteRootDir(): void
    {
        Configure::write('App', [
            'dir' => 'cake',
            'webroot' => 'webroot',
            'base' => false,
            'baseUrl' => '/index.php',
        ]);
        $server = [
            'DOCUMENT_ROOT' => '/Users/markstory/Sites/cake',
            'SCRIPT_FILENAME' => '/Users/markstory/Sites/cake/index.php',
            'PHP_SELF' => '/index.php/posts/add',
            'REQUEST_URI' => '/index.php/posts/add',
        ];
        $res = ServerRequestFactory::fromGlobals($server);

        $this->assertSame('/webroot/', $res->getAttribute('webroot'));
        $this->assertSame('/index.php', $res->getAttribute('base'));
        $this->assertSame('/posts/add', $res->getUri()->getPath());
    }

    /**
     * Check that a sub-directory containing app|webroot doesn't get mishandled when re-writing is off.
     */
    public function testBaseUrlWithAppAndWebrootInDirname(): void
    {
        Configure::write('App.baseUrl', '/approval/index.php');

        $request = ServerRequestFactory::fromGlobals([
            'DOCUMENT_ROOT' => '/Users/markstory/Sites/',
            'SCRIPT_FILENAME' => '/Users/markstory/Sites/approval/index.php',
        ]);
        $this->assertSame('/approval/index.php', $request->getAttribute('base'));
        $this->assertSame('/approval/webroot/', $request->getAttribute('webroot'));

        Configure::write('App.baseUrl', '/webrootable/index.php');

        $request = ServerRequestFactory::fromGlobals([
            'DOCUMENT_ROOT' => '/Users/markstory/Sites/',
            'SCRIPT_FILENAME' => '/Users/markstory/Sites/webrootable/index.php',
        ]);
        $this->assertSame('/webrootable/index.php', $request->getAttribute('base'));
        $this->assertSame('/webrootable/webroot/', $request->getAttribute('webroot'));
    }

    public function testBaseUrlAndWebrootWithBaseUrl(): void
    {
        Configure::write('App.dir', 'App');
        Configure::write('App.baseUrl', '/App/webroot/index.php');

        $request = ServerRequestFactory::fromGlobals();
        $this->assertSame('/App/webroot/index.php', $request->getAttribute('base'));
        $this->assertSame('/App/webroot/', $request->getAttribute('webroot'));

        Configure::write('App.baseUrl', '/App/webroot/test.php');
        $request = ServerRequestFactory::fromGlobals();
        $this->assertSame('/App/webroot/test.php', $request->getAttribute('base'));
        $this->assertSame('/App/webroot/', $request->getAttribute('webroot'));

        Configure::write('App.baseUrl', '/App/index.php');
        $request = ServerRequestFactory::fromGlobals();
        $this->assertSame('/App/index.php', $request->getAttribute('base'));
        $this->assertSame('/App/webroot/', $request->getAttribute('webroot'));

        Configure::write('App.baseUrl', '/CakeBB/App/webroot/index.php');
        $request = ServerRequestFactory::fromGlobals();
        $this->assertSame('/CakeBB/App/webroot/index.php', $request->getAttribute('base'));
        $this->assertSame('/CakeBB/App/webroot/', $request->getAttribute('webroot'));

        Configure::write('App.baseUrl', '/CakeBB/App/index.php');
        $request = ServerRequestFactory::fromGlobals();

        $this->assertSame('/CakeBB/App/index.php', $request->getAttribute('base'));
        $this->assertSame('/CakeBB/App/webroot/', $request->getAttribute('webroot'));

        Configure::write('App.baseUrl', '/CakeBB/index.php');
        $request = ServerRequestFactory::fromGlobals();

        $this->assertSame('/CakeBB/index.php', $request->getAttribute('base'));
        $this->assertSame('/CakeBB/webroot/', $request->getAttribute('webroot'));

        Configure::write('App.baseUrl', '/dbhauser/index.php');
        $request = ServerRequestFactory::fromGlobals([
            'DOCUMENT_ROOT' => '/kunden/homepages/4/d181710652/htdocs/joomla',
            'SCRIPT_FILENAME' => '/kunden/homepages/4/d181710652/htdocs/joomla/dbhauser/index.php',
        ]);

        $this->assertSame('/dbhauser/index.php', $request->getAttribute('base'));
        $this->assertSame('/dbhauser/webroot/', $request->getAttribute('webroot'));
    }

    /**
     * Test that a request with a . in the main GET parameter is filtered out.
     * PHP changes GET parameter keys containing dots to _.
     */
    public function testGetParamsWithDot(): void
    {
        $request = ServerRequestFactory::fromGlobals([
            'PHP_SELF' => '/webroot/index.php',
            'REQUEST_URI' => '/posts/index/add.add',
        ]);
        $this->assertSame('', $request->getAttribute('base'));
        $this->assertEquals([], $request->getQueryParams());

        $request = ServerRequestFactory::fromGlobals([
            'PHP_SELF' => '/cake_dev/webroot/index.php',
            'REQUEST_URI' => '/cake_dev/posts/index/add.add',
        ]);
        $this->assertSame('/cake_dev', $request->getAttribute('base'));
        $this->assertEquals([], $request->getQueryParams());
    }

    /**
     * Test that a request with urlencoded bits in the main GET parameter are filtered out.
     */
    public function testGetParamWithUrlencodedElement(): void
    {
        $request = ServerRequestFactory::fromGlobals([
            'PHP_SELF' => '/webroot/index.php',
            'REQUEST_URI' => '/posts/add/%E2%88%82%E2%88%82',
        ]);
        $this->assertSame('', $request->getAttribute('base'));
        $this->assertEquals([], $request->getQueryParams());

        $request = ServerRequestFactory::fromGlobals([
            'PHP_SELF' => '/cake_dev/webroot/index.php',
            'REQUEST_URI' => '/cake_dev/posts/add/%E2%88%82%E2%88%82',
        ]);
        $this->assertSame('/cake_dev', $request->getAttribute('base'));
        $this->assertEquals([], $request->getQueryParams());
    }

    /**
     * Generator for environment configurations
     *
     * @return array Environment array
     */
    public static function environmentGenerator(): array
    {
        return [
            [
                'IIS - No rewrite base path',
                [
                    'App' => [
                        'base' => false,
                        'baseUrl' => '/index.php',
                        'dir' => 'TestApp',
                        'webroot' => 'webroot',
                    ],
                    'SERVER' => [
                        'SCRIPT_NAME' => '/index.php',
                        'PATH_TRANSLATED' => 'C:\\Inetpub\\wwwroot',
                        'QUERY_STRING' => '',
                        'REQUEST_URI' => '/index.php',
                        'URL' => '/index.php',
                        'SCRIPT_FILENAME' => 'C:\\Inetpub\\wwwroot\\index.php',
                        'ORIG_PATH_INFO' => '/index.php',
                        'PATH_INFO' => '',
                        'ORIG_PATH_TRANSLATED' => 'C:\\Inetpub\\wwwroot\\index.php',
                        'DOCUMENT_ROOT' => 'C:\\Inetpub\\wwwroot',
                        'PHP_SELF' => '/index.php',
                    ],
                ],
                [
                    'base' => '/index.php',
                    'webroot' => '/webroot/',
                    'url' => '',
                ],
            ],
            [
                'IIS - No rewrite with path, no PHP_SELF',
                [
                    'App' => [
                        'base' => false,
                        'baseUrl' => '/index.php?',
                        'dir' => 'TestApp',
                        'webroot' => 'webroot',
                    ],
                    'SERVER' => [
                        'QUERY_STRING' => '/posts/add',
                        'REQUEST_URI' => '/index.php?/posts/add',
                        'PHP_SELF' => '',
                        'URL' => '/index.php?/posts/add',
                        'DOCUMENT_ROOT' => 'C:\\Inetpub\\wwwroot',
                        'argv' => ['/posts/add'],
                        'argc' => 1,
                    ],
                ],
                [
                    'url' => 'posts/add',
                    'base' => '/index.php?',
                    'webroot' => '/webroot/',
                ],
            ],
            [
                'IIS - No rewrite sub dir 2',
                [
                    'App' => [
                        'base' => false,
                        'baseUrl' => '/site/index.php',
                        'dir' => 'TestApp',
                        'webroot' => 'webroot',
                    ],
                    'SERVER' => [
                        'SCRIPT_NAME' => '/site/index.php',
                        'PATH_TRANSLATED' => 'C:\\Inetpub\\wwwroot',
                        'QUERY_STRING' => '',
                        'REQUEST_URI' => '/site/index.php',
                        'URL' => '/site/index.php',
                        'SCRIPT_FILENAME' => 'C:\\Inetpub\\wwwroot\\site\\index.php',
                        'DOCUMENT_ROOT' => 'C:\\Inetpub\\wwwroot',
                        'PHP_SELF' => '/site/index.php',
                        'argv' => [],
                        'argc' => 0,
                    ],
                ],
                [
                    'url' => '',
                    'base' => '/site/index.php',
                    'webroot' => '/site/webroot/',
                ],
            ],
            [
                'IIS - No rewrite sub dir 2 with path',
                [
                    'App' => [
                        'base' => false,
                        'baseUrl' => '/site/index.php',
                        'dir' => 'TestApp',
                        'webroot' => 'webroot',
                    ],
                    'SERVER' => [
                        'SCRIPT_NAME' => '/site/index.php',
                        'PATH_TRANSLATED' => 'C:\\Inetpub\\wwwroot',
                        'QUERY_STRING' => '/posts/add',
                        'REQUEST_URI' => '/site/index.php/posts/add',
                        'URL' => '/site/index.php/posts/add',
                        'ORIG_PATH_TRANSLATED' => 'C:\\Inetpub\\wwwroot\\site\\index.php',
                        'DOCUMENT_ROOT' => 'C:\\Inetpub\\wwwroot',
                        'PHP_SELF' => '/site/index.php/posts/add',
                        'argv' => ['/posts/add'],
                        'argc' => 1,
                    ],
                ],
                [
                    'url' => 'posts/add',
                    'base' => '/site/index.php',
                    'webroot' => '/site/webroot/',
                ],
            ],
            [
                'Apache - No rewrite, document root set to webroot, requesting path',
                [
                    'App' => [
                        'base' => false,
                        'baseUrl' => '/index.php',
                        'dir' => 'TestApp',
                        'webroot' => 'webroot',
                    ],
                    'SERVER' => [
                        'DOCUMENT_ROOT' => '/Library/WebServer/Documents/site/App/webroot',
                        'SCRIPT_FILENAME' => '/Library/WebServer/Documents/site/App/webroot/index.php',
                        'QUERY_STRING' => '',
                        'REQUEST_URI' => '/index.php/posts/index',
                        'SCRIPT_NAME' => '/index.php',
                        'PATH_INFO' => '/posts/index',
                        'PHP_SELF' => '/index.php/posts/index',
                    ],
                ],
                [
                    'url' => 'posts/index',
                    'base' => '/index.php',
                    'webroot' => '/',
                ],
            ],
            [
                'Apache - No rewrite, document root set to webroot, requesting root',
                [
                    'App' => [
                        'base' => false,
                        'baseUrl' => '/index.php',
                        'dir' => 'TestApp',
                        'webroot' => 'webroot',
                    ],
                    'SERVER' => [
                        'DOCUMENT_ROOT' => '/Library/WebServer/Documents/site/App/webroot',
                        'SCRIPT_FILENAME' => '/Library/WebServer/Documents/site/App/webroot/index.php',
                        'QUERY_STRING' => '',
                        'REQUEST_URI' => '/index.php',
                        'SCRIPT_NAME' => '/index.php',
                        'PATH_INFO' => '',
                        'PHP_SELF' => '/index.php',
                    ],
                ],
                [
                    'url' => '',
                    'base' => '/index.php',
                    'webroot' => '/',
                ],
            ],
            [
                'Apache - No rewrite, document root set above top level cake dir, requesting path',
                [
                    'App' => [
                        'base' => false,
                        'baseUrl' => '/site/index.php',
                        'dir' => 'TestApp',
                        'webroot' => 'webroot',
                    ],
                    'SERVER' => [
                        'SERVER_NAME' => 'localhost',
                        'DOCUMENT_ROOT' => '/Library/WebServer/Documents',
                        'SCRIPT_FILENAME' => '/Library/WebServer/Documents/site/index.php',
                        'REQUEST_URI' => '/site/index.php/posts/index',
                        'SCRIPT_NAME' => '/site/index.php',
                        'PATH_INFO' => '/posts/index',
                        'PHP_SELF' => '/site/index.php/posts/index',
                    ],
                ],
                [
                    'url' => 'posts/index',
                    'base' => '/site/index.php',
                    'webroot' => '/site/webroot/',
                ],
            ],
            [
                'Apache - No rewrite, document root set above top level cake dir, request root, no PATH_INFO',
                [
                    'App' => [
                        'base' => false,
                        'baseUrl' => '/site/index.php',
                        'dir' => 'TestApp',
                        'webroot' => 'webroot',
                    ],
                    'SERVER' => [
                        'SERVER_NAME' => 'localhost',
                        'DOCUMENT_ROOT' => '/Library/WebServer/Documents',
                        'SCRIPT_FILENAME' => '/Library/WebServer/Documents/site/index.php',
                        'REQUEST_URI' => '/site/index.php/',
                        'SCRIPT_NAME' => '/site/index.php',
                        'PHP_SELF' => '/site/index.php/',
                    ],
                ],
                [
                    'url' => '',
                    'base' => '/site/index.php',
                    'webroot' => '/site/webroot/',
                ],
            ],
            [
                'Apache - No rewrite, document root set above top level cake dir, request path, with GET',
                [
                    'App' => [
                        'base' => false,
                        'baseUrl' => '/site/index.php',
                        'dir' => 'TestApp',
                        'webroot' => 'webroot',
                    ],
                    'GET' => ['a' => 'b', 'c' => 'd'],
                    'SERVER' => [
                        'SERVER_NAME' => 'localhost',
                        'DOCUMENT_ROOT' => '/Library/WebServer/Documents',
                        'SCRIPT_FILENAME' => '/Library/WebServer/Documents/site/index.php',
                        'REQUEST_URI' => '/site/index.php/posts/index?a=b&c=d',
                        'SCRIPT_NAME' => '/site/index.php',
                        'PATH_INFO' => '/posts/index',
                        'PHP_SELF' => '/site/index.php/posts/index',
                        'QUERY_STRING' => 'a=b&c=d',
                    ],
                ],
                [
                    'urlParams' => ['a' => 'b', 'c' => 'd'],
                    'url' => 'posts/index',
                    'base' => '/site/index.php',
                    'webroot' => '/site/webroot/',
                ],
            ],
            [
                'Apache - w/rewrite, document root set above top level cake dir, request root, no PATH_INFO',
                [
                    'App' => [
                        'base' => false,
                        'baseUrl' => false,
                        'dir' => 'TestApp',
                        'webroot' => 'webroot',
                    ],
                    'SERVER' => [
                        'SERVER_NAME' => 'localhost',
                        'DOCUMENT_ROOT' => '/Library/WebServer/Documents',
                        'SCRIPT_FILENAME' => '/Library/WebServer/Documents/site/index.php',
                        'REQUEST_URI' => '/site/',
                        'SCRIPT_NAME' => '/site/webroot/index.php',
                        'PHP_SELF' => '/site/webroot/index.php',
                    ],
                ],
                [
                    'url' => '',
                    'base' => '/site',
                    'webroot' => '/site/',
                ],
            ],
            [
                'Apache - w/rewrite, document root above top level cake dir, request root, no PATH_INFO/REQUEST_URI',
                [
                    'App' => [
                        'base' => false,
                        'baseUrl' => false,
                        'dir' => 'TestApp',
                        'webroot' => 'webroot',
                    ],
                    'SERVER' => [
                        'SERVER_NAME' => 'localhost',
                        'DOCUMENT_ROOT' => '/Library/WebServer/Documents',
                        'SCRIPT_FILENAME' => '/Library/WebServer/Documents/site/index.php',
                        'SCRIPT_NAME' => '/site/webroot/index.php',
                        'PHP_SELF' => '/site/webroot/index.php',
                        'PATH_INFO' => null,
                        'REQUEST_URI' => null,
                    ],
                ],
                [
                    'url' => '',
                    'base' => '/site',
                    'webroot' => '/site/',
                ],
            ],
            [
                'Apache - w/rewrite, document root set to webroot, request root, no PATH_INFO/REQUEST_URI',
                [
                    'App' => [
                        'base' => false,
                        'baseUrl' => false,
                        'dir' => 'TestApp',
                        'webroot' => 'webroot',
                    ],
                    'SERVER' => [
                        'SERVER_NAME' => 'localhost',
                        'DOCUMENT_ROOT' => '/Library/WebServer/Documents/site/webroot',
                        'SCRIPT_FILENAME' => '/Library/WebServer/Documents/site/webroot/index.php',
                        'SCRIPT_NAME' => '/index.php',
                        'PHP_SELF' => '/index.php',
                        'PATH_INFO' => null,
                        'REQUEST_URI' => null,
                    ],
                ],
                [
                    'url' => '',
                    'base' => '',
                    'webroot' => '/',
                ],
            ],
            [
                'Apache - w/rewrite, document root set above top level cake dir, request root, absolute REQUEST_URI',
                [
                    'App' => [
                        'base' => false,
                        'baseUrl' => false,
                        'dir' => 'TestApp',
                        'webroot' => 'webroot',
                    ],
                    'SERVER' => [
                        'SERVER_NAME' => 'localhost',
                        'DOCUMENT_ROOT' => '/Library/WebServer/Documents',
                        'SCRIPT_FILENAME' => '/Library/WebServer/Documents/site/index.php',
                        'REQUEST_URI' => '/site/posts/index',
                        'SCRIPT_NAME' => '/site/webroot/index.php',
                        'PHP_SELF' => '/site/webroot/index.php',
                    ],
                ],
                [
                    'url' => 'posts/index',
                    'base' => '/site',
                    'webroot' => '/site/',
                ],
            ],
            [
                'Nginx - w/rewrite, document root set to webroot, request root, no PATH_INFO',
                [
                    'App' => [
                        'base' => false,
                        'baseUrl' => false,
                        'dir' => 'TestApp',
                        'webroot' => 'webroot',
                    ],
                    'SERVER' => [
                        'SERVER_NAME' => 'localhost',
                        'DOCUMENT_ROOT' => '/Library/WebServer/Documents/site/webroot',
                        'SCRIPT_FILENAME' => '/Library/WebServer/Documents/site/webroot/index.php',
                        'SCRIPT_NAME' => '/index.php',
                        'PHP_SELF' => '/index.php',
                        'PATH_INFO' => null,
                        'REQUEST_URI' => '/posts/add',
                    ],
                ],
                [
                    'url' => 'posts/add',
                    'base' => '',
                    'webroot' => '/',
                    'urlParams' => [],
                ],
            ],
            [
                'Nginx - w/rewrite, document root set above top level cake dir, request root, no PATH_INFO, base parameter set',
                [
                    'App' => [
                        'base' => false,
                        'baseUrl' => false,
                        'dir' => 'app',
                        'webroot' => 'webroot',
                    ],
                    'SERVER' => [
                        'SERVER_NAME' => 'localhost',
                        'DOCUMENT_ROOT' => '/Library/WebServer/Documents',
                        'SCRIPT_FILENAME' => '/Library/WebServer/Documents/site/App/webroot/index.php',
                        'SCRIPT_NAME' => '/site/app/webroot/index.php',
                        'PHP_SELF' => '/site/webroot/index.php',
                        'PATH_INFO' => null,
                        'REQUEST_URI' => '/site/posts/add',
                    ],
                ],
                [
                    'url' => 'posts/add',
                    'base' => '/site',
                    'webroot' => '/site/',
                    'urlParams' => [],
                ],
            ],
        ];
    }

    #[DataProvider('environmentGenerator')]
    public function testEnvironmentDetection(string $name, array $data, array $expected): void
    {
        if (isset($data['App'])) {
            Configure::write('App', $data['App']);
        }

        $request = ServerRequestFactory::fromGlobals(
            $data['SERVER'] ?? null,
            $data['GET'] ?? null,
        );
        $uri = $request->getUri();

        $this->assertSame('/' . $expected['url'], $uri->getPath(), 'Uri->getPath() is incorrect');
        $this->assertEquals($expected['base'], $request->getAttribute('base'), 'base is incorrect');
        $this->assertEquals($expected['webroot'], $request->getAttribute('webroot'), 'webroot is incorrect');

        if (isset($expected['urlParams'])) {
            $this->assertEquals($expected['urlParams'], $request->getQueryParams(), 'GET param mismatch');
        }
    }

    public function testFormUrlEncodedBodyParsing(): void
    {
        $data = [
            'Article' => ['title'],
        ];
        $request = ServerRequestFactory::fromGlobals([
            'REQUEST_METHOD' => 'PUT',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded; charset=UTF-8',
            'CAKEPHP_INPUT' => 'Article[]=title',
        ]);
        $this->assertEquals($data, $request->getData());

        $data = ['one' => 1, 'two' => 'three'];
        $request = ServerRequestFactory::fromGlobals([
            'REQUEST_METHOD' => 'PUT',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded; charset=UTF-8',
            'CAKEPHP_INPUT' => 'one=1&two=three',
        ]);
        $this->assertEquals($data, $request->getData());

        $request = ServerRequestFactory::fromGlobals([
            'REQUEST_METHOD' => 'DELETE',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded; charset=UTF-8',
            'CAKEPHP_INPUT' => 'Article[title]=Testing&action=update',
        ]);
        $expected = [
            'Article' => ['title' => 'Testing'],
            'action' => 'update',
        ];
        $this->assertEquals($expected, $request->getData());

        $data = [
            'Article' => ['title'],
            'Tag' => ['Tag' => [1, 2]],
        ];
        $request = ServerRequestFactory::fromGlobals([
            'REQUEST_METHOD' => 'PATCH',
            'CONTENT_TYPE' => 'application/x-www-form-urlencoded; charset=UTF-8',
            'CAKEPHP_INPUT' => 'Article[]=title&Tag[Tag][]=1&Tag[Tag][]=2',
        ]);
        $this->assertEquals($data, $request->getData());
    }

    /**
     * Test method overrides coming in from POST data.
     */
    public function testMethodOverrides(): void
    {
        $post = ['_method' => 'POST'];
        $request = ServerRequestFactory::fromGlobals([], [], $post);
        $this->assertSame('POST', $request->getEnv('REQUEST_METHOD'));

        $post = ['_method' => 'DELETE'];
        $request = ServerRequestFactory::fromGlobals([], [], $post);
        $this->assertSame('DELETE', $request->getEnv('REQUEST_METHOD'));

        $request = ServerRequestFactory::fromGlobals(['HTTP_X_HTTP_METHOD_OVERRIDE' => 'PUT']);
        $this->assertSame('PUT', $request->getEnv('REQUEST_METHOD'));

        $request = ServerRequestFactory::fromGlobals(['HTTP_X_HTTP_METHOD_OVERRIDE' => 'pUt']);
        $this->assertSame('PUT', $request->getEnv('REQUEST_METHOD'));

        $request = ServerRequestFactory::fromGlobals(
            ['REQUEST_METHOD' => 'POST'],
            [],
            ['_method' => 'PUT'],
        );
        $this->assertSame('PUT', $request->getEnv('REQUEST_METHOD'));
        $this->assertSame('POST', $request->getEnv('ORIGINAL_REQUEST_METHOD'));

        $post = ['_method' => 'post'];
        $request = ServerRequestFactory::fromGlobals([], [], $post);
        $this->assertSame('POST', $request->getEnv('REQUEST_METHOD'));
    }

    /**
     * Test that method overrides are normalized to upper case.
     */
    public function testMethodOverrideNormalizesCase(): void
    {
        $request = ServerRequestFactory::fromGlobals(
            ['REQUEST_METHOD' => 'POST'],
            [],
            ['_method' => 'patch', 'title' => 'foo'],
        );
        $this->assertSame('PATCH', $request->getMethod());
        $this->assertSame(['title' => 'foo'], $request->getParsedBody());

        $request = ServerRequestFactory::fromGlobals([
            'REQUEST_METHOD' => 'POST',
            'HTTP_X_HTTP_METHOD_OVERRIDE' => 'delete',
        ]);
        $this->assertSame('DELETE', $request->getMethod());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validMethodOverrideProvider(): array
    {
        return [
            // RFC 9110
            'GET' => ['GET'],
            'HEAD' => ['HEAD'],
            'POST' => ['POST'],
            'PUT' => ['PUT'],
            'DELETE' => ['DELETE'],
            'CONNECT' => ['CONNECT'],
            'OPTIONS' => ['OPTIONS'],
            'TRACE' => ['TRACE'],
            // RFC 5789
            'PATCH' => ['PATCH'],
            // WebDAV (RFC 4918, RFC 3253)
            'PROPFIND' => ['PROPFIND'],
            'PROPPATCH' => ['PROPPATCH'],
            'MKCOL' => ['MKCOL'],
            'COPY' => ['COPY'],
            'MOVE' => ['MOVE'],
            'LOCK' => ['LOCK'],
            'UNLOCK' => ['UNLOCK'],
            'VERSION-CONTROL' => ['VERSION-CONTROL'],
            'BASELINE-CONTROL' => ['BASELINE-CONTROL'],
            // Custom
            'PURGE' => ['PURGE'],
            'underscore' => ['CUSTOM_METHOD'],
            'hyphen and underscore' => ['CUSTOM_METHOD-NAME'],
        ];
    }

    /**
     * Test that valid `_method` values are accepted and upper-cased.
     */
    #[DataProvider('validMethodOverrideProvider')]
    public function testMethodOverrideValidBodyValue(string $method): void
    {
        foreach ([$method, strtolower($method)] as $value) {
            $request = ServerRequestFactory::fromGlobals(['REQUEST_METHOD' => 'POST'], [], ['_method' => $value]);
            $this->assertSame($method, $request->getMethod());
            $this->assertSame('POST', $request->getEnv('ORIGINAL_REQUEST_METHOD'));
        }
    }

    /**
     * Test that valid `X-Http-Method-Override` header values are accepted and upper-cased.
     */
    #[DataProvider('validMethodOverrideProvider')]
    public function testMethodOverrideValidHeaderValue(string $method): void
    {
        foreach ([$method, strtolower($method)] as $value) {
            $request = ServerRequestFactory::fromGlobals([
                'REQUEST_METHOD' => 'POST',
                'HTTP_X_HTTP_METHOD_OVERRIDE' => $value,
            ]);
            $this->assertSame($method, $request->getMethod());
            $this->assertSame('POST', $request->getEnv('ORIGINAL_REQUEST_METHOD'));
        }
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidMethodOverrideProvider(): array
    {
        return [
            'sql injection' => ["DELETE' OR '1'='1"],
            'digits' => ['GET1'],
            'whitespace' => ['PUT '],
            'trailing newline' => ["PUT\n"],
            'sql comment' => ['DELETE--'],
            'double hyphen' => ['VERSION--CONTROL'],
            'leading hyphen' => ['-PUT'],
            'trailing hyphen' => ['PUT-'],
            'double underscore' => ['CUSTOM__METHOD'],
            'leading underscore' => ['_PUT'],
            'trailing underscore' => ['PUT_'],
            'adjacent hyphen and underscore' => ['CUSTOM-_METHOD'],
            'empty string' => [''],
            'array' => [['PUT']],
        ];
    }

    /**
     * Test that invalid `_method` values are rejected.
     */
    #[DataProvider('invalidMethodOverrideProvider')]
    public function testMethodOverrideInvalidBodyValue(mixed $method): void
    {
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('Invalid HTTP method override.');

        ServerRequestFactory::fromGlobals(['REQUEST_METHOD' => 'POST'], [], ['_method' => $method]);
    }

    /**
     * Test that invalid `X-Http-Method-Override` header values are rejected.
     */
    public function testMethodOverrideInvalidHeaderValue(): void
    {
        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('Invalid HTTP method override.');

        ServerRequestFactory::fromGlobals([
            'REQUEST_METHOD' => 'POST',
            'HTTP_X_HTTP_METHOD_OVERRIDE' => 'GET;SELECT SLEEP(5)',
        ]);
    }

    public function testGetServerParams(): void
    {
        $vars = [
            'REQUEST_METHOD' => 'PUT',
            'HTTPS' => 'on',
        ];

        $request = ServerRequestFactory::fromGlobals($vars);
        $expected = $vars + [
            'CONTENT_TYPE' => null,
            'HTTP_CONTENT_TYPE' => null,
            'ORIGINAL_REQUEST_METHOD' => 'PUT',
            'HTTP_HOST' => 'localhost',
        ];
        $this->assertSame($expected, $request->getServerParams());
    }

    /**
     * Tests that overriding the method to GET will clean all request
     * data, to better simulate a GET request.
     */
    public function testMethodOverrideEmptyParsedBody(): void
    {
        $body = ['_method' => 'GET', 'foo' => 'bar'];
        $request = ServerRequestFactory::fromGlobals(
            ['REQUEST_METHOD' => 'POST'],
            [],
            $body,
        );
        $this->assertEmpty($request->getParsedBody());

        $request = ServerRequestFactory::fromGlobals(
            [
                'REQUEST_METHOD' => 'POST',
                'HTTP_X_HTTP_METHOD_OVERRIDE' => 'GET',
            ],
            [],
            ['foo' => 'bar'],
        );
        $this->assertEmpty($request->getParsedBody());
    }

    /**
     * Tests the default file upload merging behavior.
     */
    public function testFromGlobalsWithFiles(): void
    {
        $files = [
            'file' => [
                'name' => 'file.txt',
                'type' => 'text/plain',
                'tmp_name' => __FILE__,
                'error' => 0,
                'size' => 1234,
            ],
        ];
        $request = ServerRequestFactory::fromGlobals(null, null, null, null, $files);

        /** @var \Cake\Http\UploadedFile $expected */
        $expected = $request->getData('file');
        $this->assertSame($files['file']['size'], $expected->getSize());
        $this->assertSame($files['file']['error'], $expected->getError());
        $this->assertSame($files['file']['name'], $expected->getClientFilename());
        $this->assertSame($files['file']['type'], $expected->getClientMediaType());
    }

    /**
     * Test processing files with `file` field names.
     */
    public function testFilesNested(): void
    {
        $files = [
            'image_main' => [
                'name' => ['file' => 'born on.txt'],
                'type' => ['file' => 'text/plain'],
                'tmp_name' => ['file' => __FILE__],
                'error' => ['file' => 0],
                'size' => ['file' => 17_178],
            ],
            0 => [
                'name' => ['image' => 'scratch.text'],
                'type' => ['image' => 'text/plain'],
                'tmp_name' => ['image' => __FILE__],
                'error' => ['image' => 0],
                'size' => ['image' => 1490],
            ],
            'pictures' => [
                'name' => [
                    0 => ['file' => 'a-file.png'],
                    1 => ['file' => 'a-moose.png'],
                ],
                'type' => [
                    0 => ['file' => 'image/png'],
                    1 => ['file' => 'image/jpg'],
                ],
                'tmp_name' => [
                    0 => ['file' => __FILE__],
                    1 => ['file' => __FILE__],
                ],
                'error' => [
                    0 => ['file' => 0],
                    1 => ['file' => 0],
                ],
                'size' => [
                    0 => ['file' => 17_188],
                    1 => ['file' => 2010],
                ],
            ],
        ];

        $post = [
            'pictures' => [
                0 => ['name' => 'A cat'],
                1 => ['name' => 'A moose'],
            ],
            0 => [
                'name' => 'A dog',
            ],
        ];

        $request = ServerRequestFactory::fromGlobals(null, null, $post, null, $files);
        $expected = [
            'image_main' => [
                'file' => new UploadedFile(
                    __FILE__,
                    17_178,
                    0,
                    'born on.txt',
                    'text/plain',
                ),
            ],
            'pictures' => [
                0 => [
                    'name' => 'A cat',
                    'file' => new UploadedFile(
                        __FILE__,
                        17_188,
                        0,
                        'a-file.png',
                        'image/png',
                    ),
                ],
                1 => [
                    'name' => 'A moose',
                    'file' => new UploadedFile(
                        __FILE__,
                        2010,
                        0,
                        'a-moose.png',
                        'image/jpg',
                    ),
                ],
            ],
            0 => [
                'name' => 'A dog',
                'image' => new UploadedFile(
                    __FILE__,
                    1490,
                    0,
                    'scratch.text',
                    'text/plain',
                ),
            ],
        ];
        $this->assertEquals($expected, $request->getData());

        $uploads = $request->getUploadedFiles();
        $this->assertCount(3, $uploads);
        $this->assertArrayHasKey(0, $uploads);
        $this->assertSame('scratch.text', $uploads[0]['image']->getClientFilename());

        $this->assertArrayHasKey('pictures', $uploads);
        $this->assertSame('a-file.png', $uploads['pictures'][0]['file']->getClientFilename());
        $this->assertSame('a-moose.png', $uploads['pictures'][1]['file']->getClientFilename());

        $this->assertArrayHasKey('image_main', $uploads);
        $this->assertSame('born on.txt', $uploads['image_main']['file']->getClientFilename());
    }

    /**
     * Test processing a file input with no .'s in it.
     */
    public function testFilesFlat(): void
    {
        $files = [
            'birth_cert' => [
                'name' => 'born on.txt',
                'type' => 'application/octet-stream',
                'tmp_name' => __FILE__,
                'error' => 0,
                'size' => 123,
            ],
        ];

        $request = ServerRequestFactory::fromGlobals([], [], [], [], $files);
        $this->assertInstanceOf(UploadedFileInterface::class, $request->getData()['birth_cert']);

        $uploads = $request->getUploadedFiles();
        $this->assertCount(1, $uploads);
        $this->assertArrayHasKey('birth_cert', $uploads);
        $this->assertSame('born on.txt', $uploads['birth_cert']->getClientFilename());
        $this->assertSame(0, $uploads['birth_cert']->getError());
        $this->assertSame('application/octet-stream', $uploads['birth_cert']->getClientMediaType());
        $this->assertSame(123, $uploads['birth_cert']->getSize());
    }

    /**
     * Test that files in the 0th index work.
     */
    public function testFilesZeroithIndex(): void
    {
        $files = [
            0 => [
                'name' => 'cake_sqlserver_patch.patch',
                'type' => 'text/plain',
                'tmp_name' => __FILE__,
                'error' => 0,
                'size' => 6271,
            ],
        ];

        $request = ServerRequestFactory::fromGlobals([], [], [], [], $files);
        $this->assertInstanceOf(UploadedFileInterface::class, $request->getData()[0]);

        $uploads = $request->getUploadedFiles();
        $this->assertCount(1, $uploads);
        $this->assertSame($files[0]['name'], $uploads[0]->getClientFilename());
    }

    /**
     * Tests that file uploads are merged into the post data as objects instead of as arrays.
     */
    public function testFilesAsObjectsInRequestData(): void
    {
        $files = [
            'flat' => [
                'name' => 'flat.txt',
                'type' => 'text/plain',
                'tmp_name' => __FILE__,
                'error' => 0,
                'size' => 1,
            ],
            'nested' => [
                'name' => ['file' => 'nested.txt'],
                'type' => ['file' => 'text/plain'],
                'tmp_name' => ['file' => __FILE__],
                'error' => ['file' => 0],
                'size' => ['file' => 12],
            ],
            0 => [
                'name' => 'numeric.txt',
                'type' => 'text/plain',
                'tmp_name' => __FILE__,
                'error' => 0,
                'size' => 123,
            ],
            1 => [
                'name' => ['file' => 'numeric-nested.txt'],
                'type' => ['file' => 'text/plain'],
                'tmp_name' => ['file' => __FILE__],
                'error' => ['file' => 0],
                'size' => ['file' => 1234],
            ],
            'deep' => [
                'name' => [
                    0 => ['file' => 'deep-1.txt'],
                    1 => ['file' => 'deep-2.txt'],
                ],
                'type' => [
                    0 => ['file' => 'text/plain'],
                    1 => ['file' => 'text/plain'],
                ],
                'tmp_name' => [
                    0 => ['file' => __FILE__],
                    1 => ['file' => __FILE__],
                ],
                'error' => [
                    0 => ['file' => 0],
                    1 => ['file' => 0],
                ],
                'size' => [
                    0 => ['file' => 12_345],
                    1 => ['file' => 123_456],
                ],
            ],
        ];

        $post = [
            'flat' => ['existing'],
            'nested' => [
                'name' => 'nested',
                'file' => ['existing'],
            ],
            'deep' => [
                0 => [
                    'name' => 'deep 1',
                    'file' => ['existing'],
                ],
                1 => [
                    'name' => 'deep 2',
                ],
            ],
            1 => [
                'name' => 'numeric nested',
            ],
        ];

        $expected = [
            'flat' => new UploadedFile(
                __FILE__,
                1,
                0,
                'flat.txt',
                'text/plain',
            ),
            'nested' => [
                'name' => 'nested',
                'file' => new UploadedFile(
                    __FILE__,
                    12,
                    0,
                    'nested.txt',
                    'text/plain',
                ),
            ],
            'deep' => [
                0 => [
                    'name' => 'deep 1',
                    'file' => new UploadedFile(
                        __FILE__,
                        12_345,
                        0,
                        'deep-1.txt',
                        'text/plain',
                    ),
                ],
                1 => [
                    'name' => 'deep 2',
                    'file' => new UploadedFile(
                        __FILE__,
                        123_456,
                        0,
                        'deep-2.txt',
                        'text/plain',
                    ),
                ],
            ],
            0 => new UploadedFile(
                __FILE__,
                123,
                0,
                'numeric.txt',
                'text/plain',
            ),
            1 => [
                'name' => 'numeric nested',
                'file' => new UploadedFile(
                    __FILE__,
                    1234,
                    0,
                    'numeric-nested.txt',
                    'text/plain',
                ),
            ],
        ];

        $request = ServerRequestFactory::fromGlobals([], [], $post, [], $files);

        $this->assertEquals($expected, $request->getData());
    }

    /**
     * Test that already normalized file specifications nested under plain
     * (non-file) keys are traversed.
     */
    public function testFilesNestedUnderPlainKeys(): void
    {
        $files = [
            'my-form' => [
                'details' => [
                    'avatar' => [
                        'tmp_name' => 'phpUxcOty',
                        'name' => 'my-avatar.png',
                        'size' => 90_996,
                        'type' => 'image/png',
                        'error' => 0,
                    ],
                ],
            ],
        ];

        $request = ServerRequestFactory::fromGlobals([], [], [], [], $files);
        $uploads = $request->getUploadedFiles();

        $this->assertCount(1, $uploads);
        $avatar = $uploads['my-form']['details']['avatar'];
        $this->assertInstanceOf(UploadedFileInterface::class, $avatar);
        $this->assertSame('my-avatar.png', $avatar->getClientFilename());
        $this->assertSame('image/png', $avatar->getClientMediaType());
        $this->assertSame(90_996, $avatar->getSize());
        $this->assertSame(0, $avatar->getError());
    }

    /**
     * Test multiple files with numeric indices nested under plain keys.
     */
    public function testFilesNestedUnderPlainKeysWithNumericIndices(): void
    {
        $files = [
            'my-form' => [
                'details' => [
                    'avatars' => [
                        'tmp_name' => [
                            0 => 'abc123',
                            1 => 'duck123',
                            2 => 'goose123',
                        ],
                        'name' => [
                            0 => 'file1.txt',
                            1 => 'file2.txt',
                            2 => 'file3.txt',
                        ],
                        'size' => [
                            0 => 100,
                            1 => 240,
                            2 => 750,
                        ],
                        'type' => [
                            0 => 'plain/txt',
                            1 => 'image/jpg',
                            2 => 'image/png',
                        ],
                        'error' => [
                            0 => 0,
                            1 => 0,
                            2 => 0,
                        ],
                    ],
                ],
            ],
        ];

        $request = ServerRequestFactory::fromGlobals([], [], [], [], $files);
        $avatars = $request->getUploadedFiles()['my-form']['details']['avatars'];

        $this->assertCount(3, $avatars);
        $this->assertSame('file1.txt', $avatars[0]->getClientFilename());
        $this->assertSame('file2.txt', $avatars[1]->getClientFilename());
        $this->assertSame('file3.txt', $avatars[2]->getClientFilename());
        $this->assertSame(240, $avatars[1]->getSize());
        $this->assertSame('image/png', $avatars[2]->getClientMediaType());
    }

    /**
     * Test a leading numeric index which moves the tmp_name/size/etc fields
     * further up the array tree, with additional nesting below.
     */
    public function testFilesDenormalizedNestedTreeOfIndices(): void
    {
        $files = [
            'slide-shows' => [
                'tmp_name' => [
                    0 => [
                        'slides' => [
                            0 => '/tmp/phpYzdqkD',
                            1 => '/tmp/phpYzdfgh',
                        ],
                    ],
                ],
                'error' => [
                    0 => [
                        'slides' => [
                            0 => 0,
                            1 => 0,
                        ],
                    ],
                ],
                'name' => [
                    0 => [
                        'slides' => [
                            0 => 'foo.txt',
                            1 => 'bar.txt',
                        ],
                    ],
                ],
                'size' => [
                    0 => [
                        'slides' => [
                            0 => 123,
                            1 => 200,
                        ],
                    ],
                ],
                'type' => [
                    0 => [
                        'slides' => [
                            0 => 'text/plain',
                            1 => 'text/plain',
                        ],
                    ],
                ],
            ],
        ];

        $request = ServerRequestFactory::fromGlobals([], [], [], [], $files);
        $slides = $request->getUploadedFiles()['slide-shows'][0]['slides'];

        $this->assertCount(2, $slides);
        $this->assertSame('foo.txt', $slides[0]->getClientFilename());
        $this->assertSame('bar.txt', $slides[1]->getClientFilename());
        $this->assertSame(200, $slides[1]->getSize());
    }

    /**
     * Test that nested associative file specifications only yield the actual files.
     */
    public function testFilesNestedAssociativeReturnsOnlyActualFiles(): void
    {
        $files = [
            'fooFiles' => [
                'tmp_name' => ['file' => 'php://temp'],
                'size' => ['file' => 0],
                'error' => ['file' => 0],
                'name' => ['file' => 'foo.bar'],
                'type' => ['file' => 'text/plain'],
            ],
        ];

        $request = ServerRequestFactory::fromGlobals([], [], [], [], $files);
        $uploads = $request->getUploadedFiles();

        $this->assertCount(1, $uploads['fooFiles']);
        $this->assertEquals(
            ['fooFiles' => ['file' => new UploadedFile('php://temp', 0, 0, 'foo.bar', 'text/plain')]],
            $uploads,
        );
    }

    /**
     * Test that UploadedFileInterface instances in the files array are kept as is.
     */
    public function testFilesWithUploadedFileInstances(): void
    {
        $file = new UploadedFile(__FILE__, 123, UPLOAD_ERR_OK, 'file.txt', 'text/plain');
        $nested = new UploadedFile(__FILE__, 456, UPLOAD_ERR_OK, 'nested.txt', 'text/plain');

        $request = ServerRequestFactory::fromGlobals([], [], [], [], [
            'file' => $file,
            'form' => ['nested' => $nested],
        ]);
        $uploads = $request->getUploadedFiles();

        $this->assertSame($file, $uploads['file']);
        $this->assertSame($nested, $uploads['form']['nested']);
    }

    /**
     * Test passing invalid files list structure.
     */
    public function testFilesWithInvalidStructure(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid value in files specification');

        ServerRequestFactory::fromGlobals([], [], [], [], [
            [
                'invalid' => [
                    'data',
                ],
            ],
        ]);
    }

    public function testCreateServerRequest(): void
    {
        $factory = new ServerRequestFactory();
        $request = $factory->createServerRequest('GET', 'https://cakephp.org/team', ['foo' => 'bar']);

        $this->assertInstanceOf(ServerRequest::class, $request);
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('/team', $request->getRequestTarget());
        $expected = ['foo' => 'bar', 'REQUEST_METHOD' => 'GET'];
        $this->assertEquals($expected, $request->getServerParams());
    }

    public function testRedirectedAuthorizationIsNormalizedWithoutOverridingDirectHeader(): void
    {
        $request = ServerRequestFactory::fromGlobals(['REDIRECT_HTTP_AUTHORIZATION' => 'Bearer redirected']);
        $this->assertSame('Bearer redirected', $request->getHeaderLine('Authorization'));
        $request = ServerRequestFactory::fromGlobals([
            'REDIRECT_HTTP_AUTHORIZATION' => 'Bearer redirected',
            'HTTP_AUTHORIZATION' => 'Bearer direct',
        ]);
        $this->assertSame('Bearer direct', $request->getHeaderLine('Authorization'));
    }

    public function testNormalizedUploadsMayUseSpecificationAttributeNames(): void
    {
        $file = new UploadedFile(__FILE__, 123, UPLOAD_ERR_OK);
        $files = ['form' => ['tmp_name' => $file, 'size' => $file, 'error' => $file]];
        $request = ServerRequestFactory::fromGlobals([], [], [], [], $files);
        $this->assertSame($files, $request->getUploadedFiles());
    }

    public static function sapiAuthorizationValues(): array
    {
        return [
            'basic' => [['PHP_AUTH_USER' => 'user', 'PHP_AUTH_PW' => 'pass'], 'Basic dXNlcjpwYXNz'],
            'empty password' => [['PHP_AUTH_USER' => 'user'], 'Basic dXNlcjo='],
            'digest' => [['PHP_AUTH_DIGEST' => 'username="user"'], 'Digest username="user"'],
            'prefixed digest' => [['PHP_AUTH_DIGEST' => 'Digest username="user"'], 'Digest username="user"'],
            'direct priority' => [['HTTP_AUTHORIZATION' => 'Bearer direct', 'PHP_AUTH_USER' => 'user'], 'Bearer direct'],
        ];
    }

    #[DataProvider('sapiAuthorizationValues')]
    public function testAuthorizationFromSapiCredentials(array $server, string $expected): void
    {
        $request = ServerRequestFactory::fromGlobals($server);
        $this->assertSame($expected, $request->getHeaderLine('Authorization'));
    }

    public function testRecursivelyNormalizedUploadAttributesArePreserved(): void
    {
        $file = new UploadedFile(__FILE__, 123, UPLOAD_ERR_OK);
        $files = ['form' => [
            'tmp_name' => ['a' => ['b' => $file]],
            'size' => ['a' => ['b' => $file]],
            'error' => ['a' => ['b' => $file]],
        ]];
        $request = ServerRequestFactory::fromGlobals([], [], [], [], $files);
        $this->assertSame($files, $request->getUploadedFiles());
    }

    public function testNestedRawSpecificationsMayUseAttributeNamesAsFields(): void
    {
        $spec = ['tmp_name' => 'php://temp', 'size' => 5, 'error' => UPLOAD_ERR_OK];
        $request = ServerRequestFactory::fromGlobals([], [], [], [], [
            'form' => ['tmp_name' => $spec, 'size' => $spec, 'error' => $spec],
        ]);
        foreach (['tmp_name', 'size', 'error'] as $field) {
            $file = $request->getUploadedFiles()['form'][$field];
            $this->assertInstanceOf(UploadedFileInterface::class, $file);
            $this->assertSame(5, $file->getSize());
            $this->assertSame(UPLOAD_ERR_OK, $file->getError());
        }
    }

    public function testParallelAttributesWithReservedFieldNamesRemainSpecifications(): void
    {
        $request = ServerRequestFactory::fromGlobals([], [], [], [], ['form' => [
            'tmp_name' => ['tmp_name' => 'php://temp', 'size' => 'php://temp', 'error' => 'php://temp'],
            'size' => ['tmp_name' => 1, 'size' => 2, 'error' => 3],
            'error' => ['tmp_name' => 0, 'size' => 0, 'error' => 0],
        ]]);
        $files = $request->getUploadedFiles()['form'];
        $this->assertSame(1, $files['tmp_name']->getSize());
        $this->assertSame(2, $files['size']->getSize());
        $this->assertSame(3, $files['error']->getSize());
    }
}
