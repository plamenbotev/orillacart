<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Platform\Kernel;
use OrillaCart\Platform\KernelSite;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\Scheduling\TaskSchedule;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The real side of a port as the site wires it (PLAN 1160): the plugin's own container, built from
 * config/services.php with every port's alias left reachable, so a contract runs on the class and arguments the shop
 * runs, not on one the test put together by hand. Built once for the run.
 */
final class SiteWiring
{
    /**
     * The classes past the ports' aliases a contract's real side asks for: the shop's worker, to send what was
     * queued; the schedule of the shop's tasks, as an upgrade sets it (TaskScheduleTest).
     */
    public const array REACHED = [JobRunner::class, TaskSchedule::class];

    private static ?ContainerBuilder $container = null;

    /**
     * @template T of object
     *
     * @param class-string<T> $port
     *
     * @return T
     */
    public static function get(string $port): object
    {
        $service = self::container()->get($port);
        if (!$service instanceof $port) {
            throw new \LogicException("The site wires no {$port}.");
        }

        return $service;
    }

    private static function container(): ContainerBuilder
    {
        if (self::$container === null) {
            $builder = Kernel::buildContainer(\dirname(__DIR__, 2));
            $builder->addCompilerPass(new class implements CompilerPassInterface {
                public function process(ContainerBuilder $container): void
                {
                    foreach ($container->getAliases() as $alias) {
                        $alias->setPublic(true);
                    }
                    foreach (SiteWiring::REACHED as $class) {
                        $container->getDefinition($class)->setPublic(true);
                    }
                }
            }, PassConfig::TYPE_BEFORE_OPTIMIZATION);
            $builder->compile();
            $builder->set(PluginContext::class, SiteContext::now());
            $builder->set(KernelSite::class, new KernelSite(get_current_blog_id()));
            self::$container = $builder;
        }

        return self::$container;
    }
}
