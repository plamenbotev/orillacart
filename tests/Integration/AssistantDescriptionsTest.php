<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Assistant\Application\AssistantTools;
use OrillaCart\Assistant\Application\Dto\AssistantChoices;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Storefront\Application\ShopPagesService;
use OrillaCart\Storefront\Infrastructure\WordPress\ArrangedPages;
use OrillaCart\Storefront\Infrastructure\WordPress\OptionShopPagesRepository;

/**
 * What the owner reads before they say yes to an assistant's call: every value the call sends is in it, so nothing is
 * agreed to unseen (PLAN 1328).
 */
final class AssistantDescriptionsTest extends RestTestCase
{
    /**
     * The values a description may leave out, each with why. Anything else a tool takes and does not tell fails.
     */
    private const array UNTOLD = [
        // A mark of what the assistant read: with another one the call is refused, and nothing changes.
        'change_template.was', 'reset_template.was', 'apply_setup.fingerprint', 'publish_page.was',
        // Told beside each change of the plan it is about (SetupPlanTest); the sample names none.
        'apply_setup.replace',
        // Given in place of content (AssistantMcpTest).
        'change_template.from_trial', 'change_page_layout.from_trial',
    ];

    /** The page is told by its title, with its language (ArrangedPagesTest); this site has one language. */
    private const array CART = ['page' => ['cart', 'cart'], 'language' => [null, null]];

    /** Values the shop takes, where a made up one would only be refused: the first call's, and another. */
    private const array GIVEN = [
        'change_order_status' => ['status' => ['completed', 'refunded']],
        'refund_order' => ['store_credit' => [false, true]],
        'delete_failed_jobs' => ['all' => [false, true]],
        'retry_failed_jobs' => ['all' => [false, true]],
        'create_order' => ['shipping_address' => [['first_name' => 'Ada', 'street' => '1 A Street'], ['first_name' => 'Bo', 'street' => '2 B Street']], 'billing' => [['first_name' => 'Ada', 'street' => '1 A Street'], ['first_name' => 'Bo', 'street' => '2 B Street']]],
        'change_template' => ['name' => ['product', 'category'], 'content' => ['<!-- wp:paragraph --><p>One</p><!-- /wp:paragraph -->', '<!-- wp:paragraph --><p>Two</p><!-- /wp:paragraph -->']],
        'reset_template' => ['name' => ['product', 'category']],
        'change_page_layout' => self::CART + ['content' => ['<!-- wp:paragraph --><p>One</p><!-- /wp:paragraph -->', '<!-- wp:paragraph --><p>Two</p><!-- /wp:paragraph -->']],
        'reset_page_layout' => self::CART,
        'end_page_layout_trial' => self::CART,
        'import_settings' => ['settings_file' => [['settings' => ['shop' => ['some_key' => 'one']]], ['settings' => ['shop' => ['some_key' => 'two']]]]],
    ];

    private const string PARAGRAPH = '<!-- wp:paragraph --><p>Warm</p><!-- /wp:paragraph -->';

    private const array TABLES = ['invoices', 'gift_card_entries', 'gift_cards', 'order_notes', 'refunds', 'payments', 'payment_methods', 'consignments', 'returns', 'order_lines', 'orders', 'order_facets', 'stock_levels', 'stockrooms', 'variations', 'products'];

    private int $lamp;
    private \WP_Post $cart;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clean();
        $this->actAs('administrator');
        $lamp = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Lamp', 'post_status' => 'draft', 'post_content' => '<!-- wp:paragraph --><p>Warm</p><!-- /wp:paragraph -->']);
        self::assertIsInt($lamp);
        $this->lamp = $lamp;
        $cart = get_post(new ShopPagesService(new OptionShopPagesRepository())->pages()->cart);
        self::assertInstanceOf(\WP_Post::class, $cart);
        $this->cart = $cart;
        self::assertSame(200, $this->request('PUT', "/products/{$lamp}", ['price' => '30', 'type' => 'virtual'], nonce: true)->get_status());
        $this->request('PUT', '/payment-methods/bank_transfer', ['name' => 'Bank transfer', 'active' => true], nonce: true);
    }

    protected function tearDown(): void
    {
        wp_delete_post($this->lamp, true);
        foreach (get_posts(['post_type' => 'page', 'post_status' => 'any', 'meta_key' => '_orillacart_layout_trial_of', 'numberposts' => -1]) as $trial) {
            wp_delete_post($trial->ID, true);
        }
        wp_update_post(wp_slash(['ID' => $this->cart->ID, 'post_content' => $this->cart->post_content]));
        delete_post_meta($this->cart->ID, '_orillacart_layout_before');
        $this->clean();
        parent::tearDown();
    }

    public function testEveryValueOfEveryActionTheOwnerIsAskedAboutIsTold(): void
    {
        wp_publish_post($this->lamp);
        $order = $this->order();
        $card = self::map($this->data($this->request('POST', '/gift-cards', ['amount' => '20', 'recipient_name' => 'Ada', 'recipient_email' => 'ada@example.com'], nonce: true))['card'] ?? null)['id'] ?? null;
        self::assertIsInt($card);
        $caller = self::caller();
        $pages = self::kernel()->container()->get(ArrangedPages::class);
        self::assertInstanceOf(ArrangedPages::class, $pages);
        $read = $pages->show('cart', null)['was'];
        self::assertIsString($read);
        $pages->change('cart', null, $read, self::PARAGRAPH);
        $pages->try('cart', null, self::PARAGRAPH);
        $silent = $untold = [];
        foreach (self::tools()->offered($caller) as $tool) {
            if ($tool->risk === null) {
                continue;
            }
            $arguments = $other = [];
            foreach (self::map($tool->inputSchema['properties'] ?? null) as $name => $field) {
                [$arguments[$name], $other[$name]] = self::GIVEN[$tool->name][$name] ?? [self::sample(self::map($field), $tool->inputSchema, $name, 0), self::sample(self::map($field), $tool->inputSchema, $name, 1)];
            }
            if (\in_array($tool->name, ['change_template', 'change_page_layout'], true)) {
                unset($arguments['from_trial'], $other['from_trial']);
            }
            if (str_ends_with($tool->name, '_page_layout')) {
                $arguments['was'] = $pages->show('cart', null)['was'];
                unset($other['was']);
            }
            if (\in_array($tool->name, ['change_page', 'publish_page'], true)) {
                $arguments['was'] = $pages->show('cart', null)['was'];
            }
            if (isset($arguments['id'])) {
                $arguments['id'] = match (true) {
                    // Not the order's number, which is a page's too on a new site, or none's.
                    \in_array($tool->name, ['show_page', 'change_page', 'publish_page'], true) => $this->cart->ID,
                    str_contains($tool->name, 'gift_card') => $card,
                    str_contains($tool->name, 'product'), $tool->name === 'add_download' => $this->lamp,
                    \is_int($arguments['id']) => $order,
                    default => $arguments['id'],
                };
                unset($other['id']);
            }
            $said = self::tools()->describe($tool, $arguments, $caller);
            if ($said === null || trim($said) === '') {
                $silent[] = $tool->name;
                continue;
            }
            foreach ($other as $name => $value) {
                if ($value !== $arguments[$name] && !\in_array("{$tool->name}.{$name}", self::UNTOLD, true) && self::tools()->describe($tool, [$name => $value] + $arguments, $caller) === $said) {
                    $untold[] = "{$tool->name}.{$name}";
                }
            }
        }

        self::assertSame([], $silent, 'nothing is said of these');
        self::assertSame([], $untold, 'these can change what the call does, and the owner is not told');
    }

    /** A draft was written without asking: going on sale, all customers will read of it is told. */
    public function testAProductGoingOnSaleIsToldWholeAndAChangeToOneOnSaleByWhatChanges(): void
    {
        $going = self::said('publish_product', ['id' => $this->lamp]);
        self::assertStringStartsWith('The product "Lamp" is a draft and becomes on sale.', $going);
        self::assertStringContainsString('• name: Lamp', $going);
        self::assertStringContainsString("Its description, all of it:\n", $going);
        self::assertStringContainsString('Warm', $going);

        wp_publish_post($this->lamp);
        $changing = self::said('publish_product', ['id' => $this->lamp, 'name' => 'Desk lamp']);
        self::assertStringContainsString('stays so', $changing);
        self::assertStringContainsString('• name: Lamp → "Desk lamp"', $changing);
        self::assertStringNotContainsString('Warm', $changing, 'only what changes');
        self::assertStringContainsString('becomes a draft', self::said('publish_product', ['id' => $this->lamp, 'status' => 'draft']));
    }

    /** A thing saved as a whole takes each default: what the call leaves out is told where that changes it. */
    public function testWhatACallLeavesOutIsToldWhereItChangesSomething(): void
    {
        $room = $this->data($this->request('POST', '/stockrooms', ['name' => 'Sofia', 'active' => false, 'description' => 'By the river'], nonce: true))['id'] ?? null;
        self::assertIsInt($room);

        $said = self::said('update_stockroom', ['id' => $room, 'name' => 'Sofia']);

        self::assertStringContainsString('• active: no → yes (left out)', $said);
        self::assertStringContainsString('• description: "By the river" → none (left out)', $said);
        self::assertStringNotContainsString('• name', $said);
    }

    public function testCategoriesAreToldByName(): void
    {
        $made = wp_insert_term('Zz tables & chairs', ProductCategoryTaxonomy::NAME);
        self::assertIsArray($made);
        try {
            self::assertStringContainsString('"Zz tables & chairs" (' . $made['term_id'] . ')', self::said('create_coupon', ['code' => 'ZZ', 'type' => 'percent', 'amount' => '10', 'category_ids' => [(int) $made['term_id']]]));
        } finally {
            wp_delete_term((int) $made['term_id'], ProductCategoryTaxonomy::NAME);
        }
    }

    public function testASettingsFileIsToldSettingBySetting(): void
    {
        // A file holds the sections the shop saved, and a new shop has saved none of its own.
        delete_option('orillacart_settings');
        $new = $this->data($this->request('GET', '/settings'));
        self::assertSame(200, $this->request('PUT', '/settings', ['currency' => $new['currency'], 'fewer_decimals' => null, 'weight_unit' => $new['weight_unit'], 'dimension_unit' => $new['dimension_unit'], 'shop_country' => 'BG', 'return_days' => 30], nonce: true)->get_status());
        $file = $this->data($this->request('GET', '/settings-archive'));
        $settings = self::map($file['settings'] ?? null);
        $shop = self::map($settings['shop'] ?? null);
        self::assertNotSame([], $shop, implode(', ', array_keys($settings)));
        self::assertStringContainsString('as it is already', self::said('import_settings', ['settings_file' => $file]));

        $settings['shop'] = ['return_days' => 77] + $shop;
        $said = self::said('import_settings', ['settings_file' => ['settings' => $settings] + $file]);

        self::assertMatchesRegularExpression('/• return days: .+ → 77/', $said);
    }

    private function order(): int
    {
        $billing = ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'street' => '1 Vitosha Blvd', 'city' => 'Sofia', 'postcode' => '1000', 'country' => 'BG', 'phone' => '+359 2 000 0000'];
        $number = $this->data($this->request('POST', '/orders', ['email' => 'ada@example.com', 'billing' => $billing, 'items' => [['product_id' => $this->lamp, 'quantity' => 2, 'unit_price' => '25']], 'payment' => 'bank_transfer', 'paid' => true], nonce: true))['number'] ?? null;
        self::assertIsInt($number);

        return $number;
    }

    /**
     * A value the field takes, and another ($which 1).
     *
     * @param array<string, mixed> $field
     * @param array<string, mixed> $schema
     */
    private static function sample(array $field, array $schema, string $name, int $which): mixed
    {
        if (\is_string($field['$ref'] ?? null)) {
            $field = self::map(self::map($schema['$defs'] ?? null)[substr($field['$ref'], \strlen('#/$defs/'))] ?? null);
        }
        if (\is_array($field['anyOf'] ?? null)) {
            return self::sample(self::map($field['anyOf'][0] ?? null), $schema, $name, $which);
        }
        if (\is_array($field['enum'] ?? null)) {
            $values = array_values(array_filter($field['enum'], static fn(mixed $value): bool => $value !== null && $value !== ''));

            return $values[$which] ?? $values[0] ?? null;
        }
        $type = \is_array($field['type'] ?? null) ? $field['type'][0] : $field['type'] ?? 'string';

        return match ($type) {
            'integer', 'number' => match ($name) {
                'line' => 0,
                'quantity' => 1 + $which,
                default => 7 + $which,
            },
            'boolean' => $which === 0,
            'array' => [self::sample(self::map($field['items'] ?? null), $schema, $name, $which)],
            'object' => self::map($field['properties'] ?? null) === [] ? ['some_key' => "words {$which} of {$name}"] : self::samples(self::map($field['properties'] ?? null), $schema, $which),
            default => match ($name) {
                'amount', 'price', 'unit_price' => (string) (3 + $which),
                default => "words {$which} of {$name}",
            },
        };
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private static function samples(array $fields, array $schema, int $which): array
    {
        $values = [];
        foreach ($fields as $name => $field) {
            $values[$name] = self::sample(self::map($field), $schema, $name, $which);
        }

        return $values;
    }

    /**
     * @return array<string, mixed>
     */
    private static function map(mixed $value): array
    {
        return \is_array($value) ? array_filter($value, \is_string(...), ARRAY_FILTER_USE_KEY) : [];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private static function said(string $name, array $arguments): string
    {
        $tool = self::tools()->find($name, self::caller());
        self::assertInstanceOf(ToolDefinition::class, $tool, $name);

        return (string) self::tools()->describe($tool, $arguments, self::caller());
    }

    private static function tools(): AssistantTools
    {
        $tools = self::kernel()->container()->get(AssistantTools::class);
        self::assertInstanceOf(AssistantTools::class, $tools);

        return $tools;
    }

    private static function caller(): Caller
    {
        return new Caller(get_current_user_id(), null, false, new AssistantChoices());
    }

    private function clean(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        foreach (self::TABLES as $table) {
            $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_{$table}");
        }
    }
}
