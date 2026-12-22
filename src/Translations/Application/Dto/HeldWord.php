<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/** One of a thing's words and its translations. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class HeldWord
{
    public function __construct(
        public string $key,
        public string $text,
        public ?string $plural,
        public string $label,
        public bool $multiline,
        /** @var array<string, list<string>> its forms by locale, "" for one not translated */
        public array $translations,
    ) {}
}
