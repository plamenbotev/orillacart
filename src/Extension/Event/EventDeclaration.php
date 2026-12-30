<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Event;

/**
 * An event of the add-on's own, given to Registry::event(): other add-ons (OnAddOnEvent) and script extensions hear of
 * it as they do of the shop's. Since version 42.
 *
 *     $registry->event(new EventDeclaration('bookings_appointment_made', 'A customer booked an appointment.', ['appointment' => 'int', 'order' => '?int']));
 *
 * With `webhook: true` the owner may pick it on the webhooks screen, by what it says, and its values then go to other
 * systems by name, signed and tried again as the shop's own webhooks are:
 *
 *     $registry->event(new EventDeclaration('bookings_appointment_made', 'A customer booked an appointment.', ['appointment' => 'int', 'order' => '?int'], webhook: true));
 *
 * It is a promise to whoever listens: change it only by adding values at the end. Anyone may listen, a script extension
 * that asked for no permission too: give ids, never a name, an email or an address.
 */
final readonly class EventDeclaration
{
    /** The value that is the number of the order the event is about; null when it is about none. */
    public ?string $order;
    /** The value that is the id of the customer the event is about; null when it is about none. Since version 71. */
    public ?string $customer;

    /**
     * @param string $name unique in the shop, so beginning with the add-on's name: lowercase letters, digits and
     *                     underscores, up to 40. It is also the WordPress action "orillacart_addon_" and the name
     * @param string $says what happened, in a sentence, for whoever writes a listener
     * @param array<string, 'int'|'?int'|'float'|'?float'|'string'|'?string'|'bool'|'?bool'|'array'|'?array'> $values
     *                     what a listener is given, in order: each value's name and kind, "?" for one that may be null.
     *                     An array holds numbers, texts, true or false, null and arrays of them
     * @param bool $webhook whether webhooks may tell of it: its values then leave the shop
     * @param ?string $order the value that is the number of the order the event is about: webhooks are told nothing of
     *                       test orders. Left out, it is the value called "order", when there is one and it is an int
     * @param ?string $customer the value that is the id of the customer the event is about, for who acts on it for them.
     *                       Left out, it is the value called "customer", when there is one and it is an int
     */
    public function __construct(
        public string $name,
        public string $says,
        public array $values = [],
        public bool $webhook = false,
        ?string $order = null,
        ?string $customer = null,
    ) {
        $named = static fn(string $name): ?string => \in_array($values[$name] ?? null, ['int', '?int'], true) ? $name : null;
        $this->order = $order ?? $named('order');
        $this->customer = $customer ?? $named('customer');
    }
}
