<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Event\ShopEvent;

/** A method of an add-on's class that hears of one of the shop's events. */
final readonly class AddedHandler
{
    /** @param int $arguments how many of the event's values it takes */
    public function __construct(
        private AddedClass $added,
        private \ReflectionMethod $method,
        public ShopEvent $event,
        public int $arguments,
    ) {}

    public function __invoke(mixed ...$arguments): void
    {
        $this->method->invoke($this->added->object(), ...$arguments);
    }

    /** Where it is, for the log. */
    public function name(): string
    {
        return $this->added->class . '::' . $this->method->getName();
    }
}
