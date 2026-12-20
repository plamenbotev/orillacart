<?php

declare(strict_types=1);

namespace OrillaCart\Cart\Domain;

interface CartRepository
{
    /**
     * @param bool $lock whether to lock the cart's row until the transaction ends (SELECT … FOR UPDATE); only
     *                   inside a transaction
     */
    public function find(int $id, bool $lock = false): ?Cart;

    /** @param bool $lock as find()'s: for work that changes the cart, whose first read of it is the locked one (PLAN 1127) */
    public function findByToken(#[\SensitiveParameter] string $token, bool $lock = false): ?Cart;

    /**
     * The cart a reminder's link brings back.
     *
     * @param bool $lock as find()'s
     */
    public function findByRecoverToken(#[\SensitiveParameter] string $token, bool $lock = false): ?Cart;

    /**
     * The customer's most recently changed cart.
     *
     * @param bool $lock as find()'s
     */
    public function findByCustomer(int $customerId, bool $lock = false): ?Cart;

    /**
     * Makes a visitor's cart the customer's, in one statement the database decides: of two requests that ask at
     * once, one is told yes. False for a cart that has a customer already, or is gone.
     */
    public function takeUnowned(int $cartId, int $customerId): bool;

    public function save(Cart $cart): void;

    public function remove(Cart $cart): void;

    /** Removes the carts of a customer whose account is gone. */
    public function removeOfCustomer(int $customerId): void;

    /** @return int how many carts not changed since the moment were removed */
    public function removeUnchangedSince(\DateTimeImmutable $before): int;
}
