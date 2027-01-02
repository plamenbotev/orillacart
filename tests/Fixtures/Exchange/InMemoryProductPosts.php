<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Exchange;

use OrillaCart\Catalog\Application\Dto\ProductPost;
use OrillaCart\Catalog\Application\Dto\ProductPostChange;
use OrillaCart\Catalog\Application\ProductPosts;
use OrillaCart\Catalog\Application\TermNames;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryProductContent;
use OrillaCart\Tests\Fixtures\MappedKeys;

/**
 * Products' posts a test gives: a post with no texts for each product the shop's content has unless it says
 * otherwise, as WordPress's side (WordPressProductPostsTest). One in the trash is no product's for the file.
 */
final class InMemoryProductPosts implements ProductPosts
{
    /** @var array<int, ProductPost> */
    public array $posts = [];
    /** @var array<int, list<ProductPostChange>> */
    public array $changes = [];
    /** @var list<int> */
    public array $deleted = [];
    /** Who the work runs as now. */
    public ?int $user = null;
    /** @var list<bool> whether each piece of work run as a user had its texts cleaned */
    public array $cleaned = [];
    /** @var array<int, string> the status each post was made with */
    public array $createdAs = [];
    /** @var array<int, ?int> who made each post */
    public array $authors = [];

    public function __construct(
        private readonly ?InMemoryProductContent $content = null,
        private int $nextId = 900,
    ) {}

    public function of(array $ids): array
    {
        $found = [];
        foreach ($ids as $id) {
            $post = $this->post($id);
            if ($post !== null && $post->status !== 'trash') {
                $found[$id] = $post;
            }
        }

        return $found;
    }

    /** The product's post, in any status: the one the test gave, or one with no texts for a product the content has. */
    private function post(int $id): ?ProductPost
    {
        if (isset($this->posts[$id])) {
            return $this->posts[$id];
        }

        return $this->content?->exists($id) === true ? new ProductPost($this->content->isPublished($id) ? 'publish' : 'draft', '', '', [], [], []) : null;
    }

    public function create(string $name, string $status): int
    {
        $id = $this->nextId++;
        $this->content?->add($id, $name, $status === 'publish');
        $this->posts[$id] = new ProductPost($status, '', '', [], [], []);
        $this->authors[$id] = $this->user;
        $this->createdAs[$id] = $status;

        return $id;
    }

    public function change(int $id, ProductPostChange $change): void
    {
        $this->changes[$id][] = $change;
        $post = $this->post($id) ?? new ProductPost('publish', '', '', [], [], []);
        $this->posts[$id] = new ProductPost(
            $change->status ?? $post->status,
            $change->description ?? $post->description,
            $change->shortDescription ?? $post->shortDescription,
            $change->categories === null ? $post->categories : self::terms(array_map(static fn(string $path): string => TermNames::path(TermNames::names($path)), $change->categories)),
            $change->brands === null ? $post->brands : self::terms($change->brands),
            $change->tags === null ? $post->tags : self::terms($change->tags),
            $change->barcode ?? $post->barcode,
            $change->partNumber ?? $post->partNumber,
            $change->warnings ?? $post->warnings,
            $change->safetyFiles ?? $post->safetyFiles,
        );
        if ($this->content?->exists($id) === true) {
            $this->content->add($id, $change->name ?? $this->content->name($id), $this->posts[$id]->status === 'publish');
        }
    }

    /**
     * A post's terms as WordPress gives them back: each once, by name as the database orders it (a category by its
     * own name, the last of its path).
     *
     * @param list<string> $names
     *
     * @return list<string>
     */
    private static function terms(array $names): array
    {
        $kept = [];
        foreach ($names as $name) {
            if (array_filter($kept, static fn(string $other): bool => MappedKeys::same($other, $name)) === []) {
                $kept[] = $name;
            }
        }
        $last = static fn(string $path): string => (string) array_last(TermNames::names($path));
        usort($kept, static fn(string $a, string $b): int => MappedKeys::order($last($a), $last($b)));

        return $kept;
    }

    public function delete(int $id): void
    {
        unset($this->posts[$id]);
        $this->content?->remove($id);
        $this->deleted[] = $id;
    }

    public function trash(int $id): void
    {
        $post = $this->post($id);
        if ($post === null || $post->status === 'trash') {
            throw new \InvalidArgumentException(\sprintf('Product %d could not be moved to the trash.', $id));
        }
        $this->posts[$id] = new ProductPost('trash', $post->description, $post->shortDescription, $post->categories, $post->brands, $post->tags, $post->barcode, $post->partNumber, $post->warnings, $post->safetyFiles);
        if ($this->content?->exists($id) === true) {
            $this->content->add($id, $this->content->name($id), false);
        }
    }

    public function asUser(?int $userId, \Closure $work, bool $cleaned = true): mixed
    {
        $was = $this->user;
        $this->user = $userId;
        $this->cleaned[] = $cleaned;
        try {
            return $work();
        } finally {
            $this->user = $was;
        }
    }
}
