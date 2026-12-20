<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\ItemQuote;
use OrillaCart\Checkout\Application\Dto\CheckedOrder;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Application\Dto\PricingRequest;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Extension\Checkout\FieldContext;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Extension\ExtensionFailures;

/**
 * Everything an order is checked for before it is placed, in the order the shopper is told of it: the cart, the
 * addresses, the price as they saw it, the minimum, the way to ship and the day, the gift cards and the way to pay,
 * the answers to the checkout's questions. Nothing is changed but the items the cart's coupons give.
 */
final readonly class OrderChecks
{
    public function __construct(
        private CheckoutCart $cart,
        private PlacedAddresses $addresses,
        private Currencies $currencies,
        private SeenPrices $seenPrices,
        private ExtensionFailures $failures,
        private MinimumOrder $minimum,
        private CheckoutShipping $shipping,
        private CheckoutPayment $payment,
        private CheckoutFields $fields,
    ) {}

    /**
     * @param int $failed the add-ons' failures counted before (ExtensionFailures::mark()): one that fails closed
     *                    since refuses the order for now
     *
     * @throws CheckoutRuleViolation
     */
    public function check(CartOwner $owner, PlaceOrder $command, int $failed): CheckedOrder
    {
        $contents = $this->cart->contents($owner);
        ['billing' => $billingAddress, 'shipping' => $shippingAddress, 'billingTax' => $billingTax, 'shippingTax' => $shippingTax, 'reverse' => $reverse] = $this->addresses->required($command);
        $currency = $this->currencies->current();
        $request = PricingRequest::forCart($contents, $owner->customerId, $currency)->to($shippingTax, $billingTax)->shippedBy($command->shippingOption)->byEmail($command->email)->underReverseCharge($reverse)->paidBy($command->payment)->answering(CheckoutFields::asText($command->fields));
        $priced = $this->seenPrices->price($request, $contents, $command, $owner->customerId, $shippingTax, $currency);
        $reverse = $priced['reverse_charge'];
        if ($this->failures->closedSince($failed)) {
            throw new CheckoutRuleViolation('Some prices cannot be worked out right now. Try again in a moment.', 'orillacart_prices_unavailable');
        }
        $addressNotes = $this->addresses->checked($billingAddress, $priced['needs_shipping'] && $command->shippingAddress !== null ? $shippingAddress : null);
        if ($command->expectedTotal !== null && $priced['bill']->total()->compare(Money::of($command->expectedTotal)) > 0) {
            // A price, a rule, a coupon or a rate changed since the summary: the customer never pays more than they
            // saw. Less goes through, as a first-order discount the email made hold.
            throw new CheckoutRuleViolation('The total of your order changed. Review it and place the order again.', 'orillacart_cart_changed');
        }
        $this->minimum->required($priced['sized'], $currency);
        ['pickupPoint' => $pickupPoint, 'delivery' => $delivery] = $this->shipping->required($priced, $command, $shippingAddress, $currency);
        ['plan' => $plan, 'gateway' => $gateway] = $this->payment->required($contents, $owner->customerId, $priced, $currency, $command->payment, $billingAddress->country);

        [$answers, $shopAnswers] = $this->fields->answers($command->fields, new FieldContext($command->email, $billingAddress->country, $priced['needs_shipping'] ? $shippingAddress->country : null, $owner->customerId), array_map(static fn(array $line): ItemQuote => $line['quote'], $priced['lines']), $priced['needs_shipping']);

        return new CheckedOrder($contents, $priced, $billingAddress, $priced['needs_shipping'] ? $shippingAddress : null, $reverse, $currency, $pickupPoint, $delivery, $plan, $gateway, $answers, $shopAnswers, $addressNotes);
    }
}
