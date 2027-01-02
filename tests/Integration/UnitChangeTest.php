<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Application\ProductService;
use OrillaCart\Catalog\Infrastructure\Events\ConvertMeasures as ConvertProductMeasures;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Settings\Application\Dto\SettingsView;
use OrillaCart\Settings\Application\Dto\ShopLocation;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Settings\Domain\SettingsChanged;
use OrillaCart\Settings\Domain\SettingsRepository;
use OrillaCart\Settings\Infrastructure\WordPress\OptionSettingsRepository;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Tests\Fixtures\Http\FakeAuthorization;
use Symfony\Component\EventDispatcher\EventDispatcher;

/**
 * PLAN 1136: changing the weight unit saved the unit, then converted the products one save at a time, each its own
 * commit. A failure halfway (the carriers, a lost connection, the time limit) left the unit changed and part of the
 * catalog converted, and saving again found nothing to change. Now the unit and every conversion are one
 * transaction: a failure leaves both as they were.
 */
final class UnitChangeTest extends RestTestCase
{
    private mixed $stored;
    private int $lamp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stored = get_option(OptionSettingsRepository::OPTION);
        $this->actAs('administrator');
        $id = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Lamp', 'post_status' => 'publish']);
        self::assertIsInt($id);
        $this->lamp = $id;
        $saved = $this->request('PUT', "/products/{$id}", ['price' => '30', 'weight' => '1.2', 'length' => '10'], nonce: true);
        self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
    }

    protected function tearDown(): void
    {
        wp_delete_post($this->lamp, true);
        $this->stored === false ? delete_option(OptionSettingsRepository::OPTION) : update_option(OptionSettingsRepository::OPTION, $this->stored);
        parent::tearDown();
    }

    public function testAConversionThatFailsLeavesTheUnitAndEveryMeasureAsTheyWere(): void
    {
        $container = self::kernel()->container();
        $products = $container->get(ProductService::class);
        self::assertInstanceOf(ProductService::class, $products);
        // The shop's own listener converts the products, then a later step fails: the carriers, say.
        $events = new EventDispatcher();
        $events->addListener(SettingsChanged::class, new ConvertProductMeasures($products)(...));
        $events->addListener(SettingsChanged::class, static fn() => throw new \RuntimeException('carriers could not be converted'));
        $settings = $this->settings($events);
        $before = $settings->current();
        self::assertSame('kg', $before->weightUnit);

        try {
            $settings->locate(self::location($before, 'g'));
            self::fail('expected the failure');
        } catch (\RuntimeException) {
        }

        self::forgetLoaded();
        self::assertSame('kg', $settings->current()->weightUnit, 'the unit as it was');
        self::assertSame('1.2', $products->product($this->lamp)->weight, 'and the lamp not converted');
    }

    public function testTheUnitAndTheMeasuresChangeTogether(): void
    {
        $container = self::kernel()->container();
        $settings = $container->get(SettingsService::class);
        $products = $container->get(ProductService::class);
        self::assertInstanceOf(SettingsService::class, $settings);
        self::assertInstanceOf(ProductService::class, $products);
        $transactions = new \ReflectionProperty(SettingsService::class, 'transactions')->getValue($settings);
        self::assertInstanceOf(Transactions::class, $transactions);
        $loaded = $products->product($this->lamp)->updatedAt;

        // Rolled back at the end: the other products of the shared test site keep their measures.
        try {
            $transactions->run(function () use ($settings, $products, $loaded): never {
                $settings->locate(self::location($settings->current(), 'g', 'mm'));
                self::forgetLoaded();
                $lamp = $products->product($this->lamp);
                self::assertSame(['g', 'mm'], [$settings->current()->weightUnit, $settings->current()->dimensionUnit]);
                self::assertSame(['1200', '100'], [$lamp->weight, $lamp->length], 'in grams and millimetres, as measuredIn() makes them');
                self::assertNotSame($loaded, $lamp->updatedAt, 'saved meanwhile, for an editor open on it');

                throw new \DomainException('roll back');
            });
        } catch (\DomainException) {
        }
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete(OptionSettingsRepository::OPTION, 'options');
    }

    /** The shop's settings service, with these events in place of the shop's. */
    private function settings(EventDispatcher $events): SettingsService
    {
        $shop = self::kernel()->container()->get(SettingsService::class);
        self::assertInstanceOf(SettingsService::class, $shop);
        $own = static fn(string $property): mixed => new \ReflectionProperty(SettingsService::class, $property)->getValue($shop);
        $repository = $own('settings');
        $geography = $own('geography');
        $transactions = $own('transactions');
        self::assertInstanceOf(SettingsRepository::class, $repository);
        self::assertInstanceOf(GeographyService::class, $geography);
        self::assertInstanceOf(Transactions::class, $transactions);

        return new SettingsService($repository, $events, $geography, $transactions, new FakeAuthorization());
    }

    private static function location(SettingsView $now, string $weight, ?string $length = null): ShopLocation
    {
        return new ShopLocation($now->shopCountry ?? 'BG', $now->shopState, $now->shopPostcode, $now->currency, $now->currencySign, $now->currencyPosition, $weight, $length ?? $now->dimensionUnit);
    }
}
