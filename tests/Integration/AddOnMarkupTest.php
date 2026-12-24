<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Extensions\AddOnMarkups;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\View\HtmlCleaner;
use OrillaCart\Shared\View\OwnSites;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What an add-on's cleaning keeps, with WordPress's own reading of HTML (design 84, PLAN 1311). */
final class AddOnMarkupTest extends TestCase
{
    public function testOnlyTheOwnersNamesStayAndWhatWasSaidToGoIsGone(): void
    {
        $markup = new AddOnMarkups(SiteWiring::get(HtmlCleaner::class), SiteWiring::get(OwnSites::class), SiteWiring::get(Translations::class))->of('acme');
        $html = '<b id="x-acme-a" data-x-acme-tab="1">a</b><b id="x-other-a" data-x-other-tab="1">b</b><iframe src="/x"></iframe><b onclick="go()">c</b>';

        self::assertSame('<b id="x-acme-a" data-x-acme-tab="1">a</b><b>b</b><b>c</b>', $markup->template($html));
        self::assertSame('<b data-x-acme-tab="1" id="x-acme-a">a</b><b>b</b><b>c</b>', $markup->html($html), 'the same, in WordPress\'s own order');
        self::assertCount(4, $markup->takenOut($html), 'the other\'s two names, the frame and the handler');
        self::assertSame([], $markup->takenOut($markup->template($html)));

        $field = '<input type="text" name="x-acme-note">';
        self::assertSame([$field, ''], [$markup->template($field), $markup->html($field)], 'a field is not for HTML from elsewhere');
    }

    /** What is shown to a visitor tells no site who they are, but those somebody agreed to. */
    #[DataProvider('addresses')]
    public function testOnlyTheShopsSiteAndThoseAgreedToAreReached(string $html, string $clean): void
    {
        $markup = new AddOnMarkups(SiteWiring::get(HtmlCleaner::class), SiteWiring::get(OwnSites::class), SiteWiring::get(Translations::class))->of('acme')->within(static fn(): array => ['tiles.example']);

        self::assertSame($clean, $markup->template($html));
        self::assertSame($clean, $markup->html($html));
    }

    /** @return iterable<string, array{string, string}> */
    public static function addresses(): iterable
    {
        yield 'a path' => ['<img src="/a.png">', '<img src="/a.png">'];
        yield 'one agreed to' => ['<img src="https://tiles.example/a.png">', '<img src="https://tiles.example/a.png">'];
        yield 'a letter' => ['<a href="mailto:a@b.example">w</a>', '<a href="mailto:a@b.example">w</a>'];
        yield 'another' => ['<img src="https://evil.example/a.png?e=ada">', '<img>'];
        yield 'without its scheme' => ['<img src="//evil.example/a.png">', '<img>'];
        yield 'with backslashes' => ['<img src="\\\\evil.example/a.png">', '<img>'];
        yield 'with a break in it' => ["<img src=\"/\t/evil.example/a.png\">", '<img>'];
        yield 'under the name of one agreed to' => ['<a href="https://tiles.example.evil.example/">w</a>', '<a>w</a>'];
        yield 'one of several sizes' => ['<img srcset="/a.png 1x, https://evil.example/b.png 2x">', '<img>'];
        yield 'a film\'s picture' => ['<video poster="https://evil.example/a.png"></video>', '<video></video>'];
    }
}
