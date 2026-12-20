<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Domain\SentEmail;
use OrillaCart\Notifications\Domain\SentEmails;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

/** Keeps the emails sent in memory; given the shop's transactions, a write outside one is refused as MySQL's is (PLAN 1160). */
final class InMemorySentEmails implements SentEmails
{
    use WrittenInTransactions;

    /** @var array<string, SentEmail> */
    public array $sent = [];

    public function wasSent(string $job): bool
    {
        return isset($this->sent[$job]);
    }

    public function remember(SentEmail $sent): void
    {
        $this->written('A sent email');
        MappedKeys::refuseDuplicate($sent, $this->sent);
        $this->sent[$sent->job()] = $sent;
    }

    public function forgetBefore(\DateTimeImmutable $before): int
    {
        $this->written('A sent email');
        $kept = array_filter($this->sent, static fn(SentEmail $sent): bool => $sent->sentAt() >= $before);
        $forgotten = \count($this->sent) - \count($kept);
        $this->sent = $kept;

        return $forgotten;
    }
}
