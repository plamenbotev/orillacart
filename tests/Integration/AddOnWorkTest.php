<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Extension\Registry;
use OrillaCart\Ordering\Domain\Event\OrderNoteAdded;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\WordPress\Events\WordPressActionBridge;
use OrillaCart\Platform\WordPress\Extensions\AddOnJobs;
use OrillaCart\Platform\WordPress\Extensions\ForgetErasedInAddOnWork;
use OrillaCart\Platform\WordPress\Extensions\RunAddOnSchedules;
use OrillaCart\Platform\WordPress\Extensions\RunAddOnWork;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Shared\Persistence\ClaimPrefix;
use OrillaCart\Shared\Persistence\KeptClaims;
use OrillaCart\Tests\Fixtures\Extension\WorkingAddOn;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Tests\Fixtures\Jobs\TestJobs;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/** What add-ons leave for later, in the shop's queue (design 84, PLAN 1296): registered on WordPress's real action. */
final class AddOnWorkTest extends TestCase
{
    private const string DAILY = 'every:daily:' . WorkingAddOn::class . '::tidy';

    /** @var array<mixed> */
    private array $hooks = [];
    private TestJobs $jobs;
    private WorkingAddOn $addOn;
    private MemoryLogger $logger;
    private WordPressExtensions $extensions;
    private AddOnJobs $queue;

    protected function setUp(): void
    {
        global $wp_filter;
        self::assertIsArray($wp_filter);
        // Copies: the hooks are objects, changed in place.
        $this->hooks = array_map(static fn(mixed $hook): mixed => \is_object($hook) ? clone $hook : $hook, $wp_filter);
        $this->jobs = new TestJobs();
        $this->addOn = new WorkingAddOn();
        $this->logger = new MemoryLogger();
        $this->registered(function (Registry $registry): void {
            $registry->add(WorkingAddOn::class, fn(): WorkingAddOn => $this->addOn);
        });
    }

    protected function tearDown(): void
    {
        global $wp_filter;
        $wp_filter = $this->hooks;
        SiteWiring::get(KeptClaims::class)->release(ClaimPrefix::AddOnSchedule, self::DAILY);
    }

    public function testAnEventInTheBackgroundIsHeardByAWorkerNotInTheRequest(): void
    {
        new WordPressActionBridge(new EventDispatcher(), new AfterCommit(), $this->logger)->dispatch(new OrderNoteAdded(7, 'Ring the bell', true));
        self::assertSame(1, $this->jobs->jobs->pending(RunAddOnWork::TYPE));
        self::assertSame([], $this->addOn->done);

        $this->jobs->runAll();

        self::assertSame(['note 7 Ring the bell'], $this->addOn->done);
    }

    public function testAJobThatFailsIsTriedAgainLaterAndOneKeyWaitsOnce(): void
    {
        $this->addOn->failures = 1;
        $this->queue->push('acme_remind', [3, 'by email'], null, 'booking-3');
        $this->queue->push('acme_remind', [3, 'by text'], null, 'booking-3');

        $this->jobs->runAll();
        self::assertSame([], $this->addOn->done);
        self::assertSame(1, $this->jobs->jobs->pending(RunAddOnWork::TYPE), 'it waits to be tried again');

        $this->jobs->clock->modify('+61 seconds');
        $this->jobs->runAll();

        self::assertSame(['remind 3 by text'], $this->addOn->done);
        self::assertSame(0, $this->jobs->jobs->unfinished(RunAddOnWork::TYPE));
    }

    public function testAWaitingJobIsTakenBackByItsKey(): void
    {
        $this->queue->push('acme_remind', [3], $this->jobs->clock->now()->modify('+1 day'), 'booking-3');

        self::assertTrue($this->queue->cancel('acme_remind', 'booking-3'));
        self::assertFalse($this->queue->cancel('acme_remind', 'booking-3'));
    }

    public function testAJobOfAnAddOnSwitchedOffFailsAndSaysSo(): void
    {
        $this->queue->push('acme_remind', [3]);
        $this->registered(static function (): void {});

        $this->jobs->runAll();

        $failed = $this->jobs->queue->failed->list(RunAddOnWork::TYPE, 10);
        self::assertCount(1, $failed);
        self::assertStringContainsString('No active add-on has "job:acme_remind"', $failed[0]->error);
    }

    public function testAJobNobodyHasAndWhatTheQueueCannotKeepAreRefused(): void
    {
        foreach ([fn() => $this->queue->push('acme_other'), fn() => $this->queue->push('acme_remind', [new \stdClass()]), fn() => $this->queue->push('acme_remind', [str_repeat('a', 70_000)])] as $push) {
            try {
                $push();
                self::fail('It was taken.');
            } catch (\LogicException) {
                self::assertSame(0, $this->jobs->jobs->pending(RunAddOnWork::TYPE));
            }
        }
    }

    public function testAnotherAddOnsJobNameLeavesTheSecondOut(): void
    {
        $second = new class {
            #[\OrillaCart\Extension\Background\Job('acme_remind')]
            public function mine(): void {}
        };
        $this->registered(function (Registry $registry): void {
            $registry->add(WorkingAddOn::class, fn(): WorkingAddOn => $this->addOn);
        }, static function (Registry $registry) use ($second): void {
            $registry->add($second::class, static fn(): object => $second);
        });

        self::assertSame(WorkingAddOn::class . '::remind', $this->extensions->call('job:acme_remind')?->name());
        self::assertStringContainsString('has the name of', print_r($this->logger->records[0]['context']['message'] ?? null, true));
    }

    public function testAScheduleRunsOnceInItsPeriod(): void
    {
        $schedules = new RunAddOnSchedules($this->extensions, $this->queue, SiteWiring::get(KeptClaims::class), $this->jobs->clock);
        foreach (['+0 hours', '+1 hour', '+22 hours', '+1 hour'] as $later) {
            $this->jobs->clock->modify($later);
            $schedules->run();
            $this->jobs->runAll();
        }

        self::assertSame(['tidy', 'tidy'], $this->addOn->done, 'at first, and a day later');
    }

    public function testWaitingJobsThatNameAPersonErasedGo(): void
    {
        $this->queue->push('acme_remind', [3, 'ada@example.com']);
        $this->queue->push('acme_remind', [4, 'grace@example.com']);

        new ForgetErasedInAddOnWork($this->jobs->jobs)->erasedPerson('ada@example.com');
        $this->jobs->runAll();

        self::assertSame(['remind 4 grace@example.com'], $this->addOn->done);
    }

    /** @param \Closure(Registry): void ...$addOns the only add-ons there */
    private function registered(\Closure ...$addOns): void
    {
        remove_all_actions(WordPressExtensions::ACTION);
        foreach ($addOns as $addOn) {
            add_action(WordPressExtensions::ACTION, $addOn);
        }
        $this->extensions = new WordPressExtensions([], $this->logger, ...[...array_fill(0, 12, static fn() => throw new \LogicException('not read')), fn(): AddOnJobs => $this->queue, static fn() => throw new \LogicException('not read')]);
        $this->queue = new AddOnJobs($this->jobs->jobs, $this->extensions);
        $this->jobs->with(new RunAddOnWork($this->extensions));
        $this->extensions->schedules();
    }
}
