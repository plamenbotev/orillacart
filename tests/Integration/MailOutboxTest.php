<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Jobs\Application\JobRunner;
use OrillaCart\Jobs\Application\Jobs;
use OrillaCart\Notifications\Application\Dto\Email;
use OrillaCart\Notifications\Application\Mailer;
use OrillaCart\Notifications\Application\OutboxMailer;
use OrillaCart\Notifications\Application\SendQueuedEmail;
use OrillaCart\Notifications\Infrastructure\WordPress\WordPressMailer;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\Doctrine\DatabaseConfig;
use OrillaCart\Platform\Doctrine\DoctrineTransactions;
use OrillaCart\Platform\Doctrine\EntityManagerFactory;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Log\NullLogger;

/**
 * Design 79, PLAN 1072, on the database: an email sent while a transaction is open is queued in it, so a rollback
 * takes it away with the data it was about, and nothing reaches the mail system. One kept is sent by its job.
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

    private static function email(string $subject): Email
    {
        return new Email(self::TO, $subject, '<p>Hello</p>', 'Hello', 'Shop', 'shop@shop.example.org', kind: 'outbox_test');
    }

    private function forget(): void
    {
        $this->sent = [];
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $wpdb->query((string) $wpdb->prepare('DELETE FROM %i WHERE type = %s', $wpdb->prefix . 'orillacart_jobs', SendQueuedEmail::TYPE));
    }

    /** The shop's mail outbox, on WordPress's mail, with transactions on the shop's database handle. */
    private function mailer(): Mailer
    {
        return new OutboxMailer(new WordPressMailer(new NullLogger()), $this->transactions(), $this->jobs());
    }

    private function transactions(): Transactions
    {
        return $this->transactions ??= new DoctrineTransactions(new EntityManagerFactory(DatabaseConfig::fromWordPress(), new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION))->create(), new AfterCommit());
    }

    private function jobs(): Jobs
    {
        $jobs = self::kernel()->container()->get(Jobs::class);
        self::assertInstanceOf(Jobs::class, $jobs);

        return $jobs;
    }
}
