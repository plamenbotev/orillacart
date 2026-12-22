<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Translation;

use OrillaCart\Extension\Rest\Refused;

/**
 * The translations of the words an add-on holds (HoldsWords), kept by the shop: what the owner writes, and what the
 * translators of WPML finish. The words themselves stay with the add-on. Since version 42.
 *
 *     $name = $words->text($service->id, 'name') ?? $service->name;
 */
interface Words
{
    /** The word in the language shown now, an email's included; null when the add-on's own is shown: in the default language, or not translated. */
    public function text(int $id, string $key): ?string;

    /** The form for this many of a word with a plural, as text(). A form left empty takes the filled one before it. */
    public function plural(int $id, string $key, int $count): ?string;

    /**
     * The languages to translate into, the default one not among them; none on a site in one language.
     *
     * @return list<Language>
     */
    public function languages(): array;

    /**
     * Every translation of the thing, for a screen of the add-on's own: each word in each language, as a list of its
     * forms, "" for one not translated.
     *
     * @return array<string, array<string, list<string>>> by the word's key and the language's locale
     */
    public function translations(int $id): array;

    /**
     * Saves translations: a word's forms as a list, or a string for its only one. A word or language left out keeps what
     * it had; an empty text removes it; a language the site does not have is left out.
     *
     * @param array<string, array<string, list<string>|string>> $translations by the word's key and the language's locale
     *
     * @throws Refused for a thing or word there is not, a text too long, or more forms than the language has
     */
    public function save(int $id, array $translations): void;

    /** Call it when the thing was saved: translators get its words as they are now. */
    public function changed(int $id): void;

    /** Call it when the thing was deleted: its translations go. */
    public function forget(int $id): void;
}
