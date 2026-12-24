<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Domain\EditedEmail;
use OrillaCart\Notifications\Domain\EditedEmails;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;

/**
 * Keeps the emails the shop wrote in memory as MySQL does: all of them by name, as its _ci collation orders them, and,
 * given the shop's transactions, a write outside one refused.
 */
final class InMemoryEditedEmails implements EditedEmails
{
    use WrittenInTransactions;

    /** @var array<string, EditedEmail> by name */
    private array $emails = [];

    public function find(string $name): ?EditedEmail
    {
        return $this->emails[$name] ?? null;
    }

    public function all(): array
    {
        $emails = array_values($this->emails);
        usort($emails, static fn(EditedEmail $a, EditedEmail $b): int => MappedKeys::order($a->name(), $b->name()));

        return $emails;
    }

    public function save(EditedEmail $email): void
    {
        $this->written('An email');
        MappedKeys::refuseDuplicate($email, $this->emails);
        $this->emails[$email->name()] = $email;
    }

    public function remove(EditedEmail $email): void
    {
        $this->written('An email');
        unset($this->emails[$email->name()]);
    }
}
