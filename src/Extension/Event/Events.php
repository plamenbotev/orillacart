<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Event;

/** Tells the listeners of the add-ons' own events (EventDeclaration). Since version 42. */
interface Events
{
    /**
     * Says that it happened. Announced while the shop saves something, it is heard once that is saved, and not at all
     * if it is not; else at once. A listener that fails is logged and stops no one.
     *
     *     $registry->events()->announce('bookings_appointment_made', ['appointment' => 12, 'order' => 1042]);
     *
     * @param array<string, mixed> $values each value declared, by its name
     *
     * @throws \LogicException for an event no active add-on declares, or values that are not those declared
     */
    public function announce(string $event, array $values = []): void;

    /**
     * The events the active add-ons declare: to list them for whoever may choose one.
     *
     * @return list<EventDeclaration>
     */
    public function declared(): array;
}
