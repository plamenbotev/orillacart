<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Catalog;

use OrillaCart\Catalog\Application\Dto\ProductPostChange;
use OrillaCart\Catalog\Application\ProductPosts;
use OrillaCart\Catalog\Domain\ProductContent;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the products' posts for the products file does, WordPress's and the tests' alike (PLAN
 * 1160): a post made with its name and status, found with its texts and terms, changed in what a change names
 * alone, deleted or put in the trash; and the same post seen by the shop's ProductContent. The real side shares the
 * site's posts and terms: the run's names hold its own tag, and it takes away what it made.
 */
abstract class ProductPostsContract extends TestCase
{
    private string $tag = '';
    /** @var list<int> the posts the run made */
    private array $made = [];

    abstract protected function posts(): ProductPosts;

    /** The shop's view of the same posts. */
    abstract protected function content(): ProductContent;

    protected function setUp(): void
    {
        $this->tag = 'Zzpp' . bin2hex(random_bytes(3));
    }

    /** The word the run's names hold, for the real side to take away what it made. */
    protected function tag(): string
    {
        return $this->tag;
    }

    /** @return list<int> the posts the run made */
    protected function madePosts(): array
    {
        return $this->made;
    }

    public function testAPostIsFoundAsItWasMade(): void
    {
        $posts = $this->posts();
        $content = $this->content();
        $draft = $this->made($posts->create("Desk lamp {$this->tag}", 'draft'));
        $published = $this->made($posts->create("Floor lamp {$this->tag}", 'publish'));

        $found = $posts->of([$draft, 2_000_000_000, $published]);
        self::assertSame([$draft, $published], self::sorted(array_keys($found)), 'by id; one without its post left out');
        $post = $found[$draft];
        self::assertSame(['draft', '', '', [], [], []], [$post->status, $post->description, $post->shortDescription, $post->categories, $post->brands, $post->tags]);
        self::assertSame('publish', $found[$published]->status);
        self::assertSame([], $posts->of([]));
        self::assertSame([true, false, "Desk lamp {$this->tag}"], [$content->exists($draft), $content->isPublished($draft), $content->name($draft)], 'the shop sees the draft');
        self::assertTrue($content->isPublished($published));
    }

    /** PLAN 1200: WordPress reads a list of ids through absint(), so -5 named post 5; an id no post can have names none. */
    public function testAnIdNoPostCanHaveNamesNone(): void
    {
        $posts = $this->posts();
        $id = $this->made($posts->create("Desk lamp {$this->tag}", 'draft'));

        self::assertSame([], $posts->of([-$id, 0]));
        self::assertSame([$id], array_keys($posts->of([-$id, $id])));
    }

    public function testAChangeChangesWhatItNamesAlone(): void
    {
        $posts = $this->posts();
        $content = $this->content();
        $id = $this->made($posts->create("Desk lamp {$this->tag}", 'draft'));

        $posts->change($id, new ProductPostChange(
            description: '<p>Bright</p> C:\lamps',
            categories: ["{$this->tag} Lighting > {$this->tag} Desk lamps"],
            brands: ["{$this->tag} Zeta & Co", "{$this->tag} Alpha"],
            tags: ["{$this->tag} new"],
        ));
        $post = $posts->of([$id])[$id];
        self::assertSame(['draft', '<p>Bright</p> C:\lamps', ''], [$post->status, $post->description, $post->shortDescription], 'a backslash stays');
        self::assertSame(["{$this->tag} Lighting > {$this->tag} Desk lamps"], $post->categories, 'a category with those above it');
        self::assertSame(["{$this->tag} Alpha", "{$this->tag} Zeta & Co"], $post->brands, 'by name, as given');
        self::assertSame(["{$this->tag} new"], $post->tags);

        $posts->change($id, new ProductPostChange(name: "Reading lamp {$this->tag}", status: 'publish', brands: []));
        $post = $posts->of([$id])[$id];
        self::assertSame(['publish', '<p>Bright</p> C:\lamps', ["{$this->tag} Lighting > {$this->tag} Desk lamps"], [], ["{$this->tag} new"]], [$post->status, $post->description, $post->categories, $post->brands, $post->tags], 'what it did not name stays; an empty list empties');
        self::assertSame([true, "Reading lamp {$this->tag}"], [$content->isPublished($id), $content->name($id)], 'the shop sees the new name and status');
    }

    public function testAPostIsDeletedOrPutInTheTrash(): void
    {
        $posts = $this->posts();
        $content = $this->content();
        $refused = $this->made($posts->create("Refused row {$this->tag}", 'draft'));
        $trashed = $this->made($posts->create("Old lamp {$this->tag}", 'publish'));

        $posts->delete($refused);
        $posts->trash($trashed);

        self::assertSame([], $posts->of([$refused, $trashed]), 'the deleted one is gone; the one in the trash is no product\'s for the file: the export and the add-ons pass it by');
        self::assertFalse($content->exists($refused));
        self::assertTrue($content->exists($trashed), 'in the trash, where the shop can restore it');
        self::assertFalse($content->isPublished($trashed));

        $this->expectException(\InvalidArgumentException::class);
        $posts->trash(2_000_000_000);
    }

    public function testWorkAsAUserGivesItsAnswerAndItsFailure(): void
    {
        $posts = $this->posts();

        self::assertSame('done', $posts->asUser(null, static fn(): string => 'done'));
        $this->expectExceptionMessage('refused');
        $posts->asUser(null, static fn(): never => throw new \RuntimeException('refused'));
    }

    private function made(int $id): int
    {
        $this->made[] = $id;

        return $id;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private static function sorted(array $ids): array
    {
        sort($ids);

        return $ids;
    }
}
