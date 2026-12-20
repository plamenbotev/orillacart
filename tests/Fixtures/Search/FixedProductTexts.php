<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Search;

use OrillaCart\Search\Application\Dto\DocumentTerm;
use OrillaCart\Search\Application\Dto\ProductText;
use OrillaCart\Search\Application\ProductTexts;

/**
 * The products' posts in memory, described as the site's are (ProductTextsContract): only the published products
 * not behind a password, their words as plain text, each category with those above it; one can be made to break.
 */
final class FixedProductTexts implements ProductTexts
{
    public ?int $broken = null;

    /** @var array<int, ProductPost> by post id */
    private array $posts = [];
    /** @var array<string, int> the terms' ids by name */
    private array $terms = [];

    public function put(int $id, ProductPost $post): void
    {
        $this->posts[$id] = $post;
    }

    public function describe(array $productIds): array
    {
        $texts = [];
        foreach ($productIds as $id) {
            if ($id === $this->broken) {
                throw new \RuntimeException("Product {$id} is broken.");
            }
            $post = $this->posts[$id] ?? null;
            if ($post === null || !$post->product || $post->status !== 'publish' || $post->password !== '') {
                continue;
            }
            $tags = $this->terms(array_map(static fn(string $tag): array => [$tag], $post->tags));
            $texts[$id] = new ProductText(
                self::plain($post->title),
                self::plain(implode(' ', [$post->excerpt, $post->content, ...array_map(static fn(DocumentTerm $tag): string => $tag->name, $tags)])),
                $post->menuOrder,
                new \DateTimeImmutable($post->publishedAt, new \DateTimeZone('UTC')),
                $this->terms($post->categories),
                $this->terms(array_map(static fn(string $brand): array => [$brand], $post->brands)),
                $tags,
            );
        }

        return $texts;
    }

    /**
     * Each term and every one above it, once.
     *
     * @param list<list<string>> $paths the names from the top down
     *
     * @return list<DocumentTerm>
     */
    private function terms(array $paths): array
    {
        $found = [];
        foreach ($paths as $path) {
            foreach (array_reverse($path) as $name) {
                $id = $this->terms[$name] ??= \count($this->terms) + 1;
                $found[$id] ??= new DocumentTerm($id, self::plain($name));
            }
        }

        return array_values($found);
    }

    private static function plain(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), \ENT_QUOTES | \ENT_HTML5, 'UTF-8')));
    }
}
