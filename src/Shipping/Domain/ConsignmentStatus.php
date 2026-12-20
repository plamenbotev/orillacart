<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Domain;

enum ConsignmentStatus: string
{
    /**
     * Being booked with the courier (PLAN 1073): its items are held, so a second booking of them is refused while
     * the courier is asked, outside any transaction. It becomes Booked with the courier's answer, or goes.
     */
    case Booking = 'booking';
    /**
     * The courier was asked to book it and never said it did not (PLAN 1138): it may have booked it. Its items stay
     * held until the shop checked with the courier and lets it go (cancels it), so booking again cannot book them twice.
     */
    case Unanswered = 'unanswered';
    /** The courier booked it; it has not picked it up, or has not said so. */
    case Booked = 'booked';
    case OnTheWay = 'on_the_way';
    case Delivered = 'delivered';
    /** The courier is bringing it back. */
    case Returned = 'returned';
    case Cancelled = 'cancelled';

    /** Whether the courier still has something to say about it. */
    public function isOpen(): bool
    {
        return $this === self::Booked || $this === self::OnTheWay;
    }
}
