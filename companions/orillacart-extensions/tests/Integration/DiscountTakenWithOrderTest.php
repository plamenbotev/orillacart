<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Integration;

use OrillaCart\Cart\Http\CartCookie;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Tests\Integration\AtOnce;
use OrillaCart\Tests\Integration\RestTestCase;
use OrillaCartExtensions\Packages\Application\ExtensionRecords;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Tests\Fixtures\OnTheSite;

/** PLAN 1327: what an extension's discount uses up is taken with the order, so two orders at once cannot both have it. */
final class DiscountTakenWithOrderTest extends RestTestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "gifts" {
          name: "Gifts"
          needs: { customers: read, prices: change }
        }
        on person_erased nothing
        fields on product { gifts: number { label: "Gifts left" } }
        order_adjuster "gifts" {
          fn adjust(query) {
            let id = query.lines[0].product_id
            return (fields.get("product", id, "gifts") ?? 0) > 0 ? [price.adjustment("Gift", "-1.00", null, str(id))] : []
          }
          fn take(order) {
            for change in order.adjustments {
              if fields.increment("product", num(change.reason), "gifts", -1) < 0 { return "The last gift is gone." }
            }
            return null
          }
        }
        OCS;

    private PackageService $packages;
    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        $this->packages = OnTheSite::get(PackageService::class, self::kernel()->container());
        foreach ($this->packages->all() as $existing) {
            $this->packages->uninstall($existing->id);
        }
        $post = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Voucher', 'post_status' => 'publish']);
        self::assertIsInt($post);
        $this->product = $post;
        self::assertSame(200, $this->request('PUT', "/products/{$post}", ['price' => '8', 'type' => 'virtual'], nonce: true)->get_status());
        self::assertSame(200, $this->request('PUT', '/payment-methods/bank_transfer', ['name' => 'Bank transfer', 'active' => true], nonce: true)->get_status());
        $this->request('POST', '/addons/extensions', ['id' => 'gifts', 'name' => 'Gifts', 'files' => ['main.ocs' => self::SCRIPT]], nonce: true);
        $enabled = $this->enableExtension('gifts', ['customers:read', 'prices:change']);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
        wp_set_current_user(0);
    }

    protected function tearDown(): void
    {
        unset($_COOKIE[CartCookie::NAME]);
        $this->packages->uninstall('gifts');
        wp_delete_post($this->product, true);
        parent::tearDown();
    }

    public function testTheLastGiftGoesWithOneOfTwoOrdersPlacedAtOnce(): void
    {
        self::assertSame(1, $this->give(1));
        $orders = array_map(fn(string $who): array => AtOnce::request('POST', '/checkout', [
            'email' => "{$who}@example.com",
            'billing' => ['first_name' => 'Ada', 'last_name' => 'Lovelace', 'street' => '1 Vitosha Blvd', 'city' => 'Sofia', 'postcode' => '1000', 'country' => 'BG', 'phone' => '+359 2 000 0000'],
            'payment' => 'bank_transfer',
        ], cart: $this->cart()), ['ada', 'grace']);

        $answers = AtOnce::together(...$orders);

        $told = (string) wp_json_encode($answers);
        $statuses = array_column($answers, 'status');
        sort($statuses);
        self::assertSame(201, $statuses[0], $told);
        // The other was refused, or came to its prices once the gift was gone and paid in full: never both with it.
        self::assertStringNotContainsString('orillacart_plugin_no_answer', $told);
        self::assertSame(0, $this->give(0), $told);
        self::assertSame(1, substr_count($told, '"total":"7"'), $told);
        if ($statuses[1] !== 201) {
            // By the script; or by the database, which ends one of two that wait for each other, and the shop then asks for another try.
            self::assertSame(1, substr_count($told, 'The last gift is gone.') + substr_count($told, 'orillacart_busy'), $told);
        }
    }

    private function give(int $by): int
    {
        $left = OnTheSite::get(ExtensionRecords::class, self::kernel()->container())->incrementField('gifts', ShopRecord::Product, $this->product, 'gifts', $by);
        self::assertIsInt($left);

        return $left;
    }

    private function cart(): string
    {
        unset($_COOKIE[CartCookie::NAME]);
        $added = $this->request('POST', '/cart/items', ['product_id' => $this->product, 'quantity' => 1], nonce: true);
        self::assertSame(201, $added->get_status(), (string) wp_json_encode($added->get_data()));
        $header = $added->get_headers()['Set-Cookie'] ?? '';
        self::assertIsString($header);
        self::assertSame(1, preg_match('/^' . CartCookie::NAME . '=([a-f0-9]{64});/', $header, $found));

        return $found[1];
    }
}
