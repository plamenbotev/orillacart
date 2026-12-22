<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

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

    public function heard(string $event, string $handler, mixed ...$values): void
    {
        $this->extensions->handler($event, $handler)?->__invoke(...$values);
    }
}
