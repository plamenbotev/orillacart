<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Platform;

use OrillaCart\Extension\Data\Database;
use OrillaCart\Extension\Data\Tables;
use OrillaCart\Extension\Parts;
use OrillaCart\Extension\Registry;
use OrillaCartExtensions\Packages\Infrastructure\Database\ExtensionTables;
use OrillaCartExtensions\Scripting\Application\Host\HostNamespace;
use Symfony\Component\Config\ConfigCache;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\DependencyInjection\Reference;

/**
 * This plugin's own container: its classes (config/services.php) and the shop's public parts by their types, so a class
 * asks for the shop's Orders in its constructor as for one of its own. The shop knows nothing of it, nor it of the shop's.
 */
final class Services
{
    /** Written by bin/compile for a release, so that a site builds nothing. */
    public const string COMPILED = 'generated/CompiledServices.php';
    private const string GENERATED = 'OrillaCartExtensions\\Generated';
    /** Where a source tree keeps the one it built, until a file it was built of changes. */
    private const string DEVELOPMENT = 'var/cache/DevelopmentServices.php';

    /** @var \WeakMap<Registry, self>|null by the shop's registry: on a network every site has its own */
    private static ?\WeakMap $made = null;

    /**
     * The services for the shop whose registry this is: made once, on the action it is passed by.
     *
     * @throws \Throwable while the plugin's tables are not ready: uncaught, the shop leaves the plugin out of this
     *                    request and says why
     */
    public static function on(Registry $registry): self
    {
        self::$made ??= new \WeakMap();

        return self::$made[$registry] ??= self::make($registry);
    }

    private static function make(Registry $registry): self
    {
        $plugin = new OwnPlugin();
        $database = $registry->tables(new Tables(ExtensionTables::NAME, $plugin->file, ExtensionTables::STEPS));
        $container = self::container($plugin);
        $container->set(Registry::class, $registry);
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

        return $service instanceof $class ? $service : throw new \LogicException($class . ' is not a service of OrillaCart Extensions.');
    }

    private static function container(OwnPlugin $plugin): Container
    {
        $compiled = $plugin->path(self::COMPILED);
        if (is_file($compiled)) {
            return self::load($compiled);
        }
        $cache = new ConfigCache($plugin->path(self::DEVELOPMENT), true);
        if (!$cache->isFresh()) {
            $builder = self::build($plugin);
            $cache->write(self::code($builder, 'DevelopmentServices'), $builder->getResources());
        }

        return self::load($cache->getPath());
    }

    private static function load(string $file): Container
    {
        $container = require $file;

        return $container instanceof Container ? $container : throw new \LogicException($file . ' holds no container.');
    }

    public static function build(OwnPlugin $plugin): ContainerBuilder
    {
        $builder = new ContainerBuilder();
        foreach ([Registry::class, Database::class] as $given) {
            $builder->register($given, $given)->setSynthetic(true)->setPublic(true);
        }
        foreach (Parts::all() as $type => $method) {
            $builder->register($type, $type)->setFactory([new Reference(Registry::class), $method]);
        }
        // The functions scripts may call, each group found by its interface.
        $builder->registerForAutoconfiguration(HostNamespace::class)->addTag(HostNamespace::TAG);
        new PhpFileLoader($builder, new FileLocator($plugin->path('config')))->load('services.php');
        $builder->compile();

        return $builder;
    }

    /** A file that gives an instance each time it is asked for, and does nothing when a browser opens it. */
    public static function code(ContainerBuilder $builder, string $class): string
    {
        $code = new PhpDumper($builder)->dump(['class' => $class, 'namespace' => self::GENERATED]);
        if (!\is_string($code)) {
            throw new \LogicException('The container dumped into several files; expected one.');
        }
        $name = '\\' . self::GENERATED . '\\' . $class;

        return preg_replace('/^class /m', "\\defined('ABSPATH') || exit;\n\nif (\\class_exists({$name}::class, false)) {\n    return new {$name}();\n}\n\nclass ", $code, 1) . "\nreturn new {$name}();\n";
    }
}
