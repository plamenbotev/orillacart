<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress;

use OrillaCart\Extension\Registry;
use OrillaCart\Packages\Application\ExtensionWork;
use OrillaCart\Packages\Application\ForgetExtensionRuns;
use OrillaCart\Packages\Application\ScriptedRegistrant;
use OrillaCart\Packages\Application\StoppedExtensions;
use OrillaCart\Packages\Infrastructure\WordPress\ScriptedEvents;
use OrillaCart\Shared\Extension\Registrant;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

/**
 * What this plugin puts on the shop's registry: its own work, events and Home line, then what the extensions declare.
 * The shop asks for it once per site and request, before WordPress shows anything: its own hooks begin then too.
 */
final readonly class OnTheShop implements Registrant
{
    /**
     * @param \Closure(): ExtensionWork       $work
     * @param \Closure(): ScriptedEvents      $events
     * @param \Closure(): ForgetExtensionRuns $forgetting
     */
    public function __construct(
        #[AutowireServiceClosure(ExtensionWork::class)]
        private \Closure $work,
        #[AutowireServiceClosure(ScriptedEvents::class)]
        private \Closure $events,
        #[AutowireServiceClosure(ForgetExtensionRuns::class)]
        private \Closure $forgetting,
        private StoppedExtensions $stopped,
        private ScriptedRegistrant $extensions,
        private OnWordPress $wordpress,
    ) {}

    public function register(Registry $registry): void
    {
        $registry->add(ExtensionWork::class, $this->work);
        $registry->add(ScriptedEvents::class, $this->events);
        $registry->add(ForgetExtensionRuns::class, $this->forgetting);
        $registry->homeContributor($this->stopped);
        $this->extensions->register($registry);
        $this->wordpress->start();
    }
}
