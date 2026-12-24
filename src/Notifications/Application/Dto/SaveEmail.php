<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Dto;

use OrillaCart\Notifications\Domain\Layout\EmailLayout;
use Symfony\Component\Validator\Constraints as Assert;

/** Command: write an email as this, in place of what it says now. */
final readonly class SaveEmail
{
    /**
     * @param array<array-key, mixed> $pieces       as EmailLayoutView has them
     * @param list<EmailWords>|null   $translations its texts in other languages, replacing those it has; null to leave them
     */
    public function __construct(
        /** Plain words, with values: "Your order #{order_number}". */
        #[Assert\NotBlank]
        #[Assert\Length(max: EmailLayout::LONGEST_SUBJECT)]
        public string $subject,
        public array $pieces,
        #[Assert\Valid]
        #[Assert\Count(max: 2000)]
        public ?array $translations = null,
    ) {}
}
