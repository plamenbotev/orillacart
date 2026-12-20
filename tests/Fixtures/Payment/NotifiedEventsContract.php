<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Payment\Domain\NotifiedEvent;
use OrillaCart\Payment\Domain\NotifiedEvents;
use OrillaCart\Tests\Fixtures\WritesNeedATransaction;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the providers' handled events does, MySQL's and the tests' alike (PLAN 1160): an event is
 * known by its gateway and id, letter case aside as the columns compare; the same event twice is refused; the old
 * ones are forgotten; and the last one a gateway sent is told.
 */
abstract class NotifiedEventsContract extends TestCase
{
    use WritesNeedATransaction;

    abstract protected function events(): NotifiedEvents;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** What was loaded is forgotten, as a request of its own starts. */
    protected function asAnotherRequest(): void {}

    public function testAnEventIsKnownByItsGatewayAndId(): void
    {
        $events = $this->events();
        self::assertFalse($events->wasHandled('contract-1160', 'evt_A1'));
        self::assertNull($events->lastReceivedAt('contract-1160'), 'none kept');

        $this->remember('contract-1160', 'evt_A1', '2001-01-01 10:00:00');

        self::assertTrue($events->wasHandled('contract-1160', 'evt_A1'));
        self::assertTrue($events->wasHandled('contract-1160', 'EVT_a1'), 'letter case aside, as the column compares');
        self::assertFalse($events->wasHandled('contract-1160', 'evt_A2'));
        self::assertFalse($events->wasHandled('contract-11600', 'evt_A1'), 'only within its gateway');
    }

    public function testTheSameEventTwiceIsRefused(): void
    {
        $this->remember('contract-1160', 'evt_twice', '2001-01-01 10:00:00');
        $this->remember('contract-11600', 'evt_twice', '2001-01-01 10:00:00');
        $this->asAnotherRequest();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->remember('contract-1160', 'EVT_TWICE', '2001-01-01 10:00:01');
    }

    public function testTheOldAreForgottenAndTheLastIsTold(): void
    {
        $events = $this->events();
        $this->remember('contract-1160', 'evt_old', '2001-01-01 10:00:00');
        $this->remember('contract-1160', 'evt_new', '2001-01-03 10:00:00');
        $this->remember('contract-1160', 'evt_mid', '2001-01-02 10:00:00');
        $this->remember('contract-11600', 'evt_other', '2001-01-04 10:00:00');

        self::assertEquals(new \DateTimeImmutable('2001-01-03 10:00:00', new \DateTimeZone('UTC')), $events->lastReceivedAt('contract-1160'), 'the latest, not the last remembered');

        $this->inTransaction(static fn() => $events->forgetBefore(new \DateTimeImmutable('2001-01-02 10:00:00', new \DateTimeZone('UTC'))));
        $this->asAnotherRequest();

        self::assertFalse($events->wasHandled('contract-1160', 'evt_old'));
        self::assertTrue($events->wasHandled('contract-1160', 'evt_mid'), 'the moment itself is kept');
        self::assertTrue($events->wasHandled('contract-1160', 'evt_new'));
    }

    /** PLAN 1194: an event is remembered and forgotten in one of the shop's transactions only. */
    public function testAWriteNeedsATransaction(): void
    {
        $events = $this->events();
        $this->remember('contract-1194', 'evt_kept', '2030-01-01 10:00:00');

        self::assertRefusedOutsideATransaction([
            'remember' => static fn() => $events->remember(new NotifiedEvent('contract-1194', 'evt_never', new \DateTimeImmutable('2030-01-01 10:00:00', new \DateTimeZone('UTC')))),
            'forget the old' => static fn() => $events->forgetBefore(new \DateTimeImmutable('2031-01-01 10:00:00', new \DateTimeZone('UTC'))),
        ]);
        $this->asAnotherRequest();
        self::assertSame([true, false], [$events->wasHandled('contract-1194', 'evt_kept'), $events->wasHandled('contract-1194', 'evt_never')], 'nothing changed');
    }

    private function remember(string $gateway, string $id, string $at): void
    {
        $events = $this->events();
        $this->inTransaction(static fn() => $events->remember(new NotifiedEvent($gateway, $id, new \DateTimeImmutable($at, new \DateTimeZone('UTC')))));
    }
}
