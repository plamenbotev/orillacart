<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Order;

/**
 * Which of the shop's orders Orders::search() gives (since version 30): every criterion given narrows it; newest
 * first, a page at a time, the next page after the last number of the one before.
 */
final readonly class OrderQuery
{
    /** The most orders one page holds. */
    public const int MOST = 100;
    public const array PAYMENT_STATES = ['unpaid', 'paid', 'partly_refunded', 'refunded'];

    /**
     * @param list<string> $statuses    any of them: pending_payment, on_hold, processing, shipped, completed,
     *                                  cancelled, failed, refunded
     * @param string|null  $text        an order number, or part of an email, a name, a phone, an address, a
     *                                  transaction id, or a line's name or SKU
     * @param string|null  $paid        one of PAYMENT_STATES
     * @param bool|null    $test        true for the shop's test orders only, false for none of them, null for all
     * @param int|null     $before      the page starts after this order number: the last of the page before
     */
    public function __construct(
        public array $statuses = [],
        public ?string $text = null,
        public ?int $customerId = null,
        public ?\DateTimeImmutable $placedFrom = null,
        public ?\DateTimeImmutable $placedBefore = null,
        public ?string $paid = null,
        public ?bool $test = false,
        public int $limit = 20,
        public ?int $before = null,
    ) {}
}
