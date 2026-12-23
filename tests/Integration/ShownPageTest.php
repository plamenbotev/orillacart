<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Extension\Storefront\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Which page is shown, as add-ons ask it (design 84, PLAN 1309): private where the shop asks for what is private, and when in doubt. */
final class ShownPageTest extends TestCase
{
    private mixed $query = null;
    /** @var list<int> */
    private array $posts = [];

    protected function setUp(): void
    {
        $this->query = $GLOBALS['wp_query'] ?? null;
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_query'] = $this->query;
        foreach ($this->posts as $id) {
            wp_delete_post($id, true);
        }
        $_GET = [];
    }

    public function testAProductsPageSaysWhichAndIsNotPrivate(): void
    {
        $product = $this->post(ProductPostType::NAME, 'A lamp.');
        $this->show(['p' => $product, 'post_type' => ProductPostType::NAME]);

        self::assertSame([$product, null, false], [$this->page()->product(), $this->page()->category(), $this->page()->isPrivate()]);
    }

    public function testBeforeWordPressKnowsThePageItCountsAsPrivate(): void
    {
        $GLOBALS['wp_query'] = new \WP_Query();

        self::assertSame([null, null, true], [$this->page()->product(), $this->page()->category(), $this->page()->isPrivate()]);
    }

    public function testABlockThatAsksInPrivateMakesThePagePrivateInASyncedPatternToo(): void
    {
        $plain = $this->post('page', '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->');
        $this->show(['page_id' => $plain]);
        self::assertFalse($this->page()->isPrivate());

        $this->show(['page_id' => $this->post('page', '<!-- wp:orillacart/withdrawal /-->')]);
        self::assertTrue($this->page()->isPrivate());

        $pattern = $this->post('wp_block', '<!-- wp:orillacart/checkout /-->');
        $this->show(['page_id' => $this->post('page', \sprintf('<!-- wp:block {"ref":%d} /-->', $pattern))]);
        self::assertTrue($this->page()->isPrivate());

        $itself = $this->post('wp_block', 'x');
        wp_update_post(['ID' => $itself, 'post_content' => \sprintf('<!-- wp:block {"ref":%d} /-->', $itself)]);
        $this->show(['page_id' => $this->post('page', \sprintf('<!-- wp:block {"ref":%d} /-->', $itself))]);
        self::assertFalse($this->page()->isPrivate(), 'a pattern that holds itself ends');
    }

    public function testOnlyThePageThatTakesOrdersIsTheCheckout(): void
    {
        $checkout = $this->post('page', '<!-- wp:orillacart/checkout /-->');
        $this->show(['page_id' => $checkout]);
        self::assertTrue($this->page()->isCheckout());
        $_GET['orillacart_order'] = 'token';
        self::assertFalse($this->page()->isCheckout(), 'a receipt, on the same page');
        $_GET = [];

        foreach (['<!-- wp:orillacart/checkout /--><!-- wp:orillacart/account /-->', '<!-- wp:orillacart/withdrawal /-->', 'Hello.'] as $content) {
            $this->show(['page_id' => $this->post('page', $content)]);
            self::assertFalse($this->page()->isCheckout(), $content);
        }
        $GLOBALS['wp_query'] = new \WP_Query();
        self::assertFalse($this->page()->isCheckout(), 'before the page is known');
    }

    /** @return iterable<string, array{string}> */
    public static function links(): iterable
    {
        yield 'a receipt' => ['orillacart_order'];
        yield 'an order looked up' => ['orillacart_find'];
        yield 'an account confirmed' => ['orillacart_account'];
        yield 'an email confirmed' => ['orillacart_email'];
        yield 'a withdrawal' => ['orillacart_withdrawal'];
    }

    #[DataProvider('links')]
    public function testAPageOpenedByAPersonsLinkIsPrivateWhereverItLands(string $query): void
    {
        $this->show(['page_id' => $this->post('page', 'Welcome.')]);
        $_GET[$query] = 'token';

        self::assertTrue($this->page()->isPrivate());
    }

    private function page(): Page
    {
        return SiteWiring::get(Page::class);
    }

    private function post(string $type, string $content): int
    {
        $id = wp_insert_post(['post_type' => $type, 'post_status' => 'publish', 'post_title' => 'Shown', 'post_content' => $content]);
        self::assertGreaterThan(0, $id);

        return $this->posts[] = $id;
    }

    /** @param array<string, mixed> $query */
    private function show(array $query): void
    {
        $GLOBALS['wp_query'] = new \WP_Query($query);
    }
}
