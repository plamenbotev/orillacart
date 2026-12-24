<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Notifications;

use OrillaCart\Notifications\Application\EmailHtml;
use OrillaCart\Notifications\Domain\EmailLook;
use OrillaCart\Notifications\Domain\Layout\EmailLayout;
use PHPUnit\Framework\TestCase;

final class EmailHtmlTest extends TestCase
{
    public function testAButtonIsOneInOutlookTooAndIsLeftOutWhenItLeadsNowhere(): void
    {
        $html = $this->html([['type' => 'button', 'text' => 'Pay <now>', 'to' => 'pay', 'align' => 'center'], ['type' => 'button', 'text' => 'Track', 'to' => 'tracking']]);

        self::assertStringContainsString('<td bgcolor="#2271b1"', $html);
        self::assertStringContainsString('mso-padding-alt:10px 18px', $html);
        self::assertStringContainsString('<a href="https://shop.test/pay?a=1&amp;b=2"', $html);
        self::assertStringContainsString('>Pay &lt;now&gt;</a>', $html);
        self::assertStringNotContainsString('Track', $html);
    }

    public function testColumnsAreATableToOutlookAndStandUnderEachOtherOnAPhone(): void
    {
        $html = $this->html([['type' => 'columns', 'widths' => 'wide_first', 'columns' => [[['type' => 'picture', 'image' => 5, 'alt' => 'A "lamp"']], [['type' => 'text', 'text' => 'Beside it']]]]]);

        self::assertSame(2, substr_count($html, 'class="oc-column"'));
        self::assertStringContainsString('<!--[if mso]><td width="67%"', $html);
        self::assertStringContainsString('max-width:369px', $html);
        self::assertStringContainsString('width="353" alt="A &quot;lamp&quot;"', $html, 'no wider than its column');
        self::assertSame(substr_count($html, '<!--[if mso]>'), substr_count($html, '<![endif]-->'));
    }

    public function testWhatHasNothingToSayIsLeftOut(): void
    {
        self::assertSame('', $this->html([
            ['type' => 'text', 'text' => 'Note: {note}'],
            ['type' => 'heading', 'text' => ''],
            ['type' => 'list', 'items' => ['{note}']],
            ['type' => 'picture', 'image' => 6, 'alt' => 'gone'],
            ['type' => 'part', 'part' => 'order-items'],
        ]));
    }

    public function testLinksInATextHaveTheShopsColour(): void
    {
        self::assertStringContainsString('See <a style="color:#2271b1;" href="https://a.b/">us</a>, Ada</p>', $this->html([['type' => 'text', 'text' => 'See <a href="https://a.b/">us</a>, {name}']]));
    }

    /** @param list<array<string, mixed>> $pieces */
    private function html(array $pieces): string
    {
        $html = new EmailHtml(new EmailLook(), ['name' => 'Ada', 'note' => '', 'to_pay' => 'https://shop.test/pay?a=1&amp;b=2', 'to_tracking' => ''], ['order-items' => ' '], static fn(int $id): ?string => $id === 5 ? 'https://shop.test/5.png' : null);

        return $html->of(EmailLayout::from('Subject', $pieces)->pieces);
    }
}
