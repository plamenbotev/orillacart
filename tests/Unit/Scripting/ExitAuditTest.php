<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Scripting;

use OrillaCart\Extension\Setting;
use OrillaCart\Packages\Application\ObjectDefinitions;
use OrillaCart\Platform\Scripting\ShopTimeClock;
use OrillaCart\Scripting\Application\CompiledScript;
use OrillaCart\Scripting\Application\Compiler;
use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Dto\Budget;
use OrillaCart\Scripting\Application\ExtensionDeclarations;
use OrillaCart\Scripting\Application\Host\Builtins;
use OrillaCart\Scripting\Application\Host\TimeFunctions;
use OrillaCart\Scripting\Application\HostCatalog;
use OrillaCart\Scripting\Application\Recorder;
use OrillaCart\Scripting\Application\Scripts;
use OrillaCart\Scripting\Domain\BudgetExceeded;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Scripting\Domain\ScriptError;
use OrillaCart\Settings\Application\ShopCalendar;
use OrillaCart\Shared\Extension\SettingValues;
use OrillaCart\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * What the audit before the language was frozen found (PLAN 836–855): script text that ended the request it was
 * compiled in, answers that were wrong, and a run that outlasted its seconds.
 */
final class ExitAuditTest extends TestCase
{
    /** @return iterable<string, array{string, string}> a source, and what the compiler says of it */
    public static function refusedSources(): iterable
    {
        $in = static fn(string $expression): string => "fn f() {\n  let a = {}\n  return {$expression}\n}\n";
        yield 'two functions told apart by capitals only' => ["fn total() { return 1 }\nfn Total() { return 2 }\n", 'The functions "total" and "Total" differ only in capital letters'];
        yield 'a hundred thousand members' => [$in('a' . str_repeat('.b', 100_000)), 'More than 1000 operations stand on one another here'];
        yield 'and a mistake after them' => [$in('a' . str_repeat('.b', 100_000) . ' )'), 'More than 1000 operations stand on one another here'];
        yield 'a sum of 250 000' => [$in('1' . str_repeat('+1', 250_000)), 'More than 1000 operations stand on one another here'];
        yield 'filters without end' => [$in('"a"' . str_repeat('|upper', 3000)), 'More than 1000 operations stand on one another here'];
        yield 'a number of ten thousand groups' => [$in('1' . str_repeat('_1', 10_000)), 'The whole number is larger than'];
        yield 'constants of constants' => ["let C0 = [1,1,1,1,1,1,1,1,1,1]\n" . implode('', array_map(static fn(int $i): string => "let C{$i} = [" . implode(',', array_fill(0, 10, 'C' . ($i - 1))) . "]\n", range(1, 8))) . "fn f() { return C8|length }\n", 'The script compiles to too much code'];
        yield 'thousands of functions among thousands of variables' => ["fn f() {\n" . implode('', array_map(static fn(int $i): string => "  let v{$i} = 1\n", range(1, 2000))) . implode('', array_map(static fn(int $i): string => "  let g{$i} = fn() { return 1 }\n", range(1, 2000))) . "  return 1\n}\n", 'The script compiles to too much code'];
        yield 'texts in texts in texts' => [$in(str_repeat('"#{', 5000) . '1' . str_repeat('}"', 5000)), 'stands inside more than 8 others'];
        yield 'a place in a name nothing declares' => ["fn f() { return whatever[1].len(\"abc\") }\n", 'Unknown name "whatever"'];
        yield 'a key and a value of one name' => ["fn f() {\n  for a, a in {k: \"v\"} { return a }\n}\n", 'The key and the value are both named "a"'];
        yield 'a mistake inside a text, where it is' => ["fn f() {\n  let a = 1\n\n  return \"total: #{ a + $ }\"\n}\n", '(line 4, column 25)'];
        yield 'a mark that turns the text around' => ["fn f() { return \"a\u{202E}b\" }\n", 'A mark that changes the direction text is shown in'];
        yield 'a function named as the shop\'s money, and a constant of money' => ["let C = money(\"1.00\")\nfn money(x) { return 7 }\nfn f() { return C }\n", 'A constant is a value written out'];
        yield 'data added to an email' => ["extension \"x\" { }\ntemplate_data \"emails/gift-card.html.twig\" fn(context) { return {} }\n", 'template_data adds to a template of the storefront'];
        yield 'data added to the account without the permission' => ["extension \"x\" { }\ntemplate_data \"storefront/account.html.twig\" fn(context) { return {} }\n", 'ask for it with needs: { customers: read }'];
    }

    #[DataProvider('refusedSources')]
    public function testASourceIsRefusedWithAFindingNotAnError(string $source, string $finding): void
    {
        $started = hrtime(true);
        $compiled = self::scripts()->compile($source, 'exit/' . md5($source));
        self::assertFalse($compiled->ok());
        self::assertStringContainsString($finding, implode("\n", array_map(strval(...), $compiled->findings)));
        self::assertLessThan(5.0, (hrtime(true) - $started) / 1e9);
    }

    /** @return iterable<string, array{string, mixed}> a function's body, and what it gives */
    public static function answers(): iterable
    {
        // The compiler and the parser.
        yield 'a function keeps the variable of the block it was made in' => ["let g = null\nif true {\n  let x = 1\n  g = fn() { return x }\n}\nlet x = 2\nreturn g()", 1];
        yield 'and of the pass of the loop' => ["let fs = []\nfor i in 1..3 { fs = fs|merge([fn() { return i }]) }\nlet i = 99\nreturn fs|map(fn(g) { return g() })", [1, 2, 3]];
        yield 'and of the catch' => ["let g = null\ntry { fail \"boom\" } catch e { g = fn() { return e.message } }\nlet e = \"changed\"\nreturn g()", 'boom'];
        yield 'a function still calls itself by its name' => ["let fact = fn(n) { return n < 2 ? 1 : n * fact(n - 1) }\nreturn fact(5)", 120];
        yield '?? binds tighter than the sign' => ["let a = null\nreturn -a ?? 5", -5];
        yield 'a line may end after a ? b' => ["let a = true ? 1\nreturn a", 1];
        yield 'just under the limit' => ['return 1' . str_repeat('+1', 990), 991];
        // Numbers.
        yield 'ceil and floor leave a price at its cents' => ['return [0.07|round(2, "ceil"), 0.29|round(2, "floor"), 0.071|round(2, "ceil"), 0.299|round(2, "floor"), 7|round(2, "ceil"), 2.5|round(0, "ceil")]', [0.07, 0.29, 0.08, 0.29, 7, 3]];
        yield 'the largest whole number as text counts' => ['return num("9223372036854775807") - 1', 9223372036854775806];
        yield 'odd and even of a number past what a decimal holds' => ['return [9007199254740993 is odd, 9007199254740993 is even, 2.5 is odd, 4.0 is even]', [true, false, false, true]];
        yield 'decimals are told apart as == has them' => ['return [[0.1 + 0.2, 0.3]|unique|length, [0.3]|without([0.1 + 0.2])|length, [1, 1.0, 2]|unique|length]', [2, 1, 2]];
        yield 'replace passes over an empty text to look for' => ['return "abc"|replace({"": "x", "b": "y"})', 'ayc'];
        // Money.
        yield 'money against a number past the largest amount' => ['return [money("5") == 5000000000000, money("5") > 200000000000, money("5") < 200000000000]', [false, false, true]];
        yield 'money the script made keeps its currency through a function' => ["let m = money(\"5\")\nlet shown = debug({currency: \"USD\", total: m})\nreturn [m.currency, shown.total.currency]", [null, 'USD']];
        // Lists filled item by item.
        yield 'thirty thousand items, one at a time' => ["let l = []\nlet i = 0\nwhile i < 30000 {\n  l[len(l)] = i\n  i = i + 1\n}\nreturn len(l)", 30000];
        yield 'a change refused further in leaves the map as it was' => ["let m = {a: {b: [1]}}\ntry { m.a.b[5] = 2 } catch e { return m }", ['a' => ['b' => [1]]]];
        yield 'a text held five thousand times is one text' => ["let t = \"0123456789abcdef\"\nfor i in 1..12 { t = t ~ t }\nlet rows = (1..5000)|map(fn(i) { return t })\nreturn [len(t), rows|length]", [65536, 5000]];
    }

    #[DataProvider('answers')]
    public function testAScriptAnswers(string $body, mixed $expected): void
    {
        self::assertSame($expected, self::load("fn f() {\n{$body}\n}")->run('fn_f'));
    }

    /** @return iterable<string, array{string, string}> a function's body, and the error a script may catch */
    public static function caught(): iterable
    {
        yield 'money and a number past the largest amount' => ['return money("5") + 200000000000', 'The amount is larger than 99999999999.9999.'];
        yield 'the largest amount rounded up' => ['return money("99999999999.9999")|round', 'The amount is larger than 99999999999.9999.'];
        yield 'and written without its decimals' => ['return money("99999999999.9999")|amount(0)', 'The amount is larger than 99999999999.9999.'];
        yield 'a text of a whole number too large' => ['return num("99999999999999999999") + 0', 'is larger than the largest whole number'];
        yield 'and one more than the largest' => ['return num("9223372036854775807") + 1', 'makes a whole number larger than'];
        yield 'num() of it' => ['return num("99999999999999999999")', 'is larger than the largest whole number'];
        yield 'a text of a decimal too large' => ['return num("1e999") * 0', 'The number is too large'];
        yield 'num() of that' => ['return num("1e999")', 'The number is too large'];
        yield 'JSON of that' => ['return json.parse("[1e999]")', 'a number in it is too large'];
        yield 'the smallest whole number without its sign' => ['return (-9223372036854775807 - 1)|abs', '"abs" makes a whole number larger than'];
        yield 'a rounding past any number' => ['return 1e300|round(20, "ceil")', 'The number is too large'];
        yield 'merge with a text' => ['return [1]|merge("x")', '"merge" takes a list or a map, not a string'];
        yield 'filter of nothing, with no function' => ['return []|filter(5)', '"filter" takes a function'];
        yield 'find of nothing, with no function' => ['return []|find(5)', '"find" takes a function'];
        yield 'reduce of nothing, with no function' => ['return []|reduce(5, 0)', '"reduce" takes a function'];
        yield 'a decimal as a key' => ['return [{p: 1.5}]|group_by("p")', 'A key is a string or a whole number, not 1.5'];
        yield 'values nested too deep to tell apart' => ["let l = [1]\nlet i = 0\nwhile i < 200 {\n  l = [l]\n  i = i + 1\n}\nreturn [l, l]|unique|length", 'nested more than 64 levels deep cannot be told from another'];
    }

    #[DataProvider('caught')]
    public function testAScriptMayCatch(string $body, string $message): void
    {
        $caught = self::load("fn f() {\n  try {\n{$body}\n  } catch e {\n    return e.message\n  }\n}")->run('fn_f');
        self::assertIsString($caught);
        self::assertStringContainsString($message, $caught);
    }

    /** @return iterable<string, array{string}> a function's body that works for much longer than the run has */
    public static function slow(): iterable
    {
        $text = "let t = \"a\"\nfor i in 1..22 { t = t ~ t }\n";
        yield 'a text replaced by ten thousand pairs, line after line' => [$text . "let pairs = {}\nfor i in 1..10000 { pairs[\"k\" ~ i] = \"a-longer-text\" }\nlet r = t|replace(pairs)\nr = t|replace(pairs)\nr = t|replace(pairs)\nreturn \"done\""];
        yield 'a long text told apart four thousand times' => [$text . "let l = [t]\nfor i in 1..12 { l = l|merge(l) }\nreturn l|unique|length"];
        yield 'line after line of a slow filter, with no loop' => [$text . str_repeat("t = t|upper|lower\n", 400) . 'return "done"'];
    }

    #[DataProvider('slow')]
    public function testTheSecondsHoldWithoutALoop(string $body): void
    {
        $script = self::load("fn f() {\n{$body}\n}", new Budget(seconds: 0.3));
        $started = hrtime(true);
        try {
            $script->run('fn_f');
            self::fail('The run outlasted its seconds.');
        } catch (BudgetExceeded $e) {
            self::assertStringContainsString('The script ran longer than 0.3 seconds', $e->getMessage());
        }
        self::assertLessThan(2.5, (hrtime(true) - $started) / 1e9);
    }

    public function testANegativeNumberInADeclarationCompiles(): void
    {
        $compiled = self::scripts()->compile("extension \"x\" { }\nsettings { limit: number { default: -5 }, \"-7\": number { default: -0.5 } }\n", 'exit/negative');
        self::assertSame([], array_map(strval(...), $compiled->findings));
    }

    public function testADebugBuildAndAnExtensionNamedLikeOneAreTwoClasses(): void
    {
        $scripts = self::scripts();
        $source = "fn f() { return 1 }\n";
        self::assertNotSame($scripts->className('x', $source, true), $scripts->className('x-debug', $source));
        self::assertNotSame($scripts->className('x', $source, true), $scripts->className('x_debug', $source));
        self::assertNotSame($scripts->className('a/b', $source), $scripts->className('a-b', $source));
    }

    public function testAnAmountAnsweredAsANumberIsRounded(): void
    {
        $context = new Context(HostCatalog::of([]), new Budget());
        self::assertSame('3.3333', $context->amount(10 / 3));
        self::assertSame('0.0000', $context->amount(1e-5));
        $this->expectException(ScriptError::class);
        $context->amount('soon');
    }

    public function testARecordingHidesASecretHoweverItIsCarried(): void
    {
        $recorder = new Recorder(['s3cr3t-key-value']);
        $recorder->line(3, 1, [
            'auth' => 'plain',
            'basic' => 'Basic ' . base64_encode('user:s3cr3t-key-value'),
            'hexed' => bin2hex('s3cr3t-key-value'),
            'address' => 'https://api.example/?k=' . rawurlencode('s3cr3t-key-value'),
            'piece' => 's3cr3t-key',
            'fresh' => ['access_token' => 'learned-in-the-run-1'],
            'name' => 'Ana',
        ]);
        $recorder->line(4, 1, ['t' => 'learned-in-the-run-1']);
        $recorder->call('cache.set', ['tok', 'learned-in-the-run-1', 60], null, null, 5, 1);
        $recorder->call('settings.set', ['api_token', 'another-new-one'], null, 'The shop refused s3cr3t-key-value', 6, 1);
        $recorder->failed('"s3cr3t-key-value" is not a number', 7, 1);
        $written = (string) json_encode($recorder->events());
        foreach (['s3cr3t-key', base64_encode('user:s3cr3t-key-value'), bin2hex('s3cr3t-key-value'), 'learned-in-the-run-1', 'another-new-one', 'plain'] as $secret) {
            self::assertStringNotContainsString($secret, $written);
        }
        self::assertStringContainsString('Ana', $written);
    }

    public function testTemplateDataIsForTheStorefrontAndTheExtensionsOwn(): void
    {
        self::assertNull(\OrillaCart\Scripting\Application\ScriptReference::templateData('storefront/product.html.twig', 'pages'));
        self::assertNull(\OrillaCart\Scripting\Application\ScriptReference::templateData('x/pages/hello.html.twig', 'pages'));
        self::assertNull(\OrillaCart\Scripting\Application\ScriptReference::templateData('x/pages/hello.html.twig'));
        self::assertSame('customers:read', \OrillaCart\Scripting\Application\ScriptReference::templateData('storefront/account.html.twig', 'pages'));
        self::assertSame('orders:read', \OrillaCart\Scripting\Application\ScriptReference::templateData('storefront/receipt.html.twig', 'pages'));
        foreach (['emails/gift-card.html.twig', 'invoices/invoice.html.twig', 'admin/x.html.twig', 'x/other/hello.html.twig', 'x/pages/../../emails/gift-card.html.twig', 'pages/hello.html.twig', 'storefront/email-confirmation.html.twig', 'storefront/../emails/gift-card.html.twig'] as $template) {
            self::assertFalse(\OrillaCart\Scripting\Application\ScriptReference::templateData($template, 'pages'), $template);
        }
    }

    public function testAWholeNumberAFunctionIsGivenIsOne(): void
    {
        self::assertSame([12, 12, 12, -3, 0], [Ops::integer(12), Ops::integer(12.0), Ops::integer(' 12 '), Ops::integer('-3'), Ops::integer(null)]);
        foreach (['12abc', 'soon', 1.9, true, [1], '99999999999999999999'] as $given) {
            try {
                Ops::integer($given);
                self::fail('Taken as a whole number: ' . json_encode($given));
            } catch (ScriptError $e) {
                self::assertStringContainsString('A whole number is expected here', $e->getMessage());
            }
        }
    }

    /** @return iterable<string, array{string, int}> a function's body that fails, and the line of the function it fails at */
    public static function failingLines(): iterable
    {
        yield 'a while\'s test, on a later pass' => ["let x = 10\nlet n = 3\nwhile x / n > 1 {\n  n = n - 1\n  x = x + 0\n}\nreturn n", 4];
        yield 'an elif\'s test' => ["let n = 0\nif n == 5 {\n  return 1\n}\nelif 10 / n > 1 {\n  return 2\n}\nreturn 3", 6];
    }

    #[DataProvider('failingLines')]
    public function testAnErrorInATestIsAtItsOwnLine(string $body, int $line): void
    {
        $script = self::load("fn f() {\n{$body}\n}");
        try {
            $script->run('fn_f');
            self::fail('The script did not fail.');
        } catch (ScriptError) {
            $context = new \ReflectionProperty(CompiledScript::class, 'c')->getValue($script);
            self::assertInstanceOf(Context::class, $context);
            self::assertSame([['fn' => 'f', 'line' => $line]], $context->stack());
        }
    }

    public function testAScriptsOwnChangeToASettingKeepsItsSecrets(): void
    {
        $fields = [new Setting('api_key', 'API key', Setting::SECRET), new Setting('last_sync', 'Last sync')];
        $saved = ['api_key' => 'kept-secret', 'last_sync' => 'yesterday'];
        // A manager's change to what the secret goes with forgets it; the extension's own note of its run does not.
        self::assertSame('', SettingValues::accept($fields, $saved, ['last_sync' => 'today'], 'X')['api_key']);
        self::assertSame(['api_key' => 'kept-secret', 'last_sync' => 'today'], SettingValues::accept($fields, $saved, ['last_sync' => 'today'], 'X', true));
        self::assertSame(['api_key' => 'kept-secret', 'last_sync' => ''], SettingValues::accept($fields, $saved, ['last_sync' => ''], 'X', true));
    }

    public function testAQueryThatIsNoMapIsRefused(): void
    {
        foreach (['notamap', ['where' => 'x'], ['limit' => '10abc']] as $query) {
            try {
                ObjectDefinitions::query($query, [], [], new \DateTimeImmutable());
                self::fail('Taken as a query: ' . json_encode($query));
            } catch (ScriptError $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
        self::assertSame(50, ObjectDefinitions::query(null, [], [], new \DateTimeImmutable())->limit);
    }

    public function testTheScriptsClockIsInTheShopsTimezone(): void
    {
        $clock = new ShopTimeClock(new MockClock('2026-12-12 23:30:00 UTC'), new class implements ShopCalendar {
            public function timezone(): \DateTimeZone
            {
                return new \DateTimeZone('Europe/Sofia');
            }
        });
        $functions = HostCatalog::of(new TimeFunctions($clock)->functions());
        $context = new Context($functions, new Budget());
        self::assertSame('2026-12-13', $context->call('time.today', []));
        self::assertSame('2026-12-13T01:30:00+02:00', $context->call('time.now', []));
        self::assertSame('2026-12-24T09:00:00+02:00', $context->call('time.parse', ['2026-12-24 09:00']));
        $this->expectException(ScriptError::class);
        $context->call('time.add', ['2026-12-24', '99999999999999999999 days']);
    }

    private static function scripts(): Scripts
    {
        $catalog = HostCatalog::of(new Builtins()->functions());

        return new Scripts(new Compiler($catalog, new ExtensionDeclarations()), $catalog, new InMemoryScriptStore());
    }

    private static function load(string $source, Budget $budget = new Budget()): CompiledScript
    {
        return self::scripts()->load($source . "\n", 'exit_' . substr(md5($source), 0, 12), \OrillaCart\Scripting\Application\Dto\RunSetup::within($budget));
    }
}
