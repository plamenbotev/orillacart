<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Shop;
use OrillaCart\Shared\I18n\Language;
use OrillaCart\Shared\I18n\PluralForms;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Tests\Fixtures\Extension\KeptWords;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\FakeLanguages;
use OrillaCart\Tests\Fixtures\I18n\FakeContentLanguages;
use OrillaCart\Tests\Fixtures\I18n\FakeTranslationService;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Translations\Application\WordLists;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedOwnEmail;
use OrillaCartExtensions\Packages\Application\BrowserWords;
use OrillaCartExtensions\Packages\Application\Dto\EnablePackage;
use OrillaCartExtensions\Packages\Application\Dto\ExtensionWord;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\Dto\PackageExport;
use OrillaCartExtensions\Packages\Application\Dto\PackageManifest;
use OrillaCartExtensions\Packages\Application\ExtensionTranslations;
use OrillaCartExtensions\Packages\Application\ExtensionWordHolder;
use OrillaCartExtensions\Packages\Application\ExtensionWords;
use OrillaCartExtensions\Packages\Application\FilesUnderTest;
use OrillaCartExtensions\Packages\Application\FrameSettings;
use OrillaCartExtensions\Packages\Application\Host\TextFunctions;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\PackageTranslations;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Packages\Domain\PackageRuleViolation;
use OrillaCartExtensions\Packages\Infrastructure\PackageViewSources;
use OrillaCartExtensions\Platform\Views\ViewTemplateWords;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Dto\RunSetup;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Application\Views;
use OrillaCartExtensions\Tests\Fixtures\Packages\FakeSiteWords;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryPackageRepository;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use OrillaCartExtensions\Tests\Fixtures\Scripting\MarkupInMemory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * Design 57: an extension's words in the language shown, from its own translations, else the shop's, else as
 * written; listed from its declarations, scripts and templates; saved with their plural forms.
 */
final class ExtensionTranslationsTest extends TestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "greeter" { name: "Greeter", needs: { orders: read } }
        on person_erased nothing

        settings {
          greeting: text { label: "Greeting", help: "What it says" }
          tone: choice { label: "Tone", of: { warm: "Warm", cold: "Cold" } }
        }

        order_column "tickets" { label: "Tickets" fn value(order) { return "" } }

        fields on product { lead_time: number { label: "Lead time", help: "Days" } }

        fn hello(name) {
          return __("Hello %s")|replace({"%s": name})
        }

        fn items(count) {
          return _n("%d item", "%d items", count)|replace({"%d": count})
        }

        fn post() {
          return _x("Post", "a verb") ~ " " ~ __("Free shipping") ~ " " ~ __("Greeting")
        }

        fn where() { return language() }
        OCS;

    private KeptWords $kept;
    private ExtensionWordHolder $holder;
    private FakeTranslationService $service;
    private FakeLanguages $locale;
    private Package $package;
    private ExtensionTranslations $translations;
    private Scripts $scripts;
    private PackageRepository $repository;

    protected function setUp(): void
    {
        $this->locale = new FakeLanguages('en_US');
        $this->package = new Package('greeter', 'Greeter', new \DateTimeImmutable('2026-11-09'));
        $this->package->write('main.ocs', self::SCRIPT . "\n", new \DateTimeImmutable('2026-11-09'));
        $this->package->write('templates/note.html', "<p>{{ \"Thanks\" }}</p>\n<p>{{ days }}</p>\n", new \DateTimeImmutable('2026-11-09'));
        $this->repository = InMemoryPackageRepository::holding($this->package);
        $this->service = new FakeTranslationService();
        $this->kept = new KeptWords(new FakeContentLanguages([new Language('en', 'en_US', 'English'), new Language('de', 'de_DE', 'Deutsch'), new Language('pl', 'pl_PL', 'Polski')]), $this->locale, $this->service);
        // As the container gives them: made once a script needs them, since the words' own functions read the words.
        $catalog = new HostCatalog((function (): \Generator {
            yield new Builtins();
            yield new TextFunctions($this->translations);
        })());
        $this->scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        $this->holder = new ExtensionWordHolder($this->repository, new ExtensionWords($this->scripts, new ViewTemplateWords(MarkupInMemory::with())));
        $this->kept->extensions->heldWords = LoneRegistry::with(new NullLogger(), [$this->holder->register(...)], words: fn(): WordLists => $this->kept->lists)->heldWords();
        $this->translations = new ExtensionTranslations($this->holder, new FakeSiteWords($this->locale, ['de_DE' => ['Free shipping' => 'Kostenloser Versand', '%d item' => '%d Stück']]));
    }

    public function testPluralRulesFollowTheLanguage(): void
    {
        self::assertSame([2, 0, 1, 1], [PluralForms::count('en_US'), PluralForms::index('en_US', 1), PluralForms::index('en_US', 0), PluralForms::index('en_US', 5)]);
        self::assertSame([0, 0, 1], [PluralForms::index('fr_FR', 0), PluralForms::index('fr_FR', 1), PluralForms::index('fr_FR', 2)], 'French counts 0 as one');
        self::assertSame([3, 0, 1, 2, 1, 2], [PluralForms::count('pl_PL'), PluralForms::index('pl_PL', 1), PluralForms::index('pl_PL', 3), PluralForms::index('pl_PL', 5), PluralForms::index('pl_PL', 22), PluralForms::index('pl_PL', 12)]);
        self::assertSame([0, 2, 1], [PluralForms::index('ru_RU', 21), PluralForms::index('ru_RU', 11), PluralForms::index('uk', 34)]);
        self::assertSame([6, 0, 1, 2, 3, 4, 5], [PluralForms::count('ar'), PluralForms::index('ar', 0), PluralForms::index('ar', 1), PluralForms::index('ar', 2), PluralForms::index('ar', 7), PluralForms::index('ar', 11), PluralForms::index('ar', 100)]);
        self::assertSame([0, 1], [PluralForms::index('pt_BR', 0), PluralForms::index('pt_PT', 0)], 'Brazil\'s Portuguese counts 0 as one, Portugal\'s does not');
        self::assertSame([1, 0], [PluralForms::count('ja'), PluralForms::index('ja', 9)]);
        self::assertSame(2, PluralForms::count('xx_YY'), 'a language not listed takes English\'s');
    }

    public function testTheWordsMustBeWrittenInTheCall(): void
    {
        $compiled = $this->scripts->compile("fn f(name) { return __(name) ~ _n(\"a\", name, 2) ~ _x(\"a\", name) }\n", 'refused');

        self::assertSame([
            '"__" takes the words themselves, written as a string, so they can be listed for translators: put the values in after, as __("%s left")|replace({"%s": count})',
            '"_n" takes the words themselves, written as a string, so they can be listed for translators: put the values in after, as __("%s left")|replace({"%s": count})',
            '"_x" takes the words themselves, written as a string, so they can be listed for translators: put the values in after, as __("%s left")|replace({"%s": count})',
        ], array_map(static fn($finding): string => $finding->message, $compiled->findings));
        self::assertSame([
            ['text' => 'Hello %s', 'plural' => null, 'context' => '', 'line' => 14],
            ['text' => '%d item', 'plural' => '%d items', 'context' => '', 'line' => 18],
            ['text' => 'Post', 'plural' => null, 'context' => 'a verb', 'line' => 22],
            ['text' => 'Free shipping', 'plural' => null, 'context' => '', 'line' => 22],
            ['text' => 'Greeting', 'plural' => null, 'context' => '', 'line' => 22],
        ], $this->scripts->compile(self::SCRIPT . "\n", 'words')->words);
    }

    public function testTheWordsAreListedFromDeclarationsScriptsAndTemplatesOnceEach(): void
    {
        $words = new ExtensionWords($this->scripts, new ViewTemplateWords(MarkupInMemory::with()))->of($this->package);

        self::assertSame([
            ['Greeter', null, '', ['extension: name']],
            ['Greeting', null, '', ['settings: greeting, label', 'main.ocs, line 22']],
            ['What it says', null, '', ['settings: greeting, help']],
            ['Tone', null, '', ['settings: tone, label']],
            ['Warm', null, '', ['settings: tone, choices']],
            ['Cold', null, '', ['settings: tone, choices']],
            ['Tickets', null, '', ['order_column tickets: label']],
            ['Lead time', null, '', ['fields on product: lead_time, label']],
            ['Days', null, '', ['fields on product: lead_time, help']],
            ['Hello %s', null, '', ['main.ocs, line 14']],
            ['%d item', '%d items', '', ['main.ocs, line 18']],
            ['Post', null, 'a verb', ['main.ocs, line 22']],
            ['Free shipping', null, '', ['main.ocs, line 22']],
            ['Thanks', null, '', ['templates/note.html, line 1']],
        ], array_map(static fn(ExtensionWord $word): array => [$word->text, $word->plural, $word->context, $word->where], $words));
        self::assertNotSame(ExtensionWord::keyOf('Post'), ExtensionWord::keyOf('Post', null, 'a verb'), 'a context is another word');
    }

    public function testAScriptsWordsAreTheExtensionsTranslationThenTheShopsThenAsWritten(): void
    {
        $this->holder->kept()->save(1, [
            ExtensionWord::keyOf('Hello %s') => ['de_DE' => 'Hallo %s'],
            ExtensionWord::keyOf('Post', null, 'a verb') => ['de_DE' => 'Senden'],
            ExtensionWord::keyOf('Greeting') => ['de_DE' => 'Gruß'],
            ExtensionWord::keyOf('%d item', '%d items') => ['pl_PL' => ['%d produkt', '%d produkty', '%d produktów']],
        ]);
        $script = $this->scripts->load(self::SCRIPT . "\n", 'greeter', RunSetup::granted(new Grant('greeter')));

        self::assertSame(['Hello Ana', '1 item', '5 items', 'Post Free shipping Greeting', 'en_US'], [$script->run('fn_hello', 'Ana'), $script->run('fn_items', 1), $script->run('fn_items', 5), $script->run('fn_post'), $script->run('fn_where')], 'the default language: as written');

        $this->locale->locale = 'de_DE';
        self::assertSame(['Hallo Ana', 'Senden Kostenloser Versand Gruß', '5 Stück', 'de_DE'], [$script->run('fn_hello', 'Ana'), $script->run('fn_post'), $script->run('fn_items', 5), $script->run('fn_where')], 'the extension\'s, then the shop\'s for its own words');

        $this->locale->locale = 'pl_PL';
        self::assertSame(['1 produkt', '3 produkty', '5 produktów', '22 produkty'], [$script->run('fn_items', 1), $script->run('fn_items', 3), $script->run('fn_items', 5), $script->run('fn_items', 22)], 'Polish has three forms');
        $this->holder->kept()->save(1, [ExtensionWord::keyOf('%d item', '%d items') => ['pl_PL' => ['%d produkt', '%d produkty', '']]]);
        self::assertSame('5 produkty', $script->run('fn_items', 5), 'a form left empty takes the nearest filled one before it');
    }

    public function testAFramesScriptIsGivenItsWordsAndHowTheShopWritesPrices(): void
    {
        $code = <<<'JS'
            const { __ } = orillacart;
            say(orillacart.__('Hello %s', name), orillacart._x("Post", 'a verb'), orillacart.__( `It\'s \u20ac5` ));
            say(orillacart._n('%d item', "%d items", n), orillacart._n('%d day', '%d days', n));
            say(orillacart.__(name), orillacart.__('a' + name), orillacart._x('Alone'), orillacart.__('Not translated'), my_orillacart.__('Other'));
            JS;
        self::assertSame(
            [['Hello %s', null, '', 2], ['Post', null, 'a verb', 2], ['It\'s €5', null, '', 2], ['%d item', '%d items', '', 3], ['%d day', '%d days', '', 3], ['Not translated', null, '', 4]],
            array_map(static fn(array $word): array => array_values($word), BrowserWords::of($code)),
            'a word made as the script runs cannot be listed',
        );
        $this->package->write('assets/hello.js', $code, new \DateTimeImmutable('2026-11-10'));
        $this->repository->save($this->package);
        $listed = array_column(array_map(static fn(ExtensionWord $word): array => [$word->text, $word->where], new ExtensionWords($this->scripts)->of($this->package)), 1, 0);
        self::assertSame(['main.ocs, line 14', 'assets/hello.js, line 2'], $listed['Hello %s'], 'the same words are one word');

        $this->holder->kept()->save(1, [
            ExtensionWord::keyOf('Hello %s') => ['pl_PL' => 'Cześć %s'],
            ExtensionWord::keyOf('Post', null, 'a verb') => ['pl_PL' => 'Wyślij'],
            ExtensionWord::keyOf('%d item', '%d items') => ['pl_PL' => ['%d produkt', '%d produkty', '%d produktów']],
        ]);
        $this->locale->locale = 'pl_PL';
        $shop = self::createStub(Shop::class);
        $shop->method('currency')->willReturn('EUR');
        $shop->method('shopperCurrency')->willReturn('JPY');
        $shop->method('language')->willReturn('pl_PL');
        $shop->method('decimals')->willReturnCallback(static fn(?string $currency): int => $currency === 'JPY' ? 0 : 2);
        $shop->method('money')->willReturnCallback(static fn(string $amount, ?string $currency): string => $currency === 'JPY' ? '¥1,234' : "1\u{a0}234,55 €");

        $given = new FrameSettings($shop, $this->translations)->of('greeter', [$code]);
        self::assertSame(['pl-PL', 'JPY'], [$given['language'], $given['currency']]);
        self::assertSame([
            'EUR' => ['before' => '', 'thousands' => "\u{a0}", 'point' => ',', 'after' => ' €', 'decimals' => 2],
            'JPY' => ['before' => '¥', 'thousands' => ',', 'point' => '', 'after' => '', 'decimals' => 0],
        ], $given['prices']);
        self::assertSame(["\x04Hello %s" => 'Cześć %s', "a verb\x04Post" => 'Wyślij'], $given['words'], 'a word not translated is not sent');
        self::assertSame(["\x04%d item\0%d items"], array_keys($given['plurals']));
        ['forms' => $forms, 'by' => $by] = $given['plurals']["\x04%d item\0%d items"];
        self::assertSame(['%d produktów', '%d produkt', '%d produkty', '%d produktów', '%d produkty'], array_map(static fn(int $count): string => $forms[$by[$count]], [0, 1, 3, 12, 122]));
    }

    /** They are looked up on every page the frame shows on: its files are not enabled with more than that takes. */
    public function testTheScriptsMarkNoMoreWordsThanAPageLooksUp(): void
    {
        $marked = static fn(int $words, string $call = "orillacart.__('w%d');\n"): string => implode('', array_map(static fn(int $at): string => \sprintf($call, $at), range(1, $words)));
        self::assertNull(BrowserWords::tooMany(['assets/a.js' => $marked(BrowserWords::MOST) . $marked(BrowserWords::MOST)]), 'the same words again are the same');
        self::assertSame(['assets/b.js', 2], \array_slice(array_values(BrowserWords::tooMany(['assets/a.js' => $marked(BrowserWords::MOST), 'assets/b.js' => "\norillacart.__('more');"]) ?? []), 0, 2));
        self::assertSame(BrowserWords::MOST_PLURALS + 1, BrowserWords::tooMany(['assets/a.js' => $marked(BrowserWords::MOST_PLURALS + 1, "orillacart._n('one', '%d', n);\n")])['line'] ?? null);
    }

    public function testAnEmailsWordsAreListedAndShownTranslated(): void
    {
        $email = <<<'OCS'

            email "hello" {
              title: "A greeting", values: { name: "Name" }, places: { home: "Home" }, subject: "Good day, {name}"
              pieces: [{ type: "columns", columns: [[{ type: "text", text: "Left" }], [{ type: "list", items: ["One", "Two"] }]] }, { type: "button", text: "Go", to: "home" }]
            }
            OCS;
        $source = 'extension "greeter" { name: "Greeter", needs: { email: send } }' . "\non person_erased nothing\n" . $email . "\n";
        $at = new \DateTimeImmutable('2026-12-30');
        $package = new Package('greeter', 'Greeter', $at);
        $package->write('main.ocs', $source, $at);
        $words = array_map(static fn(ExtensionWord $word): string => $word->text, new ExtensionWords($this->scripts, new ViewTemplateWords(MarkupInMemory::with()))->of($package));
        self::assertSame(['Greeter', 'A greeting', 'Good day, {name}', 'Name', 'Home', 'Left', 'One', 'Two', 'Go'], $words);

        $program = $this->scripts->load($source, 'greeter')->program();
        $shown = new ScriptedOwnEmail('greeter', 'Greeter', PackageManifest::of($program)->ofKind('email')[0], static fn(string $text): string => "<{$text}>", static fn(): array => []);
        self::assertSame(['greeter_hello', '<A greeting>', ['name' => '<Name>'], '<Good day, {name}>'], [$shown->id(), $shown->title(), $shown->values(), $shown->subject()]);
        self::assertSame([['type' => 'columns', 'columns' => [[['type' => 'text', 'text' => '<Left>']], [['type' => 'list', 'items' => ['<One>', '<Two>']]]]], ['type' => 'button', 'text' => '<Go>', 'to' => 'home']], $shown->pieces());
    }

    public function testDeclaredWordsAreShownTranslated(): void
    {
        $this->holder->kept()->save(1, [
            ExtensionWord::keyOf('Greeting') => ['de_DE' => 'Gruß'],
            ExtensionWord::keyOf('Warm') => ['de_DE' => 'Warm (de)'],
            ExtensionWord::keyOf('Tickets') => ['de_DE' => 'Tickets (de)'],
        ]);
        $this->locale->locale = 'de_DE';
        $program = $this->scripts->load(self::SCRIPT . "\n", 'greeter')->program();
        $loaded = LoadedPackage::of($this->package, $program, PackageManifest::of($program), $this->translations);

        $settings = $this->translations->settings('greeter', ...$loaded->manifest->settings());
        self::assertSame(['Gruß', 'What it says', ['warm' => 'Warm (de)', 'cold' => 'Cold']], [$settings[0]->label, $settings[0]->help, $settings[1]->choices]);
        self::assertSame(['Tickets (de)', 'Greeter'], [$loaded->word('Tickets'), $loaded->word('Greeter')]);
    }

    public function testTheWordsOfAnEnabledExtensionAreThoseOfTheFilesItRuns(): void
    {
        $at = new \DateTimeImmutable('2026-11-10');
        $this->package->enable([], [], $at);
        $this->package->write('main.ocs', str_replace('__("Free shipping")', '__("Edited since")', self::SCRIPT) . "\n", $at);
        $this->package->write('templates/note.html', "<p>{{ \"A new note\" }}</p>\n", $at);
        $this->repository->save($this->package);
        $words = new ExtensionWords($this->scripts, new ViewTemplateWords(MarkupInMemory::with()));

        $texts = array_map(static fn(ExtensionWord $word): string => $word->text, $words->of($this->package));
        self::assertContains('Free shipping', $texts);
        self::assertContains('Thanks', $texts);
        self::assertNotContains('Edited since', $texts, 'an edit\'s words wait for it to be enabled');
        self::assertNotContains('A new note', $texts);

        $this->package->disable($at);
        $this->repository->save($this->package);
        $texts = array_map(static fn(ExtensionWord $word): string => $word->text, $words->of($this->package));
        self::assertContains('Edited since', $texts, 'switched off, it is the files as they are');
        self::assertContains('A new note', $texts);
    }

    public function testTranslationsAreSavedByWordAndLanguageWithTheirFormsAndListed(): void
    {
        $words = new ExtensionWords($this->scripts, new ViewTemplateWords(MarkupInMemory::with()));
        $service = new PackageTranslations($this->repository, $words, $this->holder);
        $item = ExtensionWord::keyOf('%d item', '%d items');
        $hello = ExtensionWord::keyOf('Hello %s');

        $shown = $service->save('greeter', [$hello => ['de_DE' => 'Hallo %s', 'pl_PL' => 'Cześć %s'], $item => ['pl_PL' => ['%d produkt', '%d produkty', '%d produktów']]]);
        self::assertSame([['de_DE', 'Deutsch', 2], ['pl_PL', 'Polski', 3]], array_map(static fn(array $l): array => [$l['locale'], $l['name'], $l['forms']], $shown['languages']));
        $byKey = array_column($shown['words'], 'translations', 'key');
        self::assertSame(['de_DE' => ['Hallo %s'], 'pl_PL' => ['Cześć %s']], $byKey[$hello]);
        self::assertSame(['de_DE' => ['', ''], 'pl_PL' => ['%d produkt', '%d produkty', '%d produktów']], $byKey[$item], 'as many forms as each language has');

        // A language left out keeps its translation; an empty one removes it.
        $service->save('greeter', [$hello => ['pl_PL' => '']]);
        self::assertSame([$hello => ['de_DE' => ['Hallo %s']], $item => ['pl_PL' => ['%d produkt', '%d produkty', '%d produktów']]], $service->export($this->package));

        try {
            $service->save('greeter', ['0123456789abcdef' => ['de_DE' => 'x']]);
            self::fail('a word the extension does not have');
        } catch (PackageRuleViolation $e) {
            self::assertSame(['orillacart_extension_translation', 'There is no word "0123456789abcdef" to translate.'], [$e->errorCode, $e->getMessage()]);
        }
        try {
            $service->save('greeter', [$item => ['de_DE' => ['a', 'b', 'c']]]);
            self::fail('more forms than German has');
        } catch (PackageRuleViolation $e) {
            self::assertSame('"%d item" has 2 forms in Deutsch, not 3.', $e->getMessage());
        }

        // An import takes what it can: words it does not have and forms beyond the language's are left.
        $service->import($this->package, ['0123456789abcdef' => ['de_DE' => 'x'], $item => ['de_DE' => ['%d Stück', '%d Stück', 'drei']]]);
        self::assertSame(['%d Stück', '%d Stück'], $service->export($this->package)[$item]['de_DE']);
        $service->forget($this->package);
        self::assertSame([], $service->export($this->package));
    }

    /** Files that take the place of those that run wait for the owner's yes, and what they say in other languages with them. */
    public function testTheTranslationsOfReplacedFilesAreShownOnceTheyAreEnabled(): void
    {
        $words = new PackageTranslations($this->repository, new ExtensionWords($this->scripts, new ViewTemplateWords(MarkupInMemory::with())), $this->holder);
        $packages = new PackageService($this->repository, $this->scripts, new MockClock('2026-12-26'), new NullLogger(), new ImmediateTransactions(), translations: $words, settingRules: PlainSettingRules::make());
        [$hello, $new] = [ExtensionWord::keyOf('Hello %s'), ExtensionWord::keyOf('Goodbye')];
        $words->save('greeter', [$hello => ['de_DE' => 'Hallo %s']]);
        $yes = fn(): EnablePackage => new EnablePackage($this->package->filesDigest(), ['orders:read']);
        $packages->enable('greeter', $yes(), true);
        $theirs = ['main.ocs' => self::SCRIPT . "\nfn bye() { return __(\"Goodbye\") }\n"];

        $packages->import(new PackageExport('greeter', 'Greeter', '2.0', $theirs, translations: [$hello => ['de_DE' => 'Kauf woanders'], $new => ['de_DE' => 'Tschüss']]), replace: true);
        self::assertSame([$hello => ['de_DE' => ['Hallo %s']]], $words->export($this->package));
        self::assertStringContainsString("- its word {$hello} in de_DE: Kauf woanders", $packages->enableSummary('greeter', $yes(), true) ?? '');

        $packages->enable('greeter', $yes(), true);
        self::assertSame([$hello => ['de_DE' => ['Kauf woanders']], $new => ['de_DE' => ['Tschüss']]], $words->export($this->package));
        self::assertSame([], $this->package->waitingTranslations());

        $packages->disable('greeter');
        $packages->import(new PackageExport('greeter', 'Greeter', '3.0', $theirs, translations: [$hello => ['de_DE' => 'Guten Tag, %s']]), replace: true);
        self::assertSame(['Guten Tag, %s'], $words->export($this->package)[$hello]['de_DE'], 'shown to nobody while it is off');
    }

    public function testTheTranslationServiceGetsAnExtensionsWordsAndGivesThemBack(): void
    {
        $this->service->active = true;
        $service = new PackageTranslations($this->repository, new ExtensionWords($this->scripts, new ViewTemplateWords(MarkupInMemory::with())), $this->holder);
        $item = ExtensionWord::keyOf('%d item', '%d items');

        $service->changed($this->package);
        $package = $this->service->packages['addon_extension:1'];
        self::assertSame('Greeter', $package->title);
        self::assertSame(['%d item', '%d items'], array_values(array_filter($this->service->words('addon_extension', 1), static fn(string $key): bool => str_contains($key, $item), \ARRAY_FILTER_USE_KEY)));

        $this->service->finish('addon_extension', 1, "addon_extension:1:word.{$item}-1", 'de_DE', '%d Artikel');
        self::assertSame([1, 0], $this->kept->packages->pull());
        self::assertSame([$item => ['de_DE' => ['', '%d Artikel']]], $service->export($this->package));

        $service->forget($this->package);
        self::assertSame([], $this->service->packages);
    }

    public function testAnExtensionsTemplatesReadItsWords(): void
    {
        $this->holder->kept()->save(1, [
            ExtensionWord::keyOf('Thanks') => ['de_DE' => 'Danke'],
        ]);
        $this->locale->locale = 'de_DE';
        $this->package->enable([], [], new \DateTimeImmutable('2026-11-10'));
        $this->repository->save($this->package);
        $views = new Views(new PackageViewSources($this->repository, $this->translations, new FilesUnderTest()), MarkupInMemory::with());

        self::assertSame("<p>Danke</p>\n<p>3</p>\n", $views->render('greeter', 'note.html', ['days' => 3]));

        $words = new ViewTemplateWords(MarkupInMemory::with());
        self::assertSame(['line' => 1, 'message' => 'Words are written in double quotes, with no quote or backslash inside: {{ "Add to cart" }}'], $words->problem('greeter', 'templates/bad.html', "{{ 'Thanks' }}"));
        self::assertNull($words->problem('greeter', 'templates/note.html', '{{ "Post" }}'));
    }
}
