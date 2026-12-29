<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Cart\Http\CartCookie;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Tax\TaxedOrder;
use OrillaCart\Extension\Tax\TaxProvider;
use OrillaCart\Extension\Tax\TaxRefund;
use OrillaCart\Extension\Tax\TaxRequest;
use OrillaCart\Extension\Tax\TaxResult;
use OrillaCart\Platform\WordPress\Extensions\RegisteredParts;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Platform\WordPress\Plugin;
use OrillaCart\Settings\Infrastructure\WordPress\OptionSettingsRepository;
use OrillaCart\Tax\Infrastructure\WordPress\OptionTaxSettingsRepository;

/**
 * The shop takes no order without its tax service, and the service is down: the cart and the checkout still show,
 * and the checkout says why it takes no order now. The pages once broke with an error nothing caught.
 */
final class TaxServiceDownTest extends RestTestCase
{
    private int $lamp;
    private mixed $shop = false;
    private mixed $settings = false;
    /** @var array<string, TaxProvider> */
    private array $providers = [];

    protected function setUp(): void
    {
        parent::setUp();
        unset($_COOKIE[CartCookie::NAME]);
        $this->actAs('administrator');
        $id = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Brass lamp', 'post_status' => 'publish']);
        self::assertIsInt($id);
        $this->lamp = $id;
        self::assertSame(200, $this->request('PUT', "/products/{$id}", ['price' => '30', 'stock_mode' => 'always_available'], nonce: true)->get_status());
        wp_set_current_user(0);
        $added = $this->request('POST', '/cart/items', ['product_id' => $this->lamp, 'quantity' => 1], nonce: true);
        self::assertSame(201, $added->get_status(), (string) wp_json_encode($added->get_data()));
        $header = $added->get_headers()['Set-Cookie'] ?? '';
        self::assertIsString($header);
        $_COOKIE[CartCookie::NAME] = substr($header, \strlen(CartCookie::NAME) + 1, 64);
        $this->shop = get_option(OptionSettingsRepository::OPTION);
        update_option(OptionSettingsRepository::OPTION, ['shop_country' => 'US', 'shop_state' => 'NY'] + (\is_array($this->shop) ? $this->shop : ['currency' => 'USD', 'fewer_decimals' => null, 'weight_unit' => 'lb', 'dimension_unit' => 'in']));
        $this->settings = get_option(OptionTaxSettingsRepository::OPTION);
        update_option(OptionTaxSettingsRepository::OPTION, ['basis' => 'shipping_address', 'provider' => 'down', 'when_provider_fails' => 'refuse'] + (\is_array($this->settings) ? $this->settings : []));
        $this->providers = $this->offer(['down' => new class implements TaxProvider {
            public function id(): string
            {
                return 'down';
            }

            public function label(): string
            {
                return 'A tax service that is down';
            }

            public function quote(TaxRequest $request): TaxResult
            {
                throw new ProviderUnavailable('Down', 'No answer.');
            }

            public function commit(TaxedOrder $order): string
            {
                throw new ProviderUnavailable('Down', 'No answer.');
            }

            public function refund(TaxedOrder $order, TaxRefund $refund): void {}

            public function void(TaxedOrder $order): void {}
        }]);
    }

    protected function tearDown(): void
    {
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $this->offer($this->providers);
        $this->shop === false ? delete_option(OptionSettingsRepository::OPTION) : update_option(OptionSettingsRepository::OPTION, $this->shop);
        $this->settings === false ? delete_option(OptionTaxSettingsRepository::OPTION) : update_option(OptionTaxSettingsRepository::OPTION, $this->settings);
        unset($_COOKIE[CartCookie::NAME]);
        wp_delete_post($this->lamp, true);
        foreach (['jobs', 'cart_lines', 'carts'] as $table) {
            $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_{$table}");
        }
        parent::tearDown();
    }

    public function testTheCartStillShows(): void
    {
        [$cart] = self::withLog(static fn(): string => do_blocks('<!-- wp:orillacart/cart /-->'));

        self::assertStringContainsString('Brass lamp', $cart);
    }

    public function testTheCheckoutSaysWhyItTakesNoOrder(): void
    {
        [$checkout, $log] = self::withLog(static fn(): string => do_blocks('<!-- wp:orillacart/checkout /-->'));

        self::assertStringContainsString('The tax could not be worked out just now.', $checkout);
        self::assertStringContainsString('The tax service down failed', $log);
    }

    /**
     * @param array<string, TaxProvider> $providers
     *
     * @return array<string, TaxProvider> those offered before
     */
    private function offer(array $providers): array
    {
        $extensions = Plugin::booted()?->container()->get(WordPressExtensions::class);
        self::assertInstanceOf(WordPressExtensions::class, $extensions);
        $extensions->taxProviders(); // Gathered before one is put among them.
        $parts = new \ReflectionProperty(WordPressExtensions::class, 'parts')->getValue($extensions);
        self::assertInstanceOf(RegisteredParts::class, $parts);
        $before = $parts->taxProviders;
        $parts->taxProviders = $providers;

        return $before;
    }
}
