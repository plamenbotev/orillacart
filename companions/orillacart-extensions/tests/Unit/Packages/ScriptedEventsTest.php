<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Event\OnEvent;
use OrillaCart\Extension\Event\ShopEvent;
use OrillaCartExtensions\Packages\Application\ErasureNotices;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\ScriptedEvents;
use OrillaCartExtensions\Scripting\Application\ScriptReference;
use PHPUnit\Framework\TestCase;

/** The events `on` hears of are the shop's (Extension\Event\ShopEvent), written once more for the language. */
final class ScriptedEventsTest extends TestCase
{
    public function testScriptsHearOfTheShopsEvents(): void
    {
        // A page view would queue a job each time a page is shown; an erasure is told by its own notice, with the email.
        $shop = array_values(array_diff(array_column(ShopEvent::cases(), 'value'), [ShopEvent::ProductViewed->value]));
        $heard = array_map(static fn(\ReflectionAttribute $hears): string => $hears->newInstance()->event->value, new \ReflectionMethod(ScriptedEvents::class, 'heard')->getAttributes(OnEvent::class));
        $written = array_values(array_diff(array_keys(ScriptReference::EVENTS), [ErasureNotices::EVENT]));
        sort($shop);
        sort($heard);
        sort($written);

        self::assertSame($shop, $heard);
        self::assertSame($shop, $written);
    }
}
