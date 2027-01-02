<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Scheduling;

use OrillaCart\Platform\DependencyInjection\TaggedKeyPass;
use OrillaCart\Platform\KernelSite;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\OfOneSite;
use OrillaCart\Platform\WordPress\Registrar;
use OrillaCart\Platform\WordPress\SiteKernels;
use OrillaCart\Shared\WordPress\ScheduledTask;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * Hooks every scheduled task to its cron hook, and adds the plugin's recurrence; TaskSchedule puts the hooks on
 * the schedule.
 */
final readonly class ScheduledTaskRegistrar implements Registrar, OfOneSite
{
    /**
     * @param ServiceLocator<ScheduledTask> $tasks by hook
     */
    public function __construct(
        #[AutowireLocator(ScheduledTask::TAG, indexAttribute: TaggedKeyPass::KEY)]
        private ServiceLocator $tasks,
        private KernelSite $site,
        private PluginContext $context,
    ) {}

    public function site(): int
    {
        return $this->site->id;
    }

    /** The task as this container's shop runs it. */
    public function run(string $hook): void
    {
        $this->tasks->get($hook)->run();
    }

    public function register(): void
    {
        add_filter('cron_schedules', static function (mixed $schedules): mixed {
            if (\is_array($schedules)) {
                $schedules[ScheduledTask::EVERY_MINUTE] = ['interval' => MINUTE_IN_SECONDS, 'display' => __('Every minute', 'orillacart')];
            }

            return $schedules;
        });
        foreach (array_keys($this->tasks->getProvidedServices()) as $hook) {
            // On the shop of the site the process is on when the schedule fires; passed over where it has none.
            add_action($hook, function () use ($hook): void {
                SiteKernels::onProcessSite($this, $this->context, static function (self $there) use ($hook): null {
                    $there->run($hook);

                    return null;
                }, static fn(): null => null);
            });
        }
    }
}
