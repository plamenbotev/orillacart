<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Application\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * "Confirm withdrawal", from the link emailed to the order's address: who withdraws, where the confirmation goes,
 * and the items: all of them when the list is left out; an empty list is refused, never taken as all.
 */
final readonly class ConfirmWithdrawal
{
    /**
     * @param list<ReturnItem>|null $items null for every item
     */
    public function __construct(
        #[\SensitiveParameter]
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        public string $token,
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        public string $name,
        #[Assert\NotBlank]
        #[Assert\Email]
        public string $confirmationEmail,
        #[Assert\Count(min: 1, max: 200, minMessage: 'Choose at least one item, or leave the items out to withdraw from the whole order.')]
        #[Assert\Valid]
        public ?array $items = null,
    ) {}
}
