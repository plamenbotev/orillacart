<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Shared\Container;

use OrillaCart\Platform\DependencyInjection\LazyServicesPass;
use OrillaCart\Shared\Container\PluginClasses;
use OrillaCart\Vendor\Example\LibraryService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The plugin's own classes, and not the libraries the release moves under OrillaCart\Vendor\: a library's service
 * made lazily there broke every container built in the release, the shell's (design 80).
 */
final class PluginClassesTest extends TestCase
{
    public function testTheReleasesLibrariesAreNotThePlugins(): void
    {
        self::assertTrue(PluginClasses::owns(PluginClasses::class));
        self::assertTrue(PluginClasses::owns('\\' . PluginClasses::class));
        self::assertFalse(PluginClasses::owns('OrillaCart\\Vendor\\Symfony\\Component\\DependencyInjection\\ServiceLocator'));
        self::assertFalse(PluginClasses::owns('Symfony\\Component\\DependencyInjection\\ServiceLocator'));
        self::assertFalse(PluginClasses::owns('OrillaCartish\\Thing'));
    }

    public function testOnlyThePluginsOwnServicesAreMadeLazily(): void
    {
        $builder = new ContainerBuilder();
        $builder->register(LibraryService::class, LibraryService::class)->setArguments(['x']);
        $builder->register(OwnService::class, OwnService::class)->setArguments(['x']);
        new LazyServicesPass()->process($builder);

        self::assertFalse($builder->getDefinition(LibraryService::class)->isLazy(), 'a library\'s, as the release names it');
        self::assertTrue($builder->getDefinition(OwnService::class)->isLazy());
    }
}

final readonly class OwnService
{
    public function __construct(public string $name) {}
}
