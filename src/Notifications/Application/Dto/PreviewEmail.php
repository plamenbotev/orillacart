<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Dto;

use OrillaCart\Notifications\Domain\Layout\EmailLayout;
use Symfony\Component\Validator\Constraints as Assert;

/** Command: show an email as it is saved, or as it is being written. */
final readonly class PreviewEmail
{
    /**
     * @param array<array-key, mixed>|null $pieces       as edited, with the subject; null for the email in use
     * @param list<EmailWords>|null        $translations its texts in other languages as edited; null for the saved
     */
    public function __construct(
        #[Assert\Length(max: EmailLayout::LONGEST_SUBJECT)]
        public ?string $subject = null,
        public ?array $pieces = null,
        #[Assert\Valid]
        #[Assert\Count(max: 2000)]
        public ?array $translations = null,
        /** The order an order's email is about; null for the latest. */
        #[Assert\Positive]
        public ?int $order = null,
        /** The language to write it in, a WordPress locale such as de_DE; empty for the site's. */
        #[Assert\Regex(pattern: '/^([a-z]{2,3}(_[A-Za-z0-9]{2,8}){0,2})?\z/')]
        public string $locale = '',
        /** The look being tried; null for the saved. */
        #[Assert\Valid]
        public ?UpdateEmailLook $look = null,
    ) {}
}
