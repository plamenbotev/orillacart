<?php

declare(strict_types=1);

namespace OrillaCart\Platform\DependencyInjection;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Makes every working service of the plugin reachable by its id, as the shop's shell asks for (design 80): the
 * container the site runs on keeps only the areas' services, and folds the rest away. Runs before unused services
 * are removed; a definition that could never be built (data classes, which the container lists and drops) stays
 * as it was.
 */
final class EveryServiceReachable implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        foreach ($container->getDefinitions() as $definition) {
            if (!$definition->hasErrors() && !$definition->isAbstract() && !$definition->isSynthetic()) {
                $definition->setPublic(true);
            }
        }
        foreach ($container->getAliases() as $alias) {
            $alias->setPublic(true);
        }
    }
}
