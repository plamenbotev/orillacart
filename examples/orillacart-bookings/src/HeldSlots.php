<?php

declare(strict_types=1);

namespace Acme\Bookings;

use OrillaCart\Extension\Privacy\HoldsPersonalData;

/** The shop exports and erases what is in its store by itself. The table of slots is the plugin's, so it says what goes. */
final readonly class HeldSlots implements HoldsPersonalData
{
    public function __construct(private Slots $slots) {}

    public function id(): string
    {
        return 'acme_bookings';
    }

    public function export(string $email, ?int $customerId, array $orders): array
    {
        // A slot says no more than its appointment, which is in the export already.
        return [];
    }

    public function erasePerson(string $email, ?int $customerId): void {}

    public function eraseOrder(int $order, string $email): void
    {
        $this->slots->freeOrder($order);
    }
}
