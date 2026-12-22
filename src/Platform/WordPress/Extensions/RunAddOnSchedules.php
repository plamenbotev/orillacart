<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Shared\Persistence\ClaimPrefix;
use OrillaCart\Shared\Persistence\KeptClaims;
use OrillaCart\Shared\WordPress\ScheduledTask;
use Psr\Clock\ClockInterface;

/**
 * Hourly: the add-ons' scheduled work that is due goes in the queue (Background\Every). A claim for each period keeps
 * it to once, however many run WordPress's schedule at the same time.
 */
final readonly class RunAddOnSchedules implements ScheduledTask
{
    /** Let off the period, so an hourly look a few seconds early does not skip a turn. */
    private const int EARLY = 300;

    public function __construct(
        private WordPressExtensions $extensions,
        private AddOnJobs $jobs,
        private KeptClaims $claims,
        private ClockInterface $clock,
    ) {}

    public static function hook(): string
    {
        return 'orillacart_run_add_on_schedules';
    }

    public static function recurrence(): string
    {
        return 'hourly';
    }

    public function run(): void
    {
        $now = $this->clock->now()->getTimestamp();
        foreach ($this->extensions->schedules() as $call => $interval) {
            if ($this->claims->claim(ClaimPrefix::AddOnSchedule, $call, $now + $interval->seconds() - self::EARLY, $now)) {
                // One waiting at most: a turn still in the queue when the next is due is that turn.
                $this->jobs->later($call, [], null, 'every:' . hash('xxh128', $call));
            }
        }
    }
}
