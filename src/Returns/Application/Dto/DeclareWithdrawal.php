<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Application\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * What the consumer gives to withdraw: their name, which order (its number and email), where the confirmation
 * goes, and the items: all of them when the list is left out (null); an empty list is refused, never taken as
 * all. Made by WithdrawalRequests once the link emailed to the order's address was followed.
 */
final readonly class DeclareWithdrawal
{
    /**
     * @param list<ReturnItem>|null $items null for every item
     */
    public function __construct(
        #[Assert\Positive]
        public int $number,
        #[Assert\NotBlank]
        #[Assert\Email]
        public string $email,
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        public string $name,
        #[Assert\NotBlank]
        #[Assert\Email]
        public string $confirmationEmail,
        #[Assert\Count(min: 1, max: 200, minMessage: 'Choose at least one item, or leave the items out to withdraw from the whole order.')]
        #[Assert\Valid]
        public ?array $items = null,
        /** When the consumer asked to withdraw, when that was before they confirmed; now when null. */
        public ?\DateTimeImmutable $declaredAt = null,
    ) {}
}
