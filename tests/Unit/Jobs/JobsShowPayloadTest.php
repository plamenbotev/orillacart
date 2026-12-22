<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Jobs;

use OrillaCart\Agents\Application\TellAgentOfOrder;
use OrillaCart\Jobs\Application\Dto\FailedJobQuery;
use OrillaCart\Jobs\Application\Dto\FailedJobView;
use OrillaCart\Jobs\Application\JobHandler;
use OrillaCart\Jobs\Application\JobOverview;
use OrillaCart\Jobs\Application\ShowsPayload;
use OrillaCart\Newsletter\Application\SyncSubscriber;
use OrillaCart\Notifications\Application\SendEmailConfirmation;
use OrillaCart\Notifications\Application\SendNewsletterConfirmation;
use OrillaCart\Ordering\Application\RecordTaxes;
use OrillaCart\Packages\Application\ExtensionJobHandler;
use OrillaCart\Platform\WordPress\Extensions\RunAddOnWork;
use OrillaCart\Returns\Application\SendWithdrawalAcknowledgements;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Jobs\TestJobs;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * PLAN 1163: the jobs screens, open to staff who may only see the settings, show of a job's payload and unique key
 * only what its handler allows (ShowsPayload); a handler that said nothing had its failed jobs shown bare. Every
 * handler of the shop's now says what of its payload is plain: ids, kinds and figures, never an address, a name, a
 * token or what an email or an extension's job carries. What it does not allow is hidden, and what a job is for
 * (describe()), which is always shown, names no one either.
 */
final class JobsShowPayloadTest extends TestCase
{
    /** What a payload or a key may hold that the screens must never show. */
    private const array PRIVATE = [
        'email' => 'ada@example.com', 'from' => 'ada@example.com', 'to' => 'grace@example.com', 'confirmation' => 'ada@example.com',
        'name' => 'Ada Lovelace', 'token' => 'link-token-secret', 'session' => 'agent-session-secret', 'reference' => 'tax-reference-secret',
        'arguments' => ['ada@example.com', 'Ada Lovelace'], 'extra' => 'unlisted-secret',
    ];

    public function testEveryJobHandlerOfTheShopSaysWhatOfItsPayloadIsShown(): void
    {
        $silent = [];
        foreach (self::handlers() as $class) {
            if (!is_subclass_of($class, ShowsPayload::class)) {
                $silent[] = $class;
            }
        }

        self::assertSame([], $silent, 'implement ShowsPayload: which of the payload\'s keys are plain, and whether the unique key is');
    }

    /** @param class-string<JobHandler> $class */
    #[DataProvider('everyHandler')]
    public function testAHandlerShowsNoneOfWhatIsPrivate(string $class): void
    {
        // An add-on's job shows what the add-on says (AddOnJobRulesTest), so this one asks the registry.
        $handler = $class === RunAddOnWork::class ? new RunAddOnWork(LoneRegistry::with(new NullLogger())) : new \ReflectionClass($class)->newInstanceWithoutConstructor();
        self::assertInstanceOf(ShowsPayload::class, $handler);
        self::assertInstanceOf(JobHandler::class, $handler);

        $payload = ['order' => 1001] + self::PRIVATE;
        $shown = (string) json_encode([$handler->shownPayload($payload), $handler->describe($payload, '1001')]);

        foreach (self::PRIVATE as $private) {
            foreach ((array) $private as $text) {
                self::assertStringNotContainsString($text, $shown, $class);
            }
        }
    }

    public function testAKeyThatNamesSomeoneIsLeftOut(): void
    {
        self::assertNull(new \ReflectionClass(SyncSubscriber::class)->newInstanceWithoutConstructor()->shownKey('news:ada@example.com'));
        self::assertNull(new \ReflectionClass(SendNewsletterConfirmation::class)->newInstanceWithoutConstructor()->shownKey('confirm:ada@example.com'));
        self::assertNull(new \ReflectionClass(SendEmailConfirmation::class)->newInstanceWithoutConstructor()->shownKey('email-confirmation:x'));
        self::assertNull(new \ReflectionClass(TellAgentOfOrder::class)->newInstanceWithoutConstructor()->shownKey('order:1001:agent-session-secret'));
        self::assertSame('ext:crm:sync', new \ReflectionClass(ExtensionJobHandler::class)->newInstanceWithoutConstructor()->shownKey('ext:crm:sync:ada@example.com'), 'the extension and its job, not the key its script chose');
        self::assertSame('commit:1001', new \ReflectionClass(RecordTaxes::class)->newInstanceWithoutConstructor()->shownKey('commit:1001'));
    }

    public function testTheFailedJobsListShowsOnlyTheKeysAHandlerAllows(): void
    {
        $jobs = new TestJobs();
        $jobs->with(new \ReflectionClass(SendWithdrawalAcknowledgements::class)->newInstanceWithoutConstructor());
        $jobs->queue->failed->add(new FailedJobView('', 'mail', SendWithdrawalAcknowledgements::TYPE, null, ['order' => 1001, 'return' => 7, 'name' => 'Ada Lovelace', 'confirmation' => 'ada@example.com', 'declared_at' => '2030-01-01T12:00:00+00:00'], 'The mail system refused the email.', 5, '2030-01-01T12:00:00+00:00'));

        $page = new JobOverview($jobs->queue, $jobs->queue->failed, $jobs, $jobs->workers, $jobs->jobs, $jobs->clock)->failed(new FailedJobQuery());

        self::assertTrue($page->jobs[0]->payloadShown);
        self::assertSame(['order' => 1001, 'return' => 7, 'declared_at' => '2030-01-01T12:00:00+00:00'], $page->jobs[0]->payload, 'the name and the address are hidden');
    }

    /** @return iterable<string, array{class-string<JobHandler>}> */
    public static function everyHandler(): iterable
    {
        foreach (self::handlers() as $class) {
            yield $class => [$class];
        }
    }

    /**
     * Every job handler of the shop's: the classes under src that do a type of job.
     *
     * @return list<class-string<JobHandler>>
     */
    private static function handlers(): array
    {
        $src = \dirname(__DIR__, 3) . '/src/';
        $handlers = [];
        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS)) as $file) {
            // Only a file that names the interface is loaded: some classes extend WordPress's, not here in unit tests.
            if ($file->getExtension() !== 'php' || !str_contains((string) file_get_contents($file->getPathname()), 'JobHandler')) {
                continue;
            }
            $class = 'OrillaCart\\' . str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), \strlen($src)));
            if (class_exists($class) && is_subclass_of($class, JobHandler::class) && new \ReflectionClass($class)->isInstantiable()) {
                $handlers[] = $class;
            }
        }
        sort($handlers);
        self::assertGreaterThan(15, \count($handlers), 'the handlers are found');

        return $handlers;
    }
}
