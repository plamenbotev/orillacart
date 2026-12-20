<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;

/**
 * The shop's settings as a file and back: what the screens save, without this site's secrets, taken in
 * section by section, and a section the shop cannot use left as it was.
 */
final class SettingsArchiveTest extends RestTestCase
{
    private const array OPTIONS = ['orillacart_reviews', 'orillacart_storefront', 'orillacart_settings', 'orillacart_search_engine'];

    /** @var array<string, mixed> */
    private array $stored = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::OPTIONS as $option) {
            $this->stored[$option] = get_option($option);
        }
        $this->actAs('administrator');
    }

    protected function tearDown(): void
    {
        foreach ($this->stored as $option => $value) {
            $value === false ? delete_option($option) : update_option($option, $value);
        }
        parent::tearDown();
    }

    public function testTheSettingsGoToAFileAndComeBack(): void
    {
        self::assertSame(200, $this->request('PUT', '/review-settings', ['policy' => 'buyers'], nonce: true)->get_status());
        update_option('orillacart_search_engine', ['engine' => 'database', 'host' => 'https://search.example.com', 'index' => 'shop', 'username' => 'shop', 'password' => 'sealed-secret']);
        $file = $this->data($this->request('GET', '/settings-archive'));
        self::assertSame('orillacart-settings', $file['format']);
        self::assertIsArray($file['settings']);
        self::assertSame(['policy' => 'buyers'], $file['settings']['reviews']);
        self::assertIsArray($file['settings']['search']);
        self::assertArrayNotHasKey('password', $file['settings']['search'], 'secrets stay with the site');
        self::assertArrayNotHasKey('shop_pages', $file['settings'], 'pages are this site\'s');

        self::assertSame(200, $this->request('PUT', '/review-settings', ['policy' => 'off'], nonce: true)->get_status());
        $result = $this->data($this->request('PUT', '/settings-archive', self::body($file), nonce: true));

        self::assertIsArray($result['imported']);
        self::assertContains('reviews', $result['imported']);
        self::assertSame([], $result['refused']);
        self::assertSame(['policy' => 'buyers'], get_option('orillacart_reviews'));
        $search = get_option('orillacart_search_engine');
        self::assertIsArray($search);
        self::assertArrayHasKey('password', $search, 'this site\'s secret is kept');
    }

    /**
     * @param array<mixed> $file
     *
     * @return array<string, mixed>
     */
    private static function body(array $file): array
    {
        return array_filter($file, \is_string(...), ARRAY_FILTER_USE_KEY);
    }

    public function testASavedPasswordIsLeftBehindWhenTheFileChangesTheAddressAndOnlyAnAdministratorPointsSearchElsewhere(): void
    {
        update_option('orillacart_search_engine', ['engine' => 'opensearch', 'host' => 'https://search.example.com', 'index' => 'shop', 'username' => 'shop', 'password' => 'sealed-secret']);
        $file = $this->data($this->request('GET', '/settings-archive'));
        self::assertIsArray($file['settings']);
        self::assertIsArray($file['settings']['search']);
        $file['settings']['search']['host'] = 'https://elsewhere.example.net';

        $this->actAs('orillacart_shop_manager');
        $refused = $this->data($this->request('PUT', '/settings-archive', self::body($file), nonce: true));
        self::assertIsArray($refused['refused']);
        self::assertSame('Only the site\'s administrator points the shop at an OpenSearch server.', $refused['refused']['search'] ?? null);
        $search = get_option('orillacart_search_engine');
        self::assertIsArray($search);
        self::assertSame('https://search.example.com', $search['host'] ?? null);

        $this->actAs('administrator');
        $result = $this->data($this->request('PUT', '/settings-archive', self::body($file), nonce: true));
        self::assertIsArray($result['refused']);
        self::assertSame('The file names another OpenSearch server, user or index than this shop uses. Set them on the Search screen, which tests the server.', $result['refused']['search'] ?? null);
        $search = get_option('orillacart_search_engine');
        self::assertIsArray($search);
        self::assertSame(['https://search.example.com', 'sealed-secret'], [$search['host'] ?? null, $search['password'] ?? ''], 'the server is the Search screen\'s to change');

        // The index is part of where the shop writes: another shop's on the same server, or a path of the
        // server's own, with the saved password.
        foreach (['orillacart-site-2', 'shop/_delete_by_query?q=*&x='] as $index) {
            $file['settings']['search'] = ['engine' => 'opensearch', 'host' => 'https://search.example.com', 'username' => 'shop', 'index' => $index, 'ready' => true];
            foreach (['orillacart_shop_manager', 'administrator'] as $role) {
                $this->actAs($role);
                $result = $this->data($this->request('PUT', '/settings-archive', self::body($file), nonce: true));
                self::assertIsArray($result['refused']);
                self::assertArrayHasKey('search', $result['refused'], "{$role}: {$index}");
            }
        }
        $search = get_option('orillacart_search_engine');
        self::assertIsArray($search);
        self::assertSame('shop', $search['index'] ?? null);

        // Left out of the file, the index, the user and the server are still the saved ones, not the defaults; and
        // whether the index is built is not the file's to say.
        update_option('orillacart_search_engine', ['ready' => false] + $search);
        $file['settings']['search'] = ['engine' => 'opensearch', 'ready' => true];
        $this->actAs('orillacart_shop_manager');
        $result = $this->data($this->request('PUT', '/settings-archive', self::body($file), nonce: true));
        self::assertIsArray($result['imported']);
        self::assertContains('search', $result['imported']);
        $now = get_option('orillacart_search_engine');
        self::assertIsArray($now);
        self::assertSame(['shop', 'shop', 'https://search.example.com', true, false], [$now['index'] ?? null, $now['username'] ?? null, $now['host'] ?? null, ($now['password'] ?? '') !== '', $now['ready'] ?? null]);

        // Back to the database is anyone's, as on the screen.
        $file['settings']['search'] = ['engine' => 'database', 'host' => 'https://search.example.com', 'username' => 'shop', 'index' => 'shop', 'ready' => false];
        $this->actAs('orillacart_shop_manager');
        $result = $this->data($this->request('PUT', '/settings-archive', self::body($file), nonce: true));
        self::assertIsArray($result['imported']);
        self::assertContains('search', $result['imported']);
        $now = get_option('orillacart_search_engine');
        self::assertIsArray($now);
        self::assertNotSame('', $now['password'] ?? '', 'the connection is kept for switching back');
    }

    public function testASectionTheShopCannotUseIsLeftAsItWas(): void
    {
        update_option('orillacart_settings', ['currency' => 'EUR', 'weight_unit' => 'kg', 'dimension_unit' => 'cm']);
        $before = get_option('orillacart_settings');
        $file = $this->data($this->request('GET', '/settings-archive'));
        self::assertIsArray($file['settings']);
        self::assertIsArray($file['settings']['shop']);
        $file['settings']['shop']['currency'] = 'NOT A CURRENCY';
        $file['settings']['nonsense'] = ['a' => 1];
        // Reading the bad settings back, the shop logs that it falls back to its defaults.
        $this->expectOutputRegex('/not a currency code/');

        $result = $this->data($this->request('PUT', '/settings-archive', self::body($file), nonce: true));

        self::assertIsArray($result['refused']);
        self::assertArrayHasKey('shop', $result['refused']);
        self::assertIsString($result['refused']['shop']);
        self::assertStringContainsString('currency', $result['refused']['shop']);
        self::assertArrayHasKey('nonsense', $result['refused']);
        self::assertSame($before, get_option('orillacart_settings'));
        self::assertSame(['file' => 'This is not a file of the shop\'s settings.'], $this->data($this->request('PUT', '/settings-archive', ['a' => 1], nonce: true))['refused']);
    }

    public function testImportingAnotherWeightUnitConvertsTheProductsAsTheSettingsScreenDoes(): void
    {
        update_option('orillacart_settings', ['currency' => 'EUR', 'weight_unit' => 'kg', 'dimension_unit' => 'cm']);
        $this->actAs('administrator');
        $post = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Anvil', 'post_status' => 'publish']);
        self::assertIsInt($post);
        try {
            self::assertSame(200, $this->request('PUT', "/products/{$post}", ['price' => '10', 'weight' => '1.5'], nonce: true)->get_status());
            $file = $this->data($this->request('GET', '/settings-archive'));
            self::assertIsArray($file['settings']);
            self::assertIsArray($file['settings']['shop']);
            $file['settings']['shop']['weight_unit'] = 'g';

            $result = $this->data($this->request('PUT', '/settings-archive', self::body($file), nonce: true));

            self::assertIsArray($result['imported']);
            self::assertContains('shop', $result['imported']);
            self::assertSame('1500', $this->data($this->request('GET', "/products/{$post}"))['weight'], '1.5 kg is 1500 g, not 1.5 g');
        } finally {
            wp_delete_post($post, true);
        }
    }

    /**
     * PLAN 1139: each section was written and kept as it came, so a failure halfway kept the sections before it.
     * The file is checked and written in one transaction: a failure keeps none of it.
     */
    public function testAnImportThatFailsHalfwayKeepsNothing(): void
    {
        self::assertSame(200, $this->request('PUT', '/review-settings', ['policy' => 'off'], nonce: true)->get_status());
        $file = $this->data($this->request('GET', '/settings-archive'));
        self::assertIsArray($file['settings']);
        $file['settings']['reviews'] = ['policy' => 'buyers'];
        $file['settings']['storefront'] = \is_array($file['settings']['storefront'] ?? null) ? $file['settings']['storefront'] : [];
        $fails = static function (mixed $value): mixed {
            if (\is_array($value)) {
                throw new \RuntimeException('the database went away');
            }

            return $value;
        };
        add_filter('pre_update_option_orillacart_storefront', $fails);
        // The shop logs the failure it answers with.
        $this->expectOutputRegex('/the database went away/');
        try {
            self::assertSame(500, $this->request('PUT', '/settings-archive', self::body($file), nonce: true)->get_status());
        } finally {
            remove_filter('pre_update_option_orillacart_storefront', $fails);
        }

        self::assertSame(['policy' => 'off'], get_option('orillacart_reviews'), 'the section before the failure is not kept');
    }
}
