<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\WordPress;

use OrillaCart\Extension\Event\EventDeclaration;
use OrillaCart\Extension\Registry;
use OrillaCart\Platform\WordPress\Extensions\AddOnEvents;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Shared\Domain\Event\AddOnEvent;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Extension\Registrant;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/** Events of the add-ons' own (design 84, PLAN 1300): what may be declared, and what may be announced. */
final class AddOnEventsTest extends TestCase
{
    private MemoryLogger $logger;
    /** @var list<array{string, list<mixed>}> */
    private array $told = [];

    protected function setUp(): void
    {
        $this->logger = new MemoryLogger();
    }

    public function testAnEventIsToldWithItsValuesInTheOrderDeclared(): void
    {
        $events = $this->declared(new EventDeclaration('bookings_made', 'A customer booked.', ['appointment' => 'int', 'order' => '?int', 'price' => 'float', 'items' => 'array']));

        $events->announce('bookings_made', ['items' => [['id' => 3, 'note' => null]], 'price' => 12, 'order' => null, 'appointment' => 7]);

        self::assertSame([['addon_bookings_made', [7, null, 12.0, [['id' => 3, 'note' => null]]]]], $this->told);
        self::assertSame([], $this->logger->records);
    }

    /** @return iterable<string, array{string, array<string, mixed>, string}> */
    public static function mistaken(): iterable
    {
        yield 'an event nobody declares' => ['bookings_lost', [], 'No active add-on declares the event "bookings_lost"'];
        yield 'one of the shop\'s' => ['order_paid', ['order' => 7], 'No active add-on declares the event "order_paid"'];
        yield 'a value left out' => ['bookings_made', ['appointment' => 7], 'without its value "order"'];
        yield 'a value of another kind' => ['bookings_made', ['appointment' => '7', 'order' => 1, 'items' => []], 'The value "appointment" of the event "bookings_made" is a string, not the int'];
        yield 'nothing where it may not be' => ['bookings_made', ['appointment' => null, 'order' => 1, 'items' => []], 'The value "appointment"'];
        yield 'an object in a list' => ['bookings_made', ['appointment' => 7, 'order' => 1, 'items' => [new \stdClass()]], 'The value "items"'];
        yield 'a value not declared' => ['bookings_made', ['appointment' => 7, 'order' => 1, 'items' => [], 'email' => 'ada@example.com'], 'announced with "email", which it does not declare'];
    }

    /** @param array<string, mixed> $values */
    #[DataProvider('mistaken')]
    public function testWhatWasNotDeclaredIsNotTold(string $event, array $values, string $message): void
    {
        $events = $this->declared(new EventDeclaration('bookings_made', 'A customer booked.', ['appointment' => 'int', 'order' => '?int', 'items' => 'array']));

        try {
            $events->announce($event, $values);
            self::fail('It was told.');
        } catch (\LogicException $e) {
            self::assertStringContainsString($message, $e->getMessage());
        }
        self::assertSame([], $this->told);
    }

    /** @return iterable<string, array{EventDeclaration}> */
    public static function wrong(): iterable
    {
        yield 'a name with a capital' => [new EventDeclaration('Bookings', 'Booked.')];
        yield 'a name with a line after it' => [new EventDeclaration("bookings\n", 'Booked.')];
        yield 'nothing said' => [new EventDeclaration('bookings', ' ')];
        yield 'an order it does not give' => [new EventDeclaration('bookings', 'Booked.', ['appointment' => 'int'], order: 'order')];
        yield 'an order that is a text' => [new EventDeclaration('bookings', 'Booked.', ['for' => 'string'], order: 'for')];
        yield 'a customer it does not give' => [new EventDeclaration('bookings', 'Booked.', ['appointment' => 'int'], customer: 'who')];
        // As a plugin nobody checks writes them.
        yield 'a kind there is not' => [new EventDeclaration('bookings', 'Booked.', self::unchecked(['order' => 'Order']))];
        yield 'values without names' => [new EventDeclaration('bookings', 'Booked.', self::unchecked(['int']))];
    }

    #[DataProvider('wrong')]
    public function testAnEventDeclaredWronglyLeavesItsAddOnOut(EventDeclaration $event): void
    {
        $extensions = $this->registered(static fn(Registry $registry) => $registry->event($event));

        self::assertSame([], $extensions->addOnEvents());
        self::assertCount(1, $this->logger->records);
    }

    public function testANameDeclaredTwiceLeavesTheSecondOut(): void
    {
        $first = new EventDeclaration('bookings_made', 'A customer booked.');
        $extensions = $this->registered(
            static fn(Registry $registry) => $registry->event($first),
            static fn(Registry $registry) => $registry->event(new EventDeclaration('bookings_made', 'Another.', ['order' => 'int'])),
        );

        self::assertSame([$first], $extensions->addOnEvents());
        self::assertSame([$first], $extensions->events()->declared());
        self::assertCount(1, $this->logger->records);
    }

    public function testNothingIsToldWhileAddOnsRegister(): void
    {
        $this->registered(static function (Registry $registry): void {
            $registry->event(new EventDeclaration('bookings_made', 'A customer booked.'));
            $registry->events()->announce('bookings_made');
        })->addOnEvents();

        self::assertSame([], $this->told);
        self::assertStringContainsString('while add-ons register', print_r($this->logger->records[0]['context']['message'] ?? null, true));
    }

    /**
     * @param array<mixed> $values
     *
     * @return array<string, 'int'>
     */
    private static function unchecked(array $values): array
    {
        /** @var array<string, 'int'> $values */
        return $values;
    }

    private function declared(EventDeclaration $event): AddOnEvents
    {
        return $this->eventsOf($this->registered(static fn(Registry $registry) => $registry->event($event)));
    }

    private function eventsOf(WordPressExtensions $extensions): AddOnEvents
    {
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(AddOnEvent::class, function (AddOnEvent $event): void {
            $this->told[] = [$event->hookName(), $event->hookArguments()];
        });

        return new AddOnEvents($dispatcher, $extensions);
    }

    /** @param \Closure(Registry): void ...$addOns */
    private function registered(\Closure ...$addOns): WordPressExtensions
    {
        $registrants = array_map(static fn(\Closure $addOn): Registrant => new readonly class ($addOn) implements Registrant {
            /** @param \Closure(Registry): void $addOn */
            public function __construct(private \Closure $addOn) {}

            public function register(Registry $registry): void
            {
                ($this->addOn)($registry);
            }
        }, $addOns);
        $extensions = null;
        $extensions = LoneRegistry::with($this->logger, array_values($registrants), events: function () use (&$extensions): AddOnEvents {
            \assert($extensions instanceof WordPressExtensions);

            return $this->eventsOf($extensions);
        });

        return $extensions;
    }
}
