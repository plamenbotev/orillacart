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
use OrillaCart\Checkout\Domain\BilledCharge;
use OrillaCart\Checkout\Domain\BilledTax;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Coupons\Application\Dto\AppliedCoupon;
use OrillaCart\Coupons\Domain\Coupon;
use OrillaCart\GiftCards\Application\Dto\GiftCardPlan;
use OrillaCart\GiftCards\Application\Dto\GiftCardUse;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Domain\Text;

/**
 * The checkout's summary of a cart: priced with the customer's addresses (taxes, shipping), with the ways to ship
 * and pay offered and what each costs. Reading it changes nothing but the items the cart's coupons give.
 */
final readonly class CheckoutSummary
{
    public function __construct(
        private CheckoutEstimates $estimates,
        private SummaryPrices $prices,
        private Currencies $currencies,
        private CheckoutPayment $payment,
        private CheckoutShipping $shipping,
        private ShownPrices $shownPrices,
        private CheckoutQuestions $questions,
        private MinimumOrder $minimum,
    ) {}

    /**
     * @throws CheckoutRuleViolation for an empty cart, or one with items that cannot be ordered as they are
     * @throws RuleViolation         when its price cannot be worked out, as while the shop's tax service is down (TaxServiceUnavailable)
     */
    public function summary(CartOwner $owner, CheckoutDetails $details): CheckoutView
    {
        ['details' => $details, 'estimatedFor' => $estimatedFor, 'shipping' => $shipping, 'billing' => $billing] = $this->estimates->addresses($owner, $details);
        $currency = $this->currencies->current();
        // The methods offered depend on where the order is billed, not on what it costs: the one chosen, or the
        // first, prices its fee in.
        ['methods' => $methods, 'gateways' => $gateways, 'chosen' => $payment] = $this->payment->offered($billing?->country, $currency, $details->payment);
        ['contents' => $contents, 'priced' => $priced] = $this->prices->priced($owner, $details, $shipping, $billing, $payment, $currency);
        $reverse = $priced['reverse_charge'];
        $bill = $priced['bill'];
        $plan = $this->payment->giftCards($contents, $owner->customerId, $priced, $currency);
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

        $asked = $this->questions->asked(array_map(static fn(array $line): ItemQuote => $line['quote'], $priced['lines']), $priced['needs_shipping']);
        $offered = $this->shipping->offered($priced, $details);
        $minimum = $this->minimum->of($priced['sized'], $currency);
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
                    $line['quote']->productId,
                    $line['quote']->variationId,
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
            $asked['accounts'],
            $offered['pickupPoints'],
            $offered['pickupPoint'],
            discount: (string) $discount,
            coupons: $coupons,
            fields: $asked['fields'],
            pricesIncludeTax: $withTax,
            vatAsked: $asked['vatAsked'],
            reverseCharge: $reverse->applies,
            vatMessage: $reverse->message,
            estimatedFor: $estimatedFor,
            freeShippingShort: $priced['free_from'] === null ? null : (string) Money::of($priced['free_from'])->subtract($priced['sized']),
            paymentMethod: $due->isZero() ? null : $payment,
            fees: array_map(static fn(int $index, BilledCharge $fee): CheckoutFeeView => new CheckoutFeeView(
                $fee->label,
                (string) ShownPrices::amount((string) $fee->amount, (string) $fee->tax(), $includesTax, $withTax),
                $priced['fee_lines'][$index]['quantity'] ?? 1,
                $priced['fee_lines'][$index]['as_line'] ?? false,
                ($priced['fee_lines'][$index]['type'] ?? 'fee') === 'charge',
            ), array_keys($bill->charges(BilledCharge::FEE)), array_values($bill->charges(BilledCharge::FEE))),
            feesTax: (string) $bill->feesTax(),
            paymentFees: $due->isZero() ? [] : $this->payment->fees($gateways, $base, $currency),
            delivery: $offered['delivery'],
            deliveryDate: $offered['deliveryDate'],
            deliverySlot: $offered['deliverySlot'],
            minimumOrder: $minimum['minimumOrder'],
            minimumShort: $minimum['minimumShort'],
            shipsFrom: $priced['ships_from'],
            giftCards: self::giftCardViews($contents->giftCards, $plan),
            giftCardTotal: (string) $plan->total(),
            amountDue: (string) $due,
            storeCredit: $plan->storeCredit,
            usingStoreCredit: $contents->useStoreCredit && array_any($plan->uses, static fn(GiftCardUse $use): bool => $use->code === null),
            importScheme: $priced['import']->scheme,
            importCharges: $priced['import']->applies() && !$priced['import']->charges,
            freeShippingFrom: $priced['free_from'],
            hasDownloads: array_any($priced['lines'], static fn(array $line): bool => $line['quote']->isDownload()),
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
}
