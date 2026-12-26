<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Extension\Registry;
use OrillaCart\Ordering\Domain\Event\OrderNoteAdded;
use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\WordPress\Events\WordPressActionBridge;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Shared\Domain\Event\PublicEvent;
use OrillaCart\Tests\Fixtures\Extension\ListeningAddOn;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/** The shop's events as other plugins hear them, on WordPress's real actions (design 84). */
final class PublicEventsTest extends TestCase
{
    private const string ACTION = 'orillacart_test_happened';

    /** @var array<mixed> */
    private array $hooks = [];

    protected function setUp(): void
    {
        global $wp_filter;
        self::assertIsArray($wp_filter);
        // Copies: the hooks are objects, changed in place.
        $this->hooks = array_map(static fn(mixed $hook): mixed => \is_object($hook) ? clone $hook : $hook, $wp_filter);
    }

    protected function tearDown(): void
    {
        global $wp_filter;
        $wp_filter = $this->hooks;
    }

    public function testAPluginThatFailsIsLoggedAndTheOthersStillHearOfIt(): void
    {
        $heard = [];
        $logger = new MemoryLogger();
        add_action(self::ACTION, static function (): never {
            throw new \RuntimeException('Broken plugin');
        });
        add_action(self::ACTION, static function (int $number, string $word) use (&$heard): void {
            $heard[] = [$number, $word];
        }, 10, 2);

        $this->happen($logger);
        $this->happen($logger);

        self::assertSame([[7, 'seven'], [7, 'seven']], $heard);
        self::assertSame(['error', 'error'], array_column($logger->records, 'level'), 'once each time, however often it is told');
        $callback = $logger->records[0]['context']['callback'] ?? null;
        self::assertIsString($callback);
        self::assertStringContainsString('a closure in ' . __FILE__, $callback);
    }

    public function testAPluginCanStillStopListening(): void
    {
        $heard = 0;
        $listener = static function () use (&$heard): void {
            ++$heard;
        };
        add_action(self::ACTION, $listener);
        $this->happen(new MemoryLogger());

        self::assertTrue(remove_action(self::ACTION, $listener));
        $this->happen(new MemoryLogger());

        self::assertSame(1, $heard);
    }

    public function testAnAddOnsClassHearsByItsAttributesAndIsMadeOnlyWhenSomethingHappens(): void
    {
        /** @var \ArrayObject<int, string> $made */
        $made = new \ArrayObject();
        $listener = new ListeningAddOn();
        $logger = new MemoryLogger();
        $this->register(static function (Registry $registry) use ($made, $listener): void {
            $registry->add(ListeningAddOn::class, static function () use ($made, $listener): ListeningAddOn {
                $made->append('made');

                return $listener;
            });
        }, $logger);
        self::assertCount(0, $made);

        $bridge = new WordPressActionBridge(new EventDispatcher(), new AfterCommit(), $logger);
        $bridge->dispatch(new OrderNoteAdded(7, 'Ring the bell', true));
        $bridge->dispatch(new OrderNoteAdded(8, 'fail', false));
        $bridge->dispatch(new OrderNoteAdded(9, 'Leave it outside', false));

        self::assertSame([[7, 'Ring the bell'], [9, 'Leave it outside']], $listener->notes);
        self::assertCount(1, $made);
        self::assertSame([ListeningAddOn::class . '::noted'], array_map(static fn(array $record): mixed => $record['context']['callback'] ?? null, $logger->records));
    }

    public function testAClassTheShopCannotReadLeavesItsAddOnOutWithTheReason(): void
    {
        $logger = new MemoryLogger();
        $this->register(static function (Registry $registry): void {
            $registry->add(\stdClass::class, static fn(): \stdClass => new \stdClass());
        }, $logger);

        $message = $logger->records[0]['context']['message'] ?? null;
        self::assertIsString($message);
        self::assertStringContainsString('stdClass given to the shop has no method with an attribute', $message);
    }

    /** @param \Closure(Registry): void $addOn the only add-on there */
    private function register(\Closure $addOn, MemoryLogger $logger): void
    {
        remove_all_actions(WordPressExtensions::ACTION);
        add_action(WordPressExtensions::ACTION, static function (Registry $registry) use ($addOn): void {
            $addOn($registry);
            $registry->keepsNoPersonalData();
        });
        LoneRegistry::with($logger)->shippingMethods();
    }

    private function happen(MemoryLogger $logger): void
    {
        new WordPressActionBridge(new EventDispatcher(), new AfterCommit(), $logger)->dispatch(new class implements PublicEvent {
            public function hookName(): string
            {
                return 'test_happened';
            }

            /** @return list<int|string> */
            public function hookArguments(): array
            {
                return [7, 'seven'];
            }
        });
    }
}
