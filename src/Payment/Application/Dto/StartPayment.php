<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Application\Dto;

use OrillaCart\Extension\Payment\PaymentAddress;
use OrillaCart\Extension\Payment\PaymentBreakdown;
use OrillaCart\Extension\Payment\PaymentItem;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Application\Dto\TaxLineView;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\ShopTime;

/**
 * Command: start paying for a placed order with a payment method.
 */
final readonly class StartPayment
{
    /**
     * @param list<PaymentItem> $items
     * @param list<TaxLineView> $includedTaxes the taxes inside the amount, when it is the whole of an order whose prices include them
     */
    public function __construct(
        public int $orderId,
        public int $orderNumber,
        public string $gateway,
        public string $amount,
        public string $currency,
        public array $items = [],
        public ?PaymentBreakdown $breakdown = null,
        public ?PaymentAddress $shipTo = null,
        public ?string $email = null,
        /** When the order stops waiting for the payment: the end of its payment window. */
        public ?\DateTimeImmutable $payBy = null,
        public array $includedTaxes = [],
    ) {}

    /**
     * Paying an order's whole total, with what it holds when its parts add up to it, and where it ships when it
     * goes to the customer's door rather than a pickup point.
     */
    public static function forOrder(OrderView $order, string $gateway): self
    {
        $tax = $order->pricesIncludeTax ? Money::zero() : Money::of($order->itemsTax)->add(Money::of($order->shippingTax))->add(Money::of($order->feesTax));
        $breakdown = new PaymentBreakdown($order->subtotal, (string) $tax, $order->shippingTotal, $order->discountTotal, $order->feesTotal);
        $parts = Money::of($order->subtotal)->add($tax)->add(Money::of($order->shippingTotal))->add(Money::of($order->feesTotal))->subtract(Money::of($order->discountTotal));
        $items = array_map(static fn(OrderLineView $line): PaymentItem => new PaymentItem($line->name, $line->sku, $line->quantity, $line->unitPrice), $order->lines);
        $listed = array_reduce($items, static fn(Money $sum, PaymentItem $item): Money => $sum->add(Money::of($item->unitAmount)->times($item->quantity)), Money::zero());
        $address = $order->shippingAddress;

        // Gift cards paid part of it: the provider is asked for the rest, without the items that would not add up to it.
        $whole = Money::of($order->giftCardTotal)->isZero() && $parts->equals(Money::of($order->total));

        return new self(
            $order->number,
            $order->number,
            $gateway,
            $order->amountDue,
            $order->currency,
            $whole && $listed->equals(Money::of($order->subtotal)) ? $items : [],
            $whole ? $breakdown : null,
            $address === null || $order->pickupPointId !== null ? null : new PaymentAddress(trim("{$address->firstName} {$address->lastName}"), $address->street, $address->city, $address->postcode, $address->country, $address->state),
            $order->email === '' ? null : $order->email,
            $order->payBy === null ? null : ShopTime::kept($order->payBy),
            $whole && $order->pricesIncludeTax ? array_values(array_filter($order->taxes, static fn(TaxLineView $tax): bool => !Money::of($tax->amount)->isZero())) : [],
        );
    }
}
