<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Dto;

use OrillaCart\Shared\Security\Shows;
use Symfony\Component\Validator\Constraints as Assert;

/** One text of an email in another of the site's languages. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class EmailWords
{
    public function __construct(
        /** The text as the email has it, in the site's language. */
        #[Assert\NotBlank]
        public string $text,
        /** A WordPress locale such as de_DE. */
        #[Assert\Regex(pattern: '/^[a-z]{2,3}(_[A-Za-z0-9]{2,8}){0,2}\z/')]
        public string $locale,
        /** What it says in the language; empty for none. */
        public string $words,
    ) {}
}
