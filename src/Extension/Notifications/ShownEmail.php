<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Notifications;

/**
 * The email an EmailPart is asked for its pieces for. Since version 46.
 *
 * @param string   $kind       which it is: "order_shipped", as the orillacart_email_headers filter is told
 * @param int|null $order      the order's number, for a part about orders
 * @param int|null $customerId for a part about customers; null for a guest
 * @param int|null $productId  for a part about products
 * @param bool     $forShop    the shop's own copy, and not the customer's
 * @param bool     $preview    shown to the owner and not sent: a part may say an example where a number or id is null
 */
final readonly class ShownEmail
{
    public function __construct(
        public string $kind,
        public ?int $order = null,
        public ?int $customerId = null,
        public ?int $productId = null,
        public bool $forShop = false,
        public bool $preview = false,
    ) {}
}
