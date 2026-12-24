<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Domain\EmailRuleViolation;
use OrillaCart\Notifications\Domain\Layout\EmailColor;
use OrillaCart\Notifications\Domain\Layout\EmailLayout;
use OrillaCart\Notifications\Domain\Layout\EmailText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EmailLayoutTest extends TestCase
{
    public function testEveryPieceIsKeptAsItCameAndItsWordsAreFound(): void
    {
        $pieces = [
            ['type' => 'heading', 'text' => 'Hello {first_name}', 'level' => 2, 'align' => 'center', 'color' => '#aa0000'],
            ['type' => 'text', 'text' => 'Some <strong>words</strong>', 'size' => 'large', 'background' => '#eeeeee'],
            ['type' => 'list', 'items' => ['One', 'Two'], 'numbered' => true],
            ['type' => 'picture', 'image' => 5, 'alt' => 'Our lamps', 'width' => 300, 'align' => 'right', 'url' => 'https://shop.test/'],
            ['type' => 'columns', 'columns' => [[['type' => 'button', 'text' => 'Pay', 'to' => 'pay', 'link' => true]], [['type' => 'part', 'part' => 'order-items']]], 'widths' => 'wide_last'],
            ['type' => 'line'],
            ['type' => 'space', 'height' => 40],
        ];
        $layout = EmailLayout::from('  Order   {order_number} ', $pieces);

        self::assertSame('Order {order_number}', $layout->subject);
        self::assertSame($pieces, $layout->toArray());
        self::assertSame(['Order {order_number}', 'Hello {first_name}', 'Some <strong>words</strong>', 'One', 'Two', 'Our lamps', 'Pay'], $layout->texts());
        self::assertSame(['order_number', 'first_name'], $layout->values());
        self::assertSame([['pay'], ['order-items']], [$layout->places(), $layout->parts()]);
        $shouted = $layout->withTexts(strtoupper(...));
        self::assertSame('SOME <strong>WORDS</strong>', $shouted->texts()[2], 'and what it is changed to is cleaned as any text');
        self::assertCount(\count($layout->texts()), $shouted->texts());
    }

    /** @param list<mixed> $pieces */
    #[DataProvider('refused')]
    public function testWhatIsNoPieceIsRefused(array $pieces): void
    {
        $this->expectException(EmailRuleViolation::class);
        EmailLayout::from('Subject', $pieces);
    }

    /** @return iterable<string, array{list<mixed>}> */
    public static function refused(): iterable
    {
        yield 'no piece' => [['text']];
        yield 'an unknown kind' => [[['type' => 'html', 'html' => '<b>']]];
        yield 'a field it does not have' => [[['type' => 'line', 'style' => 'x']]];
        yield 'a colour that ends its style' => [[['type' => 'text', 'text' => 'x', 'color' => 'red;}']]];
        yield 'a colour with a line after it' => [[['type' => 'text', 'text' => 'x', 'color' => "#aa0000\n"]]];
        yield 'a size of its own' => [[['type' => 'text', 'text' => 'x', 'size' => '99px']]];
        yield 'an address of a script' => [[['type' => 'button', 'text' => 'x', 'url' => 'javascript:alert(1)']]];
        yield 'an address that ends its attribute' => [[['type' => 'button', 'text' => 'x', 'url' => 'https://a.b/"onclick="x']]];
        yield 'a button that goes nowhere' => [[['type' => 'button', 'text' => 'x']]];
        yield 'a part that is a path' => [[['type' => 'part', 'part' => '../layout']]];
        yield 'columns in columns' => [[['type' => 'columns', 'columns' => [[['type' => 'columns', 'columns' => [[], []]]], []]]]];
        yield 'one column' => [[['type' => 'columns', 'columns' => [[]]]]];
        yield 'too many pieces, those in columns counted' => [[['type' => 'columns', 'columns' => [array_fill(0, 60, ['type' => 'line']), array_fill(0, 60, ['type' => 'line'])]]]];
        yield 'too long a text' => [[['type' => 'text', 'text' => str_repeat('x', EmailText::MAX_LENGTH + 1)]]];
    }

    #[DataProvider('texts')]
    public function testATextIsWrittenAnewOfWhatMailShows(string $html, string $clean): void
    {
        self::assertSame($clean, EmailText::clean($html));
        self::assertSame($clean, EmailText::clean($clean), 'and stays so');
    }

    /** @return iterable<string, array{string, string}> */
    public static function texts(): iterable
    {
        yield 'words' => ['Fish & chips', 'Fish &amp; chips'];
        yield 'marks' => ['<b class="x" onclick="y">a</b><i>b</i><u>c</u><del>d</del><br/>e', '<strong>a</strong><em>b</em><u>c</u><s>d</s><br>e'];
        yield 'a script' => ['a<script>alert(1)</script><img src=x onerror=y>', 'a'];
        yield 'a link' => ['<a href="https://a.b/?x=1&y=2" target="_blank" style="x">y</a>', '<a href="https://a.b/?x=1&amp;y=2">y</a>'];
        yield 'a link that runs' => ['<a href=" java\nscript:x">y</a>', 'y'];
        yield 'a comment that opens a tag' => ['a<!--><b onload=x>-->b', 'a<strong>--&gt;b</strong>'];
        yield 'paragraphs' => ['<p>one</p><p>two</p>', 'one two'];
        yield 'markup written out' => ['&lt;script&gt;', '&lt;script&gt;'];
    }

    public function testATextWhoseValuesAreAllEmptySaysNothing(): void
    {
        $value = static fn(string $name): ?string => ['a' => 'A{b}', 'b' => ''][$name] ?? null;

        self::assertSame('A{b} and ', EmailText::filled('{a} and {b}', $value), 'a value is not read for values');
        self::assertNull(EmailText::filled('Note: {b}', $value));
        self::assertSame('{c}', EmailText::filled('{c}', $value), 'no value of the email: words');
    }

    public function testWordsOnAColourAreTheOneThatReadsBetter(): void
    {
        self::assertSame(['#ffffff', '#ffffff', '#000000', '#000000'], array_map(EmailColor::on(...), ['#000000', '#2271b1', '#ffee00', '#ffffff']));
    }
}
