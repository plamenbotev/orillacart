<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Domain\QueuedMail;
use OrillaCart\Notifications\Domain\QueuedMails;
use OrillaCart\Tests\Fixtures\MappedKeys;

final class InMemoryQueuedMails implements QueuedMails
{
    /** @var array<int, QueuedMail> */
    public array $mails = [];
    private int $next = 1;

    public function keep(QueuedMail $mail): int
    {
        MappedKeys::refuseTooLong($mail);
        $id = $this->next++;
        new \ReflectionProperty(QueuedMail::class, 'id')->setValue($mail, $id);
        $this->mails[$id] = $mail;

        return $id;
    }

    public function find(int $id): ?QueuedMail
    {
        return $this->mails[$id] ?? null;
    }

    public function forget(int $id): void
    {
        unset($this->mails[$id]);
    }

    public function forgetAbout(string $mark): int
    {
        $kept = array_filter($this->mails, static fn(QueuedMail $mail): bool => $mail->about() !== $mark);
        $forgotten = \count($this->mails) - \count($kept);
        $this->mails = $kept;

        return $forgotten;
    }

    public function forgetBefore(\DateTimeImmutable $before): int
    {
        $kept = array_filter($this->mails, static fn(QueuedMail $mail): bool => $mail->queuedAt() >= $before);
        $forgotten = \count($this->mails) - \count($kept);
        $this->mails = $kept;

        return $forgotten;
    }
}
