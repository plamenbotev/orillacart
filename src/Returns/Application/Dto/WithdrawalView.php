<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Application\Dto;

use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\Security\Shows;

/**
 * The withdrawal as declared, which its confirmation repeats.
 */
#[Shows(Capability::VIEW_ORDERS)]
final readonly class WithdrawalView
{
    /**
     * @param list<array{name: string, quantity: int}> $items
     */
    public function __construct(
        public int $number,
        public string $name,
        public string $confirmationEmail,
        public array $items,
        public string $declaredAt,
        /** When the items were named, where that was later than the declaration. */
        public ?string $itemsNamedAt = null,
    ) {}
}
