<?php

declare(strict_types=1);

namespace OrillaCart\Platform\DependencyInjection;

use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Makes the shop's own services on first use (PLAN 1026). A hook's class is built when its hook runs, and with it
 * everything its constructor names, and everything those name: most of the shop, on requests that use little of
 * it. A lazy service is an empty object of its class until something reads it, so what is handed over and never
 * called costs its class and no more.
 *
 * Left as they were: a service made by a factory (those that gain say so in config/services.php), a class whose
 * constructor takes nothing, which has nothing to put off, and one built on a class of PHP's own.
 */
final class LazyServicesPass implements CompilerPassInterface
{
    private const string OURS = 'OrillaCart\\';

    public function process(ContainerBuilder $container): void
    {
        foreach ($container->getDefinitions() as $id => $definition) {
            if ($definition->isLazy() || $definition->isAbstract() || $definition->isSynthetic() || $definition->getFactory() !== null) {
                continue;
            }
            $class = $definition->getClass() ?? $id;
            if (!str_starts_with($class, self::OURS)) {
                continue;
            }
            $reflection = $container->getReflectionClass($class, false);
            if ($reflection === null || $reflection->isInterface() || $reflection->isAbstract() || $reflection->isEnum()) {
                continue;
            }
            if (($reflection->getConstructor()?->getNumberOfParameters() ?? 0) === 0) {
                continue;
            }
            if (self::extendsPhpsOwn($reflection)) {
                continue;
            }
            $definition->setLazy(true);
        }
    }

    /**
     * A class built on one of PHP's own (an exception, an iterator) cannot be made lazily.
     *
     * @param \ReflectionClass<object> $class
     */
    private static function extendsPhpsOwn(\ReflectionClass $class): bool
    {
        for ($parent = $class->getParentClass(); $parent !== false; $parent = $parent->getParentClass()) {
            if ($parent->isInternal()) {
                return true;
            }
        }

        return false;
    }
}
