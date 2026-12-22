<?php

declare(strict_types=1);

use OrillaCart\Extension\Registry;
use OrillaCart\Packages\Application\AnonymousCaller;
use OrillaCart\Packages\Application\AssetFiles;
use OrillaCart\Packages\Application\CallerRights;
use OrillaCart\Packages\Application\Captures;
use OrillaCart\Packages\Application\ExtensionCache;
use OrillaCart\Packages\Application\ExtensionFields;
use OrillaCart\Packages\Application\ExtensionFrames;
use OrillaCart\Packages\Application\ExtensionRecords;
use OrillaCart\Packages\Application\ExtensionStore;
use OrillaCart\Packages\Application\ExtensionWordHolder;
use OrillaCart\Packages\Application\Host\ExtensionFunctions;
use OrillaCart\Packages\Application\Host\JobFunctions;
use OrillaCart\Packages\Application\Host\ObjectFunctions;
use OrillaCart\Packages\Application\ListedExtensions;
use OrillaCart\Packages\Application\MainFile;
use OrillaCart\Packages\Application\PackageArchives;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Packages\Application\Recordings;
use OrillaCart\Packages\Application\RedirectTargets;
use OrillaCart\Packages\Application\RolledBackCaches;
use OrillaCart\Packages\Application\RolledBackTests;
use OrillaCart\Packages\Application\RouteAnswers;
use OrillaCart\Packages\Application\RunLog;
use OrillaCart\Packages\Application\RunningExtensions;
use OrillaCart\Packages\Application\ShownSlots;
use OrillaCart\Packages\Application\SiteWords;
use OrillaCart\Packages\Application\TemplateWords;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Packages\Domain\PackageStates;
use OrillaCart\Packages\Domain\PackageVersions;
use OrillaCart\Packages\Http\PackageFileRoutes;
use OrillaCart\Packages\Http\PackageRoutes;
use OrillaCart\Packages\Http\PackageRunRoutes;
use OrillaCart\Packages\Http\RouteRegistrant;
use OrillaCart\Packages\Http\ScriptedRouteAnswers;
use OrillaCart\Packages\Http\ScriptedRouteRegistrant;
use OrillaCart\Packages\Http\ScriptRoutes;
use OrillaCart\Packages\Infrastructure\Database\DatabasePackageRepository;
use OrillaCart\Packages\Infrastructure\Database\DatabasePackageVersions;
use OrillaCart\Packages\Infrastructure\Database\DatabaseRecordings;
use OrillaCart\Packages\Infrastructure\Database\DatabaseRunLog;
use OrillaCart\Packages\Infrastructure\Database\ExtensionTables;
use OrillaCart\Packages\Infrastructure\PackageViewSources;
use OrillaCart\Packages\Infrastructure\WordPress\OptionCaptures;
use OrillaCart\Packages\Infrastructure\WordPress\OptionRunningExtensions;
use OrillaCart\Packages\Infrastructure\WordPress\ScriptedSlots;
use OrillaCart\Packages\Infrastructure\WordPress\TransientExtensionCache;
use OrillaCart\Packages\Infrastructure\WordPress\UploadedAssetFiles;
use OrillaCart\Packages\Infrastructure\WordPress\WordPressAnonymousCaller;
use OrillaCart\Packages\Infrastructure\WordPress\WordPressCallerRights;
use OrillaCart\Packages\Infrastructure\WordPress\WordPressRedirectTargets;
use OrillaCart\Packages\Infrastructure\WordPress\WordPressRolledBackCaches;
use OrillaCart\Packages\Infrastructure\WordPress\WordPressRouteAnswers;
use OrillaCart\Packages\Infrastructure\WordPress\WordPressSiteWords;
use OrillaCart\Packages\Infrastructure\ZipPackageArchives;
use OrillaCart\Platform\OwnPlugin;
use OrillaCart\Platform\Scripting\PluginScriptGuide;
use OrillaCart\Platform\Scripting\ShopTimeClock;
use OrillaCart\Platform\Views\ViewTemplateWords;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensionFrames;
use OrillaCart\Scripting\Application\ExtensionMarkup;
use OrillaCart\Scripting\Application\Host\HostNamespace;
use OrillaCart\Scripting\Application\Host\TimeFunctions;
use OrillaCart\Scripting\Application\HostCatalog;
use OrillaCart\Scripting\Application\ScriptGuide;
use OrillaCart\Scripting\Application\ScriptTests;
use OrillaCart\Scripting\Application\TestIsolation;
use OrillaCart\Scripting\Application\ViewSources;
use OrillaCart\Shared\Extension\Registrant;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service_closure;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * The extensions companion's services (design 81), after the core's: its classes keep the core's namespaces and
 * the core's rules (config/services.php) hold for them as for the core's own.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
        ->autowire()
        ->autoconfigure();

    // Every class is a service unless it is data: entities, value objects and events (Domain), DTOs and the like.
    $services->load('OrillaCart\\', '../src/')
        ->exclude([
            '../src/*/Domain/',
            '../src/*/Application/Dto/',
            '../src/Platform/Companion/ExtensionsModule.php',
            '../src/Scripting/Application/{Scope,Context,CompiledScript,ScriptSession,Engine,Program,Frame,Cell,ViewRender}.php',
            '../src/Scripting/Application/Nodes/',
            '../src/Packages/Application/Adapters/',
            '../src/Packages/Infrastructure/Database/{HeldPackages,LatestRows,Row,RowsHoldingEmail}.php',
        ]);

    // Application services are each area's API, as the core's are.
    $services->load('OrillaCart\\', '../src/*/Application/')
        ->exclude(['../src/*/Application/Dto/', '../src/Scripting/Application/Nodes/', '../src/Scripting/Application/{Scope,Context,CompiledScript,ScriptSession,Engine,Program,Frame,Cell,ViewRender}.php', '../src/Packages/Application/Adapters/', '../src/Packages/Application/{PackageAlreadyInstalled,DeclaredField,TestDone}.php'])
        ->public();

    // Before everything that reads an extension: with their tables not ready there are none.
    $services->set(ExtensionTables::class)->tag(Registrant::TAG, ['priority' => 20]);

    // What they keep, before they register themselves; built when first asked for: the package service needs it.
    $services->set(ExtensionStore::class)
        ->args(['$packages' => service_closure(PackageService::class), '$fields' => service_closure(ExtensionFields::class)])
        ->tag(Registrant::TAG, ['priority' => 15]);

    // Before the extensions themselves (ScriptedRegistrant): their names and labels are read translated as they register.
    $services->set(ExtensionWordHolder::class)->tag(Registrant::TAG, ['priority' => 10])->public();

    // The host functions scripts may call: every tagged namespace, gathered once.
    $services->set(HostCatalog::class)->args(['$namespaces' => tagged_iterator(HostNamespace::TAG)])->public();
    // Each class of routes is made when one of its routes is called.
    $services->get(RouteRegistrant::class)->arg('$routes', array_combine($routes = [PackageRoutes::class, PackageFileRoutes::class, PackageRunRoutes::class, ScriptRoutes::class], array_map(service_closure(...), $routes)));
    $services->get(ScriptedRouteRegistrant::class)->arg('$answers', service_closure(ScriptedRouteAnswers::class));

    $services->alias(ShownSlots::class, ScriptedSlots::class);
    $services->alias(RolledBackCaches::class, WordPressRolledBackCaches::class);
    $services->alias(TestIsolation::class, RolledBackTests::class)->public();
    $services->alias(ScriptGuide::class, PluginScriptGuide::class);
    $services->alias(PackageRepository::class, DatabasePackageRepository::class);
    $services->alias(RunningExtensions::class, OptionRunningExtensions::class);
    $services->alias(ListedExtensions::class, DatabasePackageRepository::class);
    $services->alias(PackageStates::class, DatabasePackageRepository::class);
    $services->alias(ViewSources::class, PackageViewSources::class);
    $services->alias(TemplateWords::class, ViewTemplateWords::class);
    $services->alias(AssetFiles::class, UploadedAssetFiles::class);
    $services->alias(ExtensionFrames::class, WordPressExtensionFrames::class);
    $services->alias(RouteAnswers::class, WordPressRouteAnswers::class);
    $services->alias(AnonymousCaller::class, WordPressAnonymousCaller::class);
    $services->alias(CallerRights::class, WordPressCallerRights::class);
    $services->alias(MainFile::class, OwnPlugin::class);
    $services->alias(SiteWords::class, WordPressSiteWords::class);
    $services->alias(RedirectTargets::class, WordPressRedirectTargets::class);
    $services->alias(PackageArchives::class, ZipPackageArchives::class);
    $services->alias(PackageVersions::class, DatabasePackageVersions::class);
    $services->alias(RunLog::class, DatabaseRunLog::class);
    $services->alias(Recordings::class, DatabaseRecordings::class);
    $services->alias(Captures::class, OptionCaptures::class);
    $services->alias(ExtensionCache::class, TransientExtensionCache::class);
    // What the core answers alone, the extensions answer once they are here.

    // What scripts read as the time is in the shop's timezone (PLAN 851): time.*, a job's "at", a test's "now",
    // and the dates of the extensions' records and fields, read in the shop's zone when they name none (PLAN 1087).
    $services->set(ShopTimeClock::class)->args(['$clock' => service(ClockInterface::class)]);
    foreach ([TimeFunctions::class, JobFunctions::class, ScriptTests::class] as $reader) {
        $services->set($reader)->arg('$clock', service(ShopTimeClock::class));
    }
    foreach ([ObjectFunctions::class, ExtensionFields::class, ExtensionRecords::class] as $reader) {
        $services->get($reader)->arg('$clock', service(ShopTimeClock::class));
    }

    // Built when first asked for: the package service needs what needs these functions.
    $services->get(ExtensionFunctions::class)->arg('$packages', service_closure(PackageService::class));
    // The registry asks the extensions what they register, which needs this.
    $services->get(ExtensionMarkup::class)->arg('$registry', service_closure(Registry::class));
};
