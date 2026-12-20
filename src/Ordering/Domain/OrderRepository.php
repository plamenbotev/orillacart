<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Domain;

interface OrderRepository
{
    /**
     * @param bool $lock whether to lock the order's row until the transaction ends (SELECT … FOR UPDATE); only
     *                   inside a transaction
     */
    public function find(int $id, bool $lock = false): ?Order;


    /**
     * Orders still waiting for a provider payment since before the moment (placed then, or asked to pay again).
     *
     * @return list<Order>
     */
    public function pendingPaymentSince(\DateTimeImmutable $before): array;

    /**
     * Unpaid orders on hold, placed in the time given, with one of the payment methods.
     *
     * @param list<string> $gateways
     *
     * @return list<int> their ids
     */
    public function unpaidOnHold(\DateTimeImmutable $placedFrom, \DateTimeImmutable $placedUntil, array $gateways): array;

    /**
     * A page of the orders that match, in the order asked for, and how many match in all.
     *
     * @return array{list<Order>, int}
     */
    public function search(OrderSearch $search, int $offset, int $limit): array;

    /**
     * A page of the orders that match, in the order asked for, read from where the page starts (OrderSeek): from
     * an order the list showed, or from the nearer end of the list; and how many match in all.
     *
     * @return array{list<Order>, int}
     */
    public function searchPage(OrderSearch $search, OrderSeek $seek, int $limit): array;

    /**
     * The next orders the search finds after the given one, in the search's order, uncounted: for walking every
     * match a batch at a time, so an order neither repeats nor is skipped as orders come and go meanwhile. Their
     * lines, with their taxes and adjustments, and notes are loaded with them, a query each.
     *
     * @param Order|null $after the last of the batch before; null for the first
     *
     * @return list<Order>
     */
    public function searchAfter(OrderSearch $search, ?Order $after, int $limit): array;

    /**
     * How many orders of the customer's account are on hold unpaid, waiting for a payment by one of the gateways,
     * test orders left out: those that hold stock until the money comes.
     *
     * @param list<string> $gateways
     */
    public function countUnpaidOnHold(int $customerId, array $gateways): int;

    /**
     * How many guests' orders placed from one place (Order::callerKey()) are on hold unpaid, waiting for a
     * payment by one of the gateways, test orders left out.
     *
     * @param list<string> $gateways
     */
    public function countUnpaidOnHoldOfCaller(string $callerKey, array $gateways): int;

    /**
     * Whether the customer, by account or by who the email reaches (EmailAddress::key()), has an order that was
     * not cancelled or did not fail.
     *
     * @param int|null $exceptOrderId an order not to count: the one being priced again
     * @param bool     $current       as committed now, under a shared lock, rather than as the transaction first saw
     *                                them: for an answer read after waiting for a lock (PLAN 1127)
     */
    public function hasStandingOrder(?int $customerId, string $email, ?int $exceptOrderId = null, bool $current = false): bool;

    /**
     * Which of the products the customer paid for, by account or by email, in an order not cancelled or failed.
     *
     * @param list<int> $productIds
     *
     * @return list<int>
     */
    public function boughtProducts(?int $customerId, string $email, array $productIds): array;

    /**
     * The ids of the orders after the given id, in order: for going through every order a batch at a time.
     *
     * @return list<int>
     */
    public function idsAfter(int $afterId, int $limit): array;

    /**
     * The ids of a page of the orders of a person, oldest first, without reading the orders: for work that changes
     * each, whose first read of it is the locked one (PLAN 1127).
     *
     * @param string|null $email      by their email, or by their account alone when null
     * @param bool        $guestsOnly only the orders placed without an account
     *
     * @return list<int>
     */
    public function idsOfPerson(?string $email, ?int $customerId, int $offset, int $limit, bool $guestsOnly = false): array;

    /**
     * A page of the orders of a person, by their email or their account, oldest first.
     *
     * @return list<Order>
     */
    public function ofPerson(string $email, ?int $customerId, int $offset, int $limit): array;

    /**
     * How many orders each customer has, in one query.
     *
     * @param list<int> $customerIds
     *
     * @return array<int, int> by customer id; those without orders left out
     */
    public function countByCustomers(array $customerIds): array;

    /**
     * What customers paid for their orders in a currency, and what went back, with when they first and last
     * ordered (orders not cancelled or failed).
     *
     * @param list<int> $customerIds
     *
     * @return array<int, array{paid_orders: int, paid: string, refunded: string, first: ?\DateTimeImmutable, last: ?\DateTimeImmutable}> by customer id; only those with orders
     */
    public function spendByCustomers(array $customerIds, string $currency): array;

    /**
     * Marks the order for an add-on's filter; marking it again changes nothing.
     *
     * @return bool false when there is no such order
     */
    public function mark(int $orderId, string $mark): bool;

    public function unmark(int $orderId, string $mark): void;

    public function isMarked(int $orderId, string $mark): bool;

    /**
     * What the shop's orders have used, for the list's filters: each once, in order.
     *
     * @return array{shipping: list<string>, countries: list<string>, currencies: list<string>, sources: list<string>}
     */
    public function facets(): array;

    public function save(Order $order): void;

    public function remove(Order $order): void;

    /** How many charges on orders still to be priced again (on hold, or waiting to be paid) are taxed by the group. */
    public function countChargesTaxedBy(int $taxGroupId): int;
}
