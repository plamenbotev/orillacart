<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Extension\Event\OnAddOnEvent;

/** An add-on's class that hears of another add-on's event, at once and in the background, and of one nobody declares. */
final class BookingsListener
{
    /** @var list<string> */
    public array $heard = [];

    #[OnAddOnEvent('bookings_made')]
    public function booked(int $appointment, ?int $order): void
    {
        if ($appointment === 13) {
            throw new \RuntimeException('Broken listener');
        }
        $this->heard[] = "booked {$appointment} " . ($order ?? 'no order');
    }

    #[OnAddOnEvent('bookings_made', background: true)]
    public function later(int $appointment): void
    {
        $this->heard[] = "later {$appointment}";
    }

    #[OnAddOnEvent('absent_happened')]
    public function never(): void
    {
        $this->heard[] = 'never';
    }
}
