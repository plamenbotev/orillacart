<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\Doctrine\AfterCommit;
use OrillaCart\Platform\WordPress\Events\WordPressActionBridge;
use OrillaCart\Shared\Domain\Event\PublicEvent;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;

/** The shop's events as other plugins hear them, on WordPress's real actions (design 84). */
final class PublicEventsTest extends TestCase
{
    private const string ACTION = 'orillacart_test_happened';

    protected function tearDown(): void
    {
        remove_all_actions(self::ACTION);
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
