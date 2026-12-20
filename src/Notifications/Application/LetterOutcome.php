<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Notifications\Application\Dto\Email;

/**
 * What a mail job's letter came to (PLAN 1219): one whose template failed is not tried again, as it would fail the
 * same way; one the mail system refused is tried again later; one sent is done. The one owner of that decision for
 * the jobs that write and send a letter themselves.
 */
final class LetterOutcome
{
    /**
     * @param \Closure(): Email $write   writes the letter (EmailWriter::write())
     * @param string            $refused what the job's log says when the mail system refused it
     *
     * @return JobOutcome|null null when it was sent
     */
    public static function of(\Closure $write, Mailer $mailer, string $refused): ?JobOutcome
    {
        try {
            $letter = $write();
        } catch (EmailNotWritten $e) {
            return JobOutcome::fail($e->getMessage());
        }

        return $mailer->send($letter) ? null : JobOutcome::retry($refused);
    }
}
