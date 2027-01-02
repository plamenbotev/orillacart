<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress;

use OrillaCart\Shared\WordPress\ScheduledTask;

/** A scheduled task that notes each run. */
final class RanTask implements ScheduledTask
{
    public int $runs = 0;

    public static function hook(): string
    {
        return 'orillacart_test_task';
    }

    public static function recurrence(): string
    {
        return 'hourly';
    }

    public function run(): void
    {
        ++$this->runs;
    }
}
