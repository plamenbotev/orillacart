<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCartExtensions\Packages\Application\ExtensionBox;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 964: what an extension prints on the shop's pages stands in a box of the shop's that paints nothing outside
 * itself, so a parent of no height, an inline padding or a shadow cannot lay a fake form over the checkout.
 */
final class ExtensionBoxTest extends TestCase
{
    public function testTheExtensionsHtmlStandsInABoxThatPaintsOnlyItself(): void
    {
        self::assertSame('<div class="orillacart-extension" data-orillacart-extension="loyalty" style="contain: paint; isolation: isolate"><p>Hi</p></div>', ExtensionBox::around('<p>Hi</p>', 'loyalty'));
    }

    public function testNothingPrintedIsNoBox(): void
    {
        self::assertSame('', ExtensionBox::around('', 'loyalty'));
        self::assertSame("\n ", ExtensionBox::around("\n ", 'loyalty'), 'a box with nothing in it would still take a line of the page');
    }
}
