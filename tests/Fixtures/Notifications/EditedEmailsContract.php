<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Notifications\Domain\EditedEmail;
use OrillaCart\Notifications\Domain\EditedEmails;
use OrillaCart\Notifications\Domain\Layout\EmailLayout;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the emails the shop wrote does, MySQL's and the tests' alike: one per name, found with every piece
 * as it was saved; all of them by name; an edit kept; and every change in one of the shop's transactions.
 */
abstract class EditedEmailsContract extends TestCase
{
    /** Names no email has. */
    protected const string PREFIX = 'contract-1372-';

    abstract protected function emails(): EditedEmails;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testAnEmailIsFoundAsItWasSavedAndAllAreByName(): void
    {
        $this->saved('shipped', 'On its way — 🚚');
        $this->saved('cancelled', 'Called off');
        $this->forget();
        $emails = $this->emails();

        $found = self::found($emails->find(self::PREFIX . 'shipped'));
        self::assertSame('On its way — 🚚', $found->layout()->subject);
        self::assertSame(self::pieces(), $found->layout()->toArray(), 'every field of every piece, in its order');
        self::assertNull($emails->find(self::PREFIX . 'refunded'));
        $own = array_filter($emails->all(), static fn(EditedEmail $email): bool => str_starts_with($email->name(), self::PREFIX));
        self::assertSame(['cancelled', 'shipped'], array_values(array_map(static fn(EditedEmail $email): string => substr($email->name(), \strlen(self::PREFIX)), $own)));
    }

    public function testAnEditIsKeptAndAnEmailRemoved(): void
    {
        $emails = $this->emails();
        $this->saved('shipped', 'On its way');
        $this->forget();

        $found = self::found($emails->find(self::PREFIX . 'shipped'));
        $found->change(EmailLayout::from('Sent', [['type' => 'line']]), new \DateTimeImmutable('2030-02-01 10:00:00 UTC'), 7);
        $this->inTransaction(static fn() => $emails->save($found));
        $this->forget();
        $found = self::found($emails->find(self::PREFIX . 'shipped'));
        self::assertSame(['Sent', [['type' => 'line']], '2030-02-01 10:00:00'], [$found->layout()->subject, $found->layout()->toArray(), $found->updatedAt()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        $this->inTransaction(static fn() => $emails->remove($found));
        $this->forget();
        self::assertNull($emails->find(self::PREFIX . 'shipped'));
    }

    public function testANameIsOneEmails(): void
    {
        $this->saved('shipped', 'On its way');
        // As another request would: its own copy, not the one this one loaded.
        $this->forget();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->saved('shipped', 'Again');
    }

    /** An email is saved and removed in one of the shop's transactions only, as the real store flushes. */
    public function testAWriteNeedsATransaction(): void
    {
        $emails = $this->emails();
        $this->saved('kept', 'Kept');
        $kept = self::found($emails->find(self::PREFIX . 'kept'));
        $refused = 0;
        foreach ([static fn() => $emails->save(self::email('outside', 'Outside')), static fn() => $emails->remove($kept)] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }
        $this->forget();

        self::assertSame(2, $refused, 'a save and a remove outside a transaction are refused');
        self::assertNotNull($this->emails()->find(self::PREFIX . 'kept'));
        self::assertNull($this->emails()->find(self::PREFIX . 'outside'));
    }

    private function saved(string $name, string $subject): void
    {
        $emails = $this->emails();
        $this->inTransaction(static fn() => $emails->save(self::email($name, $subject)));
    }

    private static function email(string $name, string $subject): EditedEmail
    {
        return new EditedEmail(self::PREFIX . $name, EmailLayout::from($subject, self::pieces()), new \DateTimeImmutable('2030-01-01 10:00:00 UTC'), null);
    }

    /** @return list<array<string, mixed>> */
    private static function pieces(): array
    {
        return [
            ['type' => 'heading', 'text' => 'Hello <strong>{first_name}</strong>', 'level' => 1],
            ['type' => 'columns', 'columns' => [[['type' => 'text', 'text' => 'Лампа']], [['type' => 'space', 'height' => 20]]]],
        ];
    }

    private static function found(?EditedEmail $found): EditedEmail
    {
        self::assertNotNull($found, 'saved, and found');

        return $found;
    }
}
