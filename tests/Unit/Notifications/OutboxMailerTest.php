<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Extension\Background\Jobs;
use OrillaCart\Jobs\Application\Dto\StartedJob;
use OrillaCart\Newsletter\Domain\SignUp;
use OrillaCart\Newsletter\Domain\SignUpSource;
use OrillaCart\Newsletter\Domain\Subscriber;
use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\Dto\EmailAttachment;
use OrillaCart\Notifications\Application\Dto\SubscriberMail;
use OrillaCart\Notifications\Application\MailedOnce;
use OrillaCart\Notifications\Application\OutboxMailer;
use OrillaCart\Notifications\Application\SendQueuedEmail;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Jobs\TestJobs;
use OrillaCart\Tests\Fixtures\Newsletter\InMemorySubscribers;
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
    private InMemorySubscribers $subscribers;
    private InMemorySentEmails $sent;
    private InMemoryQueuedMails $mails;

    protected function setUp(): void
    {
        $this->mail = new SentMail();
        $this->transactions = new ImmediateTransactions();
        $this->jobs = new TestJobs();
        $this->subscribers = new InMemorySubscribers();
        $this->mails = new InMemoryQueuedMails();
        $this->sent = new InMemorySentEmails();
        // Every store with the shop's transactions, so a write outside one is refused (PLAN 1190).
        $this->mail->transactions = $this->jobs->transactions = $this->mails->transactions = $this->sent->transactions = $this->transactions;
        $this->jobs->with($this->handler(self::createStub(Jobs::class)));
        $this->outbox = new OutboxMailer($this->mail, $this->transactions, $this->jobs->jobs, $this->mails, $this->jobs->clock, $this->subscribers);
    }

    private function handler(Jobs $jobs): SendQueuedEmail
    {
        return new SendQueuedEmail($this->mail, new MailedOnce($this->sent, $this->mail, $this->jobs->clock, $this->transactions, $this->jobs->logger), $this->jobs->clock, $this->transactions, $this->mails, $this->subscribers, $jobs);
    }

    public function testEachAttemptAsksAgainAndAWithdrawalEndsRetriesWithoutASentMark(): void
    {
        $jobs = $this->createMock(Jobs::class);
        $jobs->expects(self::once())->method('push')->with('example_skipped', [51, null]);
        $this->jobs->with($this->handler($jobs));
        $email = self::email(SubscriberMail::from('example_skipped', [51, null]));
        $reader = new Subscriber($email->to, new SignUp('Ada', '', 'Send me news.', SignUpSource::Checkout, $this->jobs->clock->now(), null, false));
        $this->subscribers->save($reader);
        $this->transactions->run(fn(): bool => $this->outbox->send($email));

        $this->mail->accepts = false;
        $this->jobs->runAll();
        self::assertSame(1, $this->jobs->jobs->unfinished(SendQueuedEmail::TYPE));

        $reader->unsubscribe($this->jobs->clock->now());
        $this->subscribers->save($reader);
        $this->mail->accepts = true;
        $this->jobs->clock->sleep(61);
        $this->jobs->runAll();
        self::assertSame([], $this->mail->emails);
        self::assertSame([], $this->mails->mails);
        self::assertSame([], $this->sent->sent);
        self::assertSame(0, $this->jobs->jobs->unfinished(SendQueuedEmail::TYPE));
    }

    public function testOnlyMailThatAsksForASubscriberNeedsOne(): void
    {
        $only = self::email(SubscriberMail::from(null, []))->with([]);
        self::assertFalse($this->outbox->send($only));
        $this->transactions->run(function () use ($only): void {
            self::assertTrue($this->outbox->send($only));
            self::assertTrue($this->outbox->send(self::email()));
        });
        $this->jobs->runAll();
        self::assertEquals([self::email()], $this->mail->emails);
        self::assertCount(1, $this->sent->sent);
        self::assertSame([], $this->mails->mails);
    }

    public function testADamagedConditionCannotTurnIntoUnconditionalMail(): void
    {
        $payload = SendQueuedEmail::payload(self::email());
        foreach ([null, [], ['job' => 'example_skipped', 'arguments' => ['secret']]] as $condition) {
            self::assertNull(SendQueuedEmail::email(['subscribers' => $condition] + $payload));
        }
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

    /** PLAN 1564: the worker stopped after the mail went: its row was gone, and the job was reported as a mail never sent. */
    public function testAJobRunAgainAfterItsMailWentIsDone(): void
    {
        $this->transactions->run(fn(): bool => $this->outbox->send(self::email()));
        $job = $this->jobs->queue->claim([], 'dies', $this->jobs->clock->now(), static fn(string $type): StartedJob => new StartedJob($type, 300))[0];
        self::assertTrue($this->handler(self::createStub(Jobs::class))->handle($job)->isDone());

        $this->jobs->clock->sleep(301);
        $this->jobs->runAll();

        self::assertCount(1, $this->mail->emails);
        self::assertSame(0, $this->jobs->jobs->unfinished(SendQueuedEmail::TYPE), 'neither waiting nor failed');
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

    private static function email(?SubscriberMail $subscribers = null): Email
    {
        return new Email('ada@shop.example.org', 'Your codes', '<p>ABCD-1234</p>', 'ABCD-1234', 'Shop', 'shop@shop.example.org', kind: 'gift_card', orderNumber: 7, attachments: [new EmailAttachment('card.pdf', "%PDF\x00\xff")], subscribers: $subscribers);
    }
}
