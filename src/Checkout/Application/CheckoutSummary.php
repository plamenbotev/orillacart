<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Catalog\Application\Dto\ItemQuote;
use OrillaCart\Catalog\Application\Dto\QuotedBundleItem;
use OrillaCart\Checkout\Application\Dto\CheckoutCouponView;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\CheckoutFeeView;
use OrillaCart\Checkout\Application\Dto\CheckoutGiftCardView;
use OrillaCart\Checkout\Application\Dto\CheckoutLineView;
use OrillaCart\Checkout\Application\Dto\CheckoutTaxView;
use OrillaCart\Checkout\Application\Dto\CheckoutView;
use OrillaCart\Checkout\Application\Dto\PricingRequest;
use OrillaCart\Checkout\Domain\BilledCharge;
use OrillaCart\Checkout\Domain\BilledTax;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Coupons\Application\Dto\AppliedCoupon;
use OrillaCart\Coupons\Domain\Coupon;
use OrillaCart\Customers\Application\CustomerService;
use OrillaCart\GiftCards\Application\Dto\GiftCardPlan;
use OrillaCart\GiftCards\Application\Dto\GiftCardUse;
use OrillaCart\Payment\Application\Dto\PaymentOptionView;
use OrillaCart\Payment\Application\PaymentOptions;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shipping\Application\DeliveryDays;
use OrillaCart\Shipping\Application\Dto\DeliveryChoiceView;
use OrillaCart\Shipping\Application\Dto\DeliveryDayView;
use OrillaCart\Shipping\Application\Dto\DeliverySlotView;
use OrillaCart\Shipping\Application\Dto\PickupPointView;
use OrillaCart\Tax\Application\Dto\TaxAddress;
use OrillaCart\Tax\Application\VatNumbers;

/**
 * The checkout's summary of a cart: priced with the customer's addresses (taxes, shipping), with the ways to ship
 * and pay offered and what each costs. Reading it changes nothing but the items the cart's coupons give.
 */
final readonly class CheckoutSummary
{
    public function __construct(
        private CheckoutCart $cart,
        private CheckoutEstimates $estimates,
        private OrderPricing $pricing,
        private PaymentOptions $paymentOptions,
        private OrderFees $fees,
        private VatNumbers $vatNumbers,
        private Currencies $currencies,
        private GivenItems $given,
        private GiftCardPlans $giftCardPlans,
        private ShownPrices $shownPrices,
        private CustomerService $customers,
        private CheckoutFields $fields,
        private DeliveryDays $deliveryDays,
        private MinimumOrder $minimum,
    ) {}

    /**
     * @throws CheckoutRuleViolation for an empty cart, or one with items that cannot be ordered as they are
     */
    public function summary(CartOwner $owner, CheckoutDetails $details): CheckoutView
    {
        // Without an address, as in the cart: an estimate for the customer's saved address, or the shop's.
        $estimatedFor = null;
        if ($details->shippingCountry === null && $details->billingCountry === null) {
            $at = $this->estimates->estimateAt($owner);
            if ($at !== null) {
                $estimatedFor = $at['country'];
                $details = new CheckoutDetails($at['country'], $at['state'], $at['country'], $at['state'], $details->shippingOption, $at['postcode'], payment: $details->payment, billingPostcode: $at['postcode'], shippingCity: $at['city'], billingCity: $at['city']);
            }
        }
        $shipping = $details->shippingCountry === null ? null : new TaxAddress($details->shippingCountry, $details->shippingState, $details->shippingPostcode, $details->shippingCity);
        $billing = $details->billingCountry === null ? $shipping : new TaxAddress($details->billingCountry, $details->billingState, $details->billingPostcode ?? ($details->billingCountry === $details->shippingCountry ? $details->shippingPostcode : null), $details->billingCity ?? ($details->billingCountry === $details->shippingCountry ? $details->shippingCity : null));
        $contents = $this->cart->contents($owner);
        $reverse = $this->vatNumbers->reverseCharge($details->billingCountry, $details->vatNumber);
        $currency = $this->currencies->current();
        // The methods offered depend on where the order is billed, not on what it costs: the one chosen, or the
        // first, prices its fee in.
        $methods = $this->paymentOptions->available($billing?->country, $currency);
        $gateways = array_map(static fn(PaymentOptionView $method): string => $method->gateway, $methods);
        $payment = \in_array($details->payment, $gateways, true) ? $details->payment : ($gateways[0] ?? null);
        // The goods' reverse charge is pricing's to decide: not for goods delivered at home, collected at the shop's
        // place or sent out of the EU; services still are.
        $priced = $this->pricing->price(PricingRequest::forCart($contents, $owner->customerId, $currency)->to($shipping, $billing)->shippedBy($details->shippingOption)->underReverseCharge($reverse)->paidBy($payment)->answering($details->fields));
        $reverse = $priced['reverse_charge'];
        // A free item that does not come free at this address: the cart is given what its coupons give here.
        if (OrderPricing::unearnedGiven($priced, $this->currencies->decimals($currency)) && $this->given->keep($contents->cartId, $shipping)) {
            return $this->summary($owner, $details);
        }
        $bill = $priced['bill'];
        $plan = $this->giftCardPlans->plan($contents, $owner->customerId, $priced, $currency);
        $due = $bill->total()->subtract($plan->total());
        $base = $bill->subtotal()->subtract($bill->discount())->add($bill->shipping());
        $applied = [];
        foreach ($priced['discounts']->coupons as $coupon) {
            $applied[$coupon->code] = new CheckoutCouponView($coupon->code, $coupon->description, (string) Money::of($coupon->amount), $coupon->freeShipping, null, $coupon->automatic);
        }
        $automatic = array_values(array_filter($applied, static fn(CheckoutCouponView $coupon): bool => $coupon->automatic));
        $coupons = array_map(
            static fn(string $code): CheckoutCouponView => $applied[Coupon::normalize($code)] ?? new CheckoutCouponView(Coupon::normalize($code), '', '0', false, $priced['discounts']->refused[Coupon::normalize($code)] ?? new Text('This code is not valid.')),
            $contents->coupons,
        );
        $coupons = [...$automatic, ...$coupons];
        // The amounts shown with tax or without, as the shop chose for the cart and checkout; the totals stay.
        $includesTax = $bill->includesTax();
        $withTax = $this->shownPrices->cartShowsTax();
        $lines = array_map(static fn(array $line): array => [$line, ...ShownPrices::line($line, $includesTax, $withTax)], $priced['lines']);
        $subtotal = $withTax === $includesTax ? $bill->subtotal() : array_reduce($lines, static fn(Money $sum, array $line): Money => $sum->add(Money::of($line[2])), Money::zero());
        $discount = $withTax === $includesTax ? $bill->discount() : array_reduce($lines, static fn(Money $sum, array $line): Money => $sum->add(Money::of($line[3])), Money::zero());

        $descriptions = array_column(array_map(static fn(AppliedCoupon $coupon): array => [$coupon->code, $coupon->description], $priced['discounts']->coupons), 1, 0);

        return new CheckoutView(
            array_map(static function (array $shown) use ($descriptions): CheckoutLineView {
                [$line, $unitPrice, $total, $discount] = $shown;

                return new CheckoutLineView(
                    $line['quote']->name,
                    OrderPricing::options($line['quote']),
                    $line['quantity'],
                    $unitPrice,
                    $total,
                    (string) $line['tax'],
                    $line['quote']->shownBackorder($line['quantity']),
                    $discount,
                    array_map(static fn(QuotedBundleItem $item): array => ['name' => $item->name, 'quantity' => $item->quantity], $line['quote']->contents),
                    $line['given'] !== null,
                    array_map(static fn(array $answer): array => ['label' => $answer['label'], 'answer' => $answer['answer']], $line['personalisation']),
                    $line['given'] === null ? null : ($descriptions[$line['given']] ?? ''),
                    $line['add_on']['label'] ?? null,
                );
            }, $lines),
            $priced['needs_shipping'],
            $priced['options'],
            $priced['chosen']?->id,
            !$due->isZero(),
            $due->isZero() ? [] : $methods,
            array_map(static fn(BilledTax $tax): CheckoutTaxView => new CheckoutTaxView($tax->name, $tax->percent, (string) $tax->items, (string) $tax->shipping, (string) $tax->total()), $bill->taxes()),
            (string) $subtotal,
            (string) $bill->itemsTax(),
            (string) ShownPrices::amount((string) $bill->shipping(), (string) $bill->shippingTax(), $includesTax, $withTax),
            (string) $bill->shippingTax(),
            (string) $bill->total(),
            $currency,
            $this->customers->accountMode(),
            $pickupPoints = $this->pricing->pickupPoints($priced, $details->shippingCountry, $details->shippingPostcode),
            \in_array($details->pickupPoint, array_map(static fn(PickupPointView $point): string => $point->id, $pickupPoints), true) ? $details->pickupPoint : null,
            (string) $discount,
            $coupons,
            $this->fields->asked(array_map(static fn(array $line): ItemQuote => $line['quote'], $priced['lines']), $priced['needs_shipping']),
            $withTax,
            $this->vatNumbers->asked(),
            $reverse->applies,
            $reverse->message,
            $estimatedFor,
            $priced['free_from'] === null ? null : (string) Money::of($priced['free_from'])->subtract($priced['sized']),
            $due->isZero() ? null : $payment,
            array_map(static fn(int $index, BilledCharge $fee): CheckoutFeeView => new CheckoutFeeView(
                $fee->label,
                (string) ShownPrices::amount((string) $fee->amount, (string) $fee->tax(), $includesTax, $withTax),
                $priced['fee_lines'][$index]['quantity'] ?? 1,
                $priced['fee_lines'][$index]['as_line'] ?? false,
                ($priced['fee_lines'][$index]['type'] ?? 'fee') === 'charge',
            ), array_keys($bill->charges(BilledCharge::FEE)), array_values($bill->charges(BilledCharge::FEE))),
            (string) $bill->feesTax(),
            $due->isZero() ? [] : $this->paymentFees($gateways, $base, $currency),
            $delivery = $priced['needs_shipping'] ? $this->deliveryDays->forOption($priced['chosen']?->id) : null,
            ...self::deliveryChosen($delivery, $details->deliveryDate, $details->deliverySlot),
            ...$this->minimum->of($priced['sized'], $currency),
            shipsFrom: $priced['ships_from'],
            giftCards: self::giftCardViews($contents->giftCards, $plan),
            giftCardTotal: (string) $plan->total(),
            amountDue: (string) $due,
            storeCredit: $plan->storeCredit,
            usingStoreCredit: $contents->useStoreCredit && array_any($plan->uses, static fn(GiftCardUse $use): bool => $use->code === null),
            importScheme: $priced['import']->scheme,
            importCharges: $priced['import']->applies() && !$priced['import']->charges,
            freeShippingFrom: $priced['free_from'],
        );
    }

    /**
     * The codes as entered, each with what it pays or why it cannot, and the store credit when it pays.
     *
     * @param list<string> $codes
     *
     * @return list<CheckoutGiftCardView>
     */
    private static function giftCardViews(array $codes, GiftCardPlan $plan): array
    {
        $views = [];
        foreach ($codes as $code) {
            $use = array_find($plan->uses, static fn(GiftCardUse $use): bool => $use->code === $code);
            if ($use !== null) {
                $views[] = new CheckoutGiftCardView($code, $use->label, $use->amount, $use->balance);
            } elseif (isset($plan->refused[$code])) {
                $views[] = new CheckoutGiftCardView($code, $code, '0', refused: $plan->refused[$code]);
            }
        }
        foreach ($plan->uses as $use) {
            if ($use->code === null) {
                $views[] = new CheckoutGiftCardView(null, $use->label, $use->amount, $use->balance);
            }
        }

        return $views;
    }

    /**
     * The day and time of day the form shows chosen: the customer's when they are offered, otherwise the first
     * day for a choice the customer must make.
     *
     * @return array{?string, ?string}
     */
    private static function deliveryChosen(?DeliveryChoiceView $delivery, ?string $date, ?string $slot): array
    {
        if ($delivery === null) {
            return [null, null];
        }
        $day = array_find($delivery->days, static fn(DeliveryDayView $day): bool => $day->date === $date)
            ?? ($delivery->required ? ($delivery->days[0] ?? null) : null);
        $open = array_values(array_filter($day->slots ?? [], static fn(DeliverySlotView $offered): bool => !$offered->full));
        $chosen = array_find($open, static fn(DeliverySlotView $offered): bool => $offered->id === $slot) ?? ($open[0] ?? null);

        return [$day?->date, $chosen?->id];
    }

    /**
     * What each way to pay adds to an order of this much, before tax, for the customer choosing.
     *
     * @param list<string> $gateways
     *
     * @return array<string, string> by gateway, those without a fee left out
     */
    private function paymentFees(array $gateways, Money $base, string $currency): array
    {
        $fees = [];
        foreach ($gateways as $gateway) {
            // Fees are the shop's: worked out on what the order is worth in its currency.
            $fee = $this->fees->paymentFee($gateway, $this->currencies->back($base, $currency));
            if ($fee !== null) {
                $fees[$gateway] = (string) $this->currencies->amount($fee, $currency)->rounded($this->currencies->decimals($currency));
            }
        }

        return $fees;
    }
}
