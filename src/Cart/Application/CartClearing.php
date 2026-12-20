<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Application;

use OrillaCart\Cart\Domain\AbandonedCartRepository;
use OrillaCart\Cart\Domain\CartRepository;
use OrillaCart\Cart\Domain\Event\LeftCartOrdered;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Shared\Domain\Money;
use Psr\Clock\ClockInterface;

/**
 * Empties a cart: the one an order was placed from, or a visitor's a shopper's agent filled and gave up.
 */
final readonly class CartClearing
{
    public function __construct(
        private CartChanges $changes,
        private CartRepository $carts,
        private AbandonedCartRepository $abandoned,
        private Currencies $currencies,
        private ClockInterface $clock,
    ) {}

    /**
     * Empties the cart an order was placed from. A cart left at checkout before is linked to the order, and counts recovered once it is paid.
     *
     * @param string|null $orderTotal    what the order costs, for the report
     * @param string|null $orderCurrency the order's currency; the report counts in the shop's
     */
    public function clear(int $cartId, ?int $orderId = null, ?string $orderTotal = null, ?string $orderCurrency = null): void
    {
        $this->changes->change(function (\Closure $tell) use ($cartId, $orderId, $orderTotal, $orderCurrency): void {
            $cart = $this->carts->find($cartId, true);
            if ($cart === null) {
                return;
            }
            $abandonedId = $cart->abandonedId();
            $left = $abandonedId === null || $orderId === null ? null : $this->abandoned->find($abandonedId);
            if ($left !== null && $orderId !== null && !$left->isOrdered()) {
                // The abandoned cart was kept in the shop's currency: an order in another is counted back in it.
                $total = Money::of($orderTotal ?? '0');
                $left->ordered($orderId, ($orderCurrency === null ? $total : $this->currencies->back($total, $orderCurrency))->toFixed());
                $this->abandoned->save($left);
                $tell(new LeftCartOrdered($orderId));
            }
            $cart->clear($this->clock->now());
            $this->carts->save($cart);
        });
    }

    /**
     * Empties a visitor's cart, found by its token, only while it is still the visitor's: under its lock, still
     * keyed by that token and in no account. One a customer took when they logged in (theirs, under a new token)
     * stays as it is, so whoever filled it for them (a shopper's agent) no longer changes it (PLAN 1010). False when
     * it was not the visitor's to empty.
     */
    public function clearVisitors(#[\SensitiveParameter] string $token): bool
    {
        return (bool) $this->changes->change(function () use ($token): bool {
            // Found by its token under its lock, the first read of it in the change (PLAN 1127).
            $cart = $this->carts->findByToken($token, true);
            if ($cart === null || $cart->customerId() !== null || !$cart->isKeyedBy($token)) {
                return false;
            }
            $cart->clear($this->clock->now());
            $this->carts->save($cart);

            return true;
        });
    }
}
