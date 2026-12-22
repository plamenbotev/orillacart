<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Scripting;

use OrillaCart\Extension\Registry;
use OrillaCart\Notifications\Application\ExtensionEmails;
use OrillaCart\Packages\Application\ExtensionCache;
use OrillaCart\Packages\Application\ExtensionLimits;
use OrillaCart\Packages\Application\Host\ExtensionFunctions;
use OrillaCart\Packages\Application\Host\HourlyQuota;
use OrillaCart\Packages\Application\Values;
use OrillaCart\Packages\Infrastructure\WordPress\ShopFunctions;
use OrillaCart\Scripting\Application\Compiler;
use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Dto\Budget;
use OrillaCart\Scripting\Application\Dto\Grant;
use OrillaCart\Scripting\Application\Dto\HostFunction;
use OrillaCart\Scripting\Application\ExtensionDeclarations;
use OrillaCart\Scripting\Application\Host\Builtins;
use OrillaCart\Scripting\Application\Host\HostRules;
use OrillaCart\Scripting\Application\HostCatalog;
use OrillaCart\Scripting\Application\Scripts;
use OrillaCart\Scripting\Application\ScriptTests;
use OrillaCart\Scripting\Domain\Money;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Scripting\Domain\ScriptError;
use OrillaCart\Shared\Http\Security\RateLimiter;
use OrillaCart\Tests\Fixtures\Extension\LimitsInMemory;
use OrillaCart\Tests\Fixtures\Extension\ShopInMemory;
use OrillaCart\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * The shop's functions take what they know and refuse the rest (PLAN 862–867): a misspelt key is said, a price in
 * another currency is not the shop's, and a script's own test refuses what the shop would refuse.
 */
final class HostStrictnessTest extends TestCase
{
    public function testAnOrderWithAKeyItHasNotIsRefused(): void
    {
        $order = ['email' => 'ada@shop.example', 'billing' => ['first_name' => 'Ada'], 'items' => [['product_id' => 5, 'quantity' => 2]]];
        self::assertSame(5, Values::orderRequest($order)->items[0]->productId);
        foreach ([
            [['shiping_option' => 'flat'] + $order, 'An order has no "shiping_option"'],
            [['billing' => ['first_name' => 'Ada', 'zip' => '1000']] + $order, 'An address has no "zip"'],
            [['items' => [['product_id' => 5, 'qty' => 2]]] + $order, 'An order\'s item has no "qty"'],
            [['items' => [['product_id' => '5abc']]] + $order, 'A whole number is expected here'],
            [['items' => [['product_id' => 5, 'quantity' => 1.5]]] + $order, 'A whole number is expected here'],
        ] as [$wrong, $message]) {
            try {
                Values::orderRequest($wrong);
                self::fail('Taken: ' . $message);
            } catch (ScriptError $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function testAPriceInAnotherCurrencyIsNotTheShops(): void
    {
        $limiter = new class implements RateLimiter {
            public function hit(string $guard, string $caller, ?array $limit = null): ?int
            {
                return null;
            }
        };
        // The registry is asked its currency alone: the price is refused before anything is written.
        $registry = self::createStub(Registry::class);
        $registry->method('shop')->willReturn(ShopInMemory::with());
        $functions = new ShopFunctions(static fn(): Registry => $registry, new HourlyQuota(LimitsInMemory::with(ExtensionLimits::register(...), $limiter)), static fn(): never => throw new \LogicException('Not in this test.'), new MockClock());
        $context = new Context(HostCatalog::of($functions->functions()), new Budget(), new Grant('importer', ['products:write', 'orders:create', 'orders:read', 'products:read']));
        foreach ([
            ['shop.products.create', [['name' => 'Cup', 'price' => Ops::inCurrency(Money::of('5'), 'USD')]], 'The price is in USD, and the shop prices in EUR'],
            ['shop.products.change', [7, ['sale_price' => Ops::inCurrency(Money::of('5'), 'USD')]], 'The sale price is in USD'],
            ['shop.orders.create', [['email' => 'a@shop.example', 'billing' => [], 'items' => [['product_id' => 1, 'unit_price' => Ops::inCurrency(Money::of('5'), 'USD')]]]], 'The unit price is in USD'],
            ['shop.orders.search', [['statuses' => ['paid']]], 'shop.orders.search has no "statuses"'],
            ['shop.products.search', [['word' => 'cup']], 'shop.products.search has no "word"'],
        ] as [$function, $arguments, $message]) {
            try {
                $context->call($function, $arguments);
                self::fail('Taken: ' . $message);
            } catch (ScriptError $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function testAnEmailTheShopWouldRefuseIsRefusedBeforeItIsWritten(): void
    {
        self::assertSame(['ada@shop.example', 'Hi there'], ExtensionEmails::checked(' ada@shop.example ', "Hi\n there", '<p>Hi</p>'));
        foreach ([['not-an-address', 'Hi', ''], ['ada@shop.example', '', ''], ['ada@shop.example', 'Hi', str_repeat('x', ExtensionEmails::MAX_BODY + 1)]] as [$to, $subject, $body]) {
            try {
                ExtensionEmails::checked($to, $subject, $body);
                self::fail('Taken: ' . $to);
            } catch (\InvalidArgumentException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }

    /** @return iterable<string, array{string, string}> a needs block, and the finding */
    public static function hosts(): iterable
    {
        yield 'every host' => ['http: ["*"]', 'http lists hosts by name'];
        yield 'a part of every host' => ['http: ["*.example.com"]', 'http lists hosts by name'];
        yield 'a number' => ['http: ["127.0.0.1"]', 'http lists hosts by name'];
        yield 'a name without a dot' => ['http: ["localhost"]', 'http lists hosts by name'];
        yield 'a host and a port' => ['http: ["api.example.com:8443"]', 'http lists hosts by name'];
        yield 'a name with a space' => ['http: ["api.example.com evil.example"]', 'http lists hosts by name'];
        yield 'templates, which is not asked for' => ['templates: override', 'An extension cannot ask for "templates"'];
        yield 'a level assets has not' => ['assets: scripts', 'assets has no "scripts": it is asked for as serve'];
    }

    #[DataProvider('hosts')]
    public function testWhatNeedsAsksForIsWhatItNames(string $needs, string $finding): void
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $result = new Scripts(new Compiler($catalog, new ExtensionDeclarations()), $catalog, new InMemoryScriptStore())->compile("extension \"x\" { name: \"X\", needs: { {$needs} } }\n", 'needs_' . md5($needs));
        self::assertStringContainsString($finding, implode("\n", array_map(static fn(\OrillaCart\Scripting\Application\Dto\Finding $found): string => $found->message, $result->findings)));
    }

    public function testAScriptsOwnTestRefusesWhatTheShopRefuses(): void
    {
        $never = static fn(): never => throw new \LogicException('the shop\'s own');
        $cache = new class implements ExtensionCache {
            public function get(string $extension, string $key): mixed
            {
                throw new \LogicException('the shop\'s cache');
            }

            public function put(string $extension, string $key, mixed $value, int $seconds): void
            {
                throw new \LogicException('the shop\'s cache');
            }

            public function forget(string $extension, string $key): void {}

            public function forgetMentioning(string $extension, string $email): void {}

            public function forgetExtension(string $extension): void {}
        };
        $real = static fn(): never => throw new \LogicException('the real host');
        $catalog = HostCatalog::of([...new Builtins()->functions(), ...new ExtensionFunctions($cache, new NullLogger(), $never)->functions(), new HostFunction('http.get', $real, 1, 2, '', 'http', HostFunction::HTTP)]);
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        $source = <<<'OCS'
            extension "strict" { name: "Strict", needs: { http: ["api.strict.example"] } }
            settings { token: text { label: "Token" } }

            test "a setting it does not declare" fn() {
              settings.set("tokne", "x")
            }
            test "a header of two lines" { http: { "https://api.strict.example/*": { json: {} } } } fn() {
              http.get("https://api.strict.example/a", { headers: { "X-Key": "a\nInjected: b" } })
            }
            test "more cache writes than a run has queries" fn() {
              for i in 1..60 { cache.set("k" ~ i, i, 60) }
            }
            test "seconds that are none" fn() {
              cache.remember("k", "soon", fn() { return 1 })
            }
            test "an answer cut short is no JSON" { http: { "https://api.strict.example/*": { json: { a: 1 }, truncated: true } } } fn() {
              assert http.get("https://api.strict.example/a").json == null
            }
            test "what is kept is read back as it was kept" fn() {
              let hours = {}
              hours[0] = 2
              hours[1] = 3
              cache.set("hours", hours, 60)
              let back = cache.get("hours")
              assert back is map, "a map under 0 and 1 is still a map"
              back[5] = 1
              assert back|json == "{\"0\":2,\"1\":3,\"5\":1}"
              assert cache.get("hours")|json == "{\"0\":2,\"1\":3}", "and what is kept did not change"
              cache.set("price", money("5", "EUR"), 60)
              assert cache.get("price").currency == "EUR"
            }
            OCS;
        $results = new ScriptTests($scripts, new \Symfony\Component\Clock\NativeClock())->run($source . "\n", 'strict_tests', new Grant('strict', ['http'], ['api.strict.example']));
        $messages = array_map(static fn($result): string => ($result->ok ? 'ok' : 'failed') . ': ' . $result->message, $results);

        self::assertStringContainsString('"tokne" is not a setting the extension declares', $messages[0]);
        self::assertStringContainsString('is not a header a request can send', $messages[1]);
        self::assertStringStartsWith('failed: ', $messages[2]);
        self::assertStringContainsString('quer', $messages[2]);
        self::assertStringStartsWith('failed: ', $messages[3]);
        self::assertSame('ok: ', $messages[4]);
        self::assertSame('ok: ', $messages[5]);
    }

    public function testAHeaderAndABodyAreMadeOnceForTheShopAndItsTests(): void
    {
        self::assertSame([['X-Key' => 'k', 'Content-Type' => 'application/json'], '{"a":1}'], HostRules::httpSent(['headers' => ['X-Key' => 'k'], 'json' => ['a' => 1]]));
        self::assertSame([['content-type' => 'text/plain'], 'a=1'], HostRules::httpSent(['headers' => ['content-type' => 'text/plain'], 'form' => ['a' => 1]]));
        $this->expectException(ScriptError::class);
        HostRules::httpSent(['headers' => ['X Key' => 'k']]);
    }
}
