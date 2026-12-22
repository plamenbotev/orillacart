<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use OrillaCart\Extension\Event\ShopEvent;
use OrillaCart\Shared\Domain\Event\AddOnEvent;
use OrillaCart\Shared\Domain\Event\PublicEvent;
use PHPUnit\Framework\TestCase;

/** The events add-ons may hear of (Extension\Event\ShopEvent) are those the shop announces, and the guide lists them. */
final class ShopEventsTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../../..';

    public function testTheListIsWhatTheShopAnnounces(): void
    {
        // A page view is no change of the shop's: its hook announces it itself (ProductViewed).
        $announced = [ShopEvent::ProductViewed->value];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/src', \FilesystemIterator::SKIP_DOTS)) as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            if ($file->getExtension() !== 'php' || !str_contains((string) file_get_contents($file->getPathname()), 'implements PublicEvent')) {
                continue;
            }
            $class = 'OrillaCart\\' . str_replace('/', '\\', substr($file->getPathname(), \strlen(self::ROOT . '/src/'), -4));
            // An add-on's own event is no event of the shop's.
            if (class_exists($class) && is_subclass_of($class, PublicEvent::class) && $class !== AddOnEvent::class) {
                $announced[] = new \ReflectionClass($class)->newInstanceWithoutConstructor()->hookName();
            }
        }
        $listed = array_column(ShopEvent::cases(), 'value');
        sort($announced);
        sort($listed);

        self::assertSame($announced, $listed);
    }

    public function testTheGuideListsEach(): void
    {
        $guide = (string) file_get_contents(self::ROOT . '/docs/extensions.md');
        foreach (ShopEvent::cases() as $event) {
            self::assertStringContainsString("| `orillacart_{$event->value}` |", $guide);
        }
    }
}
