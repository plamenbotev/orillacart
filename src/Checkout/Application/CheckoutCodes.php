<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\CartCodes;
use OrillaCart\Cart\Application\Dto\CartContents;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\CheckoutView;
use OrillaCart\Checkout\Application\Dto\CouponCode;
use OrillaCart\Checkout\Application\Dto\PricingRequest;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Coupons\Application\Discounts;
use OrillaCart\Coupons\Domain\Coupon;
use OrillaCart\GiftCards\Application\Dto\GiftCardCodeInput;
use OrillaCart\GiftCards\Application\GiftCardPayments;
use OrillaCart\GiftCards\Domain\GiftCardRuleViolation;
use OrillaCart\Settings\Application\Currencies;

/**
 * The codes a shopper enters at checkout: coupons, once they hold for the cart, and gift cards, once they can pay;
 * and their store credit. Each answers with the checkout as it now is.
 */
final readonly class CheckoutCodes
{
    public function __construct(
        private CartCodes $carts,
        private OrderPricing $pricing,
        private GiftCardPayments $giftCards,
        private Currencies $currencies,
        private CheckoutCart $cart,
        private CheckoutSummary $checkout,
        private Discounts $discounts,
    ) {}

    /**
     * One change to the cart's codes, then the checkout as it now is. The cart is the customer's own first. Whether a
     * code holds is asked before the cart is locked: pricing it may ask an add-on that calls another server. The codes
     * themselves change by what the cart holds under its lock (CartCodes, PLAN 732).
     *
     * @param \Closure(CartContents): void $change
     *
     * @throws CheckoutRuleViolation for an empty cart, or what the change refuses
     */
    private function change(CartOwner $owner, \Closure $change): CheckoutView
    {
        $change($this->cart->claimedContents($owner));

        return $this->checkout->summary($owner, new CheckoutDetails());
    }

    /**
     * Enters a gift card code for the order, once it is one that can pay.
     *
     * @throws CheckoutRuleViolation for an empty cart, or a code that cannot pay
     */
    public function applyGiftCard(CartOwner $owner, GiftCardCodeInput $command): CheckoutView
    {
        return $this->change($owner, function (CartContents $contents) use ($command): void {
            $code = strtoupper(trim($command->code));
            try {
                $balance = $this->giftCards->balance($code, $this->currencies->current());
            } catch (GiftCardRuleViolation $e) {
                throw new CheckoutRuleViolation($e->text, 'orillacart_gift_card_refused', $e);
            }
            if ($balance->refused !== null) {
                throw new CheckoutRuleViolation($balance->refused, 'orillacart_gift_card_refused');
            }
            $this->carts->changeGiftCards($contents->cartId, static function (array $held) use ($code): array {
                if (!\in_array($code, $held, true) && \count($held) >= GiftCardPayments::MAX_CODES) {
                    throw new CheckoutRuleViolation('An order takes up to %d gift cards.', 'orillacart_gift_card_refused', values: [GiftCardPayments::MAX_CODES]);
                }

                return array_values(array_unique([...$held, $code]));
            });
        });
    }

    /**
     * @throws CheckoutRuleViolation for an empty cart
     */
    public function removeGiftCard(CartOwner $owner, string $code): CheckoutView
    {
        return $this->change($owner, function (CartContents $contents) use ($code): void {
            $code = strtoupper(trim($code));
            $this->carts->changeGiftCards($contents->cartId, static fn(array $held): array => array_values(array_filter($held, static fn(string $kept): bool => $kept !== $code)));
        });
    }

    /**
     * The logged-in customer pays with their store credit, as far as it goes, or stops.
     *
     * @throws CheckoutRuleViolation for an empty cart, or a visitor who is not logged in
     */
    public function useStoreCredit(CartOwner $owner, bool $use): CheckoutView
    {
        if ($owner->customerId === null) {
            throw new CheckoutRuleViolation('Log in to use your store credit.', 'orillacart_store_credit_login');
        }
        return $this->change($owner, function (CartContents $contents) use ($use): void {
            $this->carts->useStoreCredit($contents->cartId, $use);
        });
    }

    /**
     * Adds a coupon code to the cart when it holds for what the cart has; rules about the address or the customer
     * wait for checkout.
     *
     * @throws CheckoutRuleViolation for an empty cart, or a code that does not hold, saying why
     */
    public function applyCoupon(CartOwner $owner, CouponCode $command): CheckoutView
    {
        return $this->change($owner, function (CartContents $contents) use ($owner, $command): void {
            $code = Coupon::normalize($command->code);
            $priced = $this->pricing->price(PricingRequest::forCart($contents, $owner->customerId, $this->currencies->current())->withCodes(self::with($code, $contents->coupons)));
            $refused = $priced['discounts']->refused[$code] ?? null;
            if ($refused !== null) {
                throw new CheckoutRuleViolation($refused, 'orillacart_coupon_refused');
            }
            $this->carts->changeCoupons($contents->cartId, static fn(array $held): array => self::with($code, $held));
        });
    }

    /**
     * Puts the coupon a reminder's link offered in the owner's cart, where a coupon has that code; whether it holds
     * shows at checkout, where the shopper can take it out.
     *
     * @return string|null the cart's token, when it is a new one
     */
    public function offerCoupon(CartOwner $owner, string $typed): ?string
    {
        $code = $this->discounts->codeOf($typed);

        return $code === null ? null : $this->carts->offerCoupon($owner, $code);
    }

    /**
     * @throws CheckoutRuleViolation for an empty cart
     */
    public function removeCoupon(CartOwner $owner, string $code): CheckoutView
    {
        return $this->change($owner, function (CartContents $contents) use ($code): void {
            $code = Coupon::normalize($code);
            $this->carts->changeCoupons($contents->cartId, static fn(array $held): array => array_values(array_filter(array_map(Coupon::normalize(...), $held), static fn(string $kept): bool => $kept !== $code)));
        });
    }

    /**
     * @param array<string> $held
     *
     * @return list<string>
     *
     * @throws CheckoutRuleViolation for more codes than an order takes
     */
    private static function with(string $code, array $held): array
    {
        $held = array_map(Coupon::normalize(...), $held);
        if (!\in_array($code, $held, true) && \count($held) >= Discounts::MAX_CODES) {
            throw new CheckoutRuleViolation('An order takes up to %d codes.', 'orillacart_coupon_refused', values: [Discounts::MAX_CODES]);
        }

        return array_values(array_unique([...$held, $code]));
    }
}
