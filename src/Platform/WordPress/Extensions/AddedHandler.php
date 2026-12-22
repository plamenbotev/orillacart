<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Event\ShopEvent;

/** An add-on's method hearing of one of the shop's events: as it happens, or later in the shop's queue. */
final readonly class AddedHandler
{
    /** @param \Closure(list<mixed>): void|null $later puts it in the queue with the event's values; null runs it at once */
    public function __construct(
        private AddedMethod $method,
        public ShopEvent $event,
        private ?\Closure $later,
    ) {}

    public function __invoke(mixed ...$values): void
    {
        $values = array_values($values);
        if ($this->later !== null) {
            ($this->later)($values);
        } else {
            $this->method->call($values);
        }
    }

    public function name(): string
    {
        return $this->method->name();
    }
}
