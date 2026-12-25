<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Application;

use OrillaCart\Catalog\Domain\ProductContent;
use OrillaCart\Catalog\Domain\ProductRepository;
use OrillaCart\Extension\Catalog\ProductLanguages;
use OrillaCart\Shared\I18n\ContentLanguages;

/**
 * Which post of a product's translations is the product (design 51): the one with the shop's details, so price,
 * stock, SKU, variations and orders are always its, and a translation is the text in another language. A
 * translated post's id is taken back to the original wherever the shop looks the product up, and the original's
 * is taken to the translation wherever its text or address shows.
 */
final class ProductTranslations implements ProductLanguages
{
    /** @var array<int, int> the original by post id, for the request */
    private array $originals = [];

    public function __construct(
        private readonly ContentLanguages $languages,
        private readonly ProductRepository $products,
        private readonly ProductContent $content,
    ) {}

    public function multilingual(): bool
    {
        return $this->languages->multilingual();
    }

    public function languages(): array
    {
        return array_map(static fn($language): string => $language->code, $this->languages->languages());
    }

    public function product(int $postId): int
    {
        return $this->original($postId);
    }

    /** The product a post is: itself, or the original when it is a translation. */
    public function original(int $postId): int
    {
        if ($postId <= 0 || !$this->languages->multilingual()) {
            return $postId;
        }
        if (isset($this->originals[$postId])) {
            return $this->originals[$postId];
        }
        $translations = $this->languages->postTranslations($postId);
        // A post alone is not remembered: it can be linked after the save, in the same request.
        if (\count($translations) < 2) {
            return $postId;
        }
        $original = $this->savedProduct($translations);
        if ($original === null) {
            $default = $this->languages->default();
            $original = $default !== null ? ($translations[$default->code] ?? $postId) : $postId;
        }
        foreach ([...$translations, $postId] as $id) {
            $this->originals[$id] = $original;
        }

        return $original;
    }

    /**
     * @param list<int> $postIds
     *
     * @return list<int> in the same order, each taken back to its original
     */
    public function originals(array $postIds): array
    {
        return array_map($this->original(...), $postIds);
    }

    /**
     * The posts that translate a product: the other posts of its group, when this post holds the shop's details.
     * Empty for a translation, for a post never saved as a product, and with one language.
     *
     * @return list<int>
     */
    public function translationsOf(int $productId): array
    {
        if (!$this->languages->multilingual()) {
            return [];
        }
        $translations = $this->languages->postTranslations($productId);
        if (\count($translations) < 2 || $this->savedProduct($translations) !== $productId) {
            return [];
        }

        return array_values(array_filter($translations, static fn(int $id): bool => $id !== $productId));
    }

    /**
     * If products were linked after each was saved, the oldest stays the product, whichever post was read first.
     *
     * @param array<string, int> $translations
     */
    private function savedProduct(array $translations): ?int
    {
        $products = $this->products->existing(array_values($translations));

        return $products === [] ? null : min($products);
    }

    /** Whether the post is a translation of another one, which is the product. */
    public function isTranslation(int $postId): bool
    {
        return $this->original($postId) !== $postId;
    }

    /**
     * The post whose text and address show the product: its published translation in the request's language, or
     * in the locale's (an email in a customer's language); the product itself when it has none.
     */
    public function shown(int $productId, ?string $locale = null): int
    {
        if ($productId <= 0 || !$this->languages->multilingual()) {
            return $productId;
        }
        $language = $locale !== null ? $this->languages->forLocale($locale) : $this->languages->current();
        if ($language === null) {
            return $productId;
        }
        $translation = $this->languages->postTranslations($this->original($productId))[$language->code] ?? null;

        return $translation !== null && $this->content->isPublished($translation) ? $translation : $productId;
    }
}
