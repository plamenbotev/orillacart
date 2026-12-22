<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Event;

/**
 * As OnEvent, for an event an add-on declares (EventDeclaration), by its name. While no active add-on declares it, the
 * method is never called; the listening add-on works as before. Since version 42.
 *
 *     #[OnAddOnEvent('bookings_appointment_made')]
 *     public function note(int $appointment, ?int $order): void { … }
 *
 * ANY hears of every add-on's events, whichever they are: the method is given the event's name and its values by name.
 *
 *     #[OnAddOnEvent(OnAddOnEvent::ANY)]
 *     public function pass(string $event, array $values): void { … }
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final readonly class OnAddOnEvent
{
    public const string ANY = '*';

    public function __construct(
        public string $event,
        public bool $background = false,
    ) {}
}
