<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Customer;

/** The shop's customers, as add-ons read them. Since version 22; create() and search() since 27; the groups since 62. */
interface Customers
{
    /** The customer, or null for none such. */
    public function find(int $customerId): ?CustomerSummary;

    /**
     * Makes the customer's account as the shop does by hand: no sign-up email, nobody told.
     *
     * @throws \InvalidArgumentException for an email that has an account already, an address the shop cannot take,
     *                                   or, on a network of sites, a customer who is not a test one (the shop
     *                                   invites those instead)
     */
    public function create(NewCustomer $customer): CustomerSummary;

    /**
     * The shop's customers by email (the whole address, any case) or by words in their email or name, newest first;
     * at most $limit (1 to 100). $page is which page of them, from 1 (API 31). A page may hold fewer than
     * $limit and not be the last: found() says whether one follows.
     *
     * @return list<CustomerSummary>
     */
    public function search(?string $email, ?string $words = null, int $limit = 20, int $page = 1): array;

    /**
     * The shop's customer groups, by name.
     *
     * @return list<CustomerGroup>
     */
    public function groups(): array;

    /**
     * Puts the customer in the group; one who is in it already stays. Prices of the group's are theirs from now on.
     *
     * @throws \InvalidArgumentException for no such customer or group
     */
    public function joinGroup(int $customerId, int $groupId): void;

    /**
     * Takes the customer out of the group; one who is not in it is left as they are.
     *
     * @throws \InvalidArgumentException for no such customer or group
     */
    public function leaveGroup(int $customerId, int $groupId): void;

    /**
     * The group has these customers and no others from now on, for a group that something of yours keeps: who was put
     * in it by hand leaves it, and an empty list empties it. An id that is no customer's of the shop is left out.
     * Since version 68.
     *
     * @param list<int> $customerIds
     *
     * @throws \InvalidArgumentException for no such group
     */
    public function fillGroup(int $groupId, array $customerIds): void;

    /**
     * Which of the customer's groups have a price rule of their own for the product now, at any quantity and whether
     * or not another price is lower. A shop whose groups are filled by a computer has to tell the customer that
     * such a price was made for them that way (EU directive 2011/83, article 6). Since version 68.
     *
     * @return list<int> the groups' ids; none for no such product
     */
    public function groupsPricing(int $customerId, int $productId): array;

    /** What search() gives, with whether a page follows it (API 32). */
    public function found(?string $email, ?string $words = null, int $limit = 20, int $page = 1): CustomersFound;
}
