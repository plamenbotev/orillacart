<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use OrillaCart\Payment\Domain\NotifiedEvent;
use OrillaCart\Payment\Domain\NotifiedEvents;
use OrillaCart\Tests\Fixtures\MappedKeys;

final class InMemoryNotifiedEvents implements NotifiedEvents
{
    /** @var array<string, \DateTimeImmutable> received, by gateway and event id */
    public array $events = [];
    /** @var list<NotifiedEvent> */
    private array $remembered = [];

    public function wasHandled(string $gateway, string $eventId): bool
    {
        return isset($this->events["{$gateway}:{$eventId}"]);
    }

    public function remember(NotifiedEvent $event): void
    {
        // The same event twice is refused, as its id is the table's key: the second of two copies at once.
        MappedKeys::refuseDuplicate($event, $this->remembered);
        $this->remembered[] = $event;
        $read = (fn(): array => [$this->gateway, $this->eventId, $this->receivedAt])->call($event);
        $this->events["{$read[0]}:{$read[1]}"] = $read[2];
    }

    public function forgetBefore(\DateTimeImmutable $before): void
    {
        $this->events = array_filter($this->events, static fn(\DateTimeImmutable $at): bool => $at >= $before);
        $this->remembered = array_values(array_filter($this->remembered, static fn(NotifiedEvent $event): bool => $event->receivedAt() >= $before));
    }

    public function lastReceivedAt(string $gateway): ?\DateTimeImmutable
    {
        $kept = array_filter($this->events, static fn(string $key): bool => str_starts_with($key, "{$gateway}:"), ARRAY_FILTER_USE_KEY);

        return $kept === [] ? null : max($kept);
    }
}
