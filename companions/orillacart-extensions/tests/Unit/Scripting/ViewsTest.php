<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Scripting;

use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Platform\I18n\ShopMoneyText;
use OrillaCart\Platform\Views\ViewTemplateWords;
use OrillaCart\Scripting\Application\Views;
use OrillaCart\Scripting\Domain\BudgetExceeded;
use OrillaCart\Scripting\Domain\CleanHtml;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Scripting\Domain\ScriptError;
use OrillaCart\Scripting\Domain\View\ViewParser;
use OrillaCart\Scripting\Domain\View\ViewSyntaxError;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Settings\Domain\DimensionUnit;
use OrillaCart\Settings\Domain\StoreSettings;
use OrillaCart\Settings\Domain\WeightUnit;
use OrillaCart\Shared\Domain\Currency;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Tests\Fixtures\Geography\InMemoryCountryRepository;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\RecordingDispatcher;
use OrillaCart\Tests\Fixtures\Scripting\AllowListHtmlCleaner;
use OrillaCart\Tests\Fixtures\Scripting\TemplatesInMemory;
use OrillaCart\Tests\Fixtures\Settings\InMemorySettingsRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Design 83: an extension's templates print what the script prepared, escaped, and nothing else; they work nothing
 * out and run no code.
 */
final class ViewsTest extends TestCase
{
    /** @var array<string, string> */
    private array $templates = [];

    private AllowListHtmlCleaner $cleaner;

    protected function setUp(): void
    {
        $this->cleaner = new AllowListHtmlCleaner();
    }

    public function testValuesAreEscapedInTextAndInAttributes(): void
    {
        $this->templates['card.html'] = '<p class="{{ tone }}">{{ name }} costs {{ price }}</p>';

        self::assertSame('<p class="&quot; onclick=&quot;x">&lt;b&gt;Tea&lt;/b&gt; &amp; cake costs 4.50</p>', $this->render('card.html', ['tone' => '" onclick="x', 'name' => '<b>Tea</b> & cake', 'price' => '4.50']));
    }

    public function testSectionsRepeatOverAListAndShowWhenEmpty(): void
    {
        $this->templates['list.html'] = '<ul>{{#products}}<li>{{ name }} in {{ shop }}</li>{{/products}}{{^products}}<li>None</li>{{/products}}</ul>';

        self::assertSame('<ul><li>Tea in Corner</li><li>Cake in Corner</li></ul>', $this->render('list.html', ['shop' => 'Corner', 'products' => [['name' => 'Tea'], ['name' => 'Cake']]]));
        self::assertSame('<ul><li>None</li></ul>', $this->render('list.html', ['products' => []]));
        self::assertSame('<ul><li>None</li></ul>', $this->render('list.html', []));
    }

    public function testASectionOfAValueShowsOnceAndTheCurrentItemPrints(): void
    {
        $this->templates['flags.html'] = '{{#sale}}<b>Sale</b>{{/sale}}{{^sale}}<i>Full price</i>{{/sale}}{{#order}}#{{ number }}{{/order}}{{#tags}}[{{ . }}]{{/tags}}';

        self::assertSame('<b>Sale</b>#12[a][b]', $this->render('flags.html', ['sale' => true, 'order' => ['number' => 12], 'tags' => ['a', 'b']]));
        self::assertSame('<i>Full price</i>', $this->render('flags.html', ['sale' => false, 'order' => null, 'tags' => []]));
    }

    public function testPartialsAreTheExtensionsOwnAndNestOnlySoDeep(): void
    {
        $this->templates['page.html'] = '<div>{{#items}}{{> parts/item.html }}{{/items}}</div>';
        $this->templates['parts/item.html'] = '<span>{{ name }}</span>';
        $this->templates['loop.html'] = 'x{{> loop.html }}';

        self::assertSame('<div><span>A</span><span>B</span></div>', $this->render('page.html', ['items' => [['name' => 'A'], ['name' => 'B']]]));

        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage('Partials nest at most 8 deep');
        $this->render('loop.html', []);
    }

    public function testOnlyCleanedHtmlIsPrintedAsItStands(): void
    {
        $this->templates['body.html'] = '<div>{{ description }}|{{ text }}</div>';

        self::assertSame('<div><p>Fine <strong>tea</strong></p>|&lt;p&gt;raw&lt;/p&gt;</div>', $this->render('body.html', ['description' => CleanHtml::cleaned('<p>Fine <strong>tea</strong></p>'), 'text' => '<p>raw</p>']));
    }

    public function testWhatTheTemplateMadeIsCleanedAsTheExtensionsHtml(): void
    {
        $this->templates['raw.html'] = '<div><script>alert(1)</script><a href="javascript:alert(1)" onclick="x">go</a></div>';

        self::assertSame('<div><a>go</a></div>', $this->render('raw.html', []));
        self::assertSame(['shipping'], $this->cleaner->cleaned);
    }

    public function testWordsAreTheExtensionsTranslation(): void
    {
        $this->templates['buy.html'] = '<b>{{ "Add to cart" }}</b>';

        self::assertSame('<b>In den Warenkorb &lt;jetzt&gt;</b>', $this->render('buy.html', []));
        self::assertSame(
            [['text' => 'Add to cart', 'plural' => null, 'context' => '', 'line' => 1], ['text' => 'Sold out', 'plural' => null, 'context' => '', 'line' => 2]],
            new ViewTemplateWords()->of('buy.html', "{{#a}}{{ \"Add to cart\" }}{{/a}}\n{{ \"Sold out\" }}"),
        );
    }

    public function testAListOrAMapIsNotPrinted(): void
    {
        $this->templates['wrong.html'] = '{{ products }}';

        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage('{{ products }} is a list');
        $this->render('wrong.html', ['products' => [1, 2]]);
    }

    public function testAMissingTemplateOrOneOutsideTheFolderIsRefused(): void
    {
        try {
            $this->render('../secrets.html', []);
            self::fail('a path that climbs out');
        } catch (ScriptError $e) {
            self::assertStringContainsString('is not a template of the extension', $e->getMessage());
        }
        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage('The extension has no template "none.html"');
        $this->render('none.html', []);
    }

    public function testATemplateMakesOnlySoMuch(): void
    {
        $this->templates['many.html'] = '{{#rows}}{{#rows}}{{#rows}}{{ x }}{{/rows}}{{/rows}}{{/rows}}';

        $this->expectException(BudgetExceeded::class);
        $this->render('many.html', ['x' => 'y', 'rows' => array_fill(0, 60, ['x' => 'y'])]);
    }

    /** @return iterable<string, array{string, string}> */
    public static function notTemplates(): iterable
    {
        yield 'an expression' => ['{{ price * 2 }}', 'it works nothing out'];
        yield 'a filter' => ['{{ name|upper }}', 'it works nothing out'];
        yield 'a call' => ['{{ shop.find(1) }}', 'it works nothing out'];
        yield 'raw output' => ['{{{ html }}}', 'every value escaped'];
        yield 'raw output with &' => ['{{& html }}', 'every value escaped'];
        yield 'a section not closed' => ["<p>\n{{#items}}", 'is not closed'];
        yield 'sections crossed' => ['{{#a}}{{#b}}{{/a}}{{/b}}', 'close the inner section first'];
        yield 'a close with no open' => ['x{{/a}}', 'closes no section'];
        yield 'a partial outside the folder' => ['{{> ../x.html }}', 'a partial is a template of the extension'];
        yield 'a partial that is not a template' => ['{{> notes.md }}', 'a partial is a template of the extension'];
        yield 'a tag not closed' => ['{{ name ', 'is not closed with }}'];
        yield 'words with a quote' => ['{{ "a"b" }}', 'Words are written in double quotes'];
    }

    #[DataProvider('notTemplates')]
    public function testWhatIsNotATemplateIsRefusedWithWhy(string $source, string $why): void
    {
        $this->expectException(ViewSyntaxError::class);
        $this->expectExceptionMessage($why);
        ViewParser::parse($source);
    }

    public function testARefusalNamesItsLine(): void
    {
        self::assertSame(['line' => 3, 'message' => 'The section {{#items}} is not closed with {{/items}}'], new ViewTemplateWords()->problem('shipping', 'list.html', "<ul>\n\n{{#items}}\n<li>"));
        self::assertNull(new ViewTemplateWords()->problem('shipping', 'name.html', '<p>{{ name }}</p>'));
    }

    public function testTheTemplatesOwnTextIsCheckedAsAPageWouldKeepIt(): void
    {
        $found = new ViewTemplateWords()->code('a.html', "<p>{{ name }}</p>\n<button onclick=\"go()\">{{ \"Go\" }}</button>\n<style>p{}</style>", 'shipping');

        self::assertSame([2, 3], array_column($found, 'line'));
    }

    /** Design 83: a frame's screen is not cleaned for a page; its values are escaped as everywhere. */
    public function testAScreenIsLeftToItsFrame(): void
    {
        $this->templates['screen.html'] = '<form id="f"><input name="email" value="{{ email }}"><canvas></canvas></form>';

        self::assertSame(
            '<form id="f"><input name="email" value="&quot;&gt;&lt;b&gt;"><canvas></canvas></form>',
            new Views(new TemplatesInMemory('shipping', $this->templates), $this->cleaner)->screen('shipping', 'screen.html', ['email' => '"><b>']),
        );
        self::assertSame([], $this->cleaner->cleaned);
        $words = new ViewTemplateWords();
        self::assertNotSame([], $words->code('screen.html', $this->templates['screen.html'], 'shipping'));
        self::assertSame([], $words->code('screen.html', $this->templates['screen.html'], 'shipping', true));
        self::assertCount(1, $words->code('screen.html', '<form><button onclick="go()">Go</button></form>', 'shipping', true), 'a handler runs nowhere');
    }

    public function testMoneyIsWrittenAsTheShopWritesPricesInItsOwnCurrency(): void
    {
        $this->templates['price.html'] = '<p>{{ price }} / {{ dollars }}</p>';
        $geography = new GeographyService(new InMemoryCountryRepository());
        $settings = new SettingsService(new InMemorySettingsRepository(new StoreSettings(new Currency('EUR'), null, WeightUnit::Kilogram, DimensionUnit::Centimetre, currencySign: '€')), new RecordingDispatcher(), $geography, new ImmediateTransactions());
        $views = new Views(new TemplatesInMemory('shipping', $this->templates), $this->cleaner, new ShopMoneyText($settings));

        self::assertSame('<p>1,234.50 € / 5.00 USD</p>', $views->render('shipping', 'price.html', ['price' => Money::of('1234.5'), 'dollars' => Ops::inCurrency(Money::of('5'), 'USD')]), 'never converted: written in the currency it is in');
    }

    private function render(string $path, mixed $data): string
    {
        $sources = new TemplatesInMemory('shipping', $this->templates, ['Add to cart' => 'In den Warenkorb <jetzt>']);

        return new Views($sources, $this->cleaner)->render('shipping', $path, $data);
    }
}
