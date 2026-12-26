<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use OrillaCart\Extension\Markup\Markup;
use OrillaCart\Extension\Markup\TakenOut;
use OrillaCart\Platform\WordPress\Extensions\AddOnMarkups;
use OrillaCart\Platform\WordPress\Extensions\WordPressExtensions;
use OrillaCart\Shared\View\Addresses;
use OrillaCart\Shared\View\HtmlCleaner;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Extension\PlainTranslations;
use OrillaCart\Tests\Fixtures\Extension\Registrant;
use OrillaCart\Tests\Fixtures\Http\MemoryLogger;
use OrillaCart\Tests\Fixtures\View\FakeOwnSites;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The shop's cleaning for an add-on: whose HTML it is, and word of what goes (design 84, PLAN 1311). */
final class AddOnMarkupTest extends TestCase
{
    public function testAnIdIsPlain(): void
    {
        $this->expectException(\LogicException::class);
        $this->registry(new MemoryLogger())->markup('acme-" onload="');
    }

    #[DataProvider('pieces')]
    public function testWhatIsTakenOutIsSaidWithItsLine(string $html, ?string $why, bool $runs = false): void
    {
        $found = $this->markup()->takenOut("<p>\n" . $html . '</p>');

        self::assertSame($why === null ? [] : [[2, $runs]], array_map(static fn(TakenOut $one): array => [$one->line, $one->runs], $found), print_r($found, true));
        self::assertStringContainsString($why ?? '', $found[0]->why ?? '');
    }

    /** @return iterable<string, array{0: string, 1: string|null, 2?: bool}> */
    public static function pieces(): iterable
    {
        yield 'plain' => ['<a href="/shop" class="x" id="x-acme-go" data-x-acme-tab="1">Go</a>', null];
        yield 'a plain picture' => ['<svg viewBox="0 0 1 1"><path d="M0 0" fill="url(#a)"/></svg><b>b</b>', null];
        yield 'a comment' => ["<!-- <iframe>\n -->", null];
        yield 'a script' => ['<script>go()</script>', 'A script', true];
        yield 'data' => ['<script type="application/json">{}</script>', null];
        yield 'a handler' => ['<b onclick="go()">b</b>', '"onclick"', true];
        yield 'a script\'s address' => ['<a href="javascript:go()">b</a>', 'javascript:', true];
        yield 'another address' => ['<a href="data:text/html,x">b</a>', '"data:text/html,x" is not what it may say'];
        yield 'another\'s window' => ['<a target="checkout">b</a>', '"checkout" is not what it may say'];
        yield 'a frame' => ['<iframe src="/x"></iframe>', 'with what it holds'];
        yield 'a form' => ['<form>', 'what it holds stays'];
        yield 'a style' => ['<b style="color: red; position: fixed">b</b>', '"position: fixed"'];
        yield 'a style in brackets' => ['<svg><g style="fill: url(#a); mask: image-set(\'https://a.example/b;c\' 1x)"/></svg>', '"mask: image-set('];
        yield 'a button that sends' => ['<button type="submit">b</button>', '"submit" is not what it may say'];
        yield 'a button' => ['<button>b</button>', null];
        yield 'another\'s field' => ['<label for="orillacart-terms">b</label>', 'x-acme-'];
        yield 'pictures still to be filled in' => ['<img srcset="  "><img srcset="    1x,   2x">', null];
        yield 'another\'s data' => ['<b data-x-other-tab="1">b</b>', 'data-x-acme-'];
        yield 'another\'s id' => ['<b id="x-other-go">b</b>', 'x-acme-'];
        yield 'in a picture' => ['<svg><image href="https://example.com/a.png"/></svg>', '<image>'];
        yield 'an address in a picture' => ['<svg><use href="https://example.com/a.svg#b"/></svg>', '"href"'];
        yield 'after a picture' => ['<svg/><image>', '<image>'];
    }

    public function testWhatIsOfASiteNobodyAgreedToIsSaid(): void
    {
        $markup = $this->markup()->within(static fn(): array => ['Tiles.example']);

        self::assertSame([], $markup->takenOut('<img src="/a.png"><img src="https://cdn.shop.test/a.png"><a href="mailto:a@b.example">w</a><img src="https://tiles.example/1.png"><q cite="https://evil.example/">q</q>'));
        self::assertSame([], $markup->takenOut('<img src="https://     /a.png">'), 'a host the template fills in is judged when it is printed');
        foreach (['<img src="https://evil.example/a.png">', '<img src="//evil.example/a.png">', '<img srcset="/a.png 1x, https://evil.example/a.png 2x">', '<video poster="https://evil.example/a.png"></video>', '<a href="https://shop.test@evil.example/">w</a>'] as $html) {
            self::assertStringContainsString('not on the shop\'s site', $markup->takenOut($html)[0]->why ?? '', $html);
        }
    }

    public function testAnSvgSaysWhatWasLeftOutOrWhyItIsRefused(): void
    {
        $markup = $this->markup();
        $open = '<svg xmlns="http://www.w3.org/2000/svg"';

        $clean = $markup->svg($open . ">\n<circle r=\"4\" onclick=\"go()\"/></svg>");
        self::assertSame($open . ">\n<circle r=\"4\"/></svg>", $clean->svg);
        self::assertSame([[2, true]], array_map(static fn(TakenOut $one): array => [$one->line, $one->runs], $clean->takenOut));

        foreach (["\n<script>go()</script>" => [2, '<script>'], "\n\n<b" => [3, 'does not read'], '<?php x ?>' => [1, 'instruction']] as $inside => [$line, $why]) {
            $refused = $markup->svg($open . '>' . $inside . '</svg>');
            self::assertNull($refused->svg);
            self::assertCount(1, $refused->takenOut);
            self::assertSame($line, $refused->takenOut[0]->line, $inside);
            self::assertStringContainsString($why, $refused->takenOut[0]->why);
        }
    }

    private function markup(): Markup
    {
        return $this->registry(new MemoryLogger())->markup('acme');
    }

    private function registry(MemoryLogger $logger, Registrant ...$registrants): WordPressExtensions
    {
        $cleaner = new class implements HtmlCleaner {
            public function clean(string $html, ?string $extension = null, bool $part = false, ?Addresses $within = null): string
            {
                return $extension . ': ' . $html;
            }

            public function template(string $html, string $extension, bool $part = false, ?Addresses $within = null): string
            {
                return $extension . ': ' . $html;
            }
        };

        return LoneRegistry::with($logger, array_values($registrants), markups: static fn(): AddOnMarkups => new AddOnMarkups($cleaner, new FakeOwnSites(), PlainTranslations::make()));
    }
}
