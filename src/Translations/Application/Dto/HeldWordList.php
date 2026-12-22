<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/** An add-on's thing with its words, and the languages to translate them into. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class HeldWordList
{
    public function __construct(
        public string $title,
        /** @var list<WordLanguage> */
        public array $languages,
        /** @var list<HeldWord> */
        public array $words,
    ) {}
}
