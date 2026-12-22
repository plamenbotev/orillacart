<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Domain\Event;

use OrillaCart\Returns\Domain\ReturnStatus;
use OrillaCart\Shared\Domain\Event\PublicEvent;

/**
 * A return was asked for, answered, came back or was paid back. Announced as the action orillacart_return_status_changed
 * with the order number, the return's id, its status and its items. A refund on its way says nothing until it is done.
 */
final readonly class ReturnStatusChanged implements PublicEvent
{
    /** @param array<int, int> $items quantities by line position */
    public function __construct(
        public int $orderId,
        public int $returnId,
        public ReturnStatus $status,
        public array $items,
    ) {}

    public function hookName(): string
    {
        return 'return_status_changed';
    }

    public function hookArguments(): array
    {
        return [$this->orderId, $this->returnId, $this->status->value, array_map(static fn(int $line, int $quantity): array => ['line' => $line, 'quantity' => $quantity], array_keys($this->items), $this->items)];
    }
}
