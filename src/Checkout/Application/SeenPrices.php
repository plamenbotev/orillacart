<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\Dto\CartContents;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Application\Dto\PricingRequest;
use OrillaCart\Checkout\Application\Dto\WrittenLines;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Coupons\Application\Discounts;
use OrillaCart\Coupons\Application\Dto\AppliedCoupon;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Tax\Application\Dto\TaxAddress;
use Psr\Log\LoggerInterface;

/**
 * An order priced to be placed as the shopper saw it at checkout: a guest's automatic discounts as their summary
 * had them, the free items it earns, and every code it was given holding.
 *
 * @phpstan-import-type Priced from OrderPricing
 */
final readonly class SeenPrices
{
    public function __construct(
        private OrderPricing $pricing,
        private Discounts $discounts,
        private GivenItems $given,
        private MinimumOrder $minimum,
        private Currencies $currencies,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param PricingRequest $request the order as placed: the cart's lines, the addresses, the way to ship and pay
     *
     * @return Priced
     *
     * @throws CheckoutRuleViolation for free items the order no longer earns, or a code that does not apply
     */
    public function price(PricingRequest $request, CartContents $contents, PlaceOrder $command, ?int $customerId, TaxAddress $shippingTax, string $currency): array
    {
        // Every automatic discount, or only those that hold whoever orders.
        // The lines are the cart's, or those as written when a coupon made some of them free.
        $price = function (bool $forAnyone = false, ?WrittenLines $written = null) use ($request): array {
            $request = $forAnyone ? $request->onlyAutomatic($this->discounts->automaticForAnyone()) : $request;

            return $this->pricing->price($written === null ? $request : $request->withLines($written->lines));
        };
        $forAnyone = false;
        // The goods' reverse charge is pricing's to decide (goods delivered at home, or out of the EU, are not sold
        // under it; services still are).
        $priced = $price();
        // A guest's summary was priced before it knew the email, so without an automatic discount for first orders
        // or once per customer. When that discount would make the order other than they saw (shipping no longer
        // free under a threshold, below the minimum, a code it does not combine with), the order is what they saw:
        // without it. Codes still go by the email.
        if ($customerId === null && !$this->fits($priced, $command, $currency)) {
            $seen = $price(true);
            if ($this->fits($seen, $command, $currency)) {
                $priced = $seen;
                $forAnyone = true;
            }
        }
        if (OrderPricing::unearnedGiven($priced, $this->currencies->decimals($currency))) {
            // Never charged for a free item it no longer earns (another address, a first order after all): the cart
            // is given what its coupons give now, for the shopper to see.
            $this->given->keep($contents->cartId, $shippingTax, $command->email);
            throw new CheckoutRuleViolation('The free items with your order changed. Review it and place the order again.', 'orillacart_cart_changed');
        }
        // What the shopper put in the cart themselves and a coupon made free is an item it gave, as one the shop
        // adds is: the order says so, so that returning what it came with is judged by the shop's policy for free
        // items either way. Only where the order costs the same written so.
        $asGiven = $this->given->ownAsGiven($contents->lines, $priced);
        if ($asGiven !== null) {
            $written = $price($forAnyone, $asGiven);
            if ($written['bill']->total()->equals($priced['bill']->total()) && $written['discounts']->refused === [] && !OrderPricing::unearnedGiven($written, $this->currencies->decimals($currency))) {
                $priced = $written;
            } else {
                // The shopper pays what they were shown; the order then says less of which items were free, and a
                // return is judged as for items bought. Logged, as no basket is known to come here.
                $this->logger->warning('An order kept the items its coupons made free as the shopper added them: written as given they would cost {written}, not {priced}. Coupons: {coupons}.', ['written' => $written['bill']->total()->toFixed(), 'priced' => $priced['bill']->total()->toFixed(), 'coupons' => implode(', ', array_map(static fn(AppliedCoupon $coupon): string => $coupon->code, $priced['discounts']->coupons))]);
            }
        }
        foreach ($priced['discounts']->refused as $code => $reason) {
            throw new CheckoutRuleViolation('The code %1$s does not apply: %2$s Remove it to order.', 'orillacart_coupon_refused', values: [$code, $reason]);
        }

        return $priced;
    }

    /**
     * Whether the order, priced so, can be placed as the customer saw it: every code holds, it costs no more than
     * the summary said, it reaches the minimum, and the way to ship chosen is offered.
     *
     * @param Priced $priced
     */
    private function fits(array $priced, PlaceOrder $command, string $currency): bool
    {
        return $priced['discounts']->refused === []
            && ($command->expectedTotal === null || $priced['bill']->total()->compare(Money::of($command->expectedTotal)) <= 0)
            && $this->minimum->of($priced['sized'], $currency)['minimumOrder'] === null
            && (!$priced['needs_shipping'] || $priced['chosen']?->id === $command->shippingOption);
    }
}
