<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application;

use OrillaCart\Catalog\Application\Dto\SafetyWords;

/**
 * What the products' posts hold of their safety (design 96): the warnings and the instruction files, each
 * language's on its own post, and the picture the EU's rules ask for beside them.
 */
interface SafetyPosts
{
    /**
     * The warnings and files to show in a language: its translation's, or the product's own where it has none.
     *
     * @param string|null $locale the request's when null
     */
    public function words(int $productId, ?string $locale = null): SafetyWords;

    /**
     * @param list<int> $productIds
     *
     * @return list<int> those published
     */
    public function published(array $productIds): array;

    /**
     * @param list<int> $productIds
     *
     * @return list<int> those with no featured picture
     */
    public function withoutPicture(array $productIds): array;

    /**
     * @param list<int> $productIds
     *
     * @return list<int> those whose warnings a translation of theirs does not say in its language
     */
    public function untranslated(array $productIds): array;
}
