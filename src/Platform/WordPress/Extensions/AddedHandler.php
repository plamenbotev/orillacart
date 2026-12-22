<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

/** An add-on's method hearing of one of the shop's events or an add-on's: as it happens, or later in the shop's queue. */
final readonly class AddedHandler
{
    /**
     * @param string $event its WordPress action, without "orillacart_"
     * @param \Closure(list<mixed>): void|null $later puts it in the queue with the event's values; null runs it at once
     */
    public function __construct(
        private AddedMethod $method,
        public string $event,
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

    /** Its own among those of its event: one method may hear of it at once and in the background too. */
    public function name(): string
    {
        return $this->method->name() . ($this->later === null ? '' : ' (background)');
    }
}
