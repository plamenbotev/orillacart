<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

/**
 * One shopper's orders that wait for an offline payment are counted and placed one after the other, so two sent at
 * once cannot both see room under the shop's limit (PLAN 1008). Held until the request lets go of all it holds.
 */
interface ShopperLocks
{
    /** Waits for the shopper's turn; false when another of their orders kept it too long. */
    public function hold(string $who): bool;

    public function releaseAll(): void;
}
