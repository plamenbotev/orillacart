<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Newsletter;

use OrillaCart\Newsletter\Domain\Subscriber;
use OrillaCart\Newsletter\Domain\SubscriberRepository;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

/** Keeps sign-ups in memory; given the shop's transactions, a write outside one is refused as MySQL's is (PLAN 1160). */
final class InMemorySubscribers implements SubscriberRepository
{
    use WrittenInTransactions;

    /** @var array<int, Subscriber> */
    public array $subscribers = [];
    private int $nextId = 1;

    public function find(int $id): ?Subscriber
    {
        return $this->subscribers[$id] ?? null;
    }

    public function findByEmail(string $email): ?Subscriber
    {
        foreach ($this->subscribers as $subscriber) {
            if ($subscriber->email() === Subscriber::normalize($email)) {
                return $subscriber;
            }
        }

        return null;
    }

    public function isSubscribed(string $email): bool
    {
        return $this->findByEmail($email)?->isSubscribed() ?? false;
    }

    public function countSubscribed(): int
    {
        return \count(array_filter($this->subscribers, static fn(Subscriber $subscriber): bool => $subscriber->isSubscribed()));
    }

    public function subscribed(int $afterId, int $limit): array
    {
        $found = array_filter($this->subscribers, static fn(Subscriber $subscriber, int $id): bool => $subscriber->isSubscribed() && $id > $afterId, ARRAY_FILTER_USE_BOTH);
        ksort($found);

        return \array_slice(array_values($found), 0, $limit);
    }

    public function unsubscribed(int $afterId, int $limit): array
    {
        $found = array_filter($this->subscribers, static fn(Subscriber $subscriber, int $id): bool => $subscriber->unsubscribedAt() !== null && $id > $afterId, ARRAY_FILTER_USE_BOTH);
        ksort($found);

        return \array_slice(array_values($found), 0, $limit);
    }

    public function save(Subscriber $subscriber): void
    {
        $this->written('A sign-up');
        MappedKeys::refuseDuplicate($subscriber, $this->subscribers);
        $id = new \ReflectionProperty(Subscriber::class, 'id');
        if ($id->getValue($subscriber) === null) {
            $id->setValue($subscriber, $this->nextId++);
        }
        $this->subscribers[$subscriber->id()] = $subscriber;
    }

    public function remove(Subscriber $subscriber): void
    {
        $this->written('A sign-up');
        unset($this->subscribers[$subscriber->id()]);
    }

    public function forgetCustomer(int $customerId): void
    {
        $this->written('A sign-up');
        $customer = new \ReflectionProperty(Subscriber::class, 'customerId');
        foreach ($this->subscribers as $record) {
            if ($customer->getValue($record) === $customerId) {
                $customer->setValue($record, null);
            }
        }
    }
}
