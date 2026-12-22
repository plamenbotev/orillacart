<?php

declare(strict_types=1);

namespace OrillaCart\Invoicing\Domain\Event;

use OrillaCart\Shared\Domain\Event\PublicEvent;

/**
 * A refund got its credit note. Announced as the action orillacart_credit_note_issued with the order number and the
 * credit note's number.
 */
final readonly class CreditNoteIssued implements PublicEvent
{
    public function __construct(
        public int $orderId,
        public string $number,
    ) {}

    public function hookName(): string
    {
        return 'credit_note_issued';
    }

    public function hookArguments(): array
    {
        return [$this->orderId, $this->number];
    }
}
