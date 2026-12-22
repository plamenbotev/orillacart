<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Packages\Application\ObjectDefinitions;
use OrillaCartExtensions\Scripting\Application\CompiledScript;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Dto\Finding;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\Host\RegexFunctions;
use OrillaCartExtensions\Scripting\Application\Host\TimeFunctions;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\EmptyMap;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** What the third audit of the language found and added (PLAN 802–821), each as the script now sees it. */
final class ThirdAuditTest extends TestCase
{
    private const string NOW = '2026-12-10 12:00:00';

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function values(): iterable
    {
        // A sort's function answers an order, however small the difference.
        yield 'sort by a difference under one' => ['return [0.5, 0.2, 0.9, 0.4]|sort(fn(a, b) { return a - b })', [0.2, 0.4, 0.5, 0.9]];
        yield 'sort by a difference of money' => ['return [money("1.50"), money("1.20"), money("1.90")]|sort(fn(a, b) { return a - b })', ['1.2000', '1.5000', '1.9000']];
        // A list stays a list.
        yield 'the last item is changed as it is read' => ['let l = [1, 2, 3]
          l[-1] = 9
          return [l, l is list]', [[1, 2, 9], true]];
        yield 'an item is added at the end' => ['let l = []
          for i in 1..3 { l[len(l)] = i }
          return [l, l is list]', [[1, 2, 3], true]];
        yield 'a map takes any number as a key' => ['let m = {}
          m[7] = "a"
          m.list[0] = "b"
          return m|json', '{"7":"a","list":["b"]}'];
        // A map with nothing left is a map.
        yield 'an emptied map stays a map' => ['let m = { a: 1 }
          return [m|filter(fn(v) { return v > 1 })|json, {}|map(fn(v) { return v })|json, m|without([1])|json, m|slice(5)|json, []|filter(fn(v) { return v })|json]', ['{}', '{}', '{}', '{}', '[]']];
        // Whole division, exactly, with what it leaves over.
        yield 'whole division and its rest' => ['return [-7 // 2, -7 % 2, 7 // -2, 7 % -2, 7 // 2, 7 % 2, 9007199254740993 // 1, -7.5 % 2, 6 % 3]', [-4, 1, -4, -1, 3, 1, 9007199254740993, 0.5, 0]];
        // Truth.
        yield 'a text is false only when empty' => ['return ["0" ? 1 : 2, "" ? 1 : 2, "0" and true, 0 ? 1 : 2]', [1, 2, true, 2]];
        yield 'null is in no text' => ['return [null in "abc", "" in "abc", "b" in "abc"]', [false, true, true]];
        // reduce.
        yield 'reduce starts from the first item' => ['return [[1, 2, 3]|reduce(fn(a, b) { return a + b }), []|reduce(fn(a, b) { return a + b }), [1, 2]|reduce(fn(a, b) { return a + b }, 10), ["a"]|reduce(fn(a, b) { return a ~ b }, null)]', [6, null, 13, 'a']];
        // Defaults.
        yield 'a closure with a default' => ['let add = fn(x, y = 10, sep = "") { return x + y }
          return [add(1), add(1, 2), [1, 2]|map(fn(v, key = 0, more = 5) { return v + more })]', [11, 3, [6, 7]]];
        // Helpers are steps, not calls.
        yield 'a helper on every pass of a long loop' => ['let n = 0
          for i in 1..6000 { n = n + len(str(i)) }
          return n', 22893];
        // What is held, not what was ever made.
        yield 'a list built up in a loop' => ['let l = []
          for i in 1..3000 { l = l|merge([i]) }
          return len(l)', 3000];
        yield 'a text built up in a loop' => ['let s = ""
          for i in 1..5000 { s = s ~ "0123456789" }
          return len(s)', 50000];
        // The clock.
        yield 'what a date leaves to the present is counted from the clock' => ['return [time.parse("tomorrow"), time.parse("12:30"), time.parse("now"), time.parse("+1 week"), time.parse("2026-01-02"), time.parse("2026-01-02T10:00:00Z")]', ['2026-12-11T00:00:00+00:00', '2026-12-10T12:30:00+00:00', '2026-12-10T12:00:00+00:00', '2026-12-17T12:00:00+00:00', '2026-01-02T00:00:00+00:00', '2026-01-02T10:00:00+00:00']];
        yield 'a non-breaking space is a space' => ["let x\u{a0}= 5\n  return x", 5];
    }

    #[DataProvider('values')]
    public function testTheScriptSeesWhatTheLanguageSays(string $body, mixed $expected): void
    {
        self::assertSame($expected, Ops::plain(self::load("fn f() {\n  " . $body . "\n}")->run('fn_f')));
    }

    public function testConstantsAndDefaultsOfTopLevelFunctions(): void
    {
        $script = self::load('let RATE = 0.2
let ZONES = { eu: ["BG", "DE"], fee: money("2.50"), low: -1, none: {} }
let ALL = [RATE, ZONES]
fn g(a, b = 2, c = "x") { return [a, b, c] }
fn f() { return [g(1), g(1, 5, "z"), RATE, ZONES.eu[1], ZONES.fee + 1, ZONES.low, ZONES.none|json, ALL[1].eu, ALL[0]] }');
        self::assertSame([[1, 2, 'x'], [1, 5, 'z'], 0.2, 'DE', '3.5000', -1, '{}', ['BG', 'DE'], 0.2], Ops::plain($script->run('fn_f')));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function errors(): iterable
    {
        yield 'a place past the end of a list' => ['let l = [1, 2]
          l[5] = 9', 'A list of 2 items has no place 5'];
        yield 'a place before the start of a list' => ['let l = [1, 2]
          l[-3] = 9', 'has no place -3'];
        yield 'a sort that answers a boolean' => ['return [3, 1, 2]|sort(fn(a, b) { return a < b })', '"sort" takes a function that answers a number'];
        yield 'a filter given a text' => ['return "abc"|join(",")', '"join" takes a list or a map, not a string'];
        yield 'keys of a number' => ['return keys(5)', '"keys" takes a list or a map, not a number'];
        yield 'replace given a text' => ['return "a,b"|replace("a")', '"replace" takes a map of what to replace'];
        yield 'too few for a closure with a default' => ['let add = fn(x, y = 1) { return x + y }
          return add()', 'The function takes 1 to 2 arguments, not 0'];
    }

    #[DataProvider('errors')]
    public function testAMistakeIsAnErrorTheScriptCanCatch(string $body, string $message): void
    {
        $script = self::load("fn f() {\n  " . $body . "\n}\nfn caught() {\n  try {\n    f()\n  } catch e {\n    return e.message\n  }\n}");
        $caught = $script->run('fn_caught');
        self::assertIsString($caught);
        self::assertStringContainsString($message, $caught);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function findings(): iterable
    {
        // Lines that do nothing.
        yield 'a sum carried on at the start of a line' => ["fn f(a, b) {\n  let total = a\n    + b\n  return total\n}", 'A line cannot start with "+"'];
        yield 'a comparison where a change was meant' => ["fn f(a) {\n  a == 2\n  return a\n}", 'write "=", one sign'];
        yield 'a name on its own' => ["fn f(a) {\n  a.b\n  return a\n}", 'works a value out and does nothing with it'];
        // not, with a comparison.
        yield 'not before ==' => ['fn f(a, b) { return not a == b }', 'write a != b, or not (a == b)'];
        yield 'not before in' => ['fn f(a, b) { return not a in b }', 'write a not in b'];
        // Other languages' ways.
        yield '+=' => ["fn f(x) {\n  x += 1\n}", 'There is no "+=": write x = x + …'];
        yield '++' => ["fn f(x) {\n  x++\n}", 'There is no "++"'];
        yield '&&' => ['fn f(a, b) { return a && b }', 'Write "and", not "&&"'];
        yield '||' => ['fn f(a, b) { return a || b }', 'Write "or", not "||"'];
        yield '!' => ['fn f(a) { return !a }', 'Write "not x", not "!x"'];
        yield '===' => ['fn f(a) { return a === 1 }', 'Write "==": there is no "==="'];
        yield 'else if' => ['fn f(a) { if a { return 1 } else if a == 2 { return 2 } }', 'Write "elif", not "else if"'];
        yield 'a // comment' => ["fn f() {\n  // note\n  return 1\n}", 'A comment starts with "#"'];
        yield 'var' => ["fn f() {\n  var x = 1\n}", 'A variable is declared with "let": let x = …'];
        yield 'function' => ["fn f() {\n  function go(a) { return 1 }\n}", 'A function is written fn go(…) { … }'];
        yield 'None' => ['fn f() { return None }', 'Unknown name "None": write null'];
        // Characters outside a string, whole and named.
        yield 'curly quotes' => ['fn f() { return “a” }', 'A string is written in straight quotes'];
        yield 'a letter no name takes' => ['fn f() { let é = 1 }', 'A name is written in the letters a to z, digits and "_", not "é"'];
        // Constants and defaults.
        yield 'a constant assigned to' => ["let RATE = 1\nfn f() { RATE = 2 }", '"RATE" is a constant of the file'];
        yield 'a constant worked out' => ["let RATE = 1 + 2\nfn f() { return RATE }", 'A constant is a value written out'];
        yield 'a constant declared twice' => ["let RATE = 1\nlet RATE = 2\nfn f() { return RATE }", 'The constant "RATE" is declared twice'];
        yield 'a default worked out' => ['fn f(a, b = [1]) { return a }', 'The default of "b" is a value written out'];
        yield 'a parameter after one with a default' => ['fn f(a = 1, b) { return a }', 'those with a default come last'];
        yield 'too many for a function with a default' => ["fn g(a, b = 1) { return a }\nfn f() { return g(1, 2, 3) }", '"g" takes 1 to 2 arguments, not 3'];
    }

    #[DataProvider('findings')]
    public function testTheCheckFindsIt(string $source, string $message): void
    {
        $catalog = self::catalog();
        $compiled = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore())->compile($source . "\n", 'findings');
        $found = implode("\n", array_map(static fn(Finding $finding): string => $finding->message, $compiled->findings));
        self::assertStringContainsString($message, $found);
        self::assertTrue(mb_check_encoding($found, 'UTF-8'), 'a finding is text a response can carry');
    }

    public function testWhatActsMayStandOnItsOwnLine(): void
    {
        $script = self::load("fn f() {\n  let total = 0\n  [1, 2]|map(fn(i) { total = total + i })\n  len(\"a\")\n  return [total, (not total) == false]\n}");
        self::assertSame([3, true], $script->run('fn_f'));
    }

    public function testARunIsStoppedByWhatItHolds(): void
    {
        $script = self::load("fn f() {\n  let kept = []\n  for i in 1..2000 { kept[len(kept)] = \"#{i}\" ~ \"0123456789\"|split(\"\")|join(\"-\") ~ \"0123456789012345678901234567890123456789\" }\n  return len(kept)\n}", new Budget(bytes: 100_000));
        $this->expectException(BudgetExceeded::class);
        // Stopped by the bytes it keeps: at a step (it holds too much) or at a filter (no room left for what it makes),
        // whichever comes first.
        $this->expectExceptionMessageMatches('/holds more than 100000 bytes|would make more than its \\d+ bytes/');
        $script->run('fn_f');
    }

    public function testWhatARunLetsGoOfIsNotHeld(): void
    {
        // Two megabytes made a kilobyte at a time, never more than one kept: well within 100 KB.
        $script = self::load("fn f() {\n  let n = 0\n  for i in 1..2000 {\n    let piece = \"0123456789\"|split(\"\")|join(\"0123456789012345678901234567890123456789012345678901234567890123456789012345678901234567890123456789\")\n    n = n + len(piece)\n  }\n  return n\n}", new Budget(bytes: 100_000));
        self::assertSame(2000 * 910, $script->run('fn_f'));
    }

    public function testAMapFieldTakesAnEmptyMap(): void
    {
        // `{}`, written so or what a filter left of a map: once refused as "takes a map, not a map".
        $checked = ObjectDefinitions::check(['extra' => ['map', []]], ['extra' => EmptyMap::value()], false, new \DateTimeImmutable());
        self::assertSame('{"extra":{}}', json_encode($checked));
    }

    public function testWhatAHostFunctionGivesAndTheRunKeepsIsHeld(): void
    {
        // Sixty lists of a thousand numbers, each made by json.parse and kept: about a megabyte.
        $script = self::load(self::NUMBERS . "  let keep = []\n  for i in 1..60 {\n    keep = keep|merge([json.parse(text)])\n  }\n  return len(keep)\n}", new Budget(bytes: 200_000));
        $this->expectException(BudgetExceeded::class);
        $this->expectExceptionMessage('The script holds more than 200000 bytes of values');
        $script->run('fn_f');
    }

    public function testWhatAHostFunctionGivesAndTheRunLetsGoOfIsNotHeld(): void
    {
        $script = self::load(self::NUMBERS . "  let last = 0\n  for i in 1..300 {\n    last = len(json.parse(text))\n  }\n  return last\n}", new Budget(bytes: 200_000));
        self::assertSame(1024, $script->run('fn_f'));
    }

    public function testWhatAFunctionTheHostCallsKeepsIsHeld(): void
    {
        // The replacement is the script's function, run in the middle of the host's work: what it keeps is the script's.
        $script = self::load("fn f() {\n  let piece = \"0123456789\"|split(\"\")|join(\"0123456789012345678901234567890123456789012345678901234567890123456789012345678901234567890123456789\")\n  let keep = []\n  for i in 1..600 {\n    regex.replace(\"a\", \"/a/\", fn(found) {\n      keep = keep|merge([piece ~ i])\n      return \"b\"\n    })\n  }\n  return len(keep)\n}", new Budget(bytes: 200_000));
        $this->expectException(BudgetExceeded::class);
        $this->expectExceptionMessage('The script holds more than 200000 bytes of values');
        $script->run('fn_f');
    }

    /** The start of a function with `text`, a list of 1024 numbers written as JSON. */
    private const string NUMBERS = "fn f() {\n  let t = \"1\"\n  for i in 1..10 {\n    t = t ~ \",\" ~ t\n  }\n  let text = \"[\" ~ t ~ \"]\"\n";

    private static function catalog(): HostCatalog
    {
        return HostCatalog::of([...new Builtins()->functions(), ...new TimeFunctions(new MockClock(self::NOW))->functions(), ...new RegexFunctions()->functions()]);
    }

    private static function load(string $source, Budget $budget = new Budget()): CompiledScript
    {
        $catalog = self::catalog();

        return new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore())->load($source . "\n", 'third_' . substr(md5($source), 0, 12), \OrillaCartExtensions\Scripting\Application\Dto\RunSetup::within($budget));
    }
}
