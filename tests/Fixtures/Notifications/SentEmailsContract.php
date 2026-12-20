<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OrillaCart\Notifications\Domain\SentEmail;
use OrillaCart\Notifications\Domain\SentEmails;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the emails sent does, MySQL's and the tests' alike (PLAN 1160): a mark remembered once, so
 * the email is not sent again; the old ones forgotten; and every change in one of the shop's transactions.
 */
abstract class SentEmailsContract extends TestCase
{
    /** Marks no job writes. */
    protected const string MARK = 'contract-1160:';

    abstract protected function sentEmails(): SentEmails;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testAMarkIsRememberedOnce(): void
    {
        $sent = $this->sentEmails();
        self::assertFalse($sent->wasSent(self::MARK . 'one'));
        $this->remembered('one', '1990-01-01 10:00:00');
        $this->forget();

        self::assertTrue($sent->wasSent(self::MARK . 'one'));
        self::assertFalse($sent->wasSent(self::MARK . 'two'));

        // As another request would: its own copy, not the one this one loaded.
        $this->forget();
        $this->expectException(UniqueConstraintViolationException::class);
        $this->remembered('one', '1990-01-02 10:00:00');
    }

    public function testTheOldOnesAreForgotten(): void
    {
        $sent = $this->sentEmails();
        $this->remembered('old', '1990-01-01 09:59:59');
        $this->remembered('edge', '1990-01-01 10:00:00');
        $this->remembered('new', '1990-02-01 10:00:00');
        self::assertTrue($sent->wasSent(self::MARK . 'old'));

        self::assertSame(1, $this->inTransaction(static fn(): int => $sent->forgetBefore(new \DateTimeImmutable('1990-01-01 12:00:00 Europe/Sofia'))), 'before the moment, in whatever zone it is given');
        self::assertSame([false, true, true], [$sent->wasSent(self::MARK . 'old'), $sent->wasSent(self::MARK . 'edge'), $sent->wasSent(self::MARK . 'new')], 'the loaded one too; the moment itself is kept');
    }

    /** A mark is remembered and forgotten in one of the shop's transactions only. */
    public function testAWriteNeedsATransaction(): void
    {
        $sent = $this->sentEmails();
        $this->remembered('kept', '1990-01-01 10:00:00');
        $refused = 0;
        foreach ([static fn() => $sent->remember(new SentEmail(self::MARK . 'outside', new \DateTimeImmutable('1990-01-01 10:00:00 UTC'))), static fn() => $sent->forgetBefore(new \DateTimeImmutable('1991-01-01 UTC'))] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }
        $this->forget();

        self::assertSame(2, $refused, 'every write outside a transaction is refused');
        self::assertSame([false, true], [$this->sentEmails()->wasSent(self::MARK . 'outside'), $this->sentEmails()->wasSent(self::MARK . 'kept')], 'nothing kept, nothing taken away');
    }

    private function remembered(string $mark, string $at): void
    {
        $sent = $this->sentEmails();
        $this->inTransaction(static fn() => $sent->remember(new SentEmail(self::MARK . $mark, new \DateTimeImmutable($at . ' UTC'))));
    }
}
