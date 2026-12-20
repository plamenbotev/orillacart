<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Notifications;

use OrillaCart\Notifications\Domain\QueuedMail;
use OrillaCart\Notifications\Domain\QueuedMails;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the emails waiting to be sent does, MySQL's and the tests' alike (PLAN 1160): an email kept
 * with its id as it was written, forgotten once sent, those to an erased person forgotten by their mark, the old
 * ones forgotten, the loaded copies too, and every change in one of the shop's transactions.
 */
abstract class QueuedMailsContract extends TestCase
{
    abstract protected function queuedMails(): QueuedMails;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** Forgets what was loaded: the next read is the store's. */
    abstract protected function forget(): void;

    public function testAnEmailIsKeptAsWrittenUntilItIsSent(): void
    {
        $mails = $this->queuedMails();
        $email = ['to' => ['contract-1160@example.com'], 'subject' => 'Your order', 'body' => '<p>Thank you.</p>', 'headers' => ['Reply-To: shop@example.com']];
        $id = $this->kept(new QueuedMail($email, new \DateTimeImmutable('1990-01-01 10:00:00 UTC'), 'markone'));
        $this->forget();

        $found = self::found($mails->find($id));
        self::assertSame([$id, $email, 'markone', '1990-01-01 10:00:00'], [$found->id(), $found->email(), $found->about(), $found->queuedAt()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);
        self::assertNull($mails->find($id + 1_000_000));

        $this->inTransaction(static fn() => $mails->forget($id));
        self::assertNull($mails->find($id), 'not even the copy loaded before');
    }

    public function testThoseToAnErasedPersonAndTheOldOnesAreForgotten(): void
    {
        $mails = $this->queuedMails();
        $mark = substr(bin2hex(random_bytes(8)), 0, 16);
        $one = $this->kept(new QueuedMail(['subject' => 'One'], new \DateTimeImmutable('2030-01-01 10:00:00 UTC'), $mark));
        $two = $this->kept(new QueuedMail(['subject' => 'Two'], new \DateTimeImmutable('2030-01-01 10:00:00 UTC'), $mark));
        $other = $this->kept(new QueuedMail(['subject' => 'Other'], new \DateTimeImmutable('2030-01-01 10:00:00 UTC'), 'someone-else'));
        $old = $this->kept(new QueuedMail(['subject' => 'Old'], new \DateTimeImmutable('1990-01-01 09:59:59 UTC')));
        $edge = $this->kept(new QueuedMail(['subject' => 'Edge'], new \DateTimeImmutable('1990-01-01 10:00:00 UTC')));
        $this->forget();
        self::found($mails->find($one));

        self::assertSame(2, $this->inTransaction(static fn(): int => $mails->forgetAbout($mark)));
        self::assertSame([null, null], [$mails->find($one), $mails->find($two)], 'the loaded copy too');
        self::assertNotNull($mails->find($other));
        self::assertSame(1, $this->inTransaction(static fn(): int => $mails->forgetBefore(new \DateTimeImmutable('1990-01-01 12:00:00 Europe/Sofia'))), 'before the moment, in whatever zone it is given');
        self::assertNull($mails->find($old));
        self::assertNotNull($mails->find($edge), 'the moment itself is kept');
        $this->inTransaction(static fn() => $mails->forget($other));
        $this->inTransaction(static fn() => $mails->forget($edge));
    }

    /** An email is kept and forgotten in one of the shop's transactions only: it goes with the data it is about. */
    public function testAWriteNeedsATransaction(): void
    {
        $mails = $this->queuedMails();
        $id = $this->kept(new QueuedMail(['subject' => 'Kept'], new \DateTimeImmutable('1990-01-01 10:00:00 UTC'), 'markkept'));
        $refused = 0;
        foreach ([static fn() => $mails->keep(new QueuedMail(['subject' => 'Outside'], new \DateTimeImmutable('1990-01-01 10:00:00 UTC'), 'markout')), static fn() => $mails->forget($id), static fn() => $mails->forgetAbout('markkept'), static fn() => $mails->forgetBefore(new \DateTimeImmutable('1991-01-01 UTC'))] as $write) {
            try {
                $write();
            } catch (\LogicException) {
                ++$refused;
            }
        }
        $this->forget();

        self::assertSame(4, $refused, 'every write outside a transaction is refused');
        self::assertNotNull($mails->find($id), 'nothing was taken away');
        self::assertSame(0, $this->inTransaction(static fn(): int => $mails->forgetAbout('markout')), 'nothing was kept');
        $this->inTransaction(static fn() => $mails->forget($id));
    }

    private function kept(QueuedMail $mail): int
    {
        $mails = $this->queuedMails();
        $id = $this->inTransaction(static fn(): int => $mails->keep($mail));
        self::assertIsInt($id);
        self::assertSame($id, $mail->id());

        return $id;
    }

    private static function found(?QueuedMail $found): QueuedMail
    {
        self::assertNotNull($found, 'kept, and found');

        return $found;
    }
}
