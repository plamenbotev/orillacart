<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

/** How a job that ends in an email is run: in the mail lane, and tried again after 1, 4, 16 and 64 minutes. */
trait TriesAsMail
{
    public static function queue(): string
    {
        return 'mail';
    }

    public function maxAttempts(): int
    {
        return 5;
    }

    public function retryAfter(int $attempt): int
    {
        return 60 * 4 ** ($attempt - 1);
    }

    public function lockSeconds(): int
    {
        return 120;
    }
}
