<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Extension\Markup;

use OrillaCart\Extension\Markup\PageText;
use PHPUnit\Framework\TestCase;

final class PageTextTest extends TestCase
{
    public function testTextHoldsNoTagAndNoShortcode(): void
    {
        self::assertSame('&lt;b&gt; &quot;a&quot; &amp;amp; &#91;gallery ids=1]', PageText::escaped('<b> "a" &amp; [gallery ids=1]'));
    }

    public function testDataReadsBackAsItWasAndHoldsNoShortcode(): void
    {
        $data = ['name' => '[gallery ids=1] \\[x] "q" --> </script>', 'list' => [true, [1, -2.0], '[a]'], 'empty' => [], 'none' => new \stdClass()];
        $json = PageText::json($data);

        self::assertEquals($data, ['none' => new \stdClass()] + (array) json_decode($json, true, 512, \JSON_THROW_ON_ERROR));
        self::assertDoesNotMatchRegularExpression('/\[[^\s\]]|<|-->/', $json, 'a list opens with a space after its bracket');
        self::assertStringContainsString('-2.0', $json);
    }
}
