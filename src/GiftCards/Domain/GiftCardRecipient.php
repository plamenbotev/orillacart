<?php

declare(strict_types=1);

namespace OrillaCart\GiftCards\Domain;

/**
 * Whom a gift card is made out to, and the order that bought it: none for one the shop gave.
 */
final readonly class GiftCardRecipient
{
    public function __construct(
        public string $name = '',
        public string $email = '',
        public string $message = '',
        public ?int $orderId = null,
    ) {}
}
