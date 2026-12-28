<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\Core\Attribute;

use Cake\Container\Container;
use Cake\Container\ReflectionContainer;
use Cake\Core\Configure;
use Cake\Test\TestCase\Core\Attribute\Configure\FakeClient;
use Cake\TestSuite\TestCase;
use TypeError;

final class ConfigureTest extends TestCase
{
    public function testValidConfig(): void
    {
        $apiKey = '987654321';
        Configure::write('Star.apiKey', $apiKey);
        $container = new Container();
        $container->delegate(new ReflectionContainer());
        $client = $container->get(FakeClient::class);
        $this->assertInstanceOf(FakeClient::class, $client);
        $this->assertSame($apiKey, $client->apiKey);
    }

    public function testMissingConfig(): void
    {
        $container = new Container();
        $container->delegate(new ReflectionContainer());
        $this->expectException(TypeError::class);
        $container->get(FakeClient::class);
    }
}
