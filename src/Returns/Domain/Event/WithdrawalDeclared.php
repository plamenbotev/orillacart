<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Domain\Event;

/**
 * A consumer withdrew from a purchase through the shop's withdrawal function: they get an acknowledgement at once,
 * with what they declared and when.
 */
final readonly class WithdrawalDeclared
{
    /**
     * @param list<array{name: string, quantity: int}> $items
     */
    public function __construct(
        public int $orderNumber,
        public int $returnId,
        public string $name,
        public string $confirmationEmail,
        public string $orderEmail,
        public array $items,
        /** When it was sent, ISO 8601: the withdrawal is in time if this is within the period. */
        public string $declaredAt,
        public ?string $locale,
        /** When the items were named, ISO 8601, where that was later than the declaration. */
        public ?string $itemsNamedAt = null,
        /** The token of the link where the order's customer says whether it is theirs, for the order's own email alone. */
        #[\SensitiveParameter]
        public ?string $proofToken = null,
        /** Some of the items are downloads: nothing to send back, and perhaps no right left to withdraw from. */
        public bool $downloads = false,
    ) {}
}
