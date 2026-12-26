<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Extension\Event\EventDeclaration;
use OrillaCart\Extension\Event\OnAddOnEvent;
use OrillaCart\Extension\Registry;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\WordPress\Events\WordPressActionBridge;
use OrillaCart\Platform\WordPress\Extensions\AddOnEvents;
use OrillaCart\Platform\WordPress\Extensions\AddOnJobs;
use OrillaCart\Platform\WordPress\Extensions\RunAddOnWork;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Platform\WordPress\HookRegistrar;
use OrillaCart\Platform\WordPress\SiteKernels;
use OrillaCart\Tests\Fixtures\Extension\BookingsListener;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Tests\Fixtures\Jobs\MemoryFailedJobs;
use OrillaCart\Tests\Fixtures\Jobs\TestJobs;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\EventDispatcher\EventDispatcher;

/** An add-on's own event as other plugins hear it, on WordPress's real actions (design 84, PLAN 1300). */
final class AddOnEventsTest extends TestCase
{
    /** @var array<mixed> */
    private array $hooks = [];
    private TestJobs $jobs;
    private MemoryLogger $logger;
    private AfterCommit $afterCommit;
    private BookingsListener $listener;
    private ?WordPressExtensions $extensions = null;

    protected function setUp(): void
    {
        global $wp_filter;
        self::assertIsArray($wp_filter);
        // Copies: the hooks are objects, changed in place.
        $this->hooks = array_map(static fn(mixed $hook): mixed => \is_object($hook) ? clone $hook : $hook, $wp_filter);
        $this->jobs = new TestJobs();
        $this->logger = new MemoryLogger();
        $this->afterCommit = new AfterCommit();
        $this->listener = new BookingsListener();
    }

    protected function tearDown(): void
    {
        global $wp_filter;
        $wp_filter = $this->hooks;
    }

    public function testAnotherAddOnHearsOfItAtOnceAndInTheBackgroundWhicheverRegisteredFirst(): void
    {
        $registry = $this->registered($this->listening(...), self::declaring(...));

        $registry->events()->announce('bookings_made', ['appointment' => 7, 'order' => null]);
        self::assertSame(['booked 7 no order'], $this->listener->heard);
        $this->jobs->runAll();

        self::assertSame(['booked 7 no order', 'later 7'], $this->listener->heard);
        self::assertSame([], $this->logger->records);
    }

    public function testItIsHeardOnceTheTransactionItHappenedInIsSavedAndNotWhenItIsNot(): void
    {
        $registry = $this->registered(self::declaring(...), $this->listening(...));

        $this->afterCommit->begin();
        $registry->events()->announce('bookings_made', ['appointment' => 7, 'order' => 1042]);
        self::assertSame([], $this->listener->heard);
        self::assertNull($this->afterCommit->commit());
        self::assertSame(['booked 7 1042'], $this->listener->heard);

        $this->afterCommit->begin();
        $registry->events()->announce('bookings_made', ['appointment' => 8, 'order' => 1042]);
        self::assertNull($this->afterCommit->rollBack());
        self::assertSame(['booked 7 1042'], $this->listener->heard);
    }

    public function testAListenerThatFailsIsLoggedAndStopsNoOne(): void
    {
        $heard = [];
        $registry = $this->registered(self::declaring(...), $this->listening(...));
        add_action('orillacart_addon_bookings_made', static function (int $appointment, ?int $order) use (&$heard): void {
            $heard[] = [$appointment, $order];
        }, 20, 2);

        $registry->events()->announce('bookings_made', ['appointment' => 13, 'order' => 1042]);

        self::assertSame([[13, 1042]], $heard);
        self::assertSame([BookingsListener::class . '::booked'], array_map(static fn(array $record): mixed => $record['context']['callback'] ?? null, $this->logger->records));
    }

    public function testOneListenerHearsOfEveryAddOnsEventsByTheirNames(): void
    {
        $listener = new class {
            /** @var list<array{string, array<string, mixed>}> */
            public array $heard = [];

            /** @param array<string, mixed> $values */
            #[OnAddOnEvent(OnAddOnEvent::ANY)]
            #[OnAddOnEvent(OnAddOnEvent::ANY, background: true)]
            public function pass(string $event, array $values): void
            {
                $this->heard[] = [$event, $values];
            }
        };
        // Given before the events are declared: which add-on registers first does not matter.
        $registry = $this->registered(static fn(Registry $registry) => $registry->add($listener::class, static fn(): object => $listener), self::declaring(...), static fn(Registry $registry) => $registry->event(new EventDeclaration('stock_counted', 'The stock was counted.')));

        $registry->events()->announce('bookings_made', ['appointment' => 13, 'order' => null]);
        $registry->events()->announce('stock_counted');
        do_action('orillacart_addon_unknown', 7);
        $atOnce = $listener->heard;
        $this->jobs->runAll();

        self::assertSame([['bookings_made', ['appointment' => 13, 'order' => null]], ['stock_counted', []]], $atOnce);
        self::assertSame([...$atOnce, ...$atOnce], $listener->heard, 'and once more by a worker');
        self::assertSame([], $this->logger->records);
    }

    public function testAListenerWhoseEventNobodyDeclaresIsLeftAlone(): void
    {
        $registry = $this->registered($this->listening(...));

        self::assertSame([], $registry->addOnEvents());
        self::assertSame([], $this->logger->records);
        self::assertNotNull($registry->call('event:addon_bookings_made:' . BookingsListener::class . '::later'), 'it is registered all the same');
    }

    public function testOnANetworkItIsHeardOnceByTheSiteItHappenedOn(): void
    {
        $site = 1;
        /** @var array<int, ContainerInterface> $containers */
        $containers = [];
        SiteKernels::pretend(static function () use (&$site): int {
            return $site;
        }, static function (int $asked) use (&$containers): ?ContainerInterface {
            return $containers[$asked] ?? null;
        });
        try {
            $listeners = [];
            /** @var \ArrayObject<int, WordPressExtensions> $registries */
            $registries = new \ArrayObject();
            $of = static fn(int $at): WordPressExtensions => $registries[$at] ?? throw new \LogicException('Asked before it is made.');
            foreach ([1, 2] as $site) {
                $listener = $listeners[$site] = new BookingsListener();
                remove_all_actions(WordPressExtensions::ACTION);
                add_action(WordPressExtensions::ACTION, static function (Registry $registry) use ($listener): void {
                    $registry->add(BookingsListener::class, static fn(): BookingsListener => $listener);
                    $registry->keepsNoPersonalData();
                });
                $at = $site;
                $hooks = LoneRegistry::hooks(static fn(): WordPressExtensions => $of($at));
                $registries[$at] = LoneRegistry::with($this->logger, hooks: static fn(): HookRegistrar => $hooks, jobs: fn(): AddOnJobs => new AddOnJobs($this->jobs->jobs, $of($at), new MemoryFailedJobs($this->jobs->queue)));
                $registries[$at]->collected();
                $this->jobs->with(new RunAddOnWork($registries[$at]));
                $containers[$at] = new ServiceLocator([HookRegistrar::class => static fn(): HookRegistrar => $hooks]);
            }

            foreach ([1, 2, 3] as $site) {
                do_action('orillacart_addon_bookings_made', $site, null);
            }
        } finally {
            SiteKernels::pretend(null, null);
        }

        self::assertSame([['booked 1 no order'], ['booked 2 no order']], [$listeners[1]->heard, $listeners[2]->heard], 'site 3 has no shop');
    }

    private static function declaring(Registry $registry): void
    {
        $registry->event(new EventDeclaration('bookings_made', 'A customer booked an appointment.', ['appointment' => 'int', 'order' => '?int']));
    }

    private function listening(Registry $registry): void
    {
        $registry->add(BookingsListener::class, fn(): BookingsListener => $this->listener);
    }

    /** @param \Closure(Registry): void ...$addOns the only add-ons there */
    private function registered(\Closure ...$addOns): WordPressExtensions
    {
        remove_all_actions(WordPressExtensions::ACTION);
        foreach ($addOns as $addOn) {
            add_action(WordPressExtensions::ACTION, static function (Registry $registry) use ($addOn): void {
                $addOn($registry);
                $registry->keepsNoPersonalData();
            });
        }
        $made = fn(): WordPressExtensions => $this->extensions ?? throw new \LogicException('Asked before it is made.');
        $extensions = $this->extensions = LoneRegistry::with(
            $this->logger,
            jobs: fn(): AddOnJobs => new AddOnJobs($this->jobs->jobs, $made(), new MemoryFailedJobs($this->jobs->queue)),
            events: fn(): AddOnEvents => new AddOnEvents(new WordPressActionBridge(new EventDispatcher(), $this->afterCommit, $this->logger), $made()),
        );
        $this->jobs->with(new RunAddOnWork($extensions));
        $extensions->addOnEvents();

        return $extensions;
    }
}
