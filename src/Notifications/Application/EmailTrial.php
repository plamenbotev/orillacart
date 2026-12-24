<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Domain\EmailLook;
use OrillaCart\Notifications\Domain\Layout\EmailLayout;

/** What a preview or a test is written with in place of what is saved: an email, its words in a language, the look. */
final readonly class EmailTrial
{
    /**
     * @param string|null                $locale the language every email is written in; null for each reader's own
     * @param string|null                $name   the email the layout and the words are of
     * @param array<array-key, string>|null $words  its texts in the language, by the text they translate; null for the saved
     */
    public function __construct(
        public ?string $locale = null,
        public ?string $name = null,
        public ?EmailLayout $layout = null,
        public ?array $words = null,
        public ?EmailLook $look = null,
    ) {}
}
