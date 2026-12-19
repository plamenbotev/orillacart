<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shipping;

use OrillaCart\Shipping\Application\DeliveryBookings;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of delivery places does, MySQL's and the tests' alike (PLAN 1068, 1071): a place is taken only
 * under the slot's limit, given back to be taken again, and counted by slot and day for one carrier.
 */
abstract class DeliveryBookingsContract extends TestCase
{
    abstract protected function bookings(): DeliveryBookings;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    public function testAPlaceIsTakenUnderTheLimitAndGivenBack(): void
    {
        $bookings = $this->bookings();
        $monday = new \DateTimeImmutable('2030-01-07');

        self::assertTrue($this->inTransaction(static fn(): bool => $bookings->take('9001:morning', $monday, 1)));
        self::assertFalse($this->inTransaction(static fn(): bool => $bookings->take('9001:morning', $monday, 1)), 'full');
        self::assertTrue($this->inTransaction(static fn(): bool => $bookings->take('9001:morning', $monday->modify('+1 day'), 1)), 'another day');
        self::assertTrue($this->inTransaction(static fn(): bool => $bookings->take('9001:evening', $monday, null)), 'no limit');
        self::assertTrue($this->inTransaction(static fn(): bool => $bookings->take('9001:evening', $monday, null)));
        self::assertTrue($this->inTransaction(static fn(): bool => $bookings->take('90011:morning', $monday, null)), 'another carrier, whose id starts alike');

        self::assertSame(['2030-01-07|evening' => 2, '2030-01-07|morning' => 1, '2030-01-08|morning' => 1], self::sorted($bookings->booked('9001:', $monday, $monday->modify('+6 days'))));

        $this->inTransaction(static fn() => $bookings->giveBack('9001:morning', $monday));
        $this->inTransaction(static fn() => $bookings->giveBack('9001:morning', $monday));
        self::assertSame(['2030-01-07|evening' => 2, '2030-01-08|morning' => 1], self::sorted($bookings->booked('9001:', $monday, $monday->modify('+6 days'))), 'never below none');
        self::assertTrue($this->inTransaction(static fn(): bool => $bookings->take('9001:morning', $monday, 1)), 'free again');
        self::assertSame([], $bookings->booked('9001:', $monday->modify('+2 days'), $monday->modify('+6 days')), 'only the days asked for');
    }

    /**
     * @param array<string, int> $booked
     *
     * @return array<string, int>
     */
    private static function sorted(array $booked): array
    {
        ksort($booked);

        return $booked;
    }
}
