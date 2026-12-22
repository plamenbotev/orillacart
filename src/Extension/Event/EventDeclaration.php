<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Event;

/**
 * An event of the add-on's own, given to Registry::event(): other add-ons (OnAddOnEvent) and script extensions hear of
 * it as they do of the shop's. Since version 42.
 *
 *     $registry->event(new EventDeclaration('bookings_appointment_made', 'A customer booked an appointment.', ['appointment' => 'int', 'order' => '?int']));
 *
 * It is a promise to whoever listens: change it only by adding values at the end. Anyone may listen, a script extension
 * that asked for no permission too: give ids, never a name, an email or an address.
 */
final readonly class EventDeclaration
{
    /**
     * @param string $name unique in the shop, so beginning with the add-on's name: lowercase letters, digits and
     *                     underscores, up to 40. It is also the WordPress action "orillacart_addon_" and the name
     * @param string $says what happened, in a sentence, for whoever writes a listener
     * @param array<string, 'int'|'?int'|'float'|'?float'|'string'|'?string'|'bool'|'?bool'|'array'|'?array'> $values
     *                     what a listener is given, in order: each value's name and kind, "?" for one that may be null.
     *                     An array holds numbers, texts, true or false, null and arrays of them
     */
    public function __construct(
        public string $name,
        public string $says,
        public array $values = [],
    ) {}
}
