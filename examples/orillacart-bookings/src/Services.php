<?php

declare(strict_types=1);

namespace Acme\Bookings;

use OrillaCart\Extension\Data\Database;
use OrillaCart\Extension\Data\Store;
use OrillaCart\Extension\Parts;
use OrillaCart\Extension\Registry;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;

/**
 * The plugin's own container: its classes (config/services.php), and the shop's public parts, so that a class asks for
 * the shop's Orders in its constructor as for one of the plugin's own. The shop knows nothing of it, nor it of the shop's.
 */
final class Services
{
    /** Written by bin/compile for a release, so that a site builds nothing. */
    private const string COMPILED = __DIR__ . '/../generated/CompiledServices.php';

    /** A new one each time the shop asks: on a network every site has its own. */
    public static function of(Registry $registry, Store $store, Database $database): self
    {
        $container = is_file(self::COMPILED) ? require self::COMPILED : self::build();
        \assert($container instanceof Container);
        $container->set(Registry::class, $registry);
        $container->set(Store::class, $store);
        $container->set(Database::class, $database);

        return new self($container);
    }

    private function __construct(private readonly Container $container) {}

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function get(string $class): object
    {
        $service = $this->container->get($class);

        return $service instanceof $class ? $service : throw new \LogicException($class . ' is not a service of the plugin.');
    }

    public static function build(): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        foreach ([Registry::class, Store::class, Database::class] as $given) {
            $builder->register($given, $given)->setSynthetic(true)->setPublic(true);
        }
        foreach (Parts::all() as $type => $method) {
            $builder->register($type, $type)->setFactory([new Reference(Registry::class), $method]);
        }
        new PhpFileLoader($builder, new FileLocator(__DIR__ . '/../config'))->load('services.php');
        $builder->compile();

        return $builder;
    }
}
