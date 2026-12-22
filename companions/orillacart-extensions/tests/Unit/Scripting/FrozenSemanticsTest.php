<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Scripting\Application\CompiledScript;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\ExtensionDeclarations;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Domain\EmptyMap;
use OrillaCartExtensions\Scripting\Domain\NumberedMap;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What was decided before the language was frozen (PLAN 856–861): a map is a map whatever its keys, a text is no
 * number, true is no number, a decimal's text is the same on every server, money stays out of `%`, `//` and `**`,
 * and a whole number rounded stays whole.
 */
final class FrozenSemanticsTest extends TestCase
{
    /** @return iterable<string, array{string, mixed}> a function's body, and what it returns */
    public static function answers(): iterable
    {
        // A map is a map whatever its keys.
        yield 'a map filled under 0 takes any key after' => ["let c = {}\nc[0] = 1\nc[3] = 1\nreturn [c|json, c is map, c is list, len(c)]", ['{"0":1,"3":1}', true, false, 2]];
        yield 'and is a map while its keys are 0, 1, 2' => ["let c = {}\nc[0] = \"a\"\nc[1] = \"b\"\nreturn [c|json, c is map, c is list, c[-1], c[1]]", ['{"0":"a","1":"b"}', true, false, null, 'b']];
        yield 'a map written from 0' => ['return [{ "0": "a" }|json, { "0": "a" } is map, { (0): "a", (1): "b" }|json, { 0: "x" } is map, ["a"]|json]', ['{"0":"a"}', true, '{"0":"a","1":"b"}', true, '["a"]']];
        yield 'group_by gives a map in whatever order the keys come' => ['return [[{ d: 0 }, { d: 1 }]|group_by("d") is map, [{ d: 1 }, { d: 0 }]|group_by("d") is map, [{ d: 0 }]|group_by("d")|json]', [true, true, '{"0":[{"d":0}]}']];
        yield 'a JSON object stays one' => ['let j = json.parse("{\"0\": 5, \"1\": {}}")' . "\n" . 'return [j is map, json.text(j), json.parse("[5]") is list]', [true, '{"0":5,"1":{}}', true]];
        yield 'merge replaces by key in a map and joins lists' => ['let m = { "0": "a", "1": "b" }' . "\n" . 'return [m|merge({ "1": "c" })|json, m|merge(["x"])|json, ["p"]|merge(["q"])|json]', ['{"0":"a","1":"c"}', '{"0":"x","1":"b"}', '["p","q"]']];
        yield 'what a filter leaves of a map is a map' => ['let m = { "0": "a", "1": "b", "2": "a" }' . "\n" . 'return [m|filter(fn(v) { return v == "a" })|json, m|unique|json, m|reverse|json, m|slice(0, 1)|json, m|map(fn(v) { return v ~ "!" }) is map, m|values|json, m|keys|json]', ['{"0":"a","2":"a"}', '{"0":"a","1":"b"}', '{"2":"a","1":"b","0":"a"}', '{"0":"a"}', true, '["a","b","a"]', '[0,1,2]']];
        yield 'a copy of a map is its own' => ['let a = { "0": 1 }' . "\nlet b = a\nb[1] = 2\nreturn [a|json, b|json]", ['{"0":1}', '{"0":1,"1":2}']];
        yield 'it is walked, counted and looked in as any map' => ['let m = { "0": "a", "1": "b" }' . "\nlet t = \"\"\nfor k, v in m { t = t ~ k ~ v }\nreturn [t, len(m), \"b\" in m, m == [\"a\", \"b\"], m ? 1 : 0]", ['0a1b', 2, true, true, 1]];
        yield 'a member that is not there: a list from place 0, a map otherwise' => ["let m = {}\nm.list[0] = \"b\"\nm.map.x = 1\nm.ids[7] = 1\nreturn m|json", '{"list":["b"],"map":{"x":1},"ids":{"7":1}}'];
        yield 'a large map under numbers is filled in the time its items take' => ["let big = {}\nlet i = 0\nwhile i < 30000 {\n  big[i] = i\n  i = i + 1\n}\nreturn [len(big), big is map]", [30000, true]];
        // A decimal's text.
        yield 'a decimal is written by the digits that read back the same' => ['return [str(0.1), str(0.1 + 0.2), str(10 / 4), str(5.0), str(1 / 3), "" ~ 2.50, num(str(0.1 + 0.2)) == 0.1 + 0.2, (0.1 + 0.2)|json, str(-0.0)]', ['0.1', '0.30000000000000004', '2.5', '5', '0.3333333333333333', '2.5', true, '0.30000000000000004', '0']];
        // Rounding.
        yield 'a whole number rounded stays whole' => ['return [10|round, 10|round(2), 10|round(0, "ceil"), 2.5|round, 2.4|round(0, "floor"), 1234|round(-2), 2.567|round(2)]', [10, 10, 10, 3, 2, 1200, 2.57]];
        // num() is how a text becomes a number.
        yield 'num makes a number of a text' => ['return [num("3") + 4, num("2.5") * 2, "100" > "20", num("100") > num("20")]', [7, 5.0, false, true]];
    }

    #[DataProvider('answers')]
    public function testAScriptAnswers(string $body, mixed $expected): void
    {
        self::assertSame($expected, self::load("fn f() {\n{$body}\n}")->run('fn_f'));
    }

    /** @return iterable<string, array{string, string}> a function's body, and the error a script may catch */
    public static function caught(): iterable
    {
        yield 'a text in arithmetic' => ['return "3" + 4', '"+" needs a number, not the text "3": num() makes a number of it'];
        yield 'on either side' => ['return 10 - "2.5"', '"-" needs a number, not the text "2.5"'];
        yield 'a text rounded' => ['return "2.5"|round', '"round" needs a number, not the text "2.5"'];
        yield 'true in arithmetic' => ['return true + 1', '"+" needs a number, not a boolean'];
        yield 'false multiplied' => ['return 5 * false', '"*" needs a number, not a boolean'];
        yield 'money in %' => ['return money("10") % 3', '"%" takes numbers, not money'];
        yield 'money in //' => ['return money("10") // 3', '"//" takes numbers, not money'];
        yield 'money in **' => ['return 2 ** money("3")', '"**" takes numbers, not money'];
        yield 'a list has no place past its end' => ["let l = []\nl[0] = 1\nl[3] = 1", 'has no place 3'];
    }

    #[DataProvider('caught')]
    public function testAScriptMayCatch(string $body, string $message): void
    {
        $caught = self::load("fn f() {\n  try {\n{$body}\n  } catch e {\n    return e.message\n  }\n}")->run('fn_f');
        self::assertIsString($caught);
        self::assertStringContainsString($message, $caught);
    }

    public function testAMapKeptForLaterIsReadBackAMap(): void
    {
        $numbered = Ops::mapOf(['a', 'b']);
        self::assertInstanceOf(NumberedMap::class, $numbered);
        $kept = json_decode((string) json_encode(Ops::pack(['hours' => $numbered, 'none' => EmptyMap::value(), 'list' => ['a'], 'ids' => [7 => 'x']])), true);
        $back = Ops::unpack($kept);
        self::assertIsArray($back);
        self::assertEquals($numbered, $back['hours']);
        self::assertSame(EmptyMap::value(), $back['none']);
        self::assertSame(['a'], $back['list']);
        self::assertSame([7 => 'x'], $back['ids']);
        // The host reads the array where it takes the map as an argument, and JSON writes an object.
        self::assertSame(['a', 'b'], Ops::argument($numbered));
        self::assertSame('{"m":{"0":"a","1":"b"}}', Ops::json(['m' => $numbered]));
        self::assertSame('a map', Ops::kind($numbered));
    }

    public function testADecimalsTextDoesNotFollowTheServersSetting(): void
    {
        $precision = ini_set('precision', '5');
        $serialize = ini_set('serialize_precision', '17');
        try {
            self::assertSame('0.30000000000000004', Ops::text(0.1 + 0.2));
            self::assertSame('3.14159265358979', Ops::text(3.14159265358979));
            self::assertSame('[0.1,3.14159265358979]', Ops::json([0.1, 3.14159265358979]));
        } finally {
            ini_set('precision', (string) $precision);
            ini_set('serialize_precision', (string) $serialize);
        }
    }

    private static function load(string $source): CompiledScript
    {
        $catalog = HostCatalog::of(new Builtins()->functions());

        return new Scripts(new Compiler($catalog, new ExtensionDeclarations()), $catalog, new InMemoryScriptStore())->load($source . "\n", 'frozen_' . substr(md5($source), 0, 12));
    }
}
