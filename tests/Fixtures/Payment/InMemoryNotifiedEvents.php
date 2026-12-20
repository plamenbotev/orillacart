<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Payment;

use OrillaCart\Payment\Domain\NotifiedEvent;
use OrillaCart\Payment\Domain\NotifiedEvents;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

/** The providers' handled events, compared as the table's _ci columns compare them (NotifiedEventsContract). */
final class InMemoryNotifiedEvents implements NotifiedEvents
{
    use WrittenInTransactions;

    /** @var list<NotifiedEvent> */
    private array $remembered = [];

    public function wasHandled(string $gateway, string $eventId): bool
    {
        return array_any($this->remembered, static fn(NotifiedEvent $event): bool => MappedKeys::same(self::gateway($event), $gateway) && MappedKeys::same(self::eventId($event), $eventId));
    }

    public function remember(NotifiedEvent $event): void
    {
        $this->written('A notified event');
        // The same event twice is refused, as its id is the table's key: the second of two copies at once.
        MappedKeys::refuseDuplicate($event, $this->remembered);
        $this->remembered[] = $event;
    }

    public function forgetBefore(\DateTimeImmutable $before): void
    {
        $this->written('A notified event');
        $this->remembered = array_values(array_filter($this->remembered, static fn(NotifiedEvent $event): bool => $event->receivedAt() >= $before));
    }

    public function lastReceivedAt(string $gateway): ?\DateTimeImmutable
    {
        $kept = array_map(static fn(NotifiedEvent $event): \DateTimeImmutable => $event->receivedAt(), array_filter($this->remembered, static fn(NotifiedEvent $event): bool => MappedKeys::same(self::gateway($event), $gateway)));

        return $kept === [] ? null : max($kept);
    }

    private static function gateway(NotifiedEvent $event): string
    {
        return (fn(): string => $this->gateway)->call($event);
    }

    private static function eventId(NotifiedEvent $event): string
    {
        return (fn(): string => $this->eventId)->call($event);
    }
}
