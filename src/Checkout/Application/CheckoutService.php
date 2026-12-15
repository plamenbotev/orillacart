<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Cart\Application\CartService;
use OrillaCart\Cart\Application\Dto\CartContents;
use OrillaCart\Cart\Application\Dto\CartOwner;
use OrillaCart\Cart\Domain\CartRuleViolation;
use OrillaCart\Catalog\Application\Dto\ItemQuote;
use OrillaCart\Catalog\Application\Dto\QuotedBundleItem;
use OrillaCart\Checkout\Application\Dto\CheckoutCouponView;
use OrillaCart\Checkout\Application\Dto\CheckoutDetails;
use OrillaCart\Checkout\Application\Dto\CheckoutFeeView;
use OrillaCart\Checkout\Application\Dto\CheckoutGiftCardView;
use OrillaCart\Checkout\Application\Dto\CheckoutLineView;
use OrillaCart\Checkout\Application\Dto\CheckoutTaxView;
use OrillaCart\Checkout\Application\Dto\CheckoutView;
use OrillaCart\Checkout\Application\Dto\PlacedOrderView;
use OrillaCart\Checkout\Application\Dto\PlaceOrder;
use OrillaCart\Checkout\Application\Dto\ShippingChoiceView;
use OrillaCart\Checkout\Application\Dto\WrittenLines;
use OrillaCart\Checkout\Domain\Bill;
use OrillaCart\Checkout\Domain\BilledCharge;
use OrillaCart\Checkout\Domain\BilledTax;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Coupons\Application\Discounts;
use OrillaCart\Coupons\Application\Dto\AppliedCoupon;
use OrillaCart\Coupons\Application\Dto\AppliedDiscounts;
use OrillaCart\Coupons\Domain\Coupon;
use OrillaCart\Customers\Application\CustomerService;
use OrillaCart\Customers\Application\Dto\RegisterAccount;
use OrillaCart\Customers\Domain\CustomerNotFound;
use OrillaCart\Extension\Checkout\FieldContext;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\GiftCards\Application\Dto\GiftCardPlan;
use OrillaCart\GiftCards\Application\Dto\GiftCardUse;
use OrillaCart\GiftCards\Application\GiftCardPayments;
use OrillaCart\GiftCards\Application\GiftCardProducts;
use OrillaCart\GiftCards\Domain\GiftCardRuleViolation;
use OrillaCart\Newsletter\Application\Newsletter;
use OrillaCart\Newsletter\Domain\SignUpSource;
use OrillaCart\Ordering\Application\Dto\NewOrder;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Application\OrderLinks;
use OrillaCart\Ordering\Application\OrderPayments;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Payment\Application\Dto\PaymentOptionView;
use OrillaCart\Payment\Application\Dto\StartPayment;
use OrillaCart\Payment\Application\PaymentOptions;
use OrillaCart\Payment\Application\Payments;
use OrillaCart\Payment\Domain\PaymentMethodNotFound;
use OrillaCart\Payment\Domain\PaymentProviderUnavailable;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Settings\Application\LegalSettingsService;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Settings\Application\ShopOpening;
use OrillaCart\Settings\Domain\GuestsAtUnpaidLimit;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\Extension\ExtensionFailures;
use OrillaCart\Shared\Http\Security\CallerKeys;
use OrillaCart\Shared\Lifecycle\Languages;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shipping\Application\DeliveryDays;
use OrillaCart\Shipping\Application\Dto\DeliveryChoiceView;
use OrillaCart\Shipping\Application\Dto\DeliveryDayView;
use OrillaCart\Shipping\Application\Dto\DeliverySlotView;
use OrillaCart\Shipping\Application\Dto\PickupPointView;
use OrillaCart\Shipping\Domain\ShippingRuleViolation;
use OrillaCart\Tax\Application\Dto\ReverseCharge;
use OrillaCart\Tax\Application\Dto\TaxAddress;
use OrillaCart\Tax\Application\VatNumbers;
use Psr\Log\LoggerInterface;

/**
 * Turns a cart into an order: prices it with the customer's addresses (taxes, shipping), offers the ways to
 * ship and pay, and places the order: stock is taken and the order recorded together, then payment starts.
 *
 */
final readonly class CheckoutService
{
    public function __construct(
        private CartService $carts,
        private OrderPricing $pricing,
        private PricedOrderLines $orderLines,
        private PaymentOptions $paymentOptions,
        private Payments $payments,
        private OrderService $orders,
        private OrderPayments $orderPayments,
        private OrderLinks $links,
        private SettingsService $settings,
        private AddressRules $addresses,
        private Transactions $transactions,
        private CustomerService $customers,
        private LoggerInterface $logger,
        private Discounts $discounts,
        private CheckoutFields $fields,
        private VatNumbers $vatNumbers,
        private Languages $languages,
        private ExtensionFailures $failures,
        private OrderFees $fees,
        private DeliveryDays $deliveryDays,
        private AddressChecks $addressChecks,
        private Newsletter $newsletter,
        private GiftCardPayments $giftCards,
        private GiftCardProducts $giftCardProducts,
        private Currencies $currencies,
        private ShownPrices $shownPrices,
        private LegalSettingsService $legal,
        private ShopOpening $opening,
        private GivenItems $given,
        private CallerKeys $callers,
        private EmailConfirmations $emailConfirmations,
        private ShopperLocks $shopperLocks,
    ) {}

    /**
     * @throws CheckoutRuleViolation for an empty cart, or one with items that cannot be ordered as they are
     */
    public function summary(CartOwner $owner, CheckoutDetails $details): CheckoutView
    {
        // Without an address, as in the cart: an estimate for the customer's saved address, or the shop's.
        $estimatedFor = null;
        if ($details->shippingCountry === null && $details->billingCountry === null) {
            $at = $this->estimateAt($owner);
            if ($at !== null) {
                $estimatedFor = $at['country'];
                $details = new CheckoutDetails($at['country'], $at['state'], $at['country'], $at['state'], $details->shippingOption, $at['postcode'], payment: $details->payment, billingPostcode: $at['postcode'], shippingCity: $at['city'], billingCity: $at['city']);
            }
        }
        $shipping = $details->shippingCountry === null ? null : new TaxAddress($details->shippingCountry, $details->shippingState, $details->shippingPostcode, $details->shippingCity);
        $billing = $details->billingCountry === null ? $shipping : new TaxAddress($details->billingCountry, $details->billingState, $details->billingPostcode ?? ($details->billingCountry === $details->shippingCountry ? $details->shippingPostcode : null), $details->billingCity ?? ($details->billingCountry === $details->shippingCountry ? $details->shippingCity : null));
        $contents = $this->contents($owner);
        $reverse = $this->vatNumbers->reverseCharge($details->billingCountry, $details->vatNumber);
        $currency = $this->currencies->current();
        // The methods offered depend on where the order is billed, not on what it costs: the one chosen, or the
        // first, prices its fee in.
        $methods = $this->paymentOptions->available($billing?->country, $currency);
        $gateways = array_map(static fn(PaymentOptionView $method): string => $method->gateway, $methods);
        $payment = \in_array($details->payment, $gateways, true) ? $details->payment : ($gateways[0] ?? null);
        $priced = $this->pricing->price($contents->lines, $shipping, $billing, $details->shippingOption, $details->shippingPostcode, $contents->coupons, $owner->customerId, reverseCharge: $reverse->applies, payment: $payment, currency: $currency, charges: $contents->charges, fields: $details->fields);
        // Goods delivered at home, or out of the EU, are not sold under the reverse charge; services still are.
        // Collected at the shop's place, they are handed over at home: a sale there (OrderPricing::goodsTo()).
        $goods = $this->vatNumbers->forGoodsTo($reverse, $this->pricing->goodsTo($priced, $shipping));
        if ($goods !== $reverse) {
            $priced = $this->pricing->price($contents->lines, $shipping, $billing, $details->shippingOption, $details->shippingPostcode, $contents->coupons, $owner->customerId, reverseCharge: $reverse->applies, payment: $payment, currency: $currency, reverseChargeGoods: $goods->applies, charges: $contents->charges, fields: $details->fields);
            $reverse = OrderPricing::underReverseCharge($reverse, $goods, $priced);
        }
        // A free item that does not come free at this address: the cart is given what its coupons give here.
        if (OrderPricing::unearnedGiven($priced, $this->currencies->decimals($currency)) && $this->given->keep($contents->cartId, $shipping)) {
            return $this->summary($owner, $details);
        }
        $bill = $priced['bill'];
        $plan = $this->giftCards->plan($contents->giftCards, $owner->customerId, $contents->useStoreCredit, $bill->total(), $currency, $this->giftCardProducts->refusesCards(array_map(static fn(array $line): int => $line['quote']->productId, $priced['lines'])));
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
        $lines = array_map(static fn(array $line): array => [$line, ...ShownPrices::line($line['unit_price'], $line['quantity'], (string) $line['total'], (string) $line['discount'], (string) $line['tax'], $includesTax, $withTax)], $priced['lines']);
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
            ...$this->minimum($priced['sized'], $currency),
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
     * The shop's least order and how much more the items need, when they come to less after discounts.
     *
     * @param Money $items what the items come to after discounts, gift cards left out (OrderPricing's sized)
     *
     * @return array{minimumOrder: ?string, minimumShort: ?string}
     */
    private function minimum(Money $items, string $currency): array
    {
        $least = $this->settings->current()->minimumOrder;
        $minimum = $least === null ? null : $this->currencies->amount(Money::of($least), $currency);
        if ($minimum === null || $items->compare($minimum) >= 0) {
            return ['minimumOrder' => null, 'minimumShort' => null];
        }

        return ['minimumOrder' => (string) $minimum, 'minimumShort' => (string) $minimum->subtract($items)];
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

    /**
     * Where to estimate tax and shipping for a customer who has not entered an address: their saved address, else
     * the shop's.
     *
     * @return array{country: string, state: ?string, postcode: ?string, city: ?string}|null
     */
    public function estimateAt(CartOwner $owner): ?array
    {
        $address = $owner->customerId === null ? null : $this->customers->savedAddress($owner->customerId);
        if ($address !== null) {
            return ['country' => $address->country, 'state' => $address->state, 'postcode' => $address->postcode, 'city' => $address->city];
        }
        $shop = $this->settings->current();

        return $shop->shopCountry === null || $shop->shopCountry === '' ? null : ['country' => $shop->shopCountry, 'state' => $shop->shopState, 'postcode' => $shop->shopPostcode, 'city' => null];
    }

    /**
     * @throws CheckoutRuleViolation      for an empty cart, items that cannot be ordered, a missing or unknown
     *                                    shipping rate or payment method, stock that ran out, an address in a
     *                                    country the shop does not sell to, a shop that only shows its catalog,
     *                                    or a price an add-on that fails closed could not set
     * @param string                       $caller  who places it, as the rate limits count callers
     *                                              ("ip:203.0.113.7"): a guest's orders waiting for a transfer
     *                                              are counted by a key of it, up to the shop's setting
     * @param (\Closure(string): bool)|null $mayMail asked, with the email, before a link to confirm it goes:
     *                                              whether one more may be sent, so ordering is no way to flood
     *                                              an address
     *
     * @throws PaymentProviderUnavailable when the payment cannot start; the order is then cancelled
     */
    public function placeOrder(CartOwner $owner, PlaceOrder $command, string $caller = '', ?\Closure $mayMail = null): PlacedOrderView
    {
        try {
            return $this->place($owner, $command, $caller, $mayMail);
        } finally {
            $this->shopperLocks->releaseAll();
        }
    }

    /** placeOrder(), the shopper's lock let go of after it, whatever happened. */
    private function place(CartOwner $owner, PlaceOrder $command, string $caller, ?\Closure $mayMail): PlacedOrderView
    {
        if ($this->settings->current()->catalogOnly) {
            throw new CheckoutRuleViolation('The shop does not take orders online.', 'orillacart_catalog_only');
        }
        if ($this->opening->closedToVisitor()) {
            throw new CheckoutRuleViolation('The shop opens soon: it takes no orders yet.', 'orillacart_opening_soon');
        }
        $acceptsTerms = $this->legal->asksToAcceptTerms();
        if ($acceptsTerms && !$command->acceptsTerms) {
            throw new CheckoutRuleViolation('Accept the terms of sale to order.', 'orillacart_terms_not_accepted');
        }
        $failed = $this->failures->mark();
        // The order is the customer's: a visitor's cart they logged in with becomes theirs before it is read (the
        // storefront's first page did so, a client of the API alone not). When that joins it with what their
        // account's cart held, the order waits: they order what they read, and they have not read this cart yet.
        $joins = $this->carts->claimJoins($owner);
        $this->carts->claim($owner);
        if ($joins) {
            throw new CheckoutRuleViolation('Your cart now also holds what you had left in it before. Look it over, then order.', 'orillacart_cart_joined');
        }
        $contents = $this->contents($owner);
        $billingAddress = $this->addresses->require($command->billing, 'billing');
        $shippingAddress = $command->shippingAddress === null ? $billingAddress : $this->addresses->require($command->shippingAddress, 'shipping');
        $billingTax = new TaxAddress($billingAddress->country, $billingAddress->state, $billingAddress->postcode, $billingAddress->city, $billingAddress->street);
        $shippingTax = new TaxAddress($shippingAddress->country, $shippingAddress->state, $shippingAddress->postcode, $shippingAddress->city, $shippingAddress->street);

        $reverse = $this->vatNumbers->reverseCharge($billingAddress->country, $command->vatNumber);
        $currency = $this->currencies->current();
        // Every automatic discount, or only those that hold whoever orders.
        // The lines are the cart's, or those as written when a coupon made some of them free.
        $price = fn(ReverseCharge $goods, bool $forAnyone = false, ?WrittenLines $written = null): array => $this->pricing->price($written->lines ?? $contents->lines, $shippingTax, $billingTax, $command->shippingOption, $shippingAddress->postcode, $contents->coupons, $owner->customerId, $command->email, reverseCharge: $reverse->applies, payment: $command->payment, currency: $currency, automatic: $forAnyone ? $this->discounts->automaticForAnyone() : null, reverseChargeGoods: $goods->applies, charges: $contents->charges, fields: self::fieldsAsText($command->fields));
        $forAnyone = false;
        $priced = $price($reverse);
        // Goods delivered at home, or out of the EU, are not sold under the reverse charge; services still are.
        $goods = $this->vatNumbers->forGoodsTo($reverse, $this->pricing->goodsTo($priced, $shippingTax));
        if ($goods !== $reverse) {
            $priced = $price($goods);
        }
        // A guest's summary was priced before it knew the email, so without an automatic discount for first orders
        // or once per customer. When that discount would make the order other than they saw (shipping no longer
        // free under a threshold, below the minimum, a code it does not combine with), the order is what they saw:
        // without it. Codes still go by the email.
        if ($owner->customerId === null && !$this->fits($priced, $command, $currency)) {
            $seen = $price($goods, true);
            if ($this->fits($seen, $command, $currency)) {
                $priced = $seen;
                $forAnyone = true;
            }
        }
        $reverse = OrderPricing::underReverseCharge($reverse, $goods, $priced);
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
            $written = $price($goods, $forAnyone, $asGiven);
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
        ['minimumOrder' => $minimum] = $this->minimum($priced['sized'], $currency);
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
        $plan = $this->giftCards->plan($contents->giftCards, $owner->customerId, $contents->useStoreCredit, $bill->total(), $currency, $this->giftCardProducts->refusesCards(array_map(static fn(array $line): int => $line['quote']->productId, $priced['lines'])));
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
        $registering = $this->registration($owner, $command);

        // A customer made to try the shop out places test orders (design 62).
        $test = false;
        if ($owner->customerId !== null) {
            try {
                $test = $this->customers->account($owner->customerId)->test;
            } catch (CustomerNotFound) {
                $test = false;
            }
        }
        // Orders waiting for a transfer keep their stock: one shopper holds no more than a few at once, so a limited
        // run is not bought up by orders never paid. Counted by account, or for a guest by where they order from
        // (the order keeps a key of it while it waits), never by an email as typed, which anyone can type to lock
        // its owner out. Only orders that were placed and still wait count: one paid or cancelled makes room, a try
        // that was refused takes none. An order paid online now, or on delivery, holds nothing unpaid, and is never
        // refused. The words tell nothing of anyone's orders.
        $most = $this->settings->current()->unpaidOrdersEach;
        $offline = $gateway !== null && \in_array($gateway, $this->paymentOptions->paidOffline(), true);
        $callerKey = $offline && !$test && $owner->customerId === null && $caller !== '' ? $this->callers->of($caller) : null;
        $tooMany = static fn(): CheckoutRuleViolation => new CheckoutRuleViolation('Too many orders wait for a payment like this one. Choose another way to pay, or pay for the orders that wait first.', 'orillacart_too_many_unpaid_orders');
        // Counted and placed in the shopper's turn: two orders sent at once do not both see room (PLAN 1008).
        if ($most !== null && $offline && !$test && $owner->customerId !== null) {
            $this->turn('customer:' . $owner->customerId);
        }
        if ($most !== null && $callerKey !== null) {
            $this->turn('caller:' . $callerKey);
        }
        if ($most !== null && $offline && !$test && $owner->customerId !== null && $this->orders->countUnpaidOnHold($owner->customerId, $this->paymentOptions->paidOffline()) >= $most) {
            throw $tooMany();
        }
        if ($most !== null && $callerKey !== null && $this->orders->countUnpaidOnHoldOfCaller($callerKey, $this->paymentOptions->paidOffline()) >= $most) {
            // The place is full, which people who share an address (an office, a campus) fill between them. A
            // guest who shows the mailbox is theirs, by the link sent to it and followed on whatever device reads
            // the mail, is counted by that mailbox instead: the order keeps a key of it in place of the address's.
            if ($this->settings->current()->guestsAtUnpaidLimit !== GuestsAtUnpaidLimit::ConfirmEmail->value) {
                throw $tooMany();
            }
            if (!$this->emailConfirmations->confirmed($command->email, $owner->token)) {
                if ($owner->token === null || ($mayMail !== null && !$mayMail($command->email))) {
                    throw $tooMany();
                }
                $this->emailConfirmations->send($command->email, $owner->token, $this->languages->current());

                throw new CheckoutRuleViolation('Too many orders wait for a payment like this one. To order this way, confirm your email: we sent a link to %s. Follow it, on any device, then place the order again here; or choose another way to pay.', 'orillacart_confirm_email', values: [$command->email]);
            }
            $callerKey = $this->callers->of(EmailConfirmations::shopper($command->email));
            $this->turn('caller:' . $callerKey);
            if ($this->orders->countUnpaidOnHoldOfCaller($callerKey, $this->paymentOptions->paidOffline()) >= $most) {
                throw $tooMany();
            }
        }
        $order = $this->transactions->runRetrying(fn(): OrderView => $this->claimed($contents, fn(): OrderView => $this->redeemed($priced, $plan, $owner, $command->email, $this->orders->place(new NewOrder(
            $owner->customerId,
            $command->email,
            $billingAddress,
            $priced['needs_shipping'] ? $shippingAddress : null,
            $this->orderLines->orderLines($priced),
            $this->pricing->shipping($priced, $pickupPoint),
            (string) $bill->total(),
            $currency,
            $gateway,
            $gateway === null ? '' : $this->paymentOptions->name($gateway),
            $gateway === null ? '' : $this->paymentOptions->receiptNote($gateway),
            $command->note,
            $answers,
            $bill->includesTax(),
            $reverse->number,
            $reverse->applies,
            $this->languages->current(),
            $delivery?->date,
            $delivery?->slot,
            $delivery?->key,
            $this->pricing->exemption($priced),
            $this->pricing->taxProvider($priced),
            $priced['import']->scheme,
            $priced['import']->charges ? $priced['import']->number : null,
            $currency === $this->settings->current()->currency ? null : $this->settings->current()->currency,
            $currency === $this->settings->current()->currency ? null : $this->currencies->rate($currency),
            $command->buyerReference,
            $gateway === null ? null : $this->paymentOptions->shopName($gateway),
            $shopAnswers,
            test: $test,
            callerKey: $callerKey,
        )), $gateway === null)));
        foreach ([...$this->failures->since($failed), ...$addressNotes] as $failure) {
            $this->orders->note($order->number, $failure, false);
        }
        if ($acceptsTerms) {
            $this->orders->note($order->number, 'The customer accepted the terms of sale.', false);
        }
        $mismatch = $this->vatNumbers->nameMismatch($reverse, trim($command->billing->firstName . ' ' . $command->billing->lastName), $command->email);
        if ($mismatch !== null) {
            $this->orders->needsAttention($order->number, $mismatch);
        }
        $receiptUrl = $this->links->receiptUrl($order->number);

        if ($gateway === null) {
            $this->carts->clear($contents->cartId, $order->number, $order->total, $order->currency);
            $this->rememberCustomer($owner, $command, $registering, $order->number, $billingAddress, $priced['needs_shipping'] ? $shippingAddress : null);

            return $this->placed($order->number, $receiptUrl, null);
        }
        try {
            $payment = $this->payments->start(StartPayment::forOrder($order, $gateway));
        } catch (PaymentProviderUnavailable|PaymentMethodNotFound $e) {
            // The stock and the coupons' uses go back, and the customer keeps the cart to try again.
            // Together: an order cancelled with its cart still marked as being ordered from would keep the cart
            // from being ordered again until the mark ran out.
            $this->transactions->run(function () use ($order, $contents): void {
                $this->orders->cancel($order->number, 'The payment could not start.');
                $this->carts->notPlacing($contents->cartId);
            });
            if ($e instanceof PaymentMethodNotFound) {
                // Turned off between the summary and the order: the customer chooses another way to pay.
                throw new CheckoutRuleViolation('This way to pay is no longer offered. Choose another.', 'orillacart_payment_required', $e);
            }

            throw $e;
        }
        // Only now is the order the customer's to pay, and the cart done with.
        $this->carts->clear($contents->cartId, $order->number, $order->total, $order->currency);
        $this->rememberCustomer($owner, $command, $registering, $order->number, $billingAddress, $priced['needs_shipping'] ? $shippingAddress : null);
        if ($payment->isOffline()) {
            $this->orderPayments->hold($order->number);
        }

        return $this->placed($order->number, $receiptUrl, $payment->redirectUrl);
    }

    /**
     * Whether the order makes the customer an account, refused before anything is placed when it cannot.
     *
     * @throws CheckoutRuleViolation when the shop requires an account
     * @throws RuleViolation         for an email that has an account, or a short password
     */
    /** @throws CheckoutRuleViolation when another of the shopper's orders keeps its turn too long */
    private function turn(string $who): void
    {
        if (!$this->shopperLocks->hold($who)) {
            throw new CheckoutRuleViolation('Another of your orders is being placed right now. Wait a moment, then place this one again.', 'orillacart_order_in_progress');
        }
    }

    private function registration(CartOwner $owner, PlaceOrder $command): bool
    {
        if ($owner->customerId !== null) {
            return false;
        }
        if ($command->createAccount && $this->customers->accountsOffered()) {
            return true;
        }
        if ($this->customers->accountsRequired()) {
            throw new CheckoutRuleViolation('Log in or make an account to order.', 'orillacart_account_required');
        }

        return false;
    }

    private function rememberCustomer(CartOwner $owner, PlaceOrder $command, bool $registering, int $orderId, AddressData $billing, ?AddressData $shippingAddress): void
    {
        if ($registering) {
            // The order is a guest's until the customer follows the emailed link; the account then has it.
            try {
                $this->customers->requestAccount(new RegisterAccount($command->email, $billing->firstName, $billing->lastName), $orderId);
            } catch (RuleViolation $e) {
                $this->logger->warning('No account was asked for with order {order}: {reason}', ['order' => $orderId, 'reason' => $e->getMessage()]);
            }
        } elseif ($owner->customerId !== null && $command->rememberAddresses) {
            $this->customers->rememberAddresses($owner->customerId, $billing, $shippingAddress);
        }
        if ($command->newsletter && $this->newsletter->offer() !== null) {
            $this->newsletter->subscribe($command->email, $billing->firstName, $billing->lastName, SignUpSource::Checkout, $owner->customerId);
        }
    }

    /**
     * Places the order from the cart under the cart's lock, in the placement's transaction: a second submit of
     * the same checkout waits for the first and is then refused instead of placing the order twice, whether it
     * finds the order still being placed or the cart emptied by it (a resubmit that priced before the cart was
     * cleared).
     *
     * @param \Closure(): OrderView $place
     *
     * @param-immediately-invoked-callable $place
     *
     * @throws CheckoutRuleViolation while an order is being placed from the cart
     * @throws CartRuleViolation     for a cart emptied or changed since it was priced
     */
    private function claimed(CartContents $contents, \Closure $place): OrderView
    {
        $cartId = $contents->cartId;
        if ($this->carts->lockForOrder($cartId, $contents->fingerprint) !== null) {
            throw new CheckoutRuleViolation('This order is already being placed. Wait a moment, then look at your email or your account.', 'orillacart_order_in_progress');
        }
        $order = $place();
        $this->carts->placing($cartId, $order->number);

        return $order;
    }

    /**
     * Counts the coupons' uses for the order, and takes what gift cards pay, in its transaction.
     *
     * @param array{discounts: AppliedDiscounts} $priced
     */
    private function redeemed(array $priced, GiftCardPlan $plan, CartOwner $owner, string $email, OrderView $order, bool $free = false): OrderView
    {
        $this->discounts->redeem($order->number, $priced['discounts']->coupons, $owner->customerId, $email);
        if ($plan->uses !== []) {
            try {
                $this->giftCards->pay($order->number, $plan, $order->currency);
            } catch (GiftCardRuleViolation $e) {
                throw new CheckoutRuleViolation($e->text, $e->errorCode, $e);
            }
            // As the payment will be asked for: the rest the gift cards left.
            $order = $this->orders->order($order->number);
        }
        if ($free) {
            // Nothing to pay: paid with the order, in its transaction, so a free order is never left unpaid.
            $this->orderPayments->markPaid($order->number, null);
        }

        return $order;
    }

    /**
     * The answers as the order adjusters read them: text by field id, a checked box "1", an unchecked one absent.
     *
     * @param array<string, string|bool|int> $fields
     *
     * @return array<string, string>
     */
    public static function fieldsAsText(array $fields): array
    {
        $text = [];
        foreach ($fields as $id => $answer) {
            if ($answer === false || $answer === '') {
                continue;
            }
            $text[(string) $id] = $answer === true ? '1' : (string) $answer;
        }

        return $text;
    }

    private function placed(int $number, string $receiptUrl, ?string $redirectUrl): PlacedOrderView
    {
        $order = $this->orders->order($number);

        return new PlacedOrderView($order->number, $order->status, $order->total, $receiptUrl, $redirectUrl);
    }

    /**
     * Whether the order, priced so, can be placed as the customer saw it: every code holds, it costs no more than
     * the summary said, it reaches the minimum, and the way to ship chosen is offered.
     *
     * @param array{bill: Bill, discounts: AppliedDiscounts, needs_shipping: bool, chosen: ?ShippingChoiceView, sized: Money, ...} $priced
     */
    private function fits(array $priced, PlaceOrder $command, string $currency): bool
    {
        return $priced['discounts']->refused === []
            && ($command->expectedTotal === null || $priced['bill']->total()->compare(Money::of($command->expectedTotal)) <= 0)
            && $this->minimum($priced['sized'], $currency)['minimumOrder'] === null
            && (!$priced['needs_shipping'] || $priced['chosen']?->id === $command->shippingOption);
    }

    /**
     * What the cart holds, for a change to it by what it holds, inside that change's transaction: a visitor's cart
     * the customer logged in with becomes theirs first, as every change to a cart makes it, and the cart's lock is
     * held from here (CartService::hold()), so two changes at once do not each start from what the other is about
     * to replace.
     *
     * @throws CheckoutRuleViolation for an empty cart, or one a cart rule refuses
     */
    public function claimedContents(CartOwner $owner): CartContents
    {
        $this->carts->hold($owner);

        return $this->contents($owner);
    }

    private function contents(CartOwner $owner): CartContents
    {
        $contents = $this->carts->contents($owner) ?? throw new CheckoutRuleViolation('The cart is empty.', 'orillacart_cart_empty');
        if ($contents->refusals !== []) {
            throw new CheckoutRuleViolation(implode(' ', $contents->refusals), 'orillacart_cart_refused');
        }

        return $contents;
    }
}
