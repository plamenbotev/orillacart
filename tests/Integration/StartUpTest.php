<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Extension\Registry;
use OrillaCart\Packages\Application\Dto\ListedExtension;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Packages\Application\ScriptedRegistrant;
use OrillaCart\Packages\Domain\PackageState;
use OrillaCart\Packages\Infrastructure\Doctrine\DoctrinePackageRepository;
use OrillaCart\Packages\Infrastructure\WordPress\OptionRunningExtensions;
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
        }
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
        $packages = self::kernel()->container()->get(PackageService::class);
        \assert($packages instanceof PackageService);
        $this->packages = $packages;
        $this->running = new OptionRunningExtensions();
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
        $packages = $container->get(PackageService::class);
        self::assertInstanceOf(PackageService::class, $packages);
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
            update_option(OptionRunningExtensions::OPTION, ['mark' => $mark, 'extensions' => [$wrong + $entry]]);
            self::assertNull($this->listed(), (string) wp_json_encode($wrong));
        }
        update_option(OptionRunningExtensions::OPTION, ['mark' => $mark, 'extensions' => [$entry]]);
        self::assertNotNull($this->listed());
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
        return new OptionRunningExtensions()->listed();
    }

    private function enable(): void
    {
        self::assertSame(201, $this->request('POST', '/addons/extensions', ['id' => 'start_up', 'name' => 'Start up', 'files' => ['main.ocs' => self::SCRIPT]], nonce: true)->get_status());
        $enabled = $this->request('POST', '/addons/extensions/start_up/enable', ['grant' => []], nonce: true);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
    }

    /** A start of the shop: a container of its own, and the extensions registered as on every request. */
    private function start(int $fees): ContainerInterface
    {
        $container = self::kernel()->container();
        $registrant = $container->get(ScriptedRegistrant::class);
        self::assertInstanceOf(ScriptedRegistrant::class, $registrant);
        $registry = $this->createMock(Registry::class);
        $registry->expects(self::exactly($fees))->method('orderFee');
        $registrant->register($registry);

        return $container;
    }

    private function databaseStarted(ContainerInterface $container): bool
    {
        $packages = $container->get(PackageService::class);
        self::assertInstanceOf(PackageService::class, $packages);
        $repository = new \ReflectionProperty(PackageService::class, 'packages')->getValue($packages);
        self::assertInstanceOf(DoctrinePackageRepository::class, $repository);
        $entityManager = new \ReflectionProperty(DoctrinePackageRepository::class, 'entityManager')->getValue($repository);
        // The container's stand-in for the database layer, one of PHP's lazy objects, says whether anything has
        // started it. One the container made at once, not lazily, counts as started.
        self::assertIsObject($entityManager);

        return !new \ReflectionClass($entityManager)->isUninitializedLazyObject($entityManager);
    }
}
