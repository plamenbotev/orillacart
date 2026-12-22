<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Event;

/**
 * On a public method of a class given to Registry::add(): the shop calls it each time this happens, after it is saved.
 * The method takes the event's values in their order, as many of them as it needs (ShopEvent). Since version 39.
 *
 *     #[OnEvent(ShopEvent::OrderPaid)]
 *     public function book(int $order): void { … }
 */
#[\Attribute(\Attribute::TARGET_METHOD | \Attribute::IS_REPEATABLE)]
final readonly class OnEvent
{
    public function __construct(public ShopEvent $event) {}
}
