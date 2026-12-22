<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Extensions\AddOnMarkups;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\View\HtmlCleaner;
use PHPUnit\Framework\TestCase;

/** What an add-on's cleaning keeps, with WordPress's own reading of HTML (design 84, PLAN 1311). */
final class AddOnMarkupTest extends TestCase
{
    public function testOnlyTheOwnersNamesStayAndWhatWasSaidToGoIsGone(): void
    {
        $markup = new AddOnMarkups(SiteWiring::get(HtmlCleaner::class), SiteWiring::get(Translations::class))->of('acme');
        $html = '<b id="x-acme-a" data-x-acme-tab="1">a</b><b id="x-other-a" data-x-other-tab="1">b</b><iframe src="/x"></iframe><b onclick="go()">c</b>';

        self::assertSame('<b id="x-acme-a" data-x-acme-tab="1">a</b><b>b</b><b>c</b>', $markup->template($html));
        self::assertSame('<b data-x-acme-tab="1" id="x-acme-a">a</b><b>b</b><b>c</b>', $markup->html($html), 'the same, in WordPress\'s own order');
        self::assertCount(4, $markup->takenOut($html), 'the other\'s two names, the frame and the handler');
        self::assertSame([], $markup->takenOut($markup->template($html)));

        $field = '<input type="text" name="x-acme-note">';
        self::assertSame([$field, ''], [$markup->template($field), $markup->html($field)], 'a field is not for HTML from elsewhere');
    }
}
