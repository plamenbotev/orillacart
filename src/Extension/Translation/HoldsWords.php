<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Translation;

/**
 * Things of the add-on's own whose words the owner writes and wants in the site's other languages, such as the
 * services of a bookings plugin. Give it to Registry::words(). Texts in the add-on's code are not for this: those are
 * translated with __() and its .po files. Never a word about a person: translators outside the shop read them.
 * Since version 42.
 */
interface HoldsWords
{
    /**
     * The kind of thing, unique in the shop, so beginning with the add-on's name: "bookings_service". Lowercase letters,
     * digits and underscores, up to 32. The translations are kept under it, so it never changes.
     */
    public function name(): string;

    /** The kind as the owner and translators read it, "Booking service": in English always, WPML may know the words by it. */
    public function label(): string;

    /** The thing's words as they are now; null when it is gone. */
    public function words(int $id): ?WordList;

    /**
     * The things that have words, a page at a time.
     *
     * @return list<int> at most $limit ids, each above $after, in order
     */
    public function ids(int $after, int $limit): array;
}
