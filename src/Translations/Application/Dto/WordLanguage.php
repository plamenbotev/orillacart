<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/** A language words are translated into, and how many forms a word with a plural has in it. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class WordLanguage
{
    public function __construct(public string $locale, public string $name, public int $forms) {}
}
