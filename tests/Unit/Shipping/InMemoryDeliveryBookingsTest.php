<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shipping;

use OrillaCart\Shipping\Application\DeliveryBookings;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Shipping\DeliveryBookingsContract;
use OrillaCart\Tests\Fixtures\Shipping\InMemoryDeliveryBookings;

/** The tests' delivery places, to the same contract as MySQL's (DbalDeliveryBookingsTest). */
final class InMemoryDeliveryBookingsTest extends DeliveryBookingsContract
{
    private ImmediateTransactions $transactions;
    private InMemoryDeliveryBookings $bookings;

    protected function setUp(): void
    {
        $this->bookings = new InMemoryDeliveryBookings($this->transactions = new ImmediateTransactions());
    }

    protected function bookings(): DeliveryBookings
    {
        return $this->bookings;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }
}
