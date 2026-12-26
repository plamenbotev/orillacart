<?php

declare(strict_types=1);

use OrillaCart\Extension\Registry;
use OrillaCartExtensions\Packages\Application\AssetFiles;
use OrillaCartExtensions\Packages\Application\CallerRights;
use OrillaCartExtensions\Packages\Application\Captures;
use OrillaCartExtensions\Packages\Application\ClaimedNames;
use OrillaCartExtensions\Packages\Application\DrawnViews;
use OrillaCartExtensions\Packages\Application\ExtensionAssets;
use OrillaCartExtensions\Packages\Application\ExtensionCache;
use OrillaCartExtensions\Packages\Application\ExtensionFields;
use OrillaCartExtensions\Packages\Application\ExtensionFrames;
use OrillaCartExtensions\Packages\Application\ExtensionRecords;
use OrillaCartExtensions\Packages\Application\ExtensionStore;
use OrillaCartExtensions\Packages\Application\FailureMailSetting;
use OrillaCartExtensions\Packages\Application\Failures;
use OrillaCartExtensions\Packages\Application\Host\ExtensionFunctions;
use OrillaCartExtensions\Packages\Application\Host\JobFunctions;
use OrillaCartExtensions\Packages\Application\Host\ObjectFunctions;
use OrillaCartExtensions\Packages\Application\ListedExtensions;
use OrillaCartExtensions\Packages\Application\MainFile;
use OrillaCartExtensions\Packages\Application\PackageArchives;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ReadersCache;
use OrillaCartExtensions\Packages\Application\Recordings;
use OrillaCartExtensions\Packages\Application\RedirectTargets;
use OrillaCartExtensions\Packages\Application\RolledBackCaches;
use OrillaCartExtensions\Packages\Application\RolledBackTests;
use OrillaCartExtensions\Packages\Application\RouteAnswers;
use OrillaCartExtensions\Packages\Application\RunLog;
use OrillaCartExtensions\Packages\Application\RunningExtensions;
use OrillaCartExtensions\Packages\Application\ShopperValuesSetting;
use OrillaCartExtensions\Packages\Application\ShownSlots;
use OrillaCartExtensions\Packages\Application\SiteWords;
use OrillaCartExtensions\Packages\Application\TakenWithOrders;
use OrillaCartExtensions\Packages\Application\TemplateWords;
use OrillaCartExtensions\Packages\Application\WhoAsks;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Domain\PackageStates;
use OrillaCartExtensions\Packages\Domain\PackageVersions;
use OrillaCartExtensions\Packages\Http\FailureMailRoutes;
use OrillaCartExtensions\Packages\Http\PackageFileRoutes;
use OrillaCartExtensions\Packages\Http\PackageRoutes;
use OrillaCartExtensions\Packages\Http\PackageRunRoutes;
use OrillaCartExtensions\Packages\Http\RouteRegistrant;
use OrillaCartExtensions\Packages\Http\ScriptedRouteAnswers;
use OrillaCartExtensions\Packages\Http\ScriptedRouteRegistrant;
use OrillaCartExtensions\Packages\Http\ScriptRoutes;
use OrillaCartExtensions\Packages\Http\ShopperValuesRoutes;
use OrillaCartExtensions\Packages\Infrastructure\Database\DatabaseExtensionCache;
use OrillaCartExtensions\Packages\Infrastructure\Database\DatabaseFailures;
use OrillaCartExtensions\Packages\Infrastructure\Database\DatabasePackageRepository;
use OrillaCartExtensions\Packages\Infrastructure\Database\DatabasePackageVersions;
use OrillaCartExtensions\Packages\Infrastructure\Database\DatabaseRecordings;
use OrillaCartExtensions\Packages\Infrastructure\Database\DatabaseRouteAnswers;
use OrillaCartExtensions\Packages\Infrastructure\Database\DatabaseRunLog;
use OrillaCartExtensions\Packages\Infrastructure\Database\KeptValues;
use OrillaCartExtensions\Packages\Infrastructure\PackageViewSources;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\OptionCaptures;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\OptionFailureMail;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\OptionRunningExtensions;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\OptionShopperValues;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\ScriptedSlots;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\UploadedAssetFiles;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\WordPressCallerRights;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\WordPressRedirectTargets;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\WordPressRolledBackCaches;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\WordPressSiteWords;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\WordPressWhoAsks;
use OrillaCartExtensions\Packages\Infrastructure\ZipPackageArchives;
use OrillaCartExtensions\Platform\OwnPlugin;
use OrillaCartExtensions\Platform\Scripting\PluginScriptGuide;
use OrillaCartExtensions\Platform\Scripting\ShopTimeClock;
use OrillaCartExtensions\Platform\ShopLogger;
use OrillaCartExtensions\Platform\Views\ViewTemplateWords;
use OrillaCartExtensions\Platform\WordPress\Extensions\WordPressExtensionFrames;
use OrillaCartExtensions\Platform\WordPress\OnTheShop;
use OrillaCartExtensions\Scripting\Application\ExtensionMarkup;
use OrillaCartExtensions\Scripting\Application\Host\HostNamespace;
use OrillaCartExtensions\Scripting\Application\Host\TimeFunctions;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\ScriptGuide;
use OrillaCartExtensions\Scripting\Application\ScriptTests;
use OrillaCartExtensions\Scripting\Application\TestIsolation;
use OrillaCartExtensions\Scripting\Application\ViewSources;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Clock\NativeClock;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service_closure;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

/**
 * This plugin's own services (design 84). The shop's public parts and its registry join them by their types
 * (Platform\Services), so a class asks for either in its constructor.
 */
return static function (ContainerConfigurator $container): void {
    $services = $container->services()
        ->defaults()
        ->autowire()
        ->autoconfigure();

    // Every class is a service unless it is data: entities, value objects and events (Domain), DTOs and the like.
    $services->load('OrillaCartExtensions\\', '../src/')
        ->exclude([
            '../src/*/Domain/',
            '../src/*/Application/Dto/',
            '../src/Platform/Services.php',
            '../src/Scripting/Application/{Scope,Context,CompiledScript,ScriptSession,Engine,Program,Frame,Cell,ViewRender,HttpAnswers}.php',
            '../src/Scripting/Application/Nodes/',
            '../src/Packages/Application/Adapters/',
            '../src/Packages/Infrastructure/Database/{HeldPackages,LatestRows,Row,RowsHoldingEmail}.php',
        ]);

    // Application services are each area's API, as the core's are.
    $services->load('OrillaCartExtensions\\', '../src/*/Application/')
        ->exclude(['../src/*/Application/Dto/', '../src/Scripting/Application/Nodes/', '../src/Scripting/Application/{Scope,Context,CompiledScript,ScriptSession,Engine,Program,Frame,Cell,ViewRender,HttpAnswers}.php', '../src/Packages/Application/Adapters/', '../src/Packages/Application/{PackageAlreadyInstalled,DeclaredField,TestDone}.php'])
        ->public();

    // Built when first asked for: the package service needs it.
    $services->get(ExtensionStore::class)->args(['$packages' => service_closure(PackageService::class), '$fields' => service_closure(ExtensionFields::class)]);

    // Asked for from outside by the plugin's file.
    $services->get(OnTheShop::class)->public();

    // The shop's log, and the time, as the libraries' interfaces name them.
    $services->alias(LoggerInterface::class, ShopLogger::class);
    $services->set(ClockInterface::class, NativeClock::class);

    // The host functions scripts may call: every tagged namespace, gathered once.
    $services->set(HostCatalog::class)->args(['$namespaces' => tagged_iterator(HostNamespace::TAG)])->public();
    // Each class of routes is made when one of its routes is called.
    $services->get(RouteRegistrant::class)->arg('$routes', array_combine($routes = [PackageRoutes::class, PackageFileRoutes::class, PackageRunRoutes::class, ScriptRoutes::class, ShopperValuesRoutes::class, FailureMailRoutes::class], array_map(service_closure(...), $routes)))->public();
    $services->get(ScriptedRouteRegistrant::class)->arg('$answers', service_closure(ScriptedRouteAnswers::class))->public();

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
    $services->alias(RouteAnswers::class, DatabaseRouteAnswers::class);
    $services->alias(CallerRights::class, WordPressCallerRights::class);
    $services->alias(MainFile::class, OwnPlugin::class);
    $services->alias(SiteWords::class, WordPressSiteWords::class);
    $services->alias(RedirectTargets::class, WordPressRedirectTargets::class);
    $services->alias(PackageArchives::class, ZipPackageArchives::class);
    $services->alias(PackageVersions::class, DatabasePackageVersions::class);
    $services->alias(RunLog::class, DatabaseRunLog::class);
    $services->alias(Failures::class, DatabaseFailures::class);
    $services->alias(FailureMailSetting::class, OptionFailureMail::class);
    $services->alias(WhoAsks::class, WordPressWhoAsks::class);
    $services->alias(Recordings::class, DatabaseRecordings::class);
    $services->alias(Captures::class, OptionCaptures::class);
    $services->alias(ShopperValuesSetting::class, OptionShopperValues::class);
    $services->alias(ExtensionCache::class, DatabaseExtensionCache::class);
    $services->set(ReadersCache::class)->args(['$shared' => service(DatabaseExtensionCache::class), '$notes' => inline_service(DatabaseExtensionCache::class)->args([service(KeptValues::class), KeptValues::NOTES])]);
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
    $services->get(TakenWithOrders::class)->arg('$packages', service_closure(PackageService::class));
    // The registry asks the extensions what they register, which needs this.
    $services->get(ClaimedNames::class)->arg('$registry', service_closure(Registry::class));
    $services->get(DrawnViews::class)->arg('$registry', service_closure(Registry::class));
    $services->get(ExtensionMarkup::class)->arg('$registry', service_closure(Registry::class))->arg('$sites', service_closure(ExtensionAssets::class));
};
