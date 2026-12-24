<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/** The frame every email has. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class EmailLookView
{
    /**
     * @param array<string, string> $footTranslations by locale
     * @param array<string, string> $fonts            the fonts to choose from, by name, as CSS
     */
    public function __construct(
        public ?int $logo,
        /** Where the logo is; null for none, or one deleted since. */
        public ?string $logoUrl,
        public int $logoWidth,
        public string $accent,
        /** What is written on the accent: black or white, whichever reads better. */
        public string $accentInk,
        public string $background,
        public string $paper,
        public string $ink,
        public string $font,
        public int $corners,
        public ?string $foot,
        public array $footTranslations,
        public array $fonts,
    ) {}
}
