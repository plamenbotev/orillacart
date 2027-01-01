<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\EmailNotWritten;
use OrillaCart\Notifications\Application\MailedOnce;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Notifications\InMemorySentEmails;
use OrillaCart\Tests\Fixtures\Notifications\SentMail;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** A mail job's letter: not written is not tried again, refused is, sent is done (PLAN 1219), and goes once (PLAN 1564). */
final class MailedOnceTest extends TestCase
{
    public function testWhatALetterComesTo(): void
    {
        $mail = new SentMail();
        $sent = new InMemorySentEmails();
        $sent->transactions = $transactions = new ImmediateTransactions();
        $once = new MailedOnce($sent, $mail, new MockClock('2030-01-01'), $transactions, new MemoryLogger());
        $letter = static fn(): Email => new Email('ada@example.com', 'Hi', '<p>Hi</p>', 'Hi', 'Shop', 'shop@shop.dev', null, 'test');
        $job = static fn(int $version): QueuedJob => new QueuedJob('7', 'mail', 'test', null, [], $version, 1);

        $broken = $once->letter($job(1), static fn(): Email => throw new EmailNotWritten('The template has an error.'), 'refused');
        self::assertSame('The template has an error.', $broken->error);
        self::assertTrue($broken->isFailure(), 'it would fail the same way');

        $mail->accepts = false;
        $refused = $once->letter($job(1), $letter, 'The link was not sent: the mail system refused it.');
        self::assertTrue($refused->isRetry());
        self::assertSame('The link was not sent: the mail system refused it.', $refused->error);

        $mail->accepts = true;
        self::assertTrue($once->letter($job(1), $letter, 'refused')->isDone());
        self::assertTrue($once->letter($job(1), $letter, 'refused')->isDone(), 'its worker stopped before the job was settled');
        self::assertCount(1, $mail->emails, 'and it is not sent again');
        $once->letter($job(2), $letter, 'refused');
        self::assertCount(2, $mail->emails, 'asked for again, it is a letter of its own');
    }
}
