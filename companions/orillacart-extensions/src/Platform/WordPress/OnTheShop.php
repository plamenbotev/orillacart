<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Platform\WordPress;

use OrillaCart\Extension\Registry;
use OrillaCartExtensions\Packages\Application\AssistantGuides;
use OrillaCartExtensions\Packages\Application\ExtensionStore;
use OrillaCartExtensions\Packages\Application\ExtensionWordHolder;
use OrillaCartExtensions\Packages\Application\ExtensionWork;
use OrillaCartExtensions\Packages\Application\FailingExtensions;
use OrillaCartExtensions\Packages\Application\ForgetExtensionRuns;
use OrillaCartExtensions\Packages\Application\PersonalDataInExtensions;
use OrillaCartExtensions\Packages\Application\ScriptedRegistrant;
use OrillaCartExtensions\Packages\Application\TakenWithOrders;
use OrillaCartExtensions\Packages\Application\TellOfFailures;
use OrillaCartExtensions\Packages\Http\RouteRegistrant;
use OrillaCartExtensions\Packages\Http\ScriptedRouteRegistrant;
use OrillaCartExtensions\Packages\Infrastructure\Database\ExtensionTables;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\ScriptedEvents;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * What this plugin puts on the shop's registry: its own work, events and Home line, then what the extensions declare.
 * The shop asks for it once per site and request, before WordPress shows anything: its own hooks begin then too.
 */
final readonly class OnTheShop
{
    /**
     * @param \Closure(): ExtensionWork       $work
     * @param \Closure(): ScriptedEvents      $events
     * @param \Closure(): ForgetExtensionRuns $forgetting
     * @param \Closure(): TakenWithOrders     $taken
     * @param \Closure(): TellOfFailures      $telling
     */
    public function __construct(
        #[AutowireServiceClosure(ExtensionWork::class)]
        private \Closure $work,
        #[AutowireServiceClosure(ScriptedEvents::class)]
        private \Closure $events,
        #[AutowireServiceClosure(ForgetExtensionRuns::class)]
        private \Closure $forgetting,
        #[AutowireServiceClosure(TakenWithOrders::class)]
        private \Closure $taken,
        #[AutowireServiceClosure(TellOfFailures::class)]
        private \Closure $telling,
        private ExtensionTables $tables,
        private ExtensionStore $store,
        private ExtensionWordHolder $words,
        private RouteRegistrant $routes,
        private ScriptedRouteRegistrant $scriptedRoutes,
        private AssistantGuides $guides,
        private PersonalDataInExtensions $personalData,
        private ExtensionsScreen $screen,
        private FailingExtensions $failing,
        private ScriptedRegistrant $extensions,
        private OnWordPress $wordpress,
    ) {}

    /** What the extensions are read with goes first: their store, and their words, which their names are shown in. */
    public function register(Registry $registry): void
    {
        $registry->holdsSecrets($this->tables);
        $this->store->register($registry);
        $this->words->register($registry);
        $registry->personalData($this->personalData);
        $registry->adminScreen($this->screen->screen());
        $this->routes->register($registry);
        $this->guides->register($registry);
        $registry->add(ExtensionWork::class, $this->work);
        $registry->add(ScriptedEvents::class, $this->events);
        $registry->add(ForgetExtensionRuns::class, $this->forgetting);
        $registry->add(TakenWithOrders::class, $this->taken);
        $registry->add(TellOfFailures::class, $this->telling);
        $registry->homeContributor($this->failing);
        $this->extensions->register($registry);
        $this->scriptedRoutes->register($registry);
        $this->wordpress->start();
    }
}
