<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Packages;

use OrillaCartExtensions\Packages\Application\Failures;
use OrillaCartExtensions\Packages\Domain\ExtensionRun;
use OrillaCartExtensions\Packages\Domain\FailedFunction;
use PHPUnit\Framework\TestCase;

/** What every list of the functions that failed does, the site's and the tests' alike. */
abstract class FailuresContract extends TestCase
{
    protected const string ONE = 'contract_1314_f';
    protected const string OTHER = 'contract_1314_g';

    abstract protected function failures(): Failures;

    abstract protected function inTransaction(\Closure $work): mixed;

    public function testAFunctionIsListedOnceWithHowOftenAndWhen(): void
    {
        $long = 'cart_rule ' . str_repeat('ж', 130);
        $this->record(self::ONE, 'on order_paid', '10:00');
        $this->record(self::ONE, 'on order_paid', '10:05');
        $this->record(self::ONE, $long, '10:03');
        $this->record(self::OTHER, 'on order_paid', '10:04');

        self::assertSame([
            [self::ONE, 'on order_paid', 2, '10:00', '10:05'],
            [self::OTHER, 'on order_paid', 1, '10:04', '10:04'],
            [self::ONE, mb_substr($long, 0, ExtensionRun::MAX_WHAT_LENGTH), 1, '10:03', '10:03'],
        ], $this->listed('09:00'));
        self::assertSame([[self::ONE, 'on order_paid', 2, '10:00', '10:05']], $this->listed('10:04'));
        self::assertTrue($this->failures()->knownSince(self::ONE, 'on order_paid', self::at('10:04')));
        self::assertTrue($this->failures()->knownSince(self::ONE, $long, self::at('10:02')));
        self::assertFalse($this->failures()->knownSince(self::ONE, 'on order_paid', self::at('10:05')));
        self::assertFalse($this->failures()->knownSince(self::ONE, 'on order_placed', self::at('09:00')));
    }

    public function testTheOwnerIsGivenEachFailureOnceAndNothingWhileItIsQuiet(): void
    {
        $this->record(self::ONE, 'job a', '10:00');
        self::assertSame(['job a'], $this->taken(self::ONE, '09:00', '10:10'));
        $this->record(self::ONE, 'job b', '10:20');
        $this->record(self::OTHER, 'job c', '10:20');
        self::assertSame([], $this->taken(self::ONE, '10:05', '10:30'), 'told a while ago');
        self::assertSame(['job c'], $this->taken(self::OTHER, '10:05', '10:30'));
        self::assertSame(['job b'], $this->taken(self::ONE, '10:15', '10:40'), 'only what failed since');
        self::assertSame([], $this->taken(self::ONE, '10:50', '11:50'), 'nothing failed since');
    }

    public function testTheyAreForgottenByTheirTimeAndTheirExtension(): void
    {
        $this->record(self::ONE, 'job a', '10:00');
        $this->record(self::ONE, 'job b', '10:10');
        $this->record(self::OTHER, 'job c', '10:10');

        $this->inTransaction(fn() => $this->failures()->forgetBefore(self::at('10:05')));
        self::assertSame(['job b', 'job c'], array_column($this->listed('09:00'), 1));
        $this->inTransaction(fn() => $this->failures()->forgetExtension(self::ONE));
        self::assertSame(['job c'], array_column($this->listed('09:00'), 1));
    }

    /** @return list<array{string, string, int, string, string}> */
    private function listed(string $since): array
    {
        return array_values(array_map(
            static fn(FailedFunction $one): array => [$one->extension, $one->what, $one->times, $one->firstAt->format('H:i'), $one->lastAt->format('H:i')],
            array_filter($this->failures()->since(self::at($since)), static fn(FailedFunction $one): bool => \in_array($one->extension, [self::ONE, self::OTHER], true)),
        ));
    }

    /** @return list<string> */
    private function taken(string $extension, string $quiet, string $now): array
    {
        $taken = [];
        $this->inTransaction(function () use ($extension, $quiet, $now, &$taken): void {
            $taken = array_map(static fn(FailedFunction $one): string => $one->what, $this->failures()->takeUntold($extension, self::at($quiet), self::at($now)));
        });

        return $taken;
    }

    private function record(string $extension, string $what, string $at): void
    {
        $this->inTransaction(fn() => $this->failures()->record($extension, $what, self::at($at)));
    }

    private static function at(string $time): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-22 ' . $time, new \DateTimeZone('UTC'));
    }
}
