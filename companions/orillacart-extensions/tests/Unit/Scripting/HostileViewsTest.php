<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\Views;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Tests\Fixtures\Scripting\MarkupInMemory;
use OrillaCartExtensions\Tests\Fixtures\Scripting\TemplatesInMemory;
use PHPUnit\Framework\TestCase;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * PLAN 1285: templates put together at random, always the same ones. Each is shown or refused with a reason, never
 * anything else, and a value of the data is only ever text in what it shows.
 */
final class HostileViewsTest extends TestCase
{
    private const int TEMPLATES = 20000;

    private const array PIECES = [
        '{{ a }}', '{{ b.c }}', '{{ . }}', '{{ missing }}', '{{ "Add" }}', '{{#a}}', '{{/a}}', '{{^a}}', '{{#list}}', '{{/list}}', '{{^list}}', '{{#b}}', '{{/b}}',
        '{{#list}}{{ . }}{{/list}}', '{{#b}}{{ c }}{{/b}}', '{{^missing}}none{{/missing}}', '{{> part.html }}', '{{> self.html }}', '{{> ../x.html }}', '{{! note }}',
        '{{', '}}', '{', '}', '{{{', '}}}', '{{{ a }}}', '{{& a }}', '{{ a | raw }}', '{{ a() }}', '{{ a.b.c.d }}', '{{ a. }}', '{{ .a }}', '{{}}', '{{ }}', '{{#}}', '{{/}}', '{{>}}', "{{ a\n}}",
        '{% if a %}', '{{ "x', '{{ "a\"b" }}', "{{ 'a' }}", '{{ __class__ }}', '{{ 1 }}', '{{ a[0] }}', '{{ é }}', "\xC3", "\x00", '<p>', '</p>', '<a href="', '">', '<!--', '-->', ' ', "\n", 'text', '<?php x();', '$a', '\\',
    ];

    private const string HOSTILE = '"><script>x(\'&amp;\')</script>{{ b.c }}{{> part.html }}<!--';

    /** Its place in what is shown: letters no escaping changes and no template here holds. */
    private const string PLACE = 'QZVALUEZQ';

    public function testATemplateIsShownOrRefusedAndAValueIsOnlyText(): void
    {
        $random = new Randomizer(new Xoshiro256StarStar(1285));
        $shown = $refused = $printing = 0;
        for ($i = 0; $i < self::TEMPLATES; ++$i) {
            $source = '';
            for ($n = $random->getInt(1, 8); $n > 0; --$n) {
                $source .= self::PIECES[$random->getInt(0, \count(self::PIECES) - 1)];
            }
            $hostile = self::render($source, self::HOSTILE);
            $plain = self::render($source, self::PLACE);
            self::assertSame($plain === null, $hostile === null, 'whether it shows does not depend on what a value says: ' . $source);
            if ($hostile === null || $plain === null) {
                ++$refused;
                continue;
            }
            ++$shown;
            $printing += (int) str_contains($plain, self::PLACE);
            self::assertSame(str_replace(self::PLACE, '&quot;&gt;&lt;script&gt;x(&apos;&amp;amp;&apos;)&lt;/script&gt;{{ b.c }}{{&gt; part.html }}&lt;!--', $plain), $hostile, $source);
        }
        self::assertGreaterThan(self::TEMPLATES / 40, $printing, 'many show a value');
        self::assertGreaterThan(self::TEMPLATES / 10, $refused);
        self::assertGreaterThan(self::TEMPLATES / 10, $shown);
    }

    /** What the template makes, before it is cleaned; null when it is refused. */
    private static function render(string $source, string $value): ?string
    {
        $sources = new TemplatesInMemory('toy', ['self.html' => $source, 'part.html' => '<i>{{ a }}</i>']);
        try {
            return new Views($sources, MarkupInMemory::with())->screen('toy', 'self.html', ['a' => $value, 'b' => ['c' => $value], 'list' => [$value, $value]]);
        } catch (ScriptError|BudgetExceeded $refusal) {
            self::assertNotSame('', $refusal->getMessage());

            return null;
        }
    }
}
