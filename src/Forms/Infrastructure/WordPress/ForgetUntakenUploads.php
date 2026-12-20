<?php

declare(strict_types=1);

namespace OrillaCart\Forms\Infrastructure\WordPress;

use OrillaCart\Forms\Application\FormUploads;
use OrillaCart\Forms\Application\TemporaryUploads;
use OrillaCart\Shared\WordPress\ScheduledTask;
use Psr\Clock\ClockInterface;

/**
 * Every day: deletes the files shoppers sent that no order took, once they are old, and the temporary copies a
 * request that failed on the way left behind; only this site's, named for it, since every site of the host
 * shares the temporary directory.
 */
final readonly class ForgetUntakenUploads implements ScheduledTask
{
    public function __construct(
        private FormUploads $uploads,
        private TemporaryUploads $temporaries,
        private ClockInterface $clock,
    ) {}

    public static function hook(): string
    {
        return 'orillacart_forget_untaken_uploads';
    }

    public static function recurrence(): string
    {
        return 'daily';
    }

    public function run(): void
    {
        while ($this->uploads->forgetUntaken() > 0);
        $left = glob(sys_get_temp_dir() . '/' . $this->temporaries->prefix() . '*');
        foreach ($left === false ? [] : $left as $file) {
            if (is_file($file) && filemtime($file) < $this->clock->now()->getTimestamp() - HOUR_IN_SECONDS) {
                wp_delete_file($file);
            }
        }
    }
}
