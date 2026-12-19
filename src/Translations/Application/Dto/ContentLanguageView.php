<?php

declare(strict_types=1);

namespace OrillaCart\Translations\Application\Dto;

use OrillaCart\Shared\Security\Shows;

/** A language the shop's words can be translated into, for the admin screens. */
#[Shows(Shows::ROUTES_RIGHT)]
final readonly class ContentLanguageView
{
    public function __construct(
        public string $code,
        public string $locale,
        public string $name,
        /** The site's default language: the fields' own values are in it. */
        public bool $default,
    ) {}
}
