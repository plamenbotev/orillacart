<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Domain;

use OrillaCart\Shared\Domain\Money;

/**
 * Which orders a list shows and in what order: every criterion given narrows it.
 */
final readonly class OrderSearch
{
    public const string BY_NUMBER = 'number';
    public const string BY_TOTAL = 'total';
    public const string ACCOUNTS = 'account';
    public const string GUESTS = 'guest';

    public const string UNPAID = 'unpaid';
    public const string PAID = 'paid';
    public const string PARTLY_REFUNDED = 'partly_refunded';
    public const string REFUNDED = 'refunded';
    public const array PAYMENT_STATES = [self::UNPAID, self::PAID, self::PARTLY_REFUNDED, self::REFUNDED];

    public const string GIFT_CARD = 'gift_card';
    public const string BACKORDER = 'backorder';
    public const string PERSONALISED = 'personalised';
    public const string CUSTOMER_NOTE = 'note';
    public const string DOWNLOADS = 'downloads';
    /** What an order itself tells it has; other areas add theirs as marks. */
    public const array FACTS = [self::GIFT_CARD, self::BACKORDER, self::PERSONALISED, self::CUSTOMER_NOTE, self::DOWNLOADS];
    /** The highest number an order can have: its id's column holds no higher. */
    private const int LAST_NUMBER = 2_147_483_647;

    /**
     * @param list<OrderStatus>  $statuses     any of them
     * @param string|null        $text         an order number, or part of an email, a name, a phone, an address, a VAT
     *                                         number, a transaction id, or a line's name or SKU
     * @param list<int>          $foundIds     orders other areas found by the text: they match it too
     * @param string|null        $who          ACCOUNTS for customers' orders, GUESTS for guests'
     * @param string|null        $paid         one of PAYMENT_STATES
     * @param bool|null          $shipped      whether it has left for the customer (shipped or completed); null for either
     * @param string|null        $country      the billing or shipping country
     * @param list<string>       $facts        each of FACTS given
     * @param list<list<int>>    $markedIds    the orders each chosen mark is on: the order is in every list
     * @param list<string>       $addOnMarks   add-ons' marks (MarkedOrder) the order has, each of them
     * @param string             $sortBy       BY_NUMBER (the order it was placed in) or BY_TOTAL
     */
    public function __construct(
        public array $statuses = [],
        public ?string $text = null,
        public ?int $customerId = null,
        public bool $attentionOnly = false,
        public ?\DateTimeImmutable $placedFrom = null,
        public ?\DateTimeImmutable $placedBefore = null,
        public ?string $gateway = null,
        public ?Money $minTotal = null,
        public ?Money $maxTotal = null,
        public ?string $who = null,
        public string $sortBy = self::BY_NUMBER,
        public bool $ascending = false,
        public array $foundIds = [],
        public ?string $paid = null,
        public ?bool $shipped = null,
        public ?string $shippingName = null,
        public ?string $country = null,
        public ?\DateTimeImmutable $deliveryFrom = null,
        public ?\DateTimeImmutable $deliveryUntil = null,
        public array $facts = [],
        public array $markedIds = [],
        public ?string $currency = null,
        /** Where they came from (OrderSource): a whole source, or a kind alone for every source of it. */
        public ?string $source = null,
        public array $addOnMarks = [],
        /** true for the test orders only, false for none of them, null for all (design 62) */
        public ?bool $test = null,
    ) {}

    /** The order number the text is, written "#85" or "85"; null for other text, or a number no order's id can be. */
    public function number(): ?int
    {
        $number = ltrim($this->text ?? '', '#');

        return ctype_digit($number) && (int) $number <= self::LAST_NUMBER ? (int) $number : null;
    }

    /**
     * Whether the text is an order's number written with its "#" (PLAN 1222): it then finds that order, never "85"
     * somewhere in an email, an address or a phone. Without the "#", "85" is searched in those too.
     */
    public function onlyNumber(): bool
    {
        return str_starts_with($this->text ?? '', '#') && $this->number() !== null;
    }
}
