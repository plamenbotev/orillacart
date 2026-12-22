<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Extension\Event\EventDeclaration;
use OrillaCart\Extension\Registry;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\WordPress\Events\WordPressActionBridge;
use OrillaCart\Platform\WordPress\Extensions\AddOnEvents;
use OrillaCart\Platform\WordPress\Extensions\AddOnJobs;
use OrillaCart\Platform\WordPress\Extensions\RunAddOnWork;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Tests\Fixtures\Extension\BookingsListener;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Tests\Fixtures\Jobs\TestJobs;
use PHPUnit\Framework\TestCase;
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

    public function testAListenerWhoseEventNobodyDeclaresIsLeftAlone(): void
    {
        $registry = $this->registered($this->listening(...));

        self::assertSame([], $registry->addOnEvents());
        self::assertSame([], $this->logger->records);
        self::assertNotNull($registry->call('event:addon_bookings_made:' . BookingsListener::class . '::later'), 'it is registered all the same');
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
            add_action(WordPressExtensions::ACTION, $addOn);
        }
        $made = fn(): WordPressExtensions => $this->extensions ?? throw new \LogicException('Asked before it is made.');
        $extensions = $this->extensions = LoneRegistry::with(
            $this->logger,
            jobs: fn(): AddOnJobs => new AddOnJobs($this->jobs->jobs, $made()),
            events: fn(): AddOnEvents => new AddOnEvents(new WordPressActionBridge(new EventDispatcher(), $this->afterCommit, $this->logger), $made()),
        );
        $this->jobs->with(new RunAddOnWork($extensions));
        $extensions->addOnEvents();

        return $extensions;
    }
}
