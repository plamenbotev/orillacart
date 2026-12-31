<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Application\Dto\ProductPostChange;
use OrillaCart\Catalog\Application\SafePublishing;
use OrillaCart\Catalog\Domain\CatalogRuleViolation;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\ProductIdentifiers;
use OrillaCart\Catalog\Infrastructure\WordPress\Hooks\SafetyMeta;
use OrillaCart\Catalog\Infrastructure\WordPress\WordPressProductPosts;
use OrillaCart\Exchange\Application\AddOnProductWriting;
use OrillaCart\Extension\Catalog\ProductDraft;
use OrillaCart\Extension\Catalog\SafetySummary;
use OrillaCart\Settings\Infrastructure\WordPress\OptionSettingsRepository;

/** Product safety (design 96) on the site: what the product page shows, what the shop is told, and what it refuses to publish. */
final class ProductSafetyOnTheSiteTest extends RestTestCase
{
    private mixed $settings;
    /** @var list<int> */
    private array $posts = [];
    /** @var list<int> */
    private array $makers = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = get_option(OptionSettingsRepository::OPTION);
        $this->set(false);
        $this->actAs('administrator');
    }

    protected function tearDown(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        foreach ($this->posts as $id) {
            wp_delete_post($id, true);
        }
        $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_products WHERE id IN (" . implode(',', [0, ...$this->posts]) . ')');
        foreach (array_reverse($this->makers) as $id) {
            $wpdb->delete("{$wpdb->prefix}orillacart_product_makers", ['id' => $id]);
        }
        \is_array($this->settings) ? update_option(OptionSettingsRepository::OPTION, $this->settings) : delete_option(OptionSettingsRepository::OPTION);
        parent::tearDown();
    }

    public function testTheProductPageNamesTheMakerTheResponsiblePersonAndTheWarnings(): void
    {
        $agent = $this->maker(['name' => 'EU Agent GmbH', 'country' => 'DE', 'contact' => 'https://agent.example.com/contact']);
        $maker = $this->maker(['name' => 'Shenzhen <Lamps>', 'address' => "1 Road\nShenzhen", 'country' => 'CN', 'contact' => 'safety@example.com', 'responsible_id' => $agent]);
        $lamp = $this->product('publish', ['maker_id' => $maker]);
        update_post_meta($lamp, SafetyMeta::WARNINGS, "Hot & bright.\nKeep away from children.");
        update_post_meta($lamp, ProductIdentifiers::MPN, 'LAMP-7');

        $html = $this->block($lamp);

        foreach (['Shenzhen &lt;Lamps&gt;', '1 Road<br>', 'Shenzhen<br>', 'China', 'href="mailto:safety@example.com"', 'EU Agent GmbH', 'href="https://agent.example.com/contact"', 'Hot &amp; bright.<br', 'Keep away from children.', 'LAMP-7'] as $shown) {
            self::assertStringContainsString($shown, $html);
        }
        self::assertStringNotContainsString('<details', $html, 'nothing of it is folded away');
        self::assertSame('', $this->block($this->product('publish')), 'nothing to say, nothing shown');
    }

    public function testABundleShowsWhoMadeItsParts(): void
    {
        $maker = $this->maker(['name' => 'Part Maker', 'country' => 'DE']);
        $part = $this->product('publish', ['maker_id' => $maker]);
        $bundle = $this->product('publish', ['bundle' => ['items' => [['product_id' => $part]]]]);

        self::assertStringContainsString('Part Maker', $this->block($bundle));
    }

    public function testStaffSeeWhatAProductLacks(): void
    {
        $abroad = $this->maker(['name' => 'Abroad', 'country' => 'CN']);
        $lamp = $this->product('publish', ['maker_id' => $abroad]);

        $safety = $this->data($this->request('GET', "/products/{$lamp}/safety"));
        self::assertSame([$abroad, 'Abroad', null, 'product'], [$safety['maker_id'], $safety['maker'], $safety['responsible_id'], $safety['from']]);
        self::assertSame(['Its maker is outside the EU and names no responsible person there.', 'It has no picture.'], $safety['lacks']);
        self::assertSame(404, $this->request('GET', '/products/999999999/safety')->get_status());

        $keys = static fn(array $answer): array => array_column(\is_array($answer['advice'] ?? null) ? $answer['advice'] : [], 'key');
        self::assertContains('safety.products', $keys($this->data($this->request('GET', '/setup/readiness'))));
        $this->set(false, ['sell_to' => ['US']]);
        self::assertNotContains('safety.products', $keys($this->data($this->request('GET', '/setup/readiness'))), 'it sells to nobody the rules protect');
        self::assertSame(422, $this->request('DELETE', "/makers/{$abroad}", nonce: true)->get_status(), 'a product names it');
    }

    public function testAnAddOnsProductGivesItsWarningsBack(): void
    {
        $this->actAs('administrator');
        $writing = self::kernel()->container()->get(AddOnProductWriting::class);
        self::assertInstanceOf(AddOnProductWriting::class, $writing);
        $made = $writing->create(new ProductDraft(name: 'Heater', price: '3.00', safetyExemption: 'antique', safetyWarnings: "Hot.\nKeep away from children."));
        try {
            self::assertEquals(new SafetySummary(null, null, 'antique', "Hot.\nKeep away from children.", []), $made->safety);
            self::assertSame('Hot.', $writing->change($made->id, new ProductDraft(safetyWarnings: 'Hot.'))->safety?->warnings);
        } finally {
            wp_delete_post($made->id, true);
        }
    }

    public function testAProductWithoutAMakerIsNotPublishedWhereTheShopAsksForOne(): void
    {
        $old = $this->product('publish');
        $this->set(true);
        $draft = $this->product('draft');

        // The block editor.
        $answer = self::rest("/wp/v2/orillacart_product/{$draft}", ['status' => 'publish']);
        self::assertSame([422, 'draft'], [$answer->get_status(), self::statusOf($draft)]);
        self::assertSame(422, self::rest('/wp/v2/orillacart_product', ['title' => 'Zz new', 'status' => 'publish'])->get_status());
        // Quick edit, bulk edit, another plugin.
        wp_update_post(['ID' => $draft, 'post_status' => 'publish']);
        self::assertSame('draft', self::statusOf($draft));
        // The import, add-ons and the assistant.
        try {
            new WordPressProductPosts()->change($draft, new ProductPostChange(status: 'publish'));
            self::fail('refused');
        } catch (CatalogRuleViolation $e) {
            self::assertSame(SafePublishing::REFUSED, $e->errorCode);
        }
        self::assertSame('draft', self::statusOf($draft));

        // One already public is not taken down by a change of its text.
        wp_update_post(['ID' => $old, 'post_content' => 'New text']);
        self::assertSame('publish', get_post_status($old));

        $this->details($draft, ['maker_id' => $this->maker(['name' => 'Here', 'country' => 'BG'])]);
        self::assertSame([200, 'publish'], [self::rest("/wp/v2/orillacart_product/{$draft}", ['status' => 'publish'])->get_status(), self::statusOf($draft)]);
        $food = $this->product('draft', ['safety_exemption' => 'food']);
        wp_update_post(['ID' => $food, 'post_status' => 'publish']);
        self::assertSame('publish', get_post_status($food), 'the rules do not cover it');
    }

    /** @param array<string, mixed> $more */
    private function set(bool $refuse, array $more = []): void
    {
        update_option(OptionSettingsRepository::OPTION, $more + ['currency' => 'EUR', 'fewer_decimals' => null, 'weight_unit' => 'kg', 'dimension_unit' => 'cm', 'shop_country' => 'BG', 'shop_state' => null, 'refuse_without_maker' => $refuse]);
    }

    /** @param array<string, mixed> $fields */
    private function maker(array $fields): int
    {
        $answer = $this->request('POST', '/makers', $fields + ['address' => '1 Street', 'contact' => 'a@example.com'], nonce: true);
        self::assertSame(201, $answer->get_status());
        $id = $this->data($answer)['id'];
        self::assertIsInt($id);

        return $this->makers[] = $id;
    }

    /** @param array<string, mixed> $details */
    private function product(string $status, array $details = []): int
    {
        $id = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Zz safety lamp', 'post_status' => $status], true);
        self::assertIsInt($id);
        $this->posts[] = $id;
        $this->details($id, $details);

        return $id;
    }

    /** @param array<string, mixed> $details */
    private function details(int $id, array $details): void
    {
        $loaded = $this->data($this->request('GET', "/products/{$id}"))['updated_at'];
        self::assertSame(200, $this->request('PUT', "/products/{$id}", $details + ['price' => '10', 'updated_at' => $loaded], nonce: true)->get_status());
    }

    /** @phpstan-impure */
    private static function statusOf(int $id): string|false
    {
        return get_post_status($id);
    }

    private function block(int $product): string
    {
        return trim(do_blocks('<!-- wp:orillacart/product-safety {"productId":' . $product . '} /-->'));
    }

    /** @param array<string, mixed> $body */
    private static function rest(string $path, array $body): \WP_REST_Response
    {
        $request = new \WP_REST_Request('POST', $path);
        $request->set_body_params($body);

        return rest_ensure_response(rest_do_request($request));
    }
}
