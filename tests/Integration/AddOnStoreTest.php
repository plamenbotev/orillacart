<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Customers\Application\Erasures;
use OrillaCart\Customers\Application\PersonalData;
use OrillaCart\Extension\Data\ChangedMeanwhile;
use OrillaCart\Extension\Data\Field;
use OrillaCart\Extension\Data\Kind;
use OrillaCart\Extension\Data\ObjectQuery;
use OrillaCart\Extension\Data\ObjectType;
use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Data\Store;
use OrillaCart\Extension\Data\StoreDeclaration;
use OrillaCart\Extension\Registry;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\KernelSite;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\Extensions\AddOnStores;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Platform\WordPress\Rest\RestRouteRegistrar;
use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Settings\Domain\SettingsRepository;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\Persistence\LoadedEntities;
use OrillaCart\Storefront\Infrastructure\WordPress\Hooks\PrivacyTools;
use OrillaCart\Tests\Fixtures\Extension\TestAddOn;
use OrillaCart\Tests\Fixtures\Extension\TestShipMethod;
use OrillaCart\Tests\Fixtures\Records\Appointment;
use OrillaCart\Tests\Fixtures\Records\BookingsStore;
use Psr\Container\ContainerInterface;

/** What a PHP plugin keeps in the shop's store, through the shop's own wiring (design 84, PLAN 1308). */
final class AddOnStoreTest extends RestTestCase
{
    private const string PLUGIN = 'acme-bookings/acme-bookings.php';
    private const string EMAIL = 'bookings-1308@example.com';

    /** @var array<mixed> */
    private array $hooks = [];
    private ?Registry $testAddOns = null;
    private mixed $server = null;
    private ?Store $store = null;
    /** @var list<int> */
    private array $posts = [];

    protected function setUp(): void
    {
        parent::setUp();
        global $wp_filter, $wp_rest_server;
        self::assertIsArray($wp_filter);
        $this->hooks = array_map(static fn(mixed $hook): mixed => \is_object($hook) ? clone $hook : $hook, $wp_filter);
        $this->server = $wp_rest_server;
        $this->testAddOns = TestAddOn::$registry;
        add_filter('option_active_plugins', static fn(mixed $active): array => [...(\is_array($active) ? $active : []), self::PLUGIN]);
        delete_option(AddOnStores::OPTION);
        $this->actAs('administrator');
    }

    protected function tearDown(): void
    {
        global $wp_filter, $wp_rest_server;
        $wp_filter = $this->hooks;
        $wp_rest_server = $this->server;
        TestAddOn::$registry = $this->testAddOns;
        $this->actAs('administrator');
        $this->request('DELETE', '/test-data', nonce: true);
        foreach ($this->posts as $post) {
            wp_delete_post($post, true);
        }
        $container = self::kernel()->container();
        self::saved($container, function () use ($container): void {
            foreach ([RecordOwner::plugin(BookingsStore::NAME), RecordOwner::plugin('extensions', BookingsStore::NAME)] as $owner) {
                self::records($container)->forgetOwner($owner);
            }
        });
        delete_option(AddOnStores::OPTION);
        parent::tearDown();
    }

    public function testItsFieldsAreOnTheScreensInTheAnswersAndAmongTheFilters(): void
    {
        $order = $this->order();
        $product = $this->posts[0];
        $container = $this->serveWithTheAddOn();
        $store = $this->store();
        $store->setFields(ShopRecord::Order, $order, ['bookedAt' => new \DateTimeImmutable('2030-05-01 10:00 UTC'), 'reference' => 'only the add-on\'s']);

        $sections = $this->data($this->request('GET', '/record-fields/orders'))['sections'] ?? null;
        $ours = array_find((array) json_decode((string) wp_json_encode($sections), true), static fn(mixed $section): bool => \is_array($section) && ($section['extension'] ?? null) === BookingsStore::NAME);
        self::assertIsArray($ours, (string) wp_json_encode($sections));
        self::assertSame('Bookings', $ours['name'] ?? null);
        self::assertSame(['gate', 'bookedAt', 'reminded'], array_column((array) ($ours['fields'] ?? []), 'name'));

        $path = "/orders/{$order}/extensions/" . BookingsStore::NAME;
        $saved = $this->answer($container, 'PUT', $path, ['fields' => ['gate' => 'B2']]);
        self::assertSame(200, $saved->get_status(), (string) wp_json_encode($saved->get_data()));
        self::assertSame('B2', $store->fields(ShopRecord::Order, $order)['gate']);
        $shown = $this->ofTheAddOn($this->answer($container, 'GET', "/orders/{$order}"));
        self::assertSame('B2', $shown['gate'] ?? null);
        self::assertEquals(new \DateTimeImmutable('2030-05-01 10:00 UTC'), new \DateTimeImmutable(\is_string($shown['bookedAt'] ?? null) ? $shown['bookedAt'] : ''));
        self::assertArrayNotHasKey('reference', $shown);
        foreach ([['reminded' => true], ['reference' => 'x'], ['gate' => 5]] as $values) {
            self::assertSame(422, $this->answer($container, 'PUT', $path, ['fields' => $values])->get_status());
        }

        self::assertSame(200, $this->answer($container, 'PUT', "/products/{$product}/extensions/" . BookingsStore::NAME, ['fields' => ['room' => 'Blue']])->get_status());
        self::assertSame(['room' => 'Blue'], $this->ofTheAddOn($this->answer($container, 'GET', "/products/{$product}")));
        self::assertContains('Room', $this->data($this->answer($container, 'GET', '/search-filters/attributes')));

        wp_set_current_user(0);
        self::assertSame(401, $this->answer($container, 'GET', '/record-fields/orders')->get_status());
        self::assertSame(401, $this->answer($container, 'PUT', $path, ['fields' => ['gate' => 'C3']])->get_status());
        self::assertSame('B2', $store->fields(ShopRecord::Order, $order)['gate']);
    }

    public function testAnObjectOfItsClassIsKeptChangedAndRefusedFromAnOldCopy(): void
    {
        $order = $this->order();
        self::assertTrue($this->isIn($this->registered()));
        $appointments = $this->store()->objectsOf(Appointment::class);
        $kept = $appointments->create(new Appointment(new \DateTimeImmutable('2030-05-01 12:00', new \DateTimeZone('Europe/Sofia')), $order, 2, extras: ['Чай']));

        // Another request, with its own copy.
        self::assertTrue($this->isIn($this->registered()));
        $theirs = $this->store()->objectsOf(Appointment::class);
        $read = $theirs->find($kept->id);
        self::assertEquals($kept, $read);
        self::assertSame('2030-05-01T09:00:00+00:00', $read?->data->startsAt->format(\DATE_ATOM));
        $theirs->update($read, ['state' => 'moved']);

        try {
            $appointments->update($kept, ['state' => 'done']);
            self::fail('it was changed meanwhile');
        } catch (ChangedMeanwhile) {
            self::assertSame('moved', $theirs->find($kept->id)?->data->state);
        }
        self::assertSame(3, $theirs->increment($kept->id, 'seats')?->data->seats);
        $found = $theirs->query(new ObjectQuery(['order' => $order, 'startsAt <' => new \DateTimeImmutable('2030-05-02'), 'state in' => ['moved']], '-startsAt'));
        self::assertSame([$kept->id], array_map(static fn($one): int => $one->id, $found->objects));

        $this->actAs('administrator');
        // This request is the site's own again, which read its add-ons long ago.
        remove_all_actions(WordPressExtensions::ACTION);
        self::assertSame(200, $this->request('PUT', "/orders/{$order}/status", ['status' => 'cancelled'], nonce: true)->get_status());
        self::assertLessThan(300, $this->request('DELETE', "/orders/{$order}", nonce: true)->get_status());
        self::assertTrue($this->isIn($this->registered()));
        self::assertNull($this->store()->objectsOf(Appointment::class)->find($kept->id), 'it belonged to the order');
    }

    public function testWhatItKeepsOfAPersonIsExportedAndErasedByItself(): void
    {
        $order = $this->order();
        $container = $this->registered();
        self::assertTrue($this->isIn($container));
        $store = $this->store();
        $store->setFields(ShopRecord::Order, $order, ['gate' => 'Gate-1308']);
        $theirs = $store->objectsOf(Appointment::class)->create(new Appointment(new \DateTimeImmutable('2030-05-01'), $order));
        $others = $store->objects('counter')->create(['key' => self::EMAIL]);
        $data = $container->get(PersonalData::class);
        self::assertInstanceOf(PersonalData::class, $data);
        $erasures = $container->get(Erasures::class);
        self::assertInstanceOf(Erasures::class, $erasures);
        $tools = new PrivacyTools($data, $erasures, SiteWiring::get(Translations::class));

        $exported = $this->answerer($tools->exporters([]))(self::EMAIL, 1);
        self::assertIsArray($exported);
        self::assertIsArray($exported['data'] ?? null);
        self::assertCount(2, array_filter(array_column($exported['data'], 'group_label'), static fn(mixed $label): bool => $label === 'Bookings'), (string) wp_json_encode($exported));
        self::assertStringContainsString('Gate-1308', (string) wp_json_encode($exported));

        $this->answerer($tools->erasers([]))(self::EMAIL, 1);

        self::assertTrue($this->isIn($this->registered()));
        $store = $this->store();
        self::assertNull($store->objectsOf(Appointment::class)->find($theirs->id));
        self::assertNotNull($store->objects('counter')->find($others->id), 'an address in a text is the add-on\'s to forget');
        self::assertNull($store->fields(ShopRecord::Order, $order)['gate']);
    }

    public function testAScriptOfItsNameAndASecondPluginNeverReachItsData(): void
    {
        $this->expectErrorLog();
        $container = $this->registered();
        self::assertTrue($this->isIn($container));
        $kept = $this->store()->objects('counter')->create(['key' => 'ours']);
        $script = RecordOwner::plugin('extensions', BookingsStore::NAME);
        self::assertNull(self::records($container)->find($script, 'counter', $kept->id));
        self::saved($container, static fn() => self::records($container)->forgetOwner($script));
        self::assertNotNull($this->store()->objects('counter')->find($kept->id));

        // Another plugin of the store's name, in the same request.
        add_filter('option_active_plugins', static fn(mixed $active): array => [...(\is_array($active) ? $active : []), 'other/other.php']);
        $second = false;
        $this->hook(BookingsStore::declaration(self::file()));
        add_action(WordPressExtensions::ACTION, static function (Registry $registry) use (&$second): void {
            $registry->store(BookingsStore::declaration(WP_PLUGIN_DIR . '/other/other.php'));
            $registry->keepsNoPersonalData();
            $second = true;
        }, 20);
        self::assertTrue($this->isIn(self::kernel()->container()), 'the first is in');
        self::assertFalse($second, 'the second of the name is not');
    }

    public function testAStoreIsOnlyForAPluginThatIsOn(): void
    {
        $this->expectErrorLog();

        self::assertFalse($this->isIn($this->registered(BookingsStore::declaration(WP_PLUGIN_DIR . '/not-on/not-on.php'))));
        self::assertArrayNotHasKey(BookingsStore::NAME, (array) get_option(AddOnStores::OPTION, []));
    }

    public function testAFieldIndexedLaterFindsWhatWasKeptBefore(): void
    {
        $declared = static fn(bool $indexed): StoreDeclaration => new StoreDeclaration(BookingsStore::NAME, self::file(), 'Bookings', objects: [new ObjectType('counter', [new Field('key', Kind::Text, indexed: $indexed)])]);
        self::assertTrue($this->isIn($this->registered($declared(false))));
        $kept = $this->store()->objects('counter')->create(['key' => 'before']);

        self::assertTrue($this->isIn($this->registered($declared(true))));

        self::assertSame([$kept->id], array_map(static fn($one): int => $one->id, $this->store()->objects('counter')->query(new ObjectQuery(['key' => 'before']))->objects));
    }

    public function testADeletedPluginsDataGoesOnlyWhenTheShopsDataIsToGo(): void
    {
        self::assertTrue($this->isIn($this->registered()));
        $kept = $this->store()->objects('counter')->create(['key' => 'kept']);
        self::assertTrue(AddOnStores::hasStoreOf(get_option(AddOnStores::OPTION), self::PLUGIN));

        self::stores()->pluginDeleted(self::PLUGIN);
        self::assertTrue($this->isThere($kept->id), 'kept for its return');

        $settings = SiteWiring::get(SettingsRepository::class);
        $before = $settings->load();
        try {
            $settings->save(new StoreSettings($before->currency, $before->fewerDecimals, $before->weightUnit, $before->dimensionUnit, removeDataOnUninstall: true));
            self::stores()->pluginDeleted('other/other.php');
            self::assertTrue($this->isThere($kept->id));
            self::stores()->pluginDeleted(self::PLUGIN);
            self::assertFalse($this->isThere($kept->id));
            self::assertFalse(AddOnStores::hasStoreOf(get_option(AddOnStores::OPTION), self::PLUGIN));
        } finally {
            $settings->save($before);
        }
    }

    private static function file(): string
    {
        return WP_PLUGIN_DIR . '/' . self::PLUGIN;
    }

    private static function stores(): AddOnStores
    {
        $stores = self::kernel()->container()->get(AddOnStores::class);
        self::assertInstanceOf(AddOnStores::class, $stores);

        return $stores;
    }

    private static function records(ContainerInterface $container): ObjectStore
    {
        $records = $container->get(ObjectStore::class);
        self::assertInstanceOf(ObjectStore::class, $records);

        return $records;
    }

    private function isThere(int $id): bool
    {
        return self::records(self::kernel()->container())->find(RecordOwner::plugin(BookingsStore::NAME), 'counter', $id) !== null;
    }

    private function store(): Store
    {
        self::assertNotNull($this->store);

        return $this->store;
    }

    /** The shop as the next request finds it, with the add-on on WordPress's real action. */
    private function registered(?StoreDeclaration $declaration = null): ContainerInterface
    {
        $this->store = null;
        $this->hook($declaration ?? BookingsStore::declaration(self::file()));

        return self::kernel()->container();
    }

    private function hook(StoreDeclaration $declaration): void
    {
        remove_all_actions(WordPressExtensions::ACTION);
        add_action(WordPressExtensions::ACTION, function (Registry $registry) use ($declaration): void {
            $registry->shippingMethod(new TestShipMethod());
            $this->store = $registry->store($declaration);
            $registry->keepsNoPersonalData();
        });
    }

    /** Whether the add-on is in: its shipping method stays only when its store was given. */
    private function isIn(ContainerInterface $container): bool
    {
        $extensions = $container->get(WordPressExtensions::class);
        self::assertInstanceOf(WordPressExtensions::class, $extensions);

        return \in_array(TestShipMethod::ID, array_map(static fn($method): string => $method->id(), $extensions->shippingMethods()), true);
    }

    /** WordPress's REST server with the routes of a shop that has the add-on; the site's own began without it. */
    private function serveWithTheAddOn(): ContainerInterface
    {
        $this->hook(BookingsStore::declaration(self::file()));
        $builder = Kernel::buildContainer(\dirname(__DIR__, 2));
        $builder->getDefinition(RestRouteRegistrar::class)->setPublic(true);
        $builder->compile();
        $builder->set(PluginContext::class, SiteContext::now());
        $builder->set(KernelSite::class, new KernelSite(get_current_blog_id()));
        self::assertTrue($this->isIn($builder));
        $routes = $builder->get(RestRouteRegistrar::class);
        self::assertInstanceOf(RestRouteRegistrar::class, $routes);
        remove_all_actions('rest_api_init');
        $routes->register();
        $GLOBALS['wp_rest_server'] = null;

        return $builder;
    }

    /**
     * A request to that server, which has loaded nothing before it.
     *
     * @param array<string, mixed> $body
     */
    private function answer(ContainerInterface $container, string $method, string $route, array $body = []): \WP_REST_Response
    {
        $loaded = $container->get(LoadedEntities::class);
        self::assertInstanceOf(LoadedEntities::class, $loaded);
        $loaded->forget();

        return $this->request($method, $route, $body, nonce: $method !== 'GET');
    }

    /** @return array<mixed> */
    private function ofTheAddOn(\WP_REST_Response $response): array
    {
        self::assertSame(200, $response->get_status(), (string) wp_json_encode($response->get_data()));
        $all = json_decode((string) wp_json_encode($this->data($response)['extensions'] ?? null), true);
        self::assertIsArray($all);
        $ours = $all[BookingsStore::NAME] ?? null;
        self::assertIsArray($ours);

        return $ours;
    }

    /** @param array<string, mixed> $tools */
    private function answerer(array $tools): callable
    {
        $tool = $tools['orillacart'] ?? null;
        self::assertIsArray($tool);
        self::assertIsCallable($tool['callback'] ?? null);

        return $tool['callback'];
    }

    /** A test order, unpaid, so whatever a failed test leaves goes with the test data. */
    private function order(): int
    {
        $product = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'A room', 'post_status' => 'publish']);
        self::assertIsInt($product);
        $this->posts[] = $product;
        self::assertSame(200, $this->request('PUT', "/products/{$product}", ['price' => '10', 'type' => 'virtual'], nonce: true)->get_status());
        $billing = ['first_name' => 'Ada', 'last_name' => 'Buyer', 'street' => '1 Main St', 'city' => 'Sofia', 'postcode' => '1000', 'country' => 'BG', 'phone' => '+359 2 000 0000'];
        $placed = $this->request('POST', '/orders', ['email' => self::EMAIL, 'billing' => $billing, 'items' => [['product_id' => $product, 'quantity' => 1]], 'paid' => false, 'test' => true], nonce: true);
        self::assertSame(201, $placed->get_status(), (string) wp_json_encode($placed->get_data()));
        $number = $this->data($placed)['number'];
        self::assertIsInt($number);

        return $number;
    }
}
