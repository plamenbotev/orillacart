<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Checkout;

use OrillaCart\Checkout\Application\ShopperLocks;

/** Turns that another request may hold: `busy` names the shoppers whose turn it keeps. */
final class FakeShopperLocks implements ShopperLocks
{
    /** @var list<string> */
    public array $busy = [];

    /** @var list<string> what was held, in order */
    public array $held = [];

    /** @var list<string> what is held now */
    public array $holding = [];

    public function hold(string $who): bool
    {
        if (\in_array($who, $this->busy, true)) {
            return false;
        }
        $this->held[] = $who;
        $this->holding[] = $who;

        return true;
    }

    public function releaseAll(): void
    {
        $this->holding = [];
    }
}
