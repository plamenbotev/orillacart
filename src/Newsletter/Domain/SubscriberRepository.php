<?php

declare(strict_types=1);

namespace OrillaCart\Newsletter\Domain;

interface SubscriberRepository
{
    public function find(int $id): ?Subscriber;

    public function findByEmail(string $email): ?Subscriber;

    /** Reads the current status even when a worker has already loaded this address. */
    public function isSubscribed(string $email): bool;

    /** How many are subscribed now. */
    public function countSubscribed(): int;

    /**
     * Those subscribed now, oldest first, a page at a time.
     *
     * @return list<Subscriber>
     */
    public function subscribed(int $afterId, int $limit): array;

    /**
     * Those who left, oldest first, a page at a time: kept, so a list turned on later hears they left.
     *
     * @return list<Subscriber>
     */
    public function unsubscribed(int $afterId, int $limit): array;

    public function save(Subscriber $subscriber): void;

    public function remove(Subscriber $subscriber): void;

    /** A deleted customer's records keep their email, and no longer name the account. */
    public function forgetCustomer(int $customerId): void;
}
