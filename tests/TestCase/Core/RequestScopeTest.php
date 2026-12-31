<?php
declare(strict_types=1);

namespace Cake\Test\TestCase\Core;

use Cake\Core\RequestScope;
use Cake\TestSuite\TestCase;
use LogicException;
use RuntimeException;

class RequestScopeTest extends TestCase
{
    public function testCloseRunsCallbacksInReverseOrder(): void
    {
        $calls = [];
        $scope = new RequestScope();
        $scope->defer(function () use (&$calls): void {
            $calls[] = 'first';
        });
        $scope->defer(function () use (&$calls): void {
            $calls[] = 'second';
        });

        $scope->close();
        $this->assertSame(['second', 'first'], $calls);

        $scope->close();
        $this->assertSame(['second', 'first'], $calls, 'Callbacks run once.');
    }

    public function testCloseContinuesAfterFailure(): void
    {
        $calls = [];
        $scope = new RequestScope();
        $scope->defer(function () use (&$calls): void {
            $calls[] = 'first';
        });
        $scope->defer(fn(): never => throw new RuntimeException('second'));
        $scope->defer(fn(): never => throw new RuntimeException('third'));

        try {
            $scope->close();
            $this->fail('Expected the cleanup failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('third', $exception->getMessage());
        }
        $this->assertSame(['first'], $calls);
    }

    public function testCallbacksCanDeferMoreCleanup(): void
    {
        $calls = [];
        $scope = new RequestScope();
        $scope->defer(function () use ($scope, &$calls): void {
            $scope->defer(function () use (&$calls): void {
                $calls[] = 'nested';
            });
            $calls[] = 'outer';
        });

        $scope->close();
        $this->assertSame(['outer', 'nested'], $calls);
    }

    public function testDeferAfterCloseFails(): void
    {
        $scope = new RequestScope();
        $scope->close();

        $this->expectException(LogicException::class);
        $scope->defer(function (): void {
        });
    }
}
