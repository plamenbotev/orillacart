<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Extension\Background\Jobs;
use OrillaCart\Jobs\Application\Dto\FailedJobQuery;
use OrillaCart\Jobs\Application\Dto\FailedJobView;
use OrillaCart\Jobs\Application\Dto\JobOutcome;
use OrillaCart\Jobs\Application\Dto\QueuedJob;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\JobOverview;
use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\Dto\EmailAttachment;
use OrillaCart\Notifications\Application\MailedOnce;
use OrillaCart\Notifications\Application\OutboxMailer;
use OrillaCart\Notifications\Application\SendQueuedEmail;
use OrillaCart\Notifications\Infrastructure\Privacy\ForgetQueuedEmails;
use OrillaCart\Shared\Security\ShownRights;
use OrillaCart\Shared\Security\Signatures;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Jobs\TestJobs;
use OrillaCart\Tests\Fixtures\Newsletter\InMemorySubscribers;
use OrillaCart\Tests\Fixtures\Notifications\InMemoryQueuedMails;
use OrillaCart\Tests\Fixtures\Notifications\InMemorySentEmails;
use OrillaCart\Tests\Fixtures\Notifications\SentMail;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1148: an email sent inside a transaction was queued with its whole body and files as the job's payload, and
 * the jobs screens (open to staff who may only see the settings) showed it: an address, a gift card's codes, an
 * invoice. The email now waits in its own sealed row and the job names only that row; and the screens show of any
 * job's payload only what its handler allows.
 */
final class QueuedMailShownTest extends TestCase
{
    private const string SECRET = 'GC-SECRET-1234';

    private SentMail $mail;
    private TestJobs $jobs;
    private InMemoryQueuedMails $mails;
    private ImmediateTransactions $transactions;

    protected function setUp(): void
    {
        $this->mail = new SentMail();
        $this->transactions = new ImmediateTransactions();
        $this->jobs = new TestJobs();
        $this->mails = new InMemoryQueuedMails();
        $sent = new InMemorySentEmails();
        // Every store with the shop's transactions, so a write outside one is refused (PLAN 1190).
        $this->mail->transactions = $this->jobs->transactions = $this->mails->transactions = $sent->transactions = $this->transactions;
        $this->jobs->with(new SendQueuedEmail($this->mail, $this->mailedOnce($sent), $this->jobs->clock, $this->transactions, $this->mails, new InMemorySubscribers(), self::createStub(Jobs::class)), self::privateJob());
    }

    public function testTheQueuedJobNamesOnlyTheMailItsRowKeeps(): void
    {
        $outbox = new OutboxMailer($this->mail, $this->transactions, $this->jobs->jobs, $this->mails, $this->jobs->clock, new InMemorySubscribers());

        $this->transactions->run(static fn(): bool => $outbox->send(self::email()));

        $queued = array_values($this->jobs->queue->jobs);
        self::assertCount(1, $queued);
        self::assertSame(['mail' => 1, 'kind' => 'gift_card', 'order' => 1001], $queued[0]['payload'], 'the job holds the row\'s id, what kind of email and its order');
        self::assertCount(1, $this->mails->mails, 'the email waits in its row');

        $this->jobs->runAll();

        self::assertEquals([self::email()], $this->mail->emails, 'sent whole, its files and all');
        self::assertSame([], $this->mails->mails, 'and its row is gone once it went');
    }

    public function testAPersonErasedIsNotWrittenToAfterwards(): void
    {
        $signatures = new Signatures('site-key');
        $queued = new SendQueuedEmail($this->mail, $this->mailedOnce(new InMemorySentEmails()), $this->jobs->clock, $this->transactions, $this->mails, new InMemorySubscribers(), self::createStub(Jobs::class));
        $outbox = new OutboxMailer($this->mail, $this->transactions, $this->jobs->jobs, $this->mails, $this->jobs->clock, new InMemorySubscribers(), $signatures);
        $this->transactions->run(static fn(): bool => $outbox->send(self::email()));
        $this->transactions->run(static fn(): bool => $outbox->send(new Email('grace@example.com', 'Hello', '<p>Hi</p>', 'Hi', 'Shop', 'shop@example.com')));

        new ForgetQueuedEmails($queued, $signatures)->erasedPerson('Ada@Example.com');
        $this->jobs->runAll();

        self::assertSame(['grace@example.com: Hello'], $this->mail->summary(), 'only the one to the person kept');
        self::assertSame([], $this->mails->mails);
    }

    public function testTheFailedJobsListShowsOfAPayloadOnlyWhatItsHandlerAllows(): void
    {
        // A mail job queued before PLAN 1148 holds the whole email; a job of a type that says nothing of its payload.
        $this->failed(SendQueuedEmail::TYPE, null, SendQueuedEmail::payload(self::email()));
        $this->failed('test.private', 'confirm:ada@example.com', ['email' => 'ada@example.com', 'token' => 'link-token']);

        $page = new JobOverview($this->jobs->queue, $this->jobs->queue->failed, $this->jobs, $this->jobs->workers, $this->jobs->jobs, $this->jobs->clock)->failed(new FailedJobQuery());

        $shown = (string) json_encode($page);
        foreach (['ada@example.com', self::SECRET, '12 Analytical Way', 'link-token', base64_encode('%PDF invoice')] as $private) {
            self::assertStringNotContainsString($private, $shown);
        }
        $byType = array_column(array_map(static fn(FailedJobView $job): array => ['type' => $job->type, 'job' => $job], $page->jobs), 'job', 'type');
        self::assertSame(['kind' => 'gift_card', 'order' => 1001], $byType[SendQueuedEmail::TYPE]->payload);
        self::assertTrue($byType[SendQueuedEmail::TYPE]->payloadShown);
        self::assertSame('Order #1001: gift card email', $byType[SendQueuedEmail::TYPE]->about);
        self::assertFalse($byType['test.private']->payloadShown);
        self::assertSame([], $byType['test.private']->payload);
        self::assertNull($byType['test.private']->uniqueKey);
        self::assertSame([], ShownRights::of($page), 'what is left needs no right beyond the route\'s');
    }

    /** @param array<string, mixed> $payload */
    private function failed(string $type, ?string $key, array $payload): void
    {
        $this->jobs->queue->failed->add(new FailedJobView('', 'mail', $type, $key, $payload, 'The mail system refused the email.', 5, '2030-01-01T12:00:00+00:00'));
    }

    private function mailedOnce(InMemorySentEmails $sent): MailedOnce
    {
        return new MailedOnce($sent, $this->mail, $this->jobs->clock, $this->transactions, $this->jobs->logger);
    }

    private static function email(): Email
    {
        return new Email('ada@example.com', 'Your order #1001', '<p>Ada Lovelace, 12 Analytical Way. Gift card code ' . self::SECRET . '</p>', 'Ada', 'Shop', 'shop@example.com', null, 'gift_card', 1001, [new EmailAttachment('invoice-1001.pdf', '%PDF invoice')]);
    }

    private static function privateJob(): JobHandler
    {
        return new class implements JobHandler {
            public static function type(): string
            {
                return 'test.private';
            }

            public static function queue(): string
            {
                return 'mail';
            }

            public function maxAttempts(): int
            {
                return 1;
            }

            public function retryAfter(int $attempt): int
            {
                return 60;
            }

            public function lockSeconds(): int
            {
                return 60;
            }

            public function handle(QueuedJob $job): JobOutcome
            {
                return JobOutcome::done();
            }

            public function describe(array $payload, ?string $uniqueKey): string
            {
                return 'Email confirmation link';
            }
        };
    }
}
