<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Cart\CartRule;
use OrillaCart\Extension\Cart\CheckedCart;
use OrillaCart\Extension\FailsClosed;
use OrillaCart\Extension\ProviderUnavailable;

/**
 * Stands in for an enabled extension that checks carts or answers at checkout and could not start: its checks are not
 * there to refuse anything, so no cart is ordered until it runs again or a manager switches it off.
 */
final readonly class MissedCartRule implements CartRule, FailsClosed
{
    public function __construct(private string $extension) {}

    public function id(): string
    {
        $id = 'missed_' . $this->extension;

        return \strlen($id) <= 40 ? $id : 'missed_' . substr(hash('sha256', $this->extension), 0, 32);
    }

    public function check(CheckedCart $cart): array
    {
        throw new ProviderUnavailable($this->extension, 'it checks orders and could not start');
    }
}
