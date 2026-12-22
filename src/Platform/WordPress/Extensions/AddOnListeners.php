<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Event\OnAddOnEvent;
use OrillaCart\Shared\Domain\Event\AddOnEvent;
use OrillaCart\Shared\WordPress\AsHook;

/**
 * Runs an add-on's handler as the shop of the site its event happened on: on a network each site's container has the
 * add-ons registered anew, and the handler that hears of an event is that site's, once.
 */
#[AsHook('wp_loaded', method: 'connect', priority: 5)]
final readonly class AddOnListeners
{
    public function __construct(private WordPressExtensions $extensions) {}

    /** From here on an event is heard whichever site it happens on first. */
    public function connect(): void
    {
        $this->extensions->collected();
    }

    /** For a handler of every add-on's events (OnAddOnEvent::ANY): it is given the event's name, and the values by theirs. */
    public function heardAny(string $event, string $handler, mixed ...$values): void
    {
        $declared = $this->extensions->addOnEvent($event);
        if ($declared !== null) {
            $values = array_values($values);
            $named = [];
            foreach (array_keys($declared->values) as $at => $name) {
                $named[$name] = $values[$at] ?? null;
            }
            $this->extensions->handler(AddOnEvent::PREFIX . OnAddOnEvent::ANY, $handler)?->__invoke($event, $named);
        }
    }

    public function heard(string $event, string $handler, mixed ...$values): void
    {
        $this->extensions->handler($event, $handler)?->__invoke(...$values);
    }
}
