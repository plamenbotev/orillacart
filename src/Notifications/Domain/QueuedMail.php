<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain;

use Doctrine\ORM\Mapping as ORM;

/**
 * An email sent while a transaction was open, kept until its job sends it (OutboxMailer, PLAN 1148). The email,
 * its recipient, its body with any codes and its files, is sealed in its column, so neither a copy of the database
 * nor the jobs screens show it: the job holds only this row's id. Removed once sent; one whose job was given up is
 * forgotten after a month, as the failed job is. Its recipient is marked as the shop's problems are
 * (LoggedText::aboutMark()), a signature only this site can make, so erasing them finds it.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'queued_mail')]
#[ORM\Index(name: 'queued_mail_at', columns: ['queued_at'])]
#[ORM\Index(name: 'queued_mail_about', columns: ['about'])]
class QueuedMail
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * @param array<string, mixed> $email the email as SendQueuedEmail writes it
     */
    public function __construct(
        #[ORM\Column(type: 'sealed_json')]
        private array $email,
        #[ORM\Column]
        private \DateTimeImmutable $queuedAt,
        /** The recipient's mark; empty where the site's key could not be read. */
        #[ORM\Column(length: 16, options: ['default' => ''])]
        private string $about = '',
    ) {}

    public function id(): int
    {
        return $this->id ?? throw new \LogicException('The queued email was not saved.');
    }

    /** @return array<string, mixed> */
    public function email(): array
    {
        return $this->email;
    }

    public function queuedAt(): \DateTimeImmutable
    {
        return $this->queuedAt;
    }

    public function about(): string
    {
        return $this->about;
    }
}
