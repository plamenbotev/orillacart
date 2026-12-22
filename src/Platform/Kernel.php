<?php

declare(strict_types=1);

namespace OrillaCart\Platform;

use OrillaCart\Assistant\Application\CallDescription;
use OrillaCart\Assistant\Application\ToolSource;
use OrillaCart\Customers\Application\PersonalDataSource;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Ordering\Application\GivenBackOnClosing;
use OrillaCart\Ordering\Application\OrderLookup;
use OrillaCart\Ordering\Application\OrderMark;
use OrillaCart\Platform\Companion\Companions;
use OrillaCart\Platform\DependencyInjection\HookPass;
use OrillaCart\Platform\DependencyInjection\LazyServicesPass;
use OrillaCart\Platform\DependencyInjection\RoutePass;
use OrillaCart\Platform\DependencyInjection\TaggedKeyPass;
use OrillaCart\Records\Application\DeclaresFields;
use OrillaCart\Records\Application\NamesOwners;
use OrillaCart\Search\Application\FacetSource;
use OrillaCart\Settings\Application\KeptHistory;
use OrillaCart\Setup\Application\ReadinessCheck;
use OrillaCart\Setup\Application\SetupStep;
use OrillaCart\Shared\Extension\Registrant;
use OrillaCart\Shared\Http\Routing\ActionDispatcher;
use OrillaCart\Shared\Http\Routing\DynamicRoutes;
use OrillaCart\Shared\Http\Routing\Route;
use OrillaCart\Shared\Privacy\ErasesPersonalData;
use OrillaCart\Shared\Security\HoldsSealedValues;
use OrillaCart\Shared\View\TemplateContextSource;
use OrillaCart\Shared\WordPress\AsHook;
use OrillaCart\Tax\Application\TaxGroupUse;
use OrillaCart\Translations\Application\TranslatableType;
use OrillaCart\Translations\Application\TranslationPackageSource;
use Psr\Container\ContainerInterface;
use Symfony\Component\Config\ConfigCache;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface as SymfonyContainer;
use Symfony\Component\DependencyInjection\Dumper\PhpDumper;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\EventDispatcher\DependencyInjection\RegisterListenersPass;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Builds the service container: the class compiled during the release build when it exists,
 * otherwise one compiled from config/services.php and cached in var/cache until a source file changes (development);
 * for a read-only plugin folder in wp-content/cache/orillacart/container.
 *
 * With companion plugins (design 81) their services join the core's, so the release's own container, compiled for
 * the core alone, does not serve: one is compiled on the site once for each build of the core and its companions,
 * and cached as the development one is.
 */
final class Kernel
{
    /** Written by the release build; returns the compiled container instance. */
    public const string COMPILED_CONTAINER_FILE = 'generated/container.php';

    /** Development cache, rebuilt when a file the container was built from changes. */
    public const string DEV_CONTAINER_FILE = 'var/cache/container.php';
    private const string DEV_CONTAINER_CLASS = 'DevContainer';
    /** The folder of a companion's release that holds containers compiled with the core (prebuiltFile()). */
    private const string PREBUILT_FOLDER = 'generated';
    private const string PREBUILT_CONTAINER_CLASS = 'CompanionsContainer';
    private const string CONTAINER_NAMESPACE = 'OrillaCart\\Generated';

    private ?SymfonyContainer $container = null;
    /** The site the container was made for: its table prefix, options and language are that site's. */
    private ?int $siteId = null;

    public function __construct(public readonly PluginContext $context) {}

    public function container(): ContainerInterface
    {
        if ($this->container === null) {
            $this->siteId = \function_exists('get_current_blog_id') ? get_current_blog_id() : 1;
            $this->container = $this->loadContainer();
            $this->container->set(PluginContext::class, $this->context);
        }

        return $this->container;
    }

    /** The site the container was made for; null before it is made. */
    public function siteId(): ?int
    {
        return $this->siteId;
    }

    /**
     * The container definition, used by the build to dump the compiled class and in development.
     */
    public static function buildContainer(string $pluginDir, ?Companions $companions = null): ContainerBuilder
    {
        $builder = new ContainerBuilder();

        $builder->registerAttributeForAutoconfiguration(
            Route::class,
            static function (ChildDefinition $definition): void {
                $definition->addTag(ActionDispatcher::ROUTE_TAG);
            },
        );
        $builder->registerAttributeForAutoconfiguration(
            AsHook::class,
            static function (ChildDefinition $definition): void {
                $definition->addTag(AsHook::TAG);
            },
        );
        $builder->registerAttributeForAutoconfiguration(
            AsEventListener::class,
            static function (ChildDefinition $definition, AsEventListener $listener, \Reflector $reflector): void {
                $attributes = array_filter(get_object_vars($listener), static fn(mixed $value): bool => $value !== null);
                if ($reflector instanceof \ReflectionMethod) {
                    $attributes['method'] = $reflector->getName();
                }
                $definition->addTag('kernel.event_listener', $attributes);
            },
        );
        $builder->registerForAutoconfiguration(EventSubscriberInterface::class)->addTag('kernel.event_subscriber');
        $builder->registerForAutoconfiguration(JobHandler::class)->addTag(JobHandler::TAG);
        $builder->registerForAutoconfiguration(GivenBackOnClosing::class)->addTag(GivenBackOnClosing::TAG);
        $builder->registerForAutoconfiguration(Registrant::class)->addTag(Registrant::TAG);
        $builder->registerForAutoconfiguration(DynamicRoutes::class)->addTag(DynamicRoutes::TAG);
        $builder->registerForAutoconfiguration(TemplateContextSource::class)->addTag(TemplateContextSource::TAG);
        $builder->registerForAutoconfiguration(FacetSource::class)->addTag(FacetSource::TAG);
        $builder->registerForAutoconfiguration(OrderLookup::class)->addTag(OrderLookup::LOOKUP_TAG);
        $builder->registerForAutoconfiguration(OrderMark::class)->addTag(OrderMark::MARK_TAG);
        $builder->registerForAutoconfiguration(TaxGroupUse::class)->addTag(TaxGroupUse::TAG);
        $builder->registerForAutoconfiguration(TranslatableType::class)->addTag(TranslatableType::TAG);
        $builder->registerForAutoconfiguration(TranslationPackageSource::class)->addTag(TranslationPackageSource::TAG);
        $builder->registerForAutoconfiguration(PersonalDataSource::class)->addTag(PersonalDataSource::TAG);
        $builder->registerForAutoconfiguration(NamesOwners::class)->addTag(NamesOwners::OWNERS_TAG);
        $builder->registerForAutoconfiguration(DeclaresFields::class)->addTag(DeclaresFields::FIELDS_TAG);
        $builder->registerForAutoconfiguration(KeptHistory::class)->addTag(KeptHistory::TAG);
        $builder->registerForAutoconfiguration(ErasesPersonalData::class)->addTag(ErasesPersonalData::TAG);
        $builder->registerForAutoconfiguration(SetupStep::class)->addTag(SetupStep::TAG);
        $builder->registerForAutoconfiguration(ReadinessCheck::class)->addTag(ReadinessCheck::TAG);
        $builder->registerForAutoconfiguration(ToolSource::class)->addTag(ToolSource::TAG);
        $builder->registerForAutoconfiguration(CallDescription::class)->addTag(CallDescription::TAG);
        // Shared\Security is not scanned for services, so its interface's tag is given here.
        $builder->registerForAutoconfiguration(HoldsSealedValues::class)->addTag(HoldsSealedValues::SEALED_VALUES_TAG);

        $builder->addCompilerPass(new RoutePass());
        $builder->addCompilerPass(new HookPass());
        $builder->addCompilerPass(new TaggedKeyPass());
        $builder->addCompilerPass(new RegisterListenersPass());
        $builder->addCompilerPass(new LazyServicesPass());

        $loader = new PhpFileLoader($builder, new FileLocator($pluginDir . '/config'));
        $loader->load('services.php');
        $companions ??= Companions::none();
        foreach ($companions->loaded as $companion) {
            $companions->module($companion)->configure($builder, $companion);
        }

        return $builder;
    }

    private static function dump(ContainerBuilder $builder, string $class): string
    {
        $code = new PhpDumper($builder)->dump([
            'namespace' => self::CONTAINER_NAMESPACE,
            'class' => $class,
        ]);
        if (!\is_string($code)) {
            throw new \LogicException('The container dumped into several files; expected one.');
        }

        return $code;
    }

    private function loadContainer(): SymfonyContainer
    {
        $companions = $this->context->companions;
        $compiled = $this->context->path(self::COMPILED_CONTAINER_FILE);
        $release = is_file($compiled);
        if ($release && $companions->loaded === []) {
            return self::requireContainer($compiled);
        }

        // A release's companions ship the container compiled for the core they were released with (design 81):
        // found for this very build, it is loaded as the core's own is, with nothing built on the site.
        $prebuilt = $release ? self::prebuilt($companions, $this->context->build) : null;
        if ($prebuilt !== null) {
            return $prebuilt;
        }

        // One class per build of the core and its companions: tests may make more than one in a process, and a
        // release's cache is known by its build alone.
        $class = $companions->loaded === [] ? self::DEV_CONTAINER_CLASS : self::DEV_CONTAINER_CLASS . self::buildKey($this->context->build);
        $builder = null;
        foreach ($this->cacheFiles($class) as $file) {
            // A release's files change only with its build, which names the file: no file of it to watch.
            $cache = new ConfigCache($file, !$release);
            if ($cache->isFresh()) {
                return self::requireContainer($cache->getPath());
            }
            if ($builder === null) {
                self::roomToBuild();
                $builder = self::buildContainer($this->context->dir, $companions);
                $builder->compile();
            }
            try {
                self::writeContainer($builder, \dirname($cache->getPath()), $class, $cache);
                if (str_starts_with($cache->getPath(), CacheFolders::root() . '/')) {
                    CacheFolders::protect(CacheFolders::root());
                }

                return self::requireContainer($cache->getPath());
            } catch (IOException) {
                // Not writable: the next place, else the container as built.
            }
        }

        if ($builder === null) {
            throw new \LogicException('The container has no place to be cached.');
        }

        // Nowhere to keep it: written for this request alone to a folder of its own and loaded as a kept one is,
        // since the builder itself does not run in a release (its lazy services' code names the libraries without
        // their prefix). Else, where not even that can be written, the builder: slower, and for development only.
        return self::loadOnce($builder, $class) ?? $builder;
    }

    /**
     * Where a companion's release keeps the container compiled for a build of the core and its companions, relative
     * to the companion's folder: one per build, so it is found only for the core it was compiled with.
     */
    public static function prebuiltFile(string $build): string
    {
        return self::PREBUILT_FOLDER . '/' . self::buildKey($build) . '/container.php';
    }

    /** The container one of these companions' releases ships for that build; null when none does. */
    public static function prebuilt(Companions $companions, string $build): ?SymfonyContainer
    {
        foreach ($companions->loaded as $companion) {
            $file = $companion->path(self::prebuiltFile($build));
            if (is_file($file)) {
                return self::requireContainer($file);
            }
        }

        return null;
    }

    /** The class of the container a companion's release ships for that build. */
    public static function prebuiltClass(string $build): string
    {
        return self::PREBUILT_CONTAINER_CLASS . self::buildKey($build);
    }

    private static function buildKey(string $build): string
    {
        return substr(hash('sha256', $build), 0, 12);
    }

    /** The container written to a temporary folder nobody else on the server may write to, loaded, and the folder gone. */
    private static function loadOnce(ContainerBuilder $builder, string $class): ?SymfonyContainer
    {
        $folder = sys_get_temp_dir() . '/orillacart-container-' . bin2hex(random_bytes(8));
        if (!@mkdir($folder, 0o700)) {
            return null;
        }
        try {
            return self::requireContainer(self::writeContainer($builder, $folder, $class));
        } catch (IOException) {
            return null;
        } finally {
            foreach (['container.php', $class . '.php'] as $file) {
                if (is_file($folder . '/' . $file)) {
                    unlink($folder . '/' . $file);
                }
            }
            rmdir($folder);
        }
    }

    /**
     * Building the container takes more than the 128 MB a site often allows: as much memory as WordPress gives its
     * own heavy work. A site with companions builds it on its first request after an install or update (design 81).
     */
    private static function roomToBuild(): void
    {
        if (\function_exists('wp_raise_memory_limit')) {
            wp_raise_memory_limit('admin');
        }
    }

    /**
     * Where the development container is cached: the plugin's own var/cache, else, for a read-only plugin folder,
     * wp-content/cache/orillacart/container, a folder per plugin folder (CacheFolders removes it with the rest).
     *
     * @return list<string>
     */
    private function cacheFiles(string $class): array
    {
        $name = $class === self::DEV_CONTAINER_CLASS ? 'container.php' : 'container-' . substr($class, \strlen(self::DEV_CONTAINER_CLASS)) . '.php';
        $files = [\dirname($this->context->path(self::DEV_CONTAINER_FILE)) . '/' . $name];
        if (\defined('WP_CONTENT_DIR')) {
            // Not where every user on the server may write: the container is included as found (CacheFolders).
            $folder = CacheFolders::root() . '/' . CacheFolders::CONTAINER . '/' . substr(hash('sha256', $this->context->dir), 0, 16);
            if (CacheFolders::trusted($folder)) {
                $files[] = $folder . '/' . $name;
            }
        }

        return $files;
    }

    /**
     * Writes the container class and a loader file that returns an instance; the loader can be required
     * any number of times in one process. With a ConfigCache the loader is written through it, so the
     * cache knows which source files to watch.
     */
    public static function writeContainer(ContainerBuilder $builder, string $dir, string $class, ?ConfigCache $cache = null): string
    {
        $filesystem = new Filesystem();
        $filesystem->dumpFile($dir . '/' . $class . '.php', self::dump($builder, $class));

        // Opened by a browser, it does nothing: the compiled class is loaded only when WordPress is.
        $loader = "<?php\n\ndeclare(strict_types=1);\n\nif (!\\defined('ABSPATH')) {\n    return null;\n}\n\nrequire_once __DIR__ . '/{$class}.php';\n\nreturn new \\"
            . self::CONTAINER_NAMESPACE . '\\' . $class . "();\n";
        if ($cache !== null) {
            $cache->write($loader, $builder->getResources());

            return $cache->getPath();
        }
        $filesystem->dumpFile($dir . '/container.php', $loader);

        return $dir . '/container.php';
    }

    private static function requireContainer(string $file): SymfonyContainer
    {
        $container = require $file;
        if (!$container instanceof SymfonyContainer) {
            throw new \LogicException($file . ' does not define a service container.');
        }

        return $container;
    }
}
