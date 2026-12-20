<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Scheduling\ForgetRunOutClaims;
use OrillaCart\Platform\WordPress\Scheduling\TaskSchedule;
use PHPUnit\Framework\TestCase;

/** Runs inside wp-env. The shop's tasks on WordPress's schedule, at the interval each names. */
final class TaskScheduleTest extends TestCase
{
    /**
     * PLAN 1223: WordPress keeps an event's interval as it was first given, so a task whose interval changed (the
     * claims' sweep, daily, now hourly) ran at the old one on every site that had scheduled it.
     */
    public function testATaskWhoseIntervalChangedIsScheduledAnewOnUpgrade(): void
    {
        $hook = ForgetRunOutClaims::hook();
        $was = wp_next_scheduled($hook);
        $wasEvery = wp_get_schedule($hook);
        wp_clear_scheduled_hook($hook);
        wp_schedule_event(time() + 60, 'daily', $hook);
        try {
            SiteWiring::get(TaskSchedule::class)->upgrade('1.0.0');

            self::assertSame(ForgetRunOutClaims::recurrence(), wp_get_schedule($hook));
            self::assertCount(1, array_filter(_get_cron_array(), static fn(array $hooks): bool => isset($hooks[$hook])), 'once');
        } finally {
            wp_clear_scheduled_hook($hook);
            if ($was !== false && \is_string($wasEvery)) {
                wp_schedule_event($was, $wasEvery, $hook);
            }
        }
    }
}
