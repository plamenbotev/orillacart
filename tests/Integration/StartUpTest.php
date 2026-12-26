<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Extension\Registry;
use OrillaCart\Platform\Doctrine\DoctrineLoadedEntities;
use OrillaCart\Shared\Persistence\LoadedEntities;
use OrillaCartExtensions\Packages\Application\Dto\ListedExtension;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptedRegistrant;
use OrillaCartExtensions\Packages\Domain\PackageState;
use OrillaCartExtensions\Packages\Infrastructure\SiteKeys;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\OptionRunningExtensions;
use OrillaCartExtensions\Tests\Fixtures\OnTheSite;
use Psr\Container\ContainerInterface;

/**
 * Runs inside wp-env. PLAN 1026 and 1027: what a request does not use it does not start. The shop keeps a list of
 * its extensions beside the options; a start loads the compiled classes the list names and registers what they
 * declare without reading a row, and a list is believed only while no extension was saved since it was made.
 */
final class StartUpTest extends RestTestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "start_up" {
          name: "Start up"
          version: "1.0"
          needs: { prices: change }
        }
        on person_erased nothing
        order_fee "start_up_fee" {
          fn fee(order) { return null }
        }
        route GET "/ping" { who: public } fn(request) {
          return { pong: true }
        }
        OCS;

    private PackageService $packages;
    private OptionRunningExtensions $running;
    private int $administrator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->administrator = $this->actAs('administrator');
        $packages = OnTheSite::get(PackageService::class);
        $this->packages = $packages;
        $this->running = new OptionRunningExtensions(new SiteKeys());
        foreach ($this->packages->all() as $existing) {
            $this->packages->uninstall($existing->id);
        }
    }

    protected function tearDown(): void
    {
        $this->actAs('administrator');
        foreach ($this->packages->all() as $existing) {
            $this->packages->uninstall($existing->id);
        }
        delete_option(OptionRunningExtensions::OPTION);
        parent::tearDown();
    }

    public function testAShopWithoutExtensionsStartsNoDatabaseLayerForThem(): void
    {
        $this->start(0);
        self::assertSame([], $this->listed(), 'the first start read the rows and kept the list');

        self::assertFalse($this->databaseStarted($this->start(0)), 'the next read no row');
    }

    public function testAnEnabledExtensionRegistersFromTheListWithoutItsRow(): void
    {
        $this->enable();
        self::assertNull($this->listed(), 'no list made before the extension was saved is believed');

        $this->start(1);
        $listed = $this->listed();
        self::assertNotNull($listed);
        self::assertSame([['start_up', 'Start up', PackageState::Enabled]], array_map(static fn(ListedExtension $entry): array => [$entry->slug, $entry->name, $entry->state], $listed));

        $container = $this->start(1);
        self::assertFalse($this->databaseStarted($container), 'registered from the list and the compiled class alone');

        // Its row is read when something of it is used.
        $packages = OnTheSite::get(PackageService::class, $container);
        self::assertSame('start_up', $packages->loaded()[0]->package->slug());
        self::assertTrue($this->databaseStarted($container));
    }

    public function testASwitchedOffExtensionIsOffAtTheNextStart(): void
    {
        $this->enable();
        $this->start(1);
        self::assertNotNull($this->listed());

        $disabled = $this->request('POST', '/addons/extensions/start_up/disable', [], nonce: true);
        self::assertSame(200, $disabled->get_status(), (string) wp_json_encode($disabled->get_data()));

        self::assertNull($this->listed(), 'the list that says it runs is not believed');
        $this->start(0);
        $listed = $this->listed();
        self::assertNotNull($listed);
        self::assertSame([PackageState::Disabled], array_map(static fn(ListedExtension $entry): PackageState => $entry->state, $listed));
    }

    public function testAListMadeFromRowsReadBeforeAChangeIsNotBelieved(): void
    {
        // A request takes the mark and reads the rows; another saves an extension; the first keeps what it read.
        $mark = $this->running->mark();
        $read = [new ListedExtension('start_up', 'Start up', PackageState::Enabled, str_repeat('a', 64))];
        $this->running->changed();
        $this->running->keep($mark, $read);

        self::assertNull($this->listed());

        $this->running->keep($this->running->mark(), $read);
        self::assertEquals($read, $this->listed(), 'one kept under the current mark is');
    }

    public function testAListThatIsNotInTheShapeItWasWrittenInIsNoList(): void
    {
        $mark = $this->running->mark();
        $entry = ['slug' => 'start_up', 'name' => 'Start up', 'state' => 'enabled', 'checksum' => str_repeat('a', 64)];
        foreach ([['slug' => '../start_up'], ['slug' => 'Start\\Up'], ['checksum' => 'abc'], ['checksum' => str_repeat('g', 64)], ['state' => 'running'], ['name' => ['x']]] as $wrong) {
            update_option(OptionRunningExtensions::OPTION, self::signed($mark, [$wrong + $entry]));
            self::assertNull($this->listed(), (string) wp_json_encode($wrong));
        }
        update_option(OptionRunningExtensions::OPTION, self::signed($mark, [$entry]));
        self::assertNotNull($this->listed());
    }

    public function testAListWrittenPastTheShopIsNoList(): void
    {
        $mark = $this->running->mark();
        $this->running->keep($mark, [new ListedExtension('start_up', 'Start up', PackageState::Disabled, str_repeat('a', 64))]);
        self::assertNotNull($this->listed());
        $kept = get_option(OptionRunningExtensions::OPTION);
        self::assertIsArray($kept);

        $changed = ['extensions' => [['slug' => 'start_up', 'name' => 'Start up', 'state' => 'enabled', 'checksum' => str_repeat('b', 64)]]] + $kept;
        update_option(OptionRunningExtensions::OPTION, $changed);
        self::assertNull($this->listed(), 'changed after it was signed');
        unset($kept['signature']);
        update_option(OptionRunningExtensions::OPTION, $kept);
        self::assertNull($this->listed(), 'not signed');
    }

    public function testAnExtensionChangedPastTheShopDoesNotRunUntilItIsEnabledAgain(): void
    {
        $this->enable();
        $this->start(1);
        $ping = AtOnce::request('GET', '/addons/x/start_up/ping', nonce: false);
        self::assertSame([200], array_column(AtOnce::together($ping), 'status'));
        $wpdb = $GLOBALS['wpdb'] ?? null;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        self::assertSame(1, $wpdb->update($wpdb->prefix . 'orillacart_addon_extensions_packages', ['granted' => '["prices:change","customers:read"]'], ['slug' => 'start_up']));

        // The list still says it runs, and what it registered is there: nothing of it is run.
        self::assertNotSame([200], array_column(AtOnce::together($ping), 'status'));
        $container = $this->start(1);
        $package = OnTheSite::get(PackageService::class, $container)->loaded()[0]->package;
        self::assertSame(PackageState::Unapproved, $package->state());

        $this->running->changed();
        $this->start(0);
        self::assertSame([PackageState::Unapproved], array_map(static fn(ListedExtension $entry): PackageState => $entry->state, $this->listed() ?? []));
        $shown = $this->data($this->request('GET', '/addons/extensions/start_up'));
        self::assertSame('unapproved', $shown['state']);
        self::assertStringContainsString('"what":"start"', (string) wp_json_encode($shown['failures']), 'the owner is told');

        self::assertSame(200, $this->enableExtension('start_up', ['prices:change'])->get_status());
        $this->start(1);
        self::assertSame('enabled', $this->data($this->request('GET', '/addons/extensions/start_up'))['state']);
    }

    /**
     * @param list<array<string, mixed>> $extensions
     *
     * @return array<string, mixed>
     */
    private static function signed(string $mark, array $extensions): array
    {
        return ['mark' => $mark, 'extensions' => $extensions, 'signature' => new SiteKeys()->sign('list of extensions', $mark . "\n" . json_encode($extensions, \JSON_THROW_ON_ERROR))];
    }

    public function testAnExtensionWhoseCompiledClassTheStoreLacksIsCompiledFromItsRow(): void
    {
        $this->enable();
        // The list names a class no store has: as on a new server, or after the cache was emptied.
        $this->running->keep($this->running->mark(), [new ListedExtension('start_up', 'Start up', PackageState::Enabled, str_repeat('0', 64))]);

        $this->start(1);
    }

    public function testAnExtensionSwitchedOffWhileOthersReadIsNotListedAsRunning(): void
    {
        $this->enable();
        $this->start(1);
        $ping = AtOnce::request('GET', '/addons/x/start_up/ping', nonce: false);
        $disable = AtOnce::request('POST', '/addons/extensions/start_up/disable', user: $this->administrator);

        $answers = AtOnce::together($ping, $disable, $ping, $ping, $ping);

        self::assertSame(200, $answers[1]['status'], (string) wp_json_encode($answers));
        // The other processes wrote the options this one holds in memory.
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete(OptionRunningExtensions::OPTION, 'options');
        wp_cache_delete(OptionRunningExtensions::MARK, 'options');
        foreach ($this->listed() ?? [] as $entry) {
            self::assertNotSame(PackageState::Enabled, $entry->state, 'a list that is believed says it runs: ' . (string) wp_json_encode($answers));
        }
        $this->start(0);
    }

    /**
     * The list as a request would read it now.
     *
     * @return list<ListedExtension>|null
     *
     * @phpstan-impure
     */
    private function listed(): ?array
    {
        return new OptionRunningExtensions(new SiteKeys())->listed();
    }

    private function enable(): void
    {
        self::assertSame(201, $this->request('POST', '/addons/extensions', ['id' => 'start_up', 'name' => 'Start up', 'files' => ['main.ocs' => self::SCRIPT]], nonce: true)->get_status());
        $enabled = $this->enableExtension('start_up', ['prices:change']);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
    }

    /** A start of the shop: a container of its own, and the extensions registered as on every request. */
    private function start(int $fees): ContainerInterface
    {
        $container = self::kernel()->container();
        $registrant = OnTheSite::get(ScriptedRegistrant::class, $container);
        $registry = $this->createMock(Registry::class);
        $registry->expects(self::exactly($fees))->method('orderFee');
        $registrant->register($registry);

        return $container;
    }

    private function databaseStarted(ContainerInterface $container): bool
    {
        $loaded = $container->get(LoadedEntities::class);
        self::assertInstanceOf(DoctrineLoadedEntities::class, $loaded);
        $entityManager = new \ReflectionProperty(DoctrineLoadedEntities::class, 'entityManager')->getValue($loaded);
        // The container's stand-in for the database layer, one of PHP's lazy objects, says whether anything has
        // started it. One the container made at once, not lazily, counts as started.
        self::assertIsObject($entityManager);

        return !new \ReflectionClass($entityManager)->isUninitializedLazyObject($entityManager);
    }
}
