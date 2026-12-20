<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Infrastructure\WordPress;

use OrillaCart\Notifications\Application\SendOrderEmails;
use OrillaCart\Notifications\Application\SendQueuedEmail;
use OrillaCart\Shared\WordPress\ScheduledTask;

/**
 * Every day: forgets which email jobs went out a month ago, and the queued emails whose job was given up as long ago.
 */
final readonly class ForgetSentEmails implements ScheduledTask
{
    public function __construct(
        private SendOrderEmails $emails,
        private SendQueuedEmail $queued,
    ) {}

    public static function hook(): string
    {
        return 'orillacart_forget_sent_emails';
    }

    public static function recurrence(): string
    {
        return 'daily';
    }

    public function run(): void
    {
        $this->emails->forgetSent();
        $this->queued->forgetLeft();
    }
}
