<?php

declare(strict_types=1);

namespace OrillaCart\Payment\Domain;

use Doctrine\ORM\Mapping as ORM;
use OrillaCart\Shared\Domain\ProviderId;

/**
 * A provider's event the shop handled: the same one again is ignored. Kept a month, longer than providers retry.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'payment_events')]
#[ORM\Index(name: 'payment_event_received', columns: ['received_at'])]
class NotifiedEvent
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 40)]
        private string $gateway,
        #[ORM\Id]
        #[ORM\Column(length: ProviderId::LENGTH)]
        private string $eventId,
        #[ORM\Column]
        private \DateTimeImmutable $receivedAt,
    ) {
        // A longer id was cut, and two events alike in their first hundred characters were one (PLAN 1145).
        ProviderId::kept($eventId);
    }

    public function receivedAt(): \DateTimeImmutable
    {
        return $this->receivedAt;
    }
}
