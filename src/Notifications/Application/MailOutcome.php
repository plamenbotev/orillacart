<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;

/**
 * What a mail job comes to when its email fails: the one owner of it. One the mail system refused is tried again later;
 * one whose template fails is not, as it would fail the same way (PLAN 1219).
 */
final class MailOutcome
{
    /**
     * @param \Closure(): ?JobOutcome $send sends, and says what the job came to when it is not simply done
     */
    public static function of(\Closure $send): ?JobOutcome
    {
        try {
            return $send();
        } catch (EmailNotWritten $e) {
            return JobOutcome::fail($e->getMessage());
        } catch (EmailNotSent $e) {
            return JobOutcome::retry($e->getMessage());
        }
    }
}
