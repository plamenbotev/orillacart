<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Order;

/**
 * An order as add-ons may read it. Amounts are decimal numbers in the order's currency, before tax unless named
 * otherwise; the total is what the customer pays.
 */
final readonly class OrderSummary
{
    /**
     * @param string                $status     pending_payment, on_hold, processing, shipped, completed, cancelled, failed or refunded
     * @param int|null              $customerId the WordPress user, null for a guest's order
     * @param list<OrderLine>       $lines
     * @param string|null           $payment    the payment gateway's id, null for an order with nothing to pay
     * @param string|null           $shipping   how it ships, as the customer chose it: "Courier – Express"
     * @param array<string, string> $fields     the answers to checkout's questions (add-ons' and the shop's forms), by field id
     * @param array<string, string> $fees       what it pays besides its items and shipping, amount by label, as its
     *                                          prices are (since version 5)
     */
    public function __construct(
        public int $number,
        public string $status,
        public \DateTimeImmutable $placedAt,
        public ?\DateTimeImmutable $paidAt,
        public string $email,
        public ?int $customerId,
        public OrderAddress $billing,
        public ?OrderAddress $shippingAddress,
        public array $lines,
        public string $subtotal,
        public string $discount,
        public string $shippingTotal,
        public string $tax,
        public string $total,
        public string $refunded,
        public string $currency,
        public ?string $payment,
        public ?string $transactionId,
        public ?string $shipping,
        public string $note,
        public array $fields,
        public array $fees = [],
        /** Placed to try the shop out: never emailed, not counted (API 22). */
        public bool $test = false,
        /**
         * The shipping option it ships with, by id, as checkout's quote and shop.orders.create name it
         * ("rate:4", "carrier:12:express", "pickup:12:3"); null for an order that ships nothing (API 23).
         */
        public ?string $shippingOption = null,
        /**
         * Where it came from, when not from the shop's own pages alone, as "kind:name": "agent:assistant.example"
         * for an order a shopper's AI agent prepared, named by its platform's host. Null otherwise, and where the
         * order is not read for the shop (API 35).
         */
        public ?string $source = null,
        /** The language it was placed in, as WordPress names it: "de_DE"; null where it is not known (API 59). */
        public ?string $language = null,
        /**
         * For an order priced in another currency than the shop's: the shop's currency then, and how many units of the
         * order's currency one of it made. An amount of the order's divided by the rate is what it was worth to the shop.
         * Both null for an order in the shop's own currency (API 59).
         */
        public ?string $shopCurrency = null,
        public ?string $exchangeRate = null,
        /**
         * Its customer asked to be forgotten: the order keeps its sums, and its email, name and account are nobody's. Keep
         * no person for it (API 66).
         */
        public bool $erased = false,
    ) {}
}
