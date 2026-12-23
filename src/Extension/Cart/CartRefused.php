<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Cart;

/** The shop did not change the shopper's cart (ShopperCart): the message says why, in their language. Since version 45. */
final class CartRefused extends \RuntimeException
{
    public function __construct(string $message, public readonly string $errorCode, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
