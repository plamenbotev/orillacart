<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Data\Transactions;
use OrillaCartExtensions\Packages\Application\RolledBackTests;
use OrillaCartExtensions\Scripting\Application\Dto\TestResult;
use PHPUnit\Framework\TestCase;

/** An extension's test is undone, or the owner hears that it was not. */
final class RolledBackTestsTest extends TestCase
{
    public function testATestWhoseTransactionWasGoneIsToldAndTheOthersAreNotRun(): void
    {
        $transactions = self::createStub(Transactions::class);
        $transactions->method('run')->willReturnCallback(static function (\Closure $work): mixed {
            try {
                return $work();
            } catch (\Throwable $e) {
                throw new \RuntimeException('SAVEPOINT ORILLACART_WHOLE does not exist', 1305, $e);
            }
        });
        $one = static fn(string $name): \Closure => static fn(): TestResult => new TestResult($name, true, null, null, [], [], []);
        $run = new RolledBackTests($transactions)->forARun();

        $first = $run($one('first'), 'first');
        self::assertInstanceOf(TestResult::class, $first);
        self::assertSame([false, RolledBackTests::NOT_UNDONE], [$first->ok, $first->message]);
        $second = $run($one('second'), 'second');
        self::assertInstanceOf(TestResult::class, $second);
        self::assertStringStartsWith('Not run', (string) $second->message);
    }
}
