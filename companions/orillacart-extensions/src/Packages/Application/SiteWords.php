<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/** The site's translations of words written in English, in the language shown now. */
interface SiteWords
{
    /** The locale words are shown in now: "de_DE". */
    public function locale(): string;

    /**
     * The words, translated where the site has a translation of them, the values put in after.
     *
     * @param string                 $english with sprintf() placeholders for the values
     * @param list<int|float|string> $values
     */
    public function text(string $english, array $values = []): string;

    /**
     * Words an extension wrote, which the site may have a translation of all the same ("Free shipping"), in a context as
     * `_x()` takes it; the words themselves when it has none.
     */
    public function word(string $text, string $context = ''): string;

    /** As word(), the form of one or of many the count takes. */
    public function plural(string $single, string $plural, int $count, string $context = ''): string;
}
