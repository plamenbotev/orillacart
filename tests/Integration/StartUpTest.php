<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Extension\Registry;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Packages\Application\ScriptedRegistrant;
use OrillaCart\Packages\Infrastructure\WordPress\OptionRunningExtensions;
use Psr\Container\ContainerInterface;

/**
 * Runs inside wp-env. PLAN 1026: what a request does not use it does not start. A shop without enabled extensions
 * reads none of them when it starts, and one that is enabled is known at once.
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
        OCS;

    private ContainerInterface $container;
    private PackageService $packages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actAs('administrator');
        $this->container = self::kernel()->container();
        $packages = $this->container->get(PackageService::class);
        \assert($packages instanceof PackageService);
        $this->packages = $packages;
        foreach ($this->packages->all() as $existing) {
            $this->packages->uninstall($existing->id);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->packages->all() as $existing) {
            $this->packages->uninstall($existing->id);
        }
        delete_option(OptionRunningExtensions::OPTION);
        parent::tearDown();
    }

    public function testAShopWithoutExtensionsReadsNoneOfThemWhenItStarts(): void
    {
        $running = new OptionRunningExtensions();
        delete_option(OptionRunningExtensions::OPTION);
        self::assertFalse($running->none(), 'nothing is known yet');

        // The first start reads the extensions and notes that none runs; the next reads nothing.
        $this->registrant(self::kernel()->container())->register(self::createStub(Registry::class));
        self::assertTrue($running->none());

        $container = self::kernel()->container();
        $registrant = $this->registrant($container);
        $registrant->register(self::createStub(Registry::class));
        $held = new \ReflectionProperty(ScriptedRegistrant::class, 'packages')->getValue($registrant);
        self::assertInstanceOf(PackageService::class, $held);
        self::assertTrue(new \ReflectionClass(PackageService::class)->isUninitializedLazyObject($held), 'the extensions were read though none runs');
    }

    public function testAnEnabledExtensionIsKnownAtOnceAndASwitchedOffOneIsReadAgain(): void
    {
        $running = new OptionRunningExtensions();
        delete_option(OptionRunningExtensions::OPTION);
        self::assertSame([], $this->packages->loaded());
        self::assertTrue($running->none(), 'read, and none runs');

        $this->request('POST', '/extensions', ['id' => 'start_up', 'name' => 'Start up', 'files' => ['main.ocs' => self::SCRIPT]], nonce: true);
        $enabled = $this->request('POST', '/extensions/start_up/enable', ['grant' => []], nonce: true);
        self::assertSame(200, $enabled->get_status(), (string) wp_json_encode($enabled->get_data()));
        self::assertFalse($running->none());
        self::assertSame('some', get_option(OptionRunningExtensions::OPTION));

        // A request that had found none a moment before the extension was enabled does not write over it.
        $running->noneFound();
        self::assertFalse($running->none());

        $registry = $this->createMock(Registry::class);
        $registry->expects(self::once())->method('orderFee');
        $this->registrant(self::kernel()->container())->register($registry);

        $disabled = $this->request('POST', '/extensions/start_up/disable', [], nonce: true);
        self::assertSame(200, $disabled->get_status(), (string) wp_json_encode($disabled->get_data()));
        self::assertFalse(get_option(OptionRunningExtensions::OPTION), 'nothing is known until the extensions are read again');
        self::assertFalse($running->none());
    }

    private function registrant(ContainerInterface $container): ScriptedRegistrant
    {
        $registrant = $container->get(ScriptedRegistrant::class);
        self::assertInstanceOf(ScriptedRegistrant::class, $registrant);

        return $registrant;
    }
}
