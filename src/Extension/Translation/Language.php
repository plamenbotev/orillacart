<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Translation;

/** A language of the site that words are translated into. Since version 42. */
final readonly class Language
{
    public function __construct(
        /** WordPress's name for it: "de_DE". */
        public string $locale,
        public string $name,
        /** How many forms a word with a plural has in it: 2 in German, 3 in Polish. */
        public int $forms,
    ) {}
}
