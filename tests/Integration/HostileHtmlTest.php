<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\Twig\ScriptFreeHtml;
use OrillaCart\Tests\Fixtures\Html\HostileHtml;
use OrillaCart\Tests\Fixtures\Html\HtmlJudge;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * PLAN 1285: whatever HTML an extension puts together, what reaches the shop's page only shows something. The pieces
 * are made at random from what has fooled cleaners before, always the same ones, and judged by a parser that shares
 * nothing with the cleaner.
 */
final class HostileHtmlTest extends TestCase
{
    private const int PIECES = 3000;

    /** @return iterable<string, array{string, string}> */
    public static function places(): iterable
    {
        yield 'the page' => ['', ''];
        yield 'a cell of a table' => ['<table><tr><td>', '</td></tr></table>'];
        yield 'a label of the shop\'s form' => ['<form action="/pay"><label>', '</label><input name="email"></form>'];
        yield 'an item of a list' => ['<ul><li>', '</li></ul>'];
        yield 'a part of an item' => ['<ul><li><section>', '</section></li></ul>'];
        yield 'a term\'s text' => ['<dl><dd>', '</dd></dl>'];
    }

    #[DataProvider('places')]
    public function testNothingThatRunsReachesThePage(string $before, string $after): void
    {
        $hostile = new HostileHtml(1285);
        $shown = 0;
        for ($i = 0; $i < self::PIECES; ++$i) {
            $piece = $hostile->piece();
            $clean = ScriptFreeHtml::clean($piece, 'toy');
            $shown += (int) str_contains($clean, '<');
            self::assertSame([], HtmlJudge::wrongs($clean, $before, $after), 'made of ' . json_encode($piece, \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_UNESCAPED_SLASHES));
        }
        self::assertGreaterThan(self::PIECES / 4, $shown, 'much of it stays as HTML: the test is not of text alone');
    }

    public function testAnItemStandsInItsListAndAPieceForOneMayStandAlone(): void
    {
        self::assertSame('one<ul><li>two</li></ul>', ScriptFreeHtml::clean('<li>one</li><ul><li>two</li></ul>'));
        self::assertSame('<dl><div><dt>a</dt><dd>b</dd></div></dl>c', ScriptFreeHtml::clean('<dl><div><dt>a</dt><dd>b</dd></div></dl><dd>c</dd>'));
        self::assertSame('<h2>a <b>b</b></h2>', ScriptFreeHtml::clean('<h2>a <b><h3>b</h3></b></h2>'));
        self::assertSame('<select><option>x</option></select>', ScriptFreeHtml::clean('<select><b><option>x</option></b></select>'));
        self::assertSame('<li>one</li><li>two</li>', ScriptFreeHtml::clean('<li>one</li><li>two</li>', null, true), 'a part of a list, cleaned again with it');
    }

    public function testTheJudgeFindsWhatIsWrongWithThePiecesThemselves(): void
    {
        $hostile = new HostileHtml(1285);
        $wrong = 0;
        for ($i = 0; $i < self::PIECES; ++$i) {
            $wrong += (int) (HtmlJudge::wrongs($hostile->piece()) !== []);
        }
        self::assertGreaterThan(self::PIECES / 2, $wrong);
        self::assertSame(['a script that runs'], HtmlJudge::wrongs('<script>x()</script>'));
        self::assertSame(['a[href="java' . "\n" . 'script:x()"]'], HtmlJudge::wrongs("<a href=\"java\nscript:x()\">x</a>"));
        self::assertSame(['<style>'], HtmlJudge::wrongs('<style>p{}</style>'));
        self::assertSame(['what follows it is no longer read as the page\'s own'], HtmlJudge::wrongs('</div>'));
        self::assertSame([], HtmlJudge::wrongs('<p class="x">Plain <a href="/cart">text</a></p>'));
    }
}
