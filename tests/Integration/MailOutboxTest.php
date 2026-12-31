<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Newsletter\Infrastructure\Doctrine\DoctrineSubscriberRepository;
use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\Mailer;
use OrillaCart\Notifications\Application\OutboxMailer;
use OrillaCart\Notifications\Application\SendQueuedEmail;
use OrillaCart\Notifications\Infrastructure\Doctrine\DoctrineQueuedMails;
use OrillaCart\Notifications\Infrastructure\WordPress\WordPressMailer;
use OrillaCart\Platform\Doctrine\DoctrineLoadedEntities;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\NativeClock;

/**
 * Design 79, PLAN 1072, on the database: an email sent while a transaction is open is queued in it, so a rollback
 * takes it away with the data it was about, and nothing reaches the mail system. One kept is sent by its job.
 * The email waits sealed in its own row, and the job names only the row (PLAN 1148).
 */
final class MailOutboxTest extends RestTestCase
{
    private const string TO = 'outbox-test@shop.example.org';

    /** @var list<string> */
    private array $sent = [];
    private ?Transactions $transactions = null;

    protected function setUp(): void
    {
        parent::setUp();
        add_filter('pre_wp_mail', [$this, 'caught'], 10, 2);
        add_filter('orillacart_undeliverable_address', '__return_false');
        $this->forget();
    }

    protected function tearDown(): void
    {
        remove_filter('pre_wp_mail', [$this, 'caught']);
        remove_filter('orillacart_undeliverable_address', '__return_false');
        $this->forget();
        parent::tearDown();
    }

    public function caught(mixed $short, mixed $mail): bool
    {
        $this->sent[] = \is_array($mail) && \is_string($mail['subject'] ?? null) ? $mail['subject'] : '';

        return true;
    }

    public function testAnEmailOfATransactionRolledBackIsNeverSent(): void
    {
        try {
            $this->transactions()->run(function (): void {
                self::assertTrue($this->mailer()->send(self::email('Your gift card codes')), 'taken, to be sent once kept');

                throw new \RuntimeException('The order could not be saved.');
            });
        } catch (\RuntimeException) {
        }

        self::assertSame([], $this->sent, 'nothing reached the mail system');
        self::assertSame(0, $this->jobs()->pending(SendQueuedEmail::TYPE), 'nor waits to');
    }

    public function testAnEmailOfATransactionKeptIsQueuedWithItAndSentOutsideOneAtOnce(): void
    {
        $this->transactions()->run(function (): void {
            $this->mailer()->send(self::email('Kept'));
            self::assertSame([], $this->sent, 'not while the transaction is open');
        });
        self::assertSame(1, $this->jobs()->pending(SendQueuedEmail::TYPE), 'queued with the transaction');

        $this->mailer()->send(self::email('Outside'));

        self::assertSame(['Outside'], $this->sent, 'outside a transaction an email goes at once');

        $runner = self::kernel()->container()->get(JobRunner::class);
        self::assertInstanceOf(JobRunner::class, $runner);
        $runner->work(['mail'], 10, 'test');
        self::assertSame(['Outside', 'Kept'], $this->sent, 'the one kept is sent by the shop\'s worker');
        self::assertSame(0, $this->jobs()->pending(SendQueuedEmail::TYPE));
    }

    public function testTheQueuedEmailIsKeptSealedAndItsJobNamesOnlyItsRow(): void
    {
        $this->transactions()->run(function (): void {
            $this->mailer()->send(new Email(self::TO, 'Your codes', '<p>GC-SEALED-4242</p>', 'GC-SEALED-4242', 'Shop', 'shop@shop.example.org', kind: 'outbox_test', orderNumber: 4242));
        });

        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $payload = (string) $wpdb->get_var((string) $wpdb->prepare('SELECT payload FROM %i WHERE type = %s', $wpdb->prefix . 'orillacart_jobs', SendQueuedEmail::TYPE));
        $job = json_decode($payload, true);
        self::assertIsArray($job);
        self::assertSame(['mail', 'kind', 'order'], array_keys($job), 'the job names the row, the kind of email and its order');
        self::assertIsInt($job['mail']);
        $kept = (string) $wpdb->get_var((string) $wpdb->prepare('SELECT email FROM %i WHERE id = %d', $wpdb->prefix . 'orillacart_queued_mail', $job['mail']));
        self::assertNotSame('', $kept, 'the email waits in its row');
        foreach ([self::TO, 'GC-SEALED-4242', 'Your codes'] as $plain) {
            self::assertStringNotContainsString($plain, $kept, 'sealed in the database');
        }

        $runner = self::kernel()->container()->get(JobRunner::class);
        self::assertInstanceOf(JobRunner::class, $runner);
        $runner->work(['mail'], 10, 'test');

        self::assertSame(['Your codes'], $this->sent);
        self::assertNull($wpdb->get_var((string) $wpdb->prepare('SELECT id FROM %i WHERE id = %d', $wpdb->prefix . 'orillacart_queued_mail', $job['mail'])), 'its row is gone once it went');
    }

    private static function email(string $subject): Email
    {
        return new Email(self::TO, $subject, '<p>Hello</p>', 'Hello', 'Shop', 'shop@shop.example.org', kind: 'outbox_test');
    }

    private function forget(): void
    {
        $this->sent = [];
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $wpdb->query((string) $wpdb->prepare("DELETE q FROM %i q JOIN %i j ON j.type = %s AND JSON_EXTRACT(j.payload, '$.mail') = q.id", $wpdb->prefix . 'orillacart_queued_mail', $wpdb->prefix . 'orillacart_jobs', SendQueuedEmail::TYPE));
        $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE type = %s', $wpdb->prefix . 'orillacart_jobs', SendQueuedEmail::TYPE));
    }

    /** The shop's mail outbox, on WordPress's mail, with the shop's transactions and queued emails. */
    private function mailer(): Mailer
    {
        $entities = new \ReflectionProperty(DoctrineTransactions::class, 'entityManager')->getValue($this->transactions());
        self::assertInstanceOf(EntityManagerInterface::class, $entities);

        $loaded = new DoctrineLoadedEntities($entities);

        return new OutboxMailer(new WordPressMailer(new NullLogger()), $this->transactions(), $this->jobs(), new DoctrineQueuedMails($entities, $loaded), new NativeClock(), new DoctrineSubscriberRepository($entities, $loaded));
    }

    private function transactions(): Transactions
    {
        if ($this->transactions === null) {
            $transactions = self::kernel()->container()->get(Transactions::class);
            self::assertInstanceOf(Transactions::class, $transactions);
            $this->transactions = $transactions;
        }

        return $this->transactions;
    }

    private function jobs(): Jobs
    {
        $jobs = self::kernel()->container()->get(Jobs::class);
        self::assertInstanceOf(Jobs::class, $jobs);

        return $jobs;
    }
}
