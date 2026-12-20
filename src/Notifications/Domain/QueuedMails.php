<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain;

/**
 * The emails waiting for their job to send them (QueuedMail).
 */
interface QueuedMails
{
    /**
     * Kept in the transaction that is open, so it is kept or dropped with the data it is about.
     *
     * @return int its id, for the job to name
     */
    public function keep(QueuedMail $mail): int;

    public function find(int $id): ?QueuedMail;

    /** Once it was sent. */
    public function forget(int $id): void;

    /**
     * Those to a person erased, by their mark (QueuedMail::about()).
     *
     * @return int how many were forgotten
     */
    public function forgetAbout(string $mark): int;

    /** @return int how many were forgotten */
    public function forgetBefore(\DateTimeImmutable $before): int;
}
