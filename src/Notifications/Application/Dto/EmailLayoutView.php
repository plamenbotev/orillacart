<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Dto;

use OrillaCart\Notifications\Domain\Layout\EmailLayout;
use OrillaCart\Shared\Security\Shows;

/** What an email says: its subject and its pieces, from the first to the last. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class EmailLayoutView
{
    /** @param list<array<string, mixed>> $pieces each with its type and fields: {"type": "text", "text": "Hello {first_name}"} */
    public function __construct(
        public string $subject,
        public array $pieces,
    ) {}

    public static function of(EmailLayout $layout): self
    {
        return new self($layout->subject, $layout->toArray());
    }
}
