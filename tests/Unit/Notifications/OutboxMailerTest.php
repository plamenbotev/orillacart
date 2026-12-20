<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\Dto\EmailAttachment;
use OrillaCart\Notifications\Application\OutboxMailer;
use OrillaCart\Notifications\Application\SendQueuedEmail;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Jobs\TestJobs;
use OrillaCart\Tests\Fixtures\Notifications\InMemoryQueuedMails;
use OrillaCart\Tests\Fixtures\Notifications\InMemorySentEmails;
use OrillaCart\Tests\Fixtures\Notifications\SentMail;
use PHPUnit\Framework\TestCase;

/**
 * Design 79, PLAN 1072: nothing leaves the shop while a transaction is open. An email sent inside one is queued
 * with it and sent once it is kept (F38: a gift card's codes were mailed before its order was saved).
 */
final class OutboxMailerTest extends TestCase
{
    private SentMail $mail;
    private ImmediateTransactions $transactions;
    private TestJobs $jobs;
    private OutboxMailer $outbox;

    protected function setUp(): void
    {
        $this->mail = new SentMail();
        $this->transactions = new ImmediateTransactions();
        $this->jobs = new TestJobs();
        $mails = new InMemoryQueuedMails();
        $sent = new InMemorySentEmails();
        // Every store with the shop's transactions, so a write outside one is refused (PLAN 1190).
        $this->mail->transactions = $this->jobs->transactions = $mails->transactions = $sent->transactions = $this->transactions;
        $this->jobs->with(new SendQueuedEmail($this->mail, $sent, $this->jobs->clock, $this->transactions, $mails));
        $this->outbox = new OutboxMailer($this->mail, $this->transactions, $this->jobs->jobs, $mails, $this->jobs->clock);
    }

    public function testOutsideATransactionAnEmailGoesAtOnce(): void
    {
        self::assertTrue($this->outbox->send(self::email()));

        self::assertSame(['ada@shop.example.org: Your codes'], $this->mail->summary());
        self::assertSame(0, $this->jobs->jobs->pending(SendQueuedEmail::TYPE));
    }

    public function testInsideATransactionItIsQueuedAndSentWholeOnlyAfterwards(): void
    {
        $this->transactions->run(function (): void {
            self::assertTrue($this->outbox->send(self::email()), 'queued counts as taken');
            self::assertSame([], $this->mail->emails, 'nothing leaves while the transaction is open');
        });
        self::assertSame(1, $this->jobs->jobs->pending(SendQueuedEmail::TYPE));

        $this->jobs->runAll();

        self::assertCount(1, $this->mail->emails);
        self::assertEquals(self::email(), $this->mail->emails[0], 'the email as it was sent, its files and all');
        self::assertSame(0, $this->jobs->jobs->unfinished(SendQueuedEmail::TYPE));
    }

    public function testAQueuedEmailTheMailSystemRefusesIsTriedAgain(): void
    {
        $this->mail->accepts = false;
        $this->transactions->run(fn(): bool => $this->outbox->send(self::email()));

        $this->jobs->runAll();

        self::assertSame(1, $this->jobs->jobs->waiting(SendQueuedEmail::TYPE)->unfinished(), 'waits to be tried again');
    }

    public function testTheTestsMailKeepsTheRuleItselfAndARolledBackEmailIsNeverSent(): void
    {
        $this->mail->transactions = $this->transactions;
        try {
            $this->transactions->run(function (): void {
                self::assertTrue($this->mail->send(self::email()));

                throw new \RuntimeException('The gift card could not be saved.');
            });
        } catch (\RuntimeException) {
        }
        $this->transactions->run(fn(): bool => $this->mail->send(self::email()));

        self::assertCount(1, $this->mail->emails, 'only the email of the transaction that was kept');
    }

    private static function email(): Email
    {
        return new Email('ada@shop.example.org', 'Your codes', '<p>ABCD-1234</p>', 'ABCD-1234', 'Shop', 'shop@shop.example.org', kind: 'gift_card', orderNumber: 7, attachments: [new EmailAttachment('card.pdf', "%PDF\x00\xff")]);
    }
}
