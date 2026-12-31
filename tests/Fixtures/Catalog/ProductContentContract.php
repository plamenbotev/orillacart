<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Catalog;

use OrillaCart\Catalog\Domain\ProductContent;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the products' posts does, WordPress's and the tests' alike (PLAN 1160): which posts are
 * products and published, their names as plain text, the search by name word by word, the categories and brands with
 * those above and below them, and the copies. The real side shares the site's posts: the run's names hold its own
 * tag, and what it finds is narrowed to the posts it made.
 */
abstract class ProductContentContract extends TestCase
{
    private string $tag = '';
    /** @var list<int> the posts the run made */
    private array $made = [];

    abstract protected function content(): ProductContent;

    /**
     * A product's post, as the shop's editor makes it.
     *
     * @param 'publish'|'draft'|'private' $status
     */
    abstract protected function post(string $title, string $status = 'publish'): int;

    /** A product category, under the parent given. */
    abstract protected function category(string $name, ?int $parent = null): int;

    abstract protected function brand(string $name): int;

    /** The product's own barcode and part number, as its editor saves them. */
    abstract protected function identify(int $productId, string $barcode, string $partNumber): void;

    /**
     * Files the product in the categories and brands, those alone.
     *
     * @param list<int> $categories
     * @param list<int> $brands
     */
    abstract protected function file(int $productId, array $categories, array $brands): void;

    protected function setUp(): void
    {
        $this->tag = 'zzpc' . bin2hex(random_bytes(3));
    }

    public function testTheProductsBarcodesAndPartNumbersAreReadAtOnce(): void
    {
        $content = $this->content();
        $both = $this->made($this->post("Both {$this->tag}"));
        $one = $this->made($this->post("One {$this->tag}", 'draft'));
        $none = $this->made($this->post("None {$this->tag}"));
        $this->identify($both, '4006381333931', 'CH\\65');
        $this->identify($one, '', 'P-1');

        $found = $content->identifiers([$both, $one, $none]);
        ksort($found);
        self::assertSame([$both => ['barcode' => '4006381333931', 'partNumber' => 'CH\\65'], $one => ['barcode' => '', 'partNumber' => 'P-1']], $found);
        self::assertSame([$one], array_keys($content->identifiers([$one])), 'those asked for alone');
        self::assertSame([], $content->identifiers([]));
    }

    public function testAProductsPostIsFoundWithItsStatusAndPlainName(): void
    {
        $content = $this->content();
        $published = $this->made($this->post("Tom &amp; Jerry <b>Mug</b> {$this->tag}"));
        $draft = $this->made($this->post("Draft {$this->tag}", 'draft'));
        $private = $this->made($this->post("Private {$this->tag}", 'private'));
        $variation = $this->made($content->createVariation($published, "Mug - Blue {$this->tag}"));

        self::assertTrue($content->exists($published));
        self::assertTrue($content->exists($draft), 'in any status');
        self::assertFalse($content->exists($variation), 'a variation\'s post is not a product\'s');
        self::assertFalse($content->exists(2_000_000_000), 'no post');
        self::assertSame([true, false, false], [$content->isPublished($published), $content->isPublished($draft), $content->isPublished($private)]);
        self::assertFalse($content->isPublished(2_000_000_000));
        self::assertSame("Tom & Jerry Mug {$this->tag}", $content->name($published), 'plain text: no tags, no entities');
        self::assertSame("Private {$this->tag}", $content->name($private), 'as stored, without "Private:"');
        self::assertSame('', $content->name($variation), 'only a product\'s');
        self::assertSame('', $content->name(2_000_000_000));

        $content->deleteVariation($variation);
        $content->deleteVariation($variation);
        $content->deleteVariation($published);
        self::assertTrue($content->exists($published), 'only a variation\'s post is deleted as one');
    }

    public function testTheSearchFindsEveryWordLetterCaseAsideTheNewestFirst(): void
    {
        $content = $this->content();
        $mug = $this->made($this->post("Blue Mug {$this->tag}"));
        $cup = $this->made($this->post("Blue Cup {$this->tag}", 'draft'));
        $plate = $this->made($this->post("Red Plate {$this->tag}"));

        self::assertSame([$plate, $cup, $mug], $this->own($content->idsNamed($this->tag, 50)), 'drafts too, the newest first');
        self::assertSame([$mug], $this->own($content->idsNamed(strtoupper($this->tag) . ' mug', 50)), 'every word, in any order, letter case aside');
        self::assertSame([$cup, $mug], $this->own($content->idsNamed("blue {$this->tag}", 50)));
        self::assertSame([$mug], $this->own($content->idsNamed("blue {$this->tag}", 50, publishedOnly: true)), 'published only');
        self::assertSame([], $this->own($content->idsNamed("green {$this->tag}", 50)));
        self::assertSame([$plate], $this->own($content->idsNamed($this->tag, 1)), 'as many as asked for');
    }

    public function testTermsHoldThoseAboveAndBelowThem(): void
    {
        $content = $this->content();
        $kitchen = $this->category("Kitchen {$this->tag}");
        $mugs = $this->category("Mugs {$this->tag}", $kitchen);
        $garden = $this->category("Garden {$this->tag}");
        $brand = $this->brand("Acme {$this->tag}");
        $mug = $this->made($this->post("Mug {$this->tag}"));
        $spade = $this->made($this->post("Spade {$this->tag}"));
        $plain = $this->made($this->post("Plain {$this->tag}"));
        $this->file($mug, [$mugs], [$brand]);
        $this->file($spade, [$garden], []);

        $terms = $content->termIds($mug);
        self::assertSame([[$kitchen, $mugs], [$brand]], [self::sorted($terms['categories']), $terms['brands']], 'a category with every one above it');
        self::assertSame(['categories' => [], 'brands' => []], $content->termIds($plain));
        self::assertSame([[[[$mugs], [$kitchen]]], []], [$content->categoryLines($mug), $content->categoryLines($plain)], 'each category with those above it, the nearest first');
        self::assertSame([$mug], $this->own($content->productIdsInTerms([$kitchen], [])), 'and the products of those below it');
        self::assertSame([$mug, $spade], self::sorted($this->own($content->productIdsInTerms([$garden], [$brand]))), 'in any of them');
        self::assertSame([], $this->own($content->productIdsInTerms([], [])));
    }

    public function testACopyIsADraftWithTheOriginalsTerms(): void
    {
        $content = $this->content();
        $kitchen = $this->category("Kitchen {$this->tag}");
        $mug = $this->made($this->post("Mug \\ {$this->tag}"));
        $this->file($mug, [$kitchen], []);

        $copy = $this->made($content->copy($mug));

        self::assertNotSame($mug, $copy);
        self::assertSame("Mug \\ {$this->tag} (copy)", $content->name($copy), 'a backslash stays');
        self::assertTrue($content->exists($copy));
        self::assertFalse($content->isPublished($copy), 'a draft');
        self::assertSame([$kitchen], $content->termIds($copy)['categories']);

        $this->expectException(\RuntimeException::class);
        $content->copy(2_000_000_000);
    }

    /** @return list<int> the posts the run made, for the real side to take away */
    protected function madePosts(): array
    {
        return $this->made;
    }

    private function made(int $id): int
    {
        $this->made[] = $id;

        return $id;
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int> the run's own, in the order given
     */
    private function own(array $ids): array
    {
        return array_values(array_filter($ids, fn(int $id): bool => \in_array($id, $this->made, true)));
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
