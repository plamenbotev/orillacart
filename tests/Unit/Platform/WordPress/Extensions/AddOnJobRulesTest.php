<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress\Extensions;

use OrillaCart\Extension\Background\GiveUp;
use OrillaCart\Extension\Background\Job;
use OrillaCart\Extension\Registry;
use OrillaCart\Jobs\Application\Dto\FailedJobView;
use OrillaCart\Platform\WordPress\Extensions\AddOnJobs;
use OrillaCart\Platform\WordPress\Extensions\RunAddOnWork;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Extension\Registrant;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Tests\Fixtures\Jobs\MemoryFailedJobs;
use OrillaCart\Tests\Fixtures\Jobs\TestJobs;
use PHPUnit\Framework\TestCase;

/** What an add-on's job says of itself: when it gives up, what of it is shown and whether it is kept (PLAN 1310). */
final class AddOnJobRulesTest extends TestCase
{
    private TestJobs $jobs;
    private MemoryFailedJobs $failed;
    private MemoryLogger $logger;

    protected function setUp(): void
    {
        $this->jobs = new TestJobs();
        $this->failed = new MemoryFailedJobs($this->jobs->queue);
        $this->logger = new MemoryLogger();
    }

    public function testAJobThatGivesUpFailsAtOnceWithItsWords(): void
    {
        $this->queue($this->addOn())->push('acme_book', [7, 'ada@example.com']);

        $this->jobs->runAll();

        self::assertSame(0, $this->jobs->jobs->pending(RunAddOnWork::TYPE), 'it is not tried again');
        $failed = $this->jobs->queue->failed->list(RunAddOnWork::TYPE, 10);
        self::assertCount(1, $failed);
        self::assertStringEndsWith('::book: Booking 7 is gone.', $failed[0]->error);
    }

    public function testOnlyTheArgumentsAJobNamesAreShown(): void
    {
        $extensions = $this->extensions($this->addOn());
        $work = new RunAddOnWork($extensions);

        self::assertSame(['call' => 'job:acme_book', 'arguments' => ['booking' => 7]], $work->shownPayload(['call' => 'job:acme_book', 'arguments' => [7, 'ada@example.com']]));
        self::assertSame(['call' => 'job:acme_forget'], $work->shownPayload(['call' => 'job:acme_forget', 'arguments' => ['ada@example.com']]), 'nothing unless it is named');
        self::assertSame(['call' => 'job:gone'], $work->shownPayload(['call' => 'job:gone', 'arguments' => [7]]), 'nor of an add-on that is off');
    }

    public function testTheJobsScreenSaysWhatAJobIsForByWhatItShows(): void
    {
        $work = new RunAddOnWork($this->extensions($this->addOn()));

        self::assertSame('Add-on: job:acme_book (booking: 7)', $work->describe(['call' => 'job:acme_book', 'arguments' => [7, 'ada@example.com']], null));
        self::assertSame('Add-on: job:acme_forget', $work->describe(['call' => 'job:acme_forget', 'arguments' => ['ada@example.com']], null));
    }

    public function testJobsAreTakenBackByWhatTheyWereGiven(): void
    {
        $queue = $this->queue($this->addOn());
        $queue->push('acme_book', [7, 'ada@example.com']);
        $queue->push('acme_book', [70, '7']);
        $queue->push('acme_forget', ['7']);

        self::assertSame(1, $queue->forget('acme_book', 'booking', 7));
        self::assertSame(2, $this->jobs->jobs->pending(RunAddOnWork::TYPE));
        foreach ([['acme_gone', 'booking'], ['acme_book', 'bookng']] as [$job, $parameter]) {
            try {
                $queue->forget($job, $parameter, 7);
                self::fail('It was taken.');
            } catch (\LogicException $e) {
                self::assertStringContainsString($job, $e->getMessage());
            }
        }
    }

    public function testJobsAreTakenBackByAllTheyWereGivenFailedOnesToo(): void
    {
        $queue = $this->queue($this->addOn());
        $queue->push('acme_book', [7, 'ada@example.com']);
        $queue->push('acme_book', [7, 'grace@example.com']);
        foreach (['ada@example.com', 'grace@example.com'] as $email) {
            $this->failed->add(new FailedJobView('0', 'default', RunAddOnWork::TYPE, null, ['call' => 'job:acme_book', 'arguments' => [7, $email]], 'Gone', 1, '2030-01-01T00:00:00+00:00'));
        }

        self::assertSame(2, $queue->forgetWith('acme_book', ['booking' => 7, 'email' => 'ada@example.com']), 'one waiting, one failed');
        self::assertSame(1, $this->jobs->jobs->pending(RunAddOnWork::TYPE));
        self::assertSame([[7, 'grace@example.com']], array_map(static fn(FailedJobView $job): mixed => $job->payload['arguments'], $this->failed->list(RunAddOnWork::TYPE, 10)));
    }

    public function testAJobNotKeptLeavesNoFailedOneEvenWithItsAddOnOff(): void
    {
        $this->queue($this->addOn())->push('acme_forget', ['ada@example.com']);
        $this->jobs->with(new RunAddOnWork($this->extensions()));

        $this->jobs->runAll();

        self::assertSame(0, $this->jobs->jobs->unfinished(RunAddOnWork::TYPE));
        self::assertSame([], $this->jobs->queue->failed->list(RunAddOnWork::TYPE, 10));
    }

    public function testAJobThatShowsWhatItDoesNotTakeLeavesItsAddOnOut(): void
    {
        $typo = new class {
            #[Job('acme_typo', shows: ['bookng'])]
            public function book(int $booking): void {}
        };

        self::assertNull($this->extensions($typo)->call('job:acme_typo'));
        self::assertStringContainsString('shows "bookng"', print_r($this->logger->records, true));
    }

    private function addOn(): object
    {
        return new class {
            #[Job('acme_book', shows: ['booking'])]
            public function book(int $booking, string $email): void
            {
                throw new GiveUp("Booking {$booking} is gone.");
            }

            #[Job('acme_forget', keepFailed: false)]
            public function forget(string $email): void
            {
                throw new GiveUp('The list did not know them.');
            }
        };
    }

    private function queue(object $addOn): AddOnJobs
    {
        $extensions = $this->extensions($addOn);
        $this->jobs->with(new RunAddOnWork($extensions));

        return new AddOnJobs($this->jobs->jobs, $extensions, $this->failed);
    }

    private function extensions(object ...$addOns): WordPressExtensions
    {
        return LoneRegistry::with($this->logger, array_map(static fn(object $addOn): Registrant => new class ($addOn) implements Registrant {
            public function __construct(private object $addOn) {}

            public function register(Registry $registry): void
            {
                $registry->add($this->addOn::class, fn(): object => $this->addOn);
            }
        }, array_values($addOns)));
    }
}
