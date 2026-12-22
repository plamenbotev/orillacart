<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Packages\Application\ExtensionCache;
use OrillaCartExtensions\Packages\Application\Host\ExtensionFunctions;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\Host\TimeFunctions;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Application\ScriptTests;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * A script's own tests: HTTP answered from each test's map and refused outside it, time standing still, the
 * test's settings over the extension's, jobs recorded, an assertion's message and line, every other failure told.
 */
final class ScriptTestsTest extends TestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "courier" { name: "Courier", needs: { http: ["api.courier.test"] } }

        fn quote(weight) {
          let answer = http.post("https://api.courier.test/quote", { json: { weight: weight, key: settings.get("api_key") } })
          if answer.status != 200 { fail unavailable("Courier answered " ~ answer.status) }
          return money(answer.json.price)
        }
        fn due() { return time.today() }
        fn remind(who) { jobs.push("remind", { who: who }, "2026-12-01 09:00") }

        test "quotes a rate" {
          http: { "POST https://api.courier.test/quote": { status: 200, json: { price: "5.00" } } }
          settings: { api_key: "k-1" }
        } fn() {
          assert quote(2) == money("5.00"), "the quote is " ~ quote(2)
        }

        test "stands at a day" { now: "2026-11-07 10:00:00" } fn() {
          assert due() == "2026-11-07"
        }

        test "records jobs" fn() {
          remind("Ada")
          assert true
        }

        test "sees a wrong quote" {
          http: { "https://api.courier.test/*": { json: { price: "6.00" } } }
        } fn() {
          assert quote(1) == money("5.00"), "the quote is " ~ quote(1)
        }

        test "an unanswered request" fn() {
          quote(1)
        }

        test "a provider down" {
          http: { "POST https://api.courier.test/quote": { status: 503, body: "down" } }
        } fn() {
          quote(1)
        }
        job "remind" fn(payload) { return payload }
        OCS;

    public function testEachTestRunsWithItsFakesAndTellsWhatWentWrong(): void
    {
        $calledTheRealHost = false;
        $catalog = HostCatalog::of([
            ...new Builtins()->functions(),
            ...new TimeFunctions(new MockClock('2020-01-01 00:00:00'))->functions(),
            new HostFunction('http.post', static function (Context $c) use (&$calledTheRealHost): array {
                $calledTheRealHost = true;

                return ['status' => 500, 'headers' => [], 'body' => '', 'json' => null];
            }, 1, 2, '', 'http', HostFunction::HTTP),
            new HostFunction('jobs.push', static function (Context $c) use (&$calledTheRealHost): null {
                $calledTheRealHost = true;

                return null;
            }, 1, 3, ''),
        ]);
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        $isolated = 0;
        $results = new ScriptTests($scripts, new \Symfony\Component\Clock\NativeClock())->run(self::SCRIPT . "\n", 'courier_tests', new Grant('courier', ['http'], ['api.courier.test'], ['api_key' => 'saved']), \OrillaCartExtensions\Scripting\Application\Dto\TestRun::isolated(static function (callable $one) use (&$isolated) {
            ++$isolated;

            return $one();
        }));

        self::assertFalse($calledTheRealHost, 'the fakes stand in for http and jobs');
        self::assertSame(6, $isolated, 'each test ran inside the isolation given');
        $byName = [];
        foreach ($results as $result) {
            $byName[$result->name] = $result;
        }

        self::assertTrue($byName['quotes a rate']->ok, (string) $byName['quotes a rate']->message);
        self::assertSame([['method' => 'POST', 'url' => 'https://api.courier.test/quote', 'status' => 200], ['method' => 'POST', 'url' => 'https://api.courier.test/quote', 'status' => 200]], $byName['quotes a rate']->http);
        self::assertTrue($byName['stands at a day']->ok, (string) $byName['stands at a day']->message);
        self::assertTrue($byName['records jobs']->ok);
        self::assertSame([['name' => 'remind', 'payload' => ['who' => 'Ada'], 'at' => '2026-12-01 09:00']], $byName['records jobs']->jobs);

        self::assertFalse($byName['sees a wrong quote']->ok);
        self::assertSame('the quote is 6.0000', $byName['sees a wrong quote']->message);
        self::assertSame(30, $byName['sees a wrong quote']->line, 'the assert\'s line in the source');

        self::assertFalse($byName['an unanswered request']->ok);
        self::assertStringContainsString('The test has no answer for POST https://api.courier.test/quote', (string) $byName['an unanswered request']->message);
        self::assertFalse($byName['a provider down']->ok);
        self::assertSame('Failed with unavailable: Courier answered 503', $byName['a provider down']->message);
        self::assertSame(5, $byName['a provider down']->line, 'where it failed: the fail statement');
    }

    public function testWhatReachesOutsideTheShopIsHeldInTestsAndListed(): void
    {
        $sent = [];
        $catalog = HostCatalog::of([
            ...new Builtins()->functions(),
            new HostFunction('shop.email.send', static function (Context $c, mixed $to) use (&$sent): bool {
                $sent[] = $to;

                return true;
            }, 3, 3, '', 'email:send', HostFunction::EMAIL, static fn(Context $c, mixed $to, mixed $subject, mixed $body): bool => true),
            new HostFunction('mail.raw', static function (Context $c, mixed $to) use (&$sent): bool {
                $sent[] = $to;

                return true;
            }, 1, 1, '', null, HostFunction::EMAIL),
        ]);
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        $source = <<<'OCS'
            extension "mailer" { name: "Mailer", needs: { email: send } }

            test "sends" fn() {
              assert shop.email.send("ada@shop.example", "Hi", "<p>Hi</p>")
            }

            test "a mail function with no stand-in" fn() {
              mail.raw("ada@shop.example")
            }
            OCS;

        $results = new ScriptTests($scripts, new \Symfony\Component\Clock\NativeClock())->run($source . "\n", 'mailer_tests', new Grant('mailer', ['email:send']));

        self::assertSame([], $sent, 'no mail left the shop');
        self::assertTrue($results[0]->ok, (string) $results[0]->message);
        self::assertSame([['function' => 'shop.email.send', 'arguments' => ['ada@shop.example', 'Hi', '<p>Hi</p>']]], $results[0]->effects);
        self::assertFalse($results[1]->ok);
        self::assertStringContainsString('mail.raw does not run in tests', (string) $results[1]->message);
    }

    public function testWhatARunKeepsAndLogsStaysInItsTest(): void
    {
        // The shop's own cache, settings and log are never reached from a test.
        $shopCache = new class implements ExtensionCache {
            public function get(string $extension, string $key): mixed
            {
                throw new \LogicException('the shop\'s cache');
            }

            public function put(string $extension, string $key, mixed $value, int $seconds): void
            {
                throw new \LogicException('the shop\'s cache');
            }

            public function forget(string $extension, string $key): void
            {
                throw new \LogicException('the shop\'s cache');
            }

            public function forgetMentioning(string $extension, string $email): void {}

            public function forgetExtension(string $extension): void {}
        };
        $catalog = HostCatalog::of([...new Builtins()->functions(), ...new ExtensionFunctions($shopCache, new NullLogger(), static fn(): never => throw new \LogicException('the shop\'s settings'))->functions()]);
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        $source = <<<'OCS'
            extension "keeper" { name: "Keeper" }
            settings { token: text { label: "Token" } }

            fn token() {
              return cache.remember("token", 600, fn() { return "t-" ~ settings.get("token") })
            }

            test "keeps a value and a setting" { settings: { token: "1" } } fn() {
              assert token() == "t-1"
              settings.set("token", "2")
              assert settings.get("token") == "2"
              assert token() == "t-1", "kept from before"
              cache.forget("token")
              assert token() == "t-2"
              cache.set("n", money("5", "EUR"), 60)
              assert cache.get("n").currency == "EUR"
              log.info("renewed", { token: settings.get("token") })
            }

            test "starts with nothing kept" fn() {
              assert cache.get("token") == null
            }
            OCS;

        $results = new ScriptTests($scripts, new \Symfony\Component\Clock\NativeClock())->run($source . "\n", 'keeper_tests', new Grant('keeper'));

        self::assertTrue($results[0]->ok, (string) $results[0]->message);
        self::assertTrue($results[1]->ok, (string) $results[1]->message);
    }

    public function testASourceWithoutTestsHasNoResults(): void
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());

        self::assertSame([], new ScriptTests($scripts, new \Symfony\Component\Clock\NativeClock())->run("fn f() { return 1 }\n", 'no_tests', new Grant()));
    }
    public function testWhatMakesATestsRecordsNeedsNoPermissionInATestsBodyAndOnlyThere(): void
    {
        $made = [];
        $catalog = HostCatalog::of([
            ...new Builtins()->functions(),
            new HostFunction('shop.things.create', static fn(Context $c, mixed $name): string => throw new \LogicException('the live function never runs in a test'), 1, 1, '', 'things:create', HostFunction::QUERY, static fn(Context $c, string $name): string => 'declared ' . $name, writes: true, madeInTests: static function (Context $c, string $name) use (&$made): string {
                $made[] = $name;

                return 'made ' . $name;
            }),
        ]);
        // shop.things is a made-up namespace with a permission of its own: the shop's declaration rules know no such need.
        $scripts = new Scripts(new Compiler($catalog, null), $catalog, new InMemoryScriptStore());

        $inATest = <<<'OCS'
            extension "maker" { name: "Maker" }

            test "makes" fn() {
              let check = fn(name) { return shop.things.create(name) }
              assert shop.things.create("mug") == "made mug"
              assert check("lamp") == "made lamp", "a function written in the test's body is the test's too"
            }
            OCS;
        self::assertSame([], $scripts->compile($inATest, 'maker')->findings, 'no permission asked in a test\'s body');
        $results = new ScriptTests($scripts, new \Symfony\Component\Clock\NativeClock())->run($inATest . "\n", 'maker_tests', new Grant('maker'));
        self::assertTrue($results[0]->ok, (string) $results[0]->message);
        self::assertSame(['mug', 'lamp'], $made, 'the stand-in for an undeclared permission');
        self::assertSame(['shop.things.create', 'shop.things.create'], array_column($results[0]->effects, 'function'), 'listed in the effects');

        $declared = <<<'OCS'
            extension "maker" { name: "Maker", needs: { things: create } }

            test "makes" fn() {
              assert shop.things.create("mug") == "declared mug"
            }
            OCS;
        $results = new ScriptTests($scripts, new \Symfony\Component\Clock\NativeClock())->run($declared . "\n", 'maker_declared', new Grant('maker', ['things:create']), \OrillaCartExtensions\Scripting\Application\Dto\TestRun::plain()->declaring(['things:create']));
        self::assertTrue($results[0]->ok, (string) $results[0]->message);
        // Declared and not granted, it is the extension's word alone: the stand-in answers, which touches only what the test made.
        $results = new ScriptTests($scripts, new \Symfony\Component\Clock\NativeClock())->run(str_replace('declared mug', 'made mug', $declared) . "\n", 'maker_ungranted', new Grant('maker'), \OrillaCartExtensions\Scripting\Application\Dto\TestRun::plain()->declaring(['things:create']));
        self::assertTrue($results[0]->ok, (string) $results[0]->message);

        $outside = <<<'OCS'
            extension "maker" { name: "Maker" }

            fn make(name) { return shop.things.create(name) }

            test "makes" fn() {
              assert make("mug") == "made mug"
            }
            OCS;
        $findings = $scripts->compile($outside, 'maker_outside')->findings;
        self::assertCount(1, $findings, 'outside a test\'s body it takes its permission');
        self::assertStringContainsString('"shop.things.create" needs the permission "things:create"', $findings[0]->message);
    }
    public function testTheShopsReadsAnswerFromTheTestsMapAndWritesStayReal(): void
    {
        $real = [];
        $catalog = HostCatalog::of([
            ...new Builtins()->functions(),
            new HostFunction('shop.customers.find', static function (Context $c, mixed $id) use (&$real): ?array {
                $real[] = $id;

                return null;
            }, 1, 1, '', 'customers:read', HostFunction::QUERY, writes: false),
            new HostFunction('shop.products.search', static fn(Context $c, mixed $query = null): array => [], 0, 1, '', 'products:read', HostFunction::QUERY, writes: false),
            new HostFunction('shop.orders.find', static fn(Context $c, mixed $number): array => ['number' => $number, 'real' => true], 1, 1, '', 'orders:read', HostFunction::QUERY, writes: false),
            new HostFunction('shop.orders.mark', static fn(Context $c, mixed $number, mixed $mark): bool => true, 2, 2, '', 'orders:write', HostFunction::QUERY, writes: true),
            new HostFunction('objects.*.find', static fn(Context $c, string $type, mixed $id): ?array => null, 1, 1, '', null, HostFunction::QUERY, writes: false),
        ]);
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        $source = <<<'OCS'
            extension "trade" { name: "Trade", needs: { customers: read, products: read, orders: [read, write] } }
            object "ticket" { fields: { subject: text } }
            object "note" { fields: { text: text } }

            test "answered from the map" {
              shop: {
                'shop.customers.find(2)': { id: 2, email: "buyer@example.com", group_ids: [7], orders: 40 },
                "shop.customers.find": null,
                'shop.products.search({"sku": "MUG-1"})': { products: [{ id: 81, price: money("12.50") }], next: null },
                'objects.ticket.find(9)': { id: 9, subject: "Late" },
              }
            } fn() {
              assert shop.customers.find(2).orders == 40
              assert shop.customers.find(3) == null, "any other call"
              let found = shop.products.search({ sku: "MUG-1" })
              assert found.products[0].price == money("12.50"), "an amount is money"
              assert shop.orders.find(5).real, "what the map does not name is the shop's"
              assert objects.ticket.find(9).subject == "Late", "the extension's own records too"
              assert objects.note.find(9) == null, "another kind is the real store's"
            }

            test "a call the map does not answer" {
              shop: { 'shop.products.search({"sku": "MUG-1"})': { products: [], next: null } }
            } fn() {
              shop.products.search({ sku: "LAMP" })
            }

            test "only reads are mocked" {
              shop: { "shop.orders.mark": true }
            } fn() {
              assert true
            }
            OCS;
        self::assertSame([], $scripts->compile($source, 'trade')->findings);

        $results = new ScriptTests($scripts, new \Symfony\Component\Clock\NativeClock())->run($source . "\n", 'trade_tests', new Grant('trade', ['customers:read', 'products:read', 'orders:read', 'orders:write']), \OrillaCartExtensions\Scripting\Application\Dto\TestRun::plain()->declaring(['customers:read', 'products:read', 'orders:read', 'orders:write']));

        self::assertTrue($results[0]->ok, (string) $results[0]->message);
        self::assertSame([], $real, 'the mocked function never reached the shop');
        self::assertSame([['function' => 'shop.customers.find', 'arguments' => [2]], ['function' => 'shop.customers.find', 'arguments' => [3]], ['function' => 'shop.products.search', 'arguments' => [['sku' => 'MUG-1']]], ['function' => 'objects.ticket.find', 'arguments' => [9]]], $results[0]->mocked);
        self::assertFalse($results[1]->ok);
        self::assertStringContainsString('no answer for shop.products.search({"sku":"LAMP"})', (string) $results[1]->message);
        self::assertFalse($results[2]->ok);
        self::assertStringContainsString('shop.orders.mark, which is not a read the map can answer', (string) $results[2]->message);
    }
}
