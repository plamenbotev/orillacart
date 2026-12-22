<?php

declare(strict_types=1);

namespace OrillaCart\Invoicing\Domain\Event;

use OrillaCart\Shared\Domain\Event\PublicEvent;

/**
 * A paid order got its invoice. Announced as the action orillacart_invoice_issued with the order number and the
 * invoice's number.
 */
final readonly class InvoiceIssued implements PublicEvent
{
    public function __construct(
        public int $orderId,
        public string $number,
    ) {}

    public function hookName(): string
    {
        return 'invoice_issued';
    }

    public function hookArguments(): array
    {
        return [$this->orderId, $this->number];
    }
}
