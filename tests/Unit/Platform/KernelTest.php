<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use OrillaCart\Platform\Companion\Companion;
use OrillaCart\Platform\Companion\Companions;
use OrillaCart\Platform\Doctrine\DatabaseMigrator;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\Lifecycle\PluginLifecycle;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\HookRegistrar;
use OrillaCart\Shared\Http\Routing\ActionDispatcher;
use OrillaCart\Shared\Lifecycle\LifecycleListener;
use OrillaCart\Shared\WordPress\AdminPage;
use OrillaCart\Tests\Unit\Platform\Companion\CompanionTest;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Filesystem\Filesystem;

final class KernelTest extends TestCase
{
    public function testContainerCompilesWithoutWordPress(): void
    {
        $builder = Kernel::buildContainer(\dirname(__DIR__, 3));
        $builder->compile();

        self::assertTrue($builder->has(PluginLifecycle::class));
        self::assertTrue($builder->getDefinition(PluginLifecycle::class)->isPublic());
        self::assertTrue($builder->getDefinition(DatabaseMigrator::class)->isPublic());
    }

    public function testLifecycleListenersAreFoundByTheirInterface(): void
    {
        $builder = Kernel::buildContainer(\dirname(__DIR__, 3));
        // #[AutoconfigureTag] on the interface is applied by a compiler pass
        $builder->compile();

        self::assertArrayHasKey(DatabaseMigrator::class, $builder->findTaggedServiceIds(LifecycleListener::TAG));
    }

    public function testTheMigratorIsNotAmongTheListenersTheLifecycleRunsInOrderButRunsFirstOnItsOwn(): void
    {
        $builder = Kernel::buildContainer(\dirname(__DIR__, 3));
        $builder->compile();

        $arguments = $builder->getDefinition(PluginLifecycle::class)->getArguments();
        $listeners = $arguments['$listeners'] ?? $arguments[0];
        self::assertInstanceOf(IteratorArgument::class, $listeners);
        $ids = array_map(static function (mixed $listener): string {
            self::assertInstanceOf(Reference::class, $listener);

            return (string) $listener;
        }, $listeners->getValues());
        self::assertNotEmpty($ids);
        self::assertNotContains(DatabaseMigrator::class, $ids, 'a listener writing to a table must find it as the current build expects it, so the migrator is not run among them in alphabetical order');
        $migrator = $arguments['$migrator'] ?? $arguments[1];
        self::assertInstanceOf(Reference::class, $migrator);
        self::assertSame(DatabaseMigrator::class, (string) $migrator);
    }

    public function testEveryHookClassIsRegisteredInTheRegistrarOfItsContainerWhichIsPublic(): void
    {
        $builder = Kernel::buildContainer(\dirname(__DIR__, 3));
        $builder->compile();

        self::assertTrue($builder->getDefinition(HookRegistrar::class)->isPublic(), 'a hook that fires while a step runs as another site resolves its class from that site\'s registrar');
    }

    public function testACompanionsServicesJoinTheCoresAndItsRoutesAndScreensAreFoundAsTheCoresAre(): void
    {
        $example = Companion::of(CompanionTest::EXAMPLE);
        self::assertNotNull($example);
        $builder = Kernel::buildContainer(\dirname(__DIR__, 3), Companions::load([$example], '2.0.0'));
        $builder->compile();

        self::assertTrue($builder->has('CompanionExample\Notes\Application\ExampleNotes'));
        self::assertTrue($builder->getDefinition('CompanionExample\Notes\Application\ExampleNotes')->isPublic(), 'its API, as a core module\'s');
        self::assertArrayHasKey('CompanionExample\Notes\Http\ExampleNotesAction', $builder->findTaggedServiceIds(ActionDispatcher::ROUTE_TAG));
        self::assertArrayHasKey('CompanionExample\Notes\Infrastructure\WordPress\Admin\ExamplePage', $builder->findTaggedServiceIds(AdminPage::TAG));
        self::assertTrue($builder->has(PluginLifecycle::class), 'and the core\'s as before');

        $alone = Kernel::buildContainer(\dirname(__DIR__, 3));
        $alone->compile();
        self::assertFalse($alone->has('CompanionExample\Notes\Application\ExampleNotes'), 'nothing of it without it');
    }

    public function testACompanionsReleaseContainerIsLoadedForTheBuildItWasCompiledForAndNoOther(): void
    {
        // A copy, as a release holds it: the container is written into the companion's own folder.
        $folder = sys_get_temp_dir() . '/orillacart-companion-' . bin2hex(random_bytes(6));
        new Filesystem()->mirror(\dirname(CompanionTest::EXAMPLE), $folder);
        try {
            $example = Companion::of($folder . '/' . basename(CompanionTest::EXAMPLE));
            self::assertNotNull($example);
            $companions = Companions::load([$example], '2.0.0');
            $build = new PluginContext(\dirname(__DIR__, 3) . '/orillacart.php', '2.0.0', $companions)->build;
            self::assertFileDoesNotExist($example->path(Kernel::prebuiltFile($build)), 'none before the release writes one');

            $builder = Kernel::buildContainer(\dirname(__DIR__, 3), $companions);
            $builder->compile();
            Kernel::writeContainer($builder, \dirname($example->path(Kernel::prebuiltFile($build))), Kernel::prebuiltClass($build));

            \defined('ABSPATH') || \define('ABSPATH', \dirname(__DIR__, 3) . '/');
            $container = Kernel::prebuilt($companions, $build);
            self::assertNotNull($container);
            self::assertTrue($container->has('CompanionExample\Notes\Application\ExampleNotes'), 'its services');
            self::assertTrue($container->has(PluginLifecycle::class), 'and the core\'s');
            self::assertNull(Kernel::prebuilt($companions, $build . '.1'), 'another version of the core finds none: the site builds its own');
        } finally {
            new Filesystem()->remove($folder);
        }
    }
}
