<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Shell;

use OrillaCart\Platform\DependencyInjection\EveryServiceReachable;
use OrillaCart\Platform\Shell\ShellServices;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * `$app` at the shell's prompt (design 80): any service by its id or short name, and Tab's names; on a container
 * whose every working service the shell can reach.
 */
final class ShellServicesTest extends TestCase
{
    public function testTheShellsContainerReachesWhatTheSitesFoldsAway(): void
    {
        self::assertFalse(self::container(false)->has(Inner::class), 'the site\'s container folds a private service away');

        $container = self::container(true);
        self::assertInstanceOf(Inner::class, $container->get(Inner::class));
        $outer = $container->get(Outer::class);
        self::assertInstanceOf(Outer::class, $outer);
        self::assertSame($container->get(Inner::class), $outer->inner, 'one service, the same the others are given');
        self::assertFalse($container->has(NeedsANumber::class), 'a class that could never be built is still left out, not a failure');
    }

    public function testAServiceByItsIdOrItsShortName(): void
    {
        $app = new ShellServices(self::container(true));

        self::assertInstanceOf(Inner::class, $app->get(Inner::class));
        self::assertInstanceOf(Inner::class, $app->get('\\' . Inner::class));
        self::assertSame($app->get(Inner::class), $app->get('inner'));
        self::assertSame(['Inner'], $app->names('inn'));
        self::assertSame(['Inner', 'Outer'], array_values(array_intersect($app->names('er'), ['Outer', 'Inner'])), 'alphabetical');
        self::assertSame('Outer', $app->names('ou')[0], 'the names that begin with it first');
        self::assertSame([Inner::class], array_values(array_filter($app->names('Shell\\Inn'), static fn(string $id): bool => $id === Inner::class)), 'ids, once the name has a backslash');

        $this->expectExceptionMessage('No service is named "Nope"');
        $app->get('Nope');
    }

    private static function container(bool $forTheShell): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        $builder->register(Inner::class, Inner::class);
        $builder->register(Outer::class, Outer::class)->setArguments([new Reference(Inner::class)])->setPublic(true);
        $builder->register(NeedsANumber::class, NeedsANumber::class)->setAutowired(true);
        if ($forTheShell) {
            $builder->addCompilerPass(new EveryServiceReachable(), PassConfig::TYPE_BEFORE_REMOVING);
        }
        $builder->compile();

        return $builder;
    }
}

final class Inner {}

final readonly class Outer
{
    public function __construct(public Inner $inner) {}
}

final readonly class NeedsANumber
{
    public function __construct(public int $number) {}
}
