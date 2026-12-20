<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\Dto\CartContents;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\PricingRequest;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Tax\Application\Dto\TaxAddress;
use OrillaCart\Tax\Application\VatNumbers;

/**
 * The cart priced for the checkout's summary, at the addresses it has: under the reverse charge its VAT number
 * earns, with the way to pay the totals are for, and given the free items its coupons give at that address.
 *
 * @phpstan-import-type Priced from OrderPricing
 */
final readonly class SummaryPrices
{
    public function __construct(
        private CheckoutCart $cart,
        private OrderPricing $pricing,
        private VatNumbers $vatNumbers,
        private GivenItems $given,
        private Currencies $currencies,
    ) {}

    /**
     * @param CheckoutDetails $details the way to ship, the VAT number and the answers the summary is for
     * @param ?string         $payment the way to pay whose fee is priced in
     *
     * @return array{contents: CartContents, priced: Priced}
     *
     * @throws CheckoutRuleViolation for an empty cart, or one with items that cannot be ordered as they are
     */
    public function priced(CartOwner $owner, CheckoutDetails $details, ?TaxAddress $shipping, ?TaxAddress $billing, ?string $payment, string $currency): array
    {
        do {
            $contents = $this->cart->contents($owner);
            $reverse = $this->vatNumbers->reverseCharge($details->billingCountry, $details->vatNumber);
            // The goods' reverse charge is pricing's to decide: not for goods delivered at home, collected at the
            // shop's place or sent out of the EU; services still are.
            $priced = $this->pricing->price(PricingRequest::forCart($contents, $owner->customerId, $currency)->to($shipping, $billing)->shippedBy($details->shippingOption)->underReverseCharge($reverse)->paidBy($payment)->answering($details->fields));
            // A free item that does not come free at this address: the cart is given what its coupons give here,
            // and priced again.
        } while (OrderPricing::unearnedGiven($priced, $this->currencies->decimals($currency)) && $this->given->keep($contents->cartId, $shipping));

        return ['contents' => $contents, 'priced' => $priced];
    }
}
