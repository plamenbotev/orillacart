<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Scheduling;

use OrillaCart\Platform\DependencyInjection\TaggedKeyPass;
use OrillaCart\Shared\Container\LocatedServices;
use OrillaCart\Shared\Lifecycle\LifecycleListener;
use OrillaCart\Shared\WordPress\ScheduledTask;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * Puts every scheduled task on the WP-Cron schedule while the plugin is active, and takes it off after.
 */
final readonly class TaskSchedule implements LifecycleListener
{
    /**
     * @param ServiceLocator<ScheduledTask> $tasks by hook
     */
    public function __construct(
        #[AutowireLocator(ScheduledTask::TAG, indexAttribute: TaggedKeyPass::KEY)]
        private ServiceLocator $tasks,
        private ClockInterface $clock,
    ) {}

    public function activate(): void
    {
        foreach (LocatedServices::classes($this->tasks) as $hook => $class) {
            if (!is_subclass_of($class, ScheduledTask::class)) {
                throw new \LogicException(\sprintf('%s is not a scheduled task.', $class));
            }
            // A task whose interval changed since it was scheduled (ForgetRunOutClaims went from daily to hourly,
            // PLAN 1223) is scheduled anew: WordPress keeps an event's interval as it was first given.
            $scheduled = wp_get_schedule($hook);
            if ($scheduled !== false && $scheduled !== $class::recurrence()) {
                wp_clear_scheduled_hook($hook);
                $scheduled = false;
            }
            if ($scheduled === false) {
                wp_schedule_event($this->clock->now()->getTimestamp() + 60, $class::recurrence(), $hook);
            }
        }
    }

    public function upgrade(?string $fromVersion): void
    {
        $this->activate();
    }

    public function deactivate(): void
    {
        foreach (array_keys($this->tasks->getProvidedServices()) as $hook) {
            wp_clear_scheduled_hook($hook);
        }
    }

    public function uninstall(): void
    {
        $this->deactivate();
    }
}
