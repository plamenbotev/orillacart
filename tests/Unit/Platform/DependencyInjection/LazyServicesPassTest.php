<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\DependencyInjection;

use OrillaCart\Platform\DependencyInjection\LazyServicesPass;
use OrillaCart\Tests\Fixtures\Container\FailedWith;
use OrillaCart\Tests\Fixtures\Container\NeedsNothing;
use OrillaCart\Tests\Fixtures\Container\NeedsSomething;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/** PLAN 1026: a service of the shop is made when it is first used, not when it is handed over. */
final class LazyServicesPassTest extends TestCase
{
    public function testAServiceThatIsGivenSomethingIsMadeOnFirstUse(): void
    {
        $container = $this->container();
        NeedsSomething::$made = 0;

        $service = $container->get(NeedsSomething::class);

        self::assertInstanceOf(NeedsSomething::class, $service);
        self::assertSame(0, NeedsSomething::$made, 'handed over, not made');
        self::assertTrue(new \ReflectionClass($service)->isUninitializedLazyObject($service));
        new \ReflectionClass($service)->initializeLazyObject($service);
        self::assertSame(1, NeedsSomething::$made, 'made when first used');
    }

    public function testWhatHasNothingToPutOffOrCannotBePutOffIsLeftAsItWas(): void
    {
        $container = new ContainerBuilder();
        $container->register(NeedsNothing::class, NeedsNothing::class);
        $container->register(NeedsSomething::class, NeedsSomething::class)->setAutowired(true);
        $container->register(FailedWith::class, FailedWith::class)->setAutowired(true);
        $container->register('made_elsewhere', NeedsSomething::class)->setFactory([new Reference(NeedsNothing::class), 'make']);
        $container->register(\ArrayObject::class, \ArrayObject::class)->addArgument([]);

        new LazyServicesPass()->process($container);

        self::assertTrue($container->getDefinition(NeedsSomething::class)->isLazy());
        self::assertFalse($container->getDefinition(NeedsNothing::class)->isLazy(), 'its constructor takes nothing');
        self::assertFalse($container->getDefinition(FailedWith::class)->isLazy(), 'built on a class of PHP\'s own');
        self::assertFalse($container->getDefinition('made_elsewhere')->isLazy(), 'a factory makes it');
        self::assertFalse($container->getDefinition(\ArrayObject::class)->isLazy(), 'not the shop\'s');
    }

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register(NeedsNothing::class, NeedsNothing::class);
        $container->register(NeedsSomething::class, NeedsSomething::class)->setAutowired(true)->setPublic(true);
        new LazyServicesPass()->process($container);
        $container->compile();

        return $container;
    }
}
