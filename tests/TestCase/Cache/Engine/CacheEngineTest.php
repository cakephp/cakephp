<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\Cache\Engine;

use Cake\TestSuite\TestCase;
use DateInterval;
use PHPUnit\Framework\Attributes\DataProvider;
use TestApp\Cache\Engine\TestAppCacheEngine;

final class CacheEngineTest extends TestCase
{
    public static function durationProvider(): array
    {
        return [
            [null, 10],
            [2, 2],
            [new DateInterval('PT1S'), 1],
            [new DateInterval('P1D'), 86400],
        ];
    }

    /**
     * Test duration with null, int and DateInterval multiple format.
     */
    #[DataProvider('durationProvider')]
    public function testDuration(int|DateInterval|null $ttl, int $expected): void
    {
        $engine = new TestAppCacheEngine();
        $engine->setConfig(['duration' => 10]);

        $result = $engine->getDuration($ttl);

        $this->assertSame($result, $expected);
    }
}
