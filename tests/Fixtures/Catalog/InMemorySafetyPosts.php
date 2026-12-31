<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Catalog;

use OrillaCart\Catalog\Application\Dto\SafetyWords;
use OrillaCart\Catalog\Application\SafetyPosts;
use OrillaCart\Catalog\Domain\ProductContent;

/** The products' safety words by product and language; "" is the product's own. */
final class InMemorySafetyPosts implements SafetyPosts
{
    /** @var array<int, array<string, SafetyWords>> */
    public array $words = [];

    /** @var list<int> */
    public array $pictures = [];

    public function __construct(private readonly ProductContent $content) {}

    public function words(int $productId, ?string $locale = null): SafetyWords
    {
        $own = $this->words[$productId][''] ?? new SafetyWords();
        $translated = $this->words[$productId][$locale ?? ''] ?? $own;

        return new SafetyWords($translated->warnings === '' ? $own->warnings : $translated->warnings, $translated->files === [] ? $own->files : $translated->files);
    }

    public function published(array $productIds): array
    {
        return array_values(array_filter($productIds, $this->content->isPublished(...)));
    }

    public function withoutPicture(array $productIds): array
    {
        return array_values(array_diff($productIds, $this->pictures));
    }

    public function untranslated(array $productIds): array
    {
        return array_values(array_filter($productIds, fn(int $id): bool => ($this->words[$id][''] ?? new SafetyWords())->warnings !== ''
            && array_any($this->words[$id], static fn(SafetyWords $words): bool => $words->warnings === '')));
    }
}
