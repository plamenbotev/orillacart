<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Catalog;

use OrillaCart\Catalog\Application\Dto\SafetyWords;
use OrillaCart\Catalog\Application\SafetyPosts;
use OrillaCart\Tests\Fixtures\Catalog\InMemoryProductContent;
use OrillaCart\Tests\Fixtures\Catalog\InMemorySafetyPosts;
use OrillaCart\Tests\Fixtures\Catalog\SafetyPostsContract;

/** The tests' safety words, to the same contract as WordPress's (WordPressSafetyPostsTest). */
final class InMemorySafetyPostsTest extends SafetyPostsContract
{
    private InMemoryProductContent $content;
    private InMemorySafetyPosts $posts;
    private int $next = 100;

    protected function setUp(): void
    {
        $this->content = new InMemoryProductContent();
        $this->posts = new InMemorySafetyPosts($this->content);
    }

    protected function posts(): SafetyPosts
    {
        return $this->posts;
    }

    protected function product(bool $published = true, bool $picture = false): int
    {
        $id = $this->next++;
        $this->content->add($id, 'Lamp', $published);
        if ($picture) {
            $this->posts->pictures[] = $id;
        }

        return $id;
    }

    protected function say(int $product, string $locale, string $warnings): void
    {
        $this->posts->words[$product][$locale] = new SafetyWords($warnings);
    }
}
