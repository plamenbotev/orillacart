<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\CompiledScript;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\Host\CryptoFunctions;
use OrillaCartExtensions\Scripting\Application\Host\EncodingFunctions;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\Refusal;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What the audit of the language found (PLAN 739–751), each as the script now sees it. */
final class AuditFixesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function values(): iterable
    {
        // Money with numbers.
        yield 'money plus a number is money' => ['return money("9.99") + 1', '10.9900'];
        yield 'a number plus money is money' => ['return 1 + money("9.99")', '10.9900'];
        yield 'money equals a number' => ['return [money("0") == 0, money("2.5") == 2.5, money("1") != 2]', [true, true, true]];
        yield 'money compares with a number' => ['return [money("10") > 9, 5 < money("10")]', [true, true]];
        yield 'money by money is a number' => ['return money("10") / money("4")', 2.5];
        yield 'money by a number is exact' => ['return money("1000000") / 3', '333333.3333'];
        yield 'money by a tiny factor is zero' => ['return money("100") * 0.000000001', '0.0000'];
        yield 'money from a float is rounded' => ['return money(0.1 + 0.2)', '0.3000'];
        yield 'amount is exact' => ['return money("1.005")|amount', '1.01'];
        yield 'money rounds down and up' => ['return [money("-0.125")|round(2, "floor"), money("0.121")|round(2, "ceil")]', ['-0.1300', '0.1300']];
        yield 'numbers round down and up' => ['return [2.7|round(0, "floor"), 2.1|round(0, "ceil"), 2.15|round(1, "floor")]', [2, 3, 2.1]];
        // Money with a currency.
        yield 'money knows its currency' => ['return [money("5", "USD").currency, money("5").currency]', ['USD', null]];
        yield 'a sum keeps the currency' => ['return (money("5", "USD") + money("1")).currency', 'USD'];
        yield 'a product keeps the currency' => ['return (money("5", "USD") * 3).currency', 'USD'];
        yield 'amounts in two currencies are not equal' => ['return money("5", "USD") == money("5", "EUR")', false];
        // Maps and lists.
        yield 'an empty map is a map' => ['return [{} is map, {} is empty, {} == [], len({})]', [true, true, true, 0]];
        yield 'an empty map is an object in JSON' => ['return json.text({ a: {}, b: [] })', '{"a":{},"b":[]}'];
        yield 'json keeps an empty object' => ['return json.text(json.parse("{\"a\":{}}"))', '{"a":{}}'];
        yield 'a key set on an empty map' => ['let m = {}
          m.a = 1
          return m', ['a' => 1]];
        yield 'merge keeps number keys' => ['return {"7": 1}|merge({"9": 2})', [7 => 1, 9 => 2]];
        yield 'merge joins lists' => ['return [1]|merge([2])', [1, 2]];
        yield 'lists with money are equal' => ['return [money("1")] == [money("1")]', true];
        yield 'maps equal by what they hold' => ['return { a: 1, b: [1, 2] } == { b: [1, 2], a: 1.0 }', true];
        // Twig's empty.
        yield 'default keeps zero' => ['return [0|default(5), money("0")|default(5), null|default(5), ""|default(5)]', [0, '0.0000', 5, 5]];
        yield 'zero is not empty' => ['return [0 is empty, false is empty, [] is empty]', [false, true, true]];
        // Operators.
        yield 'joining after adding' => ['return "Total: " ~ 1 + 2', 'Total: 3'];
        yield 'power' => ['return [2 ** 10, 2 ** 3 ** 2, -2 ** 2, 4 ** 0.5]', [1024, 512, -4, 2.0]];
        // Closures.
        yield 'a closure changes what it sees' => ['let total = 0
          [1, 2, 3]|map(fn(n) { total = total + n })
          return total', 6];
        yield 'a closure calls itself' => ['let f = fn(n) { return n <= 1 ? 1 : n * f(n - 1) }
          return f(5)', 120];
        yield 'map gives the key too' => ['return { a: 1, b: 2 }|map(fn(v, k) { return k ~ v })', ['a' => 'a1', 'b' => 'b2']];
        // Text.
        yield 'trim by characters' => ['return "éaé"|trim("é")', 'a'];
        yield 'a character past U+FFFF' => ['return len("😀")', 1];
        yield 'invalid UTF-8 is written as JSON' => ['return [json.text(base64.decode("6Q==")), base64.decode("6Q==")|json]', ["\"\u{FFFD}\"", "\"\u{FFFD}\""]];
        // Encodings.
        yield 'url query' => ['return url.query({ email: "a+b@example.com", page: 2, tags: ["x", "y"], skip: null })', 'email=a%2Bb%40example.com&page=2&tags%5B0%5D=x&tags%5B1%5D=y'];
        yield 'url encode and decode' => ['return [url.encode("a b&c"), url.decode("a%20b")]', ['a%20b%26c', 'a b']];
        yield 'base64' => ['return [base64.encode("id:secret"), base64.decode("aWQ6c2VjcmV0"), base64.encode("??>", true), base64.decode("Pz8-")]', ['aWQ6c2VjcmV0', 'id:secret', 'Pz8-', '??>']];
        yield 'hash' => ['return [crypto.hash("md5", "abc"), crypto.hash("sha256", "abc", "base64")]', ['900150983cd24fb0d6963f7d28e17f72', 'ungWv48Bz+pBQUDeXa4iI7ADYaOWF3qctBD/YfIAFa0=']];
        yield 'random values' => ['return [len(crypto.random()), len(crypto.random(8, "hex")), crypto.uuid() ~ ""]', null];
    }

    #[DataProvider('values')]
    public function testTheScriptSeesWhatTheLanguageSays(string $body, mixed $expected): void
    {
        $result = Ops::plain(self::load("fn f() {\n  " . $body . "\n}")->run('fn_f'));
        if ($expected === null) {
            self::assertIsArray($result);
            self::assertSame([32, 16], [$result[0], $result[1]]);
            self::assertIsString($result[2]);
            self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $result[2]);

            return;
        }
        self::assertEquals($expected, $result);
        if (\is_string($expected) || \is_int($expected)) {
            self::assertSame($expected, $result);
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function errors(): iterable
    {
        yield 'money times money' => ['return money("1") * money("2")', 'Money times money'];
        yield 'an amount too large' => ['return money("99999999999") * 100', 'larger than'];
        yield 'adding two currencies' => ['return money("1", "USD") + money("1", "EUR")', 'money in USD and money in EUR'];
        yield 'comparing two currencies' => ['return money("1", "USD") < money("1", "EUR")', 'money in USD and money in EUR'];
        yield 'a closure given too few' => ['let g = fn(a, b) { return b }
          return g(1)', 'takes 2 arguments, not 1'];
        yield 'a closure given too many' => ['let g = fn(a) { return a }
          return g(1, 2)', 'takes 1 argument, not 2'];
        yield 'a number too large' => ['return 10 ** 400', 'too large'];
        yield 'text that is not base64' => ['return base64.decode("not base64!")', 'not base64'];
    }

    #[DataProvider('errors')]
    public function testAMistakeIsAnErrorTheScriptCanCatch(string $body, string $message): void
    {
        $script = self::load("fn f() {\n  " . $body . "\n}\nfn caught() {\n  try {\n    f()\n  } catch e {\n    return e.message\n  }\n}");
        try {
            $script->run('fn_f');
            self::fail('fails');
        } catch (ScriptError $e) {
            self::assertStringContainsString($message, $e->getMessage());
        }
        $caught = $script->run('fn_caught');
        self::assertIsString($caught);
        self::assertStringContainsString($message, $caught);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function findings(): iterable
    {
        yield 'a top-level function given too few' => ["fn g(a, b) { return a }\nfn f() { return g(1) }", '"g" takes 2 arguments, not 1'];
        yield 'a top-level function given too many' => ["fn g(a) { return a }\nfn f() { return g(1, 2) }", '"g" takes 1 argument, not 2'];
        yield 'a variable after its block' => ["fn f() {\n  if true { let x = 1 }\n  return x\n}", 'Unknown name "x"'];
        yield 'a variable declared twice' => ["fn f() {\n  let x = 1\n  let x = 2\n}", '"x" is already declared'];
        yield 'a loop variable already declared' => ["fn f() {\n  let x = 1\n  for x in [1] { }\n}", '"x" is already declared here'];
        yield 'a whole number too large' => ['fn f() { return 99999999999999999999 }', 'larger than 9223372036854775807'];
        yield 'a decimal too large' => ['fn f() { return ' . str_repeat('9', 400) . '.5 }', 'The number is too large'];
        yield 'half a surrogate pair' => ['fn f() { return "\ud800" }', 'half of a pair of surrogates'];
        yield 'a keyword as a loop variable' => ['fn f() { for null in [1] { } }', '"null" cannot be a variable name'];
        yield 'a key given twice' => ['fn f() { return { a: 1, a: 2 } }', '"a" is given twice'];
        yield 'two extension blocks' => ["extension \"a\" { name: \"A\" }\nextension \"a\" { name: \"B\" }", 'The extension is declared twice'];
    }

    #[DataProvider('findings')]
    public function testTheCheckFindsIt(string $source, string $message): void
    {
        $catalog = self::catalog();
        $compiled = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore())->compile($source . "\n", 'findings');

        self::assertStringContainsString($message, implode("\n", array_map(strval(...), $compiled->findings)));
    }

    public function testAHandlerTakesAsManyOfTheShopsArgumentsAsItNames(): void
    {
        $catalog = self::catalog();
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        $script = $scripts->load("shipping_method \"post\" {\n  fn quote(shipment) { return shipment.country }\n}\n", 'handler');
        $method = $script->manifest()[0]['functions']['quote'];

        self::assertSame('BG', $script->run($method, ['country' => 'BG'], ['key' => 'secret']), 'the settings left out');
        $this->expectException(ScriptError::class);
        $scripts->load("fn own(a) { return a }\n", 'console')->run('fn_own', 1, 2);
    }

    public function testTheHostGetsAnEmptyMapAsAnArrayAndItsAmountsInTheirCurrency(): void
    {
        $seen = [];
        $catalog = self::catalog([
            new HostFunction('take.it', static function (Context $c, mixed $value) use (&$seen): null {
                $seen[] = $value;

                return null;
            }, 1, 1, ''),
            new HostFunction('give.session', static fn(Context $c): array => ['amount' => Money::of('10'), 'currency' => 'EUR', 'items' => [['unit_amount' => Money::of('4')]]], 0, 0, ''),
        ]);
        $script = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore())->load(<<<'OCS'
            fn f() {
              take.it({})
              take.it({ inner: {} })
              let session = give.session()
              return [session.amount.currency, session.items[0].unit_amount.currency]
            }
            fn mixed() { return give.session().amount + money("1", "USD") }
            fn handed(session) { return session.amount.currency }
            OCS . "\n", 'host');

        self::assertSame(['EUR', 'EUR'], $script->run('fn_f'));
        self::assertSame([], $seen[0]);
        self::assertSame('{"inner":{}}', json_encode($seen[1]));
        self::assertSame('GBP', $script->run('fn_handed', ['amount' => Money::of('3'), 'currency' => 'GBP']));
        $this->expectExceptionMessage('money in EUR and money in USD');
        $script->run('fn_mixed');
    }

    public function testWhatTheShopRefusesOfAHostCallIsTheScriptsError(): void
    {
        $catalog = self::catalog([new HostFunction('shop.refuse', static fn(Context $c): never => throw new Refusal('No such thing.', 'orillacart_no'), 0, 0, '')]);
        $script = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore())->load("fn f() {\n  try { shop.refuse() } catch e { return e.message }\n}\n", 'refuse');

        self::assertSame('No such thing.', $script->run('fn_f'));
    }

    public function testAQueryIsAddedToAnAddress(): void
    {
        self::assertSame('https://a.example/x?b=1&q=a%2Bb#top', EncodingFunctions::withQuery('https://a.example/x?b=1#top', ['q' => 'a+b']));
        self::assertSame('https://a.example/x', EncodingFunctions::withQuery('https://a.example/x', []));
    }

    /**
     * @param list<HostFunction> $more
     */
    private static function catalog(array $more = []): HostCatalog
    {
        return HostCatalog::of([...new Builtins()->functions(), ...new CryptoFunctions()->functions(), ...new EncodingFunctions()->functions(), ...$more]);
    }

    private static function load(string $source): CompiledScript
    {
        $catalog = self::catalog();

        return new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore())->load($source . "\n", 'audit_' . substr(md5($source), 0, 12));
    }
}
