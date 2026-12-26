<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Packages\Application\ObjectDefinitions;
use OrillaCartExtensions\Scripting\Application\CompiledScript;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Dto\Finding;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\Host\CryptoFunctions;
use OrillaCartExtensions\Scripting\Application\Host\RegexFunctions;
use OrillaCartExtensions\Scripting\Application\Host\TimeFunctions;
use OrillaCartExtensions\Scripting\Application\Host\WebhookFunctions;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Tests\Fixtures\Packages\ScriptStoreShop;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/** What the second audit of the language found and added (PLAN 752–782), each as the script now sees it. */
final class SecondAuditTest extends TestCase
{
    private const string NOW = '2026-12-10 12:00:00';

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function values(): iterable
    {
        // Each pass of a loop has its own variables.
        yield 'closures made in a loop keep their pass' => ['let fs = []
          for i in [0, 1] { fs = fs|merge([fn() { return i }]) }
          return [fs[0](), fs[1]()]', [0, 1]];
        yield 'each pass of a while has its own variables' => ['let fs = []
          let i = 0
          while i < 2 {
            let mine = i
            fs = fs|merge([fn() { return mine }])
            i = i + 1
          }
          return [fs[0](), fs[1]()]', [0, 1]];
        // Dates.
        yield 'a month on from the 31st is the month\'s last day' => ['return time.add("2026-01-31T00:00:00+00:00", "1 month")|slice(0, 10)', '2026-02-28'];
        // Numbers.
        yield 'numbers with underscores and exponents' => ['return [1_000_000, 1e3, 2.5E-3]', [1000000, 1000.0, 0.0025]];
        yield 'the last of a list' => ['return [[1, 2, 3][-1], [1, 2, 3][-3], [1, 2, 3][-4]]', [3, 1, null]];
        // Strings.
        yield 'interpolation' => ['let n = 2
          return "#{n} items, #{n * 10} kg, \#{n}"', '2 items, 20 kg, #{n}'];
        yield 'single quotes are as written' => ["return 'a\\n#{b}'", 'a\n#{b}'];
        yield 'a string of many lines' => ["return \"\"\"\n            one\n              two\n            \"\"\"", "one\n  two"];
        // Filters.
        yield 'filter and find' => ['return [[1, 2, 3, 4]|filter(fn(n) { return n % 2 == 0 }), [1, 2, 3]|find(fn(n) { return n > 1 })]', [[2, 4], 2]];
        yield 'reduce' => ['return [1, 2, 3]|reduce(fn(carry, n) { return carry + n }, 10)', 16];
        yield 'sum' => ['return [[1, 2.5]|sum, [{ p: money("1.10") }, { p: money("2") }]|sum("p")]', [3.5, '3.1000']];
        yield 'column, unique and group_by' => ['let rows = [{ c: "a", n: 1 }, { c: "b", n: 2 }, { c: "a", n: 3 }]
          return [rows|column("n"), rows|column("c")|unique, rows|group_by("c")|keys]', [[1, 2, 3], ['a', 'b'], ['a', 'b']]];
        yield 'intersect and without' => ['let a = [3, 1, 2.0, 1, money("5"), [1, 2], { k: 1 }]
          return [a|intersect([1.0, 2, [1, 2], 9]), a|without([1, money("5"), { k: 1 }]), { x: 1, y: 2 }|without([1]), []|intersect([1]), [1]|without({}), a|intersect({ p: 3 })]', [[1, 2.0, 1, [1, 2]], [3, 2.0, [1, 2]], ['y' => 2], [], [1], [3]]];
        // Money is money to them, as to unique: a bare number is another kind, though == and in take it.
        yield 'intersect and without tell money from a number' => ['let a = [money("5"), 5]
          return [money("5") in [5], a|intersect([5])|length, a|without([money("5")]), a|unique|length]', [true, 1, [5], 2]];
        yield 'sort_by puts nulls last both ways' => ['let rows = [{ n: 2 }, { n: null }, { n: 1 }]
          return [rows|sort_by("n")|column("n"), rows|sort_by("n", "desc")|column("n")]', [[1, 2, null], [2, 1, null]]];
        yield 'has' => ['return [{ a: null } is has("a"), {} is has("a")]', [true, false]];
        // Matching.
        yield 'matches' => ['return ["AB-12" matches "/^[A-Z]{2}-\\\\d+$/", "x" matches "/y/"]', [true, false]];
        yield 'regex.find' => ['let m = regex.find("order 42 of 7", "/(?<n>\\\\d+)/")
          return [m.text, m.at, m.named.n]', ['42', 6, '42']];
        yield 'regex.find_all and replace' => ['return [regex.find_all("a1b22", "/\\\\d+/")|column("text"), regex.replace("a1b2", "/\\\\d/", fn(m) { return "<" ~ m.text ~ ">" }), regex.replace("ab", "/(a)/", "[$1]")]', [['1', '22'], 'a<1>b<2>', '[a]b']];
        yield 'regex.split' => ['return regex.split("a, b;c", "/[,;]\\\\s*/")', ['a', 'b', 'c']];
    }

    #[DataProvider('values')]
    public function testTheScriptSeesWhatTheLanguageSays(string $body, mixed $expected): void
    {
        $result = Ops::plain(self::load("fn f() {\n  " . $body . "\n}")->run('fn_f'));
        self::assertEquals($expected, $result);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function errors(): iterable
    {
        yield 'an empty date' => ['return time.parse("")', 'not'];
        yield 'a date that is not' => ['return time.parse("2026-02-30")', '2026-02-30'];
        yield 'a whole number too large' => ['return 9223372036854775807 + 1', 'larger than 9223372036854775807'];
        yield 'a product too large' => ['return 3037000500 * 3037000500', 'larger than'];
        yield 'intersect with what is no list' => ['return [1]|intersect(1)', '"intersect" takes a list or a map, not a number'];
        yield 'without what is no list' => ['return [1]|without("a")', '"without" takes a list or a map'];
        yield 'not a pattern' => ['return "a" matches "abc"', 'pattern'];
        yield 'a pattern that runs away' => ['return "' . str_repeat('a', 30) . 'b" matches "/^(a+)+$/"', 'took too long'];
        yield 'a broken pattern' => ['return "a" matches "/(/"', 'is not a pattern'];
        yield 'an unknown webhook scheme' => ['return webhook.verify({ raw: "", headers: {} }, "s", "acme")', 'crypto.hmac'];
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
        yield 'a filter given an argument it does not take' => ['fn f() { return "a"|upper(1) }', 'The filter "upper" takes 0 arguments, not 1'];
        yield 'a filter given too few' => ['fn f() { return [1]|reduce }', 'The filter "reduce"'];
        yield 'a test given too few' => ['fn f() { return {} is has }', '"has"'];
    }

    #[DataProvider('findings')]
    public function testTheCheckFindsIt(string $source, string $message): void
    {
        $catalog = self::catalog();
        $compiled = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore())->compile($source . "\n", 'findings');
        self::assertStringContainsString($message, implode("\n", array_map(static fn(Finding $finding): string => $finding->message, $compiled->findings)));
    }

    public function testCodeNestedTooDeepIsRefusedAsItIsRead(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('nested more than 200 deep');
        self::load('fn f() { return ' . str_repeat('(', 300) . '1' . str_repeat(')', 300) . ' }');
    }

    public function testAnAnsweredAmountIsInTheCurrencyTheShopAsked(): void
    {
        $context = new Context(self::catalog());
        $context->runsIn('eur');
        self::assertSame('5.0000', $context->amount(Ops::inCurrency(Money::of('5'), 'EUR')));
        self::assertSame('5.0000', $context->amount('5'));
        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage('in USD, but the shop asked in EUR');
        $context->amount(Ops::inCurrency(Money::of('5'), 'USD'));
    }

    public function testASearchCountsItsQueriesAndWhatItGives(): void
    {
        $context = new Context(self::catalog(), new Budget(queries: 3, bytes: 1000));
        $context->queried(3);
        self::assertSame(['x'], $context->measured(['x']));
        try {
            $context->measured(str_repeat('a', 2000));
            self::fail('too many bytes');
        } catch (BudgetExceeded $e) {
            self::assertStringContainsString('bytes', $e->getMessage());
        }
        $this->expectException(BudgetExceeded::class);
        $context->queried(1);
    }

    public function testMoneyIsKeptAsMoneyInWhatIsStored(): void
    {
        $packed = Ops::pack(['total' => Ops::inCurrency(Money::of('5'), 'EUR'), 'n' => 1]);
        self::assertSame(['total' => ['$money' => '5.0000', 'currency' => 'EUR'], 'n' => 1], json_decode((string) json_encode($packed), true));
        $back = Ops::unpack(json_decode((string) json_encode($packed), true));
        self::assertIsArray($back);
        self::assertInstanceOf(Money::class, $back['total']);
        self::assertSame('EUR', Ops::currencyOf($back['total']));
    }

    public function testAQueryReadsWhatItMayFilterOn(): void
    {
        $declared = ['sku' => ['text', []], 'points' => ['number', []]];
        $query = ObjectDefinitions::query(['where' => ['sku in' => ['a', 'b'], 'points' => null, 'created_at >=' => '2026-01-01'], 'order_by' => '-points', 'limit' => 10], $declared, ['sku', 'points'], self::now());
        // A moment without a zone is the shop's, compared in UTC (PLAN 1087): midnight in Sofia is 22:00 the day before.
        self::assertEquals(['sku in' => ['a', 'b'], 'points' => null, 'created_at >=' => new \DateTimeImmutable('2025-12-31 22:00', new \DateTimeZone('UTC'))], $query->where);
        self::assertSame(['-points', 10], [$query->orderBy, $query->limit]);

        self::assertSame('kept', ObjectDefinitions::query(['order_by' => 'points', 'after' => 'kept'], $declared, ['sku', 'points'], self::now())->after);
        $after = ObjectDefinitions::query(['after' => 12], $declared, ['sku'], self::now());
        self::assertSame([['id  >' => 12], null], [$after->where, $after->after]);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function badQueries(): iterable
    {
        yield 'an unknown key' => [['wher' => []], 'not "wher"'];
        yield 'a field not indexed' => [['where' => ['note' => 'x']], '"note" is not indexed'];
        yield 'in without a list' => [['where' => ['sku in' => 'a']], 'takes a list'];
        yield 'too many in a list' => [['where' => ['sku in' => range(1, 101)]], 'at most 100'];
        yield 'less than null' => [['where' => ['sku <' => null]], 'cannot compare with null'];
        yield 'an id to start another order' => [['order_by' => 'sku', 'after' => 5], '`next` page() gave'];
        yield 'another query\'s cursor' => [['order_by' => 'sku', 'after' => 'eyJ4Ijox'], '`next` of a page'];
    }

    /**
     * @param array<string, mixed> $map
     */
    #[DataProvider('badQueries')]
    public function testAQueryTheStoreCannotAnswerIsTheScriptsError(array $map, string $message): void
    {
        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage($message);
        $shop = ScriptStoreShop::running('kept', "extension \"kept\" { name: \"Kept\" }\non person_erased fn() { return \"nothing\" }\nobject \"thing\" { fields: { sku: text, note: text }, index: [sku] }\n", new MockClock(self::now()));
        $shop->records->page('kept', 'thing', ObjectDefinitions::query($map, $shop->definitions->object('kept', 'thing'), $shop->definitions->indexed('kept', 'thing'), self::now()));
    }

    /** The shop's clock, in a zone that is not UTC. */
    private static function now(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-19 12:00:00', new \DateTimeZone('Europe/Sofia'));
    }

    public function testAStripeWebhookIsVerified(): void
    {
        $now = new \DateTimeImmutable(self::NOW);
        $body = '{"id":"evt_1"}';
        $t = $now->getTimestamp();
        $signed = ['raw' => $body, 'headers' => ['stripe-signature' => 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $body, 'whsec_test')]];
        self::assertTrue(self::verify($signed, 'whsec_test', 'stripe'));
        self::assertFalse(self::verify($signed, 'whsec_other', 'stripe'));
        self::assertFalse(self::verify(['raw' => $body . ' '] + $signed, 'whsec_test', 'stripe'));
        $old = $t - 301;
        self::assertFalse(self::verify(['raw' => $body, 'headers' => ['stripe-signature' => 't=' . $old . ',v1=' . hash_hmac('sha256', $old . '.' . $body, 'whsec_test')]], 'whsec_test', 'stripe'), 'an old one sent again');
    }

    public function testAStandardWebhookIsVerified(): void
    {
        $t = (string) new \DateTimeImmutable(self::NOW)->getTimestamp();
        $key = random_bytes(24);
        $body = '{"type":"paid"}';
        $signature = base64_encode(hash_hmac('sha256', 'msg_1.' . $t . '.' . $body, $key, true));
        $request = ['raw' => $body, 'headers' => ['svix-id' => 'msg_1', 'svix-timestamp' => $t, 'svix-signature' => 'v1,bad v1,' . $signature]];
        self::assertTrue(self::verify($request, 'whsec_' . base64_encode($key), 'standard'));
        self::assertFalse(self::verify($request, 'whsec_' . base64_encode(random_bytes(24)), 'standard'));
    }

    public function testAGithubWebhookIsVerified(): void
    {
        $request = ['raw' => 'payload', 'headers' => ['X-Hub-Signature-256' => 'sha256=' . hash_hmac('sha256', 'payload', 's3cret')]];
        self::assertTrue(self::verify($request, 's3cret', 'github'));
        self::assertFalse(self::verify($request, '', 'github'));
    }

    /**
     * @param array<string, mixed> $request
     */
    private static function verify(array $request, string $secret, string $scheme): bool
    {
        $catalog = self::catalog();
        $script = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore())->load("fn f(request, secret, scheme) {\n  return webhook.verify(request, secret, scheme)\n}\n", 'webhooks');
        $verified = $script->run('fn_f', $request, $secret, $scheme);
        self::assertIsBool($verified);

        return $verified;
    }

    /**
     * @param list<HostFunction> $more
     */
    private static function catalog(array $more = []): HostCatalog
    {
        $clock = new MockClock(self::NOW);

        return HostCatalog::of([...new Builtins()->functions(), ...new CryptoFunctions()->functions(), ...new TimeFunctions($clock)->functions(), ...new RegexFunctions()->functions(), ...new WebhookFunctions($clock)->functions(), ...$more]);
    }

    private static function load(string $source): CompiledScript
    {
        $catalog = self::catalog();

        return new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore())->load($source . "\n", 'second_' . substr(md5($source), 0, 12));
    }
}
