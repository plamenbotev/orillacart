<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Translation;

/** One of a thing's words to translate, in the site's default language: a service's name, its description. Since version 42. */
final readonly class Word
{
    /**
     * @param string  $key       the same however the text changes: lowercase letters, digits and underscores, up to 32,
     *                           such as "name"
     * @param string  $text      as it is now
     * @param string  $label     what the owner and translators see it as: "Name"
     * @param ?string $plural    the text for many, where $text is for one ("%d seat", "%d seats"): each language then has
     *                           as many forms as it needs
     * @param bool    $multiline whether it may have several lines
     */
    public function __construct(
        public string $key,
        public string $text,
        public string $label,
        public ?string $plural = null,
        public bool $multiline = false,
    ) {
        if (preg_match('/^[a-z0-9][a-z0-9_]{0,31}\z/', $key) !== 1) {
            throw new \InvalidArgumentException(\sprintf('The key "%s" of a word is not lowercase letters, digits and underscores, up to 32.', $key));
        }
    }
}
