<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Event;

/**
 * On a public method of a class given to Registry::add(): the shop calls it each time this happens, after it is saved.
 * The method takes the event's values in their order, as many of them as it needs (ShopEvent). Since version 39.
 *
 * In the background (since version 40) it runs in the shop's queue instead of the request it happened in, and is tried
 * again when it throws, as a Background\Job is: for whatever is slow or calls another service.
 *
 *     #[OnEvent(ShopEvent::OrderPaid)]
 *     public function book(int $order): void { … }
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final readonly class OnEvent
{
    public function __construct(
        public ShopEvent $event,
        public bool $background = false,
    ) {}
}
