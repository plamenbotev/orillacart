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
use OrillaCart\Payment\Application\PaymentOptions;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Extension\ExtensionFailures;
use OrillaCart\Shipping\Application\DeliveryDays;
use OrillaCart\Shipping\Domain\ShippingRuleViolation;
use OrillaCart\Tax\Application\Dto\TaxAddress;
use OrillaCart\Tax\Application\VatNumbers;

/**
 * Everything an order is checked for before it is placed, in the order the shopper is told of it: the cart, the
 * addresses, the price as they saw it, the minimum, the way to ship and the day, the gift cards and the way to pay,
 * the answers to the checkout's questions. Nothing is changed but the items the cart's coupons give.
 */
final readonly class OrderChecks
{
    public function __construct(
        private CheckoutCart $cart,
        private AddressRules $addresses,
        private VatNumbers $vatNumbers,
        private Currencies $currencies,
        private SeenPrices $seenPrices,
        private ExtensionFailures $failures,
        private AddressChecks $addressChecks,
        private MinimumOrder $minimum,
        private OrderPricing $pricing,
        private DeliveryDays $deliveryDays,
        private GiftCardPlans $giftCardPlans,
        private PaymentOptions $paymentOptions,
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
        $billingAddress = $this->addresses->require($command->billing, 'billing');
        $shippingAddress = $command->shippingAddress === null ? $billingAddress : $this->addresses->require($command->shippingAddress, 'shipping');
        $billingTax = new TaxAddress($billingAddress->country, $billingAddress->state, $billingAddress->postcode, $billingAddress->city, $billingAddress->street);
        $shippingTax = new TaxAddress($shippingAddress->country, $shippingAddress->state, $shippingAddress->postcode, $shippingAddress->city, $shippingAddress->street);

        $reverse = $this->vatNumbers->reverseCharge($billingAddress->country, $command->vatNumber);
        $currency = $this->currencies->current();
        $request = PricingRequest::forCart($contents, $owner->customerId, $currency)->to($shippingTax, $billingTax)->shippedBy($command->shippingOption)->byEmail($command->email)->underReverseCharge($reverse)->paidBy($command->payment)->answering(CheckoutFields::asText($command->fields));
        $priced = $this->seenPrices->price($request, $contents, $command, $owner->customerId, $shippingTax, $currency);
        $reverse = $priced['reverse_charge'];
        if ($this->failures->closedSince($failed)) {
            throw new CheckoutRuleViolation('Some prices cannot be worked out right now. Try again in a moment.', 'orillacart_prices_unavailable');
        }
        // Asked before the order is placed: a check the shop cannot do without that fails refuses it for now.
        $addressNotes = $this->addressChecks->kept($billingAddress, $priced['needs_shipping'] && $command->shippingAddress !== null ? $shippingAddress : null);
        $bill = $priced['bill'];
        if ($command->expectedTotal !== null && $bill->total()->compare(Money::of($command->expectedTotal)) > 0) {
            // A price, a rule, a coupon or a rate changed since the summary: the customer never pays more than they
            // saw. Less goes through, as a first-order discount the email made hold.
            throw new CheckoutRuleViolation('The total of your order changed. Review it and place the order again.', 'orillacart_cart_changed');
        }
        ['minimumOrder' => $minimum] = $this->minimum->of($priced['sized'], $currency);
        if ($minimum !== null) {
            throw new CheckoutRuleViolation('Orders start at %1$s %2$s. Add more items to order.', 'orillacart_below_minimum_order', values: [Money::of($minimum)->format($this->currencies->decimals($currency)), $currency]);
        }
        $chosen = $priced['chosen'];
        if ($priced['needs_shipping'] && ($chosen === null || $chosen->id !== $command->shippingOption)) {
            if ($priced['options'] === [] && $priced['ships_from'] !== null) {
                throw new CheckoutRuleViolation('Delivery to this address needs an order of at least %1$s %2$s.', 'orillacart_shipping_required', values: [Money::of($priced['ships_from'])->format($this->currencies->decimals($currency)), $currency]);
            }
            throw new CheckoutRuleViolation($priced['options'] === [] ? 'The order cannot be shipped to this address.' : 'Choose how to ship the order.', 'orillacart_shipping_required');
        }
        $pickupPoint = $this->pricing->pickupPoint($priced, $shippingAddress->country, $shippingAddress->postcode, $command->pickupPoint);
        try {
            $delivery = $priced['needs_shipping'] ? $this->deliveryDays->pick($chosen?->id, $command->deliveryDate, $command->deliverySlot) : null;
        } catch (ShippingRuleViolation $e) {
            throw new CheckoutRuleViolation($e->text, $e->errorCode, $e);
        }
        $plan = $this->giftCardPlans->plan($contents, $owner->customerId, $priced, $currency);
        foreach ($plan->refused as $code => $reason) {
            throw new CheckoutRuleViolation('The gift card %1$s cannot pay: %2$s Remove it to order.', 'orillacart_gift_card_refused', values: [$code, $reason]);
        }
        $needsPayment = !$bill->total()->subtract($plan->total())->isZero();
        $gateway = null;
        if ($needsPayment) {
            if ($command->payment === null || !$this->paymentOptions->isAvailable($command->payment, $billingAddress->country, $currency)) {
                throw new CheckoutRuleViolation('Choose how to pay.', 'orillacart_payment_required');
            }
            $gateway = $command->payment;
        }

        [$answers, $shopAnswers] = $this->fields->answers($command->fields, new FieldContext($command->email, $billingAddress->country, $priced['needs_shipping'] ? $shippingAddress->country : null, $owner->customerId), array_map(static fn(array $line): ItemQuote => $line['quote'], $priced['lines']), $priced['needs_shipping']);

        return new CheckedOrder($contents, $priced, $billingAddress, $priced['needs_shipping'] ? $shippingAddress : null, $reverse, $currency, $pickupPoint, $delivery, $plan, $gateway, $answers, $shopAnswers, $addressNotes);
    }
}
