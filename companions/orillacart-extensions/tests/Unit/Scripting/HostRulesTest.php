<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCartExtensions\Packages\Application\ObjectDefinitions;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\Host\HostRules;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Application\ScriptTests;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What the host asks of a script's arguments (PLAN 822–827): a test's doubles refuse what the shop refuses, an
 * http call names the option it does not know, a boolean field reads what a form sends.
 */
final class HostRulesTest extends TestCase
{
    /** @return iterable<string, array{string, string}> a test's body and how it fails */
    public static function refusedInTests(): iterable
    {
        yield 'a host not declared' => ['http.get("https://other.test/x")', 'The extension may not call other.test: declare the host in needs.http and enable it again.'];
        yield 'an address not https' => ['http.get("http://api.test/x")', 'Calls out of the shop go over https.'];
        yield 'an option http has not' => ['http.get("https://api.test/x", { header: { a: "b" } })', 'http.get takes no option "header": it takes query, json, body, form, headers, timeout'];
        yield 'a job not declared, named by a variable' => ["let name = \"remnid\"\n  jobs.push(name)", 'The extension declares no job "remnid": add `job "remnid" fn(payload) { … }`.'];
        yield 'an option jobs.push has not' => ['jobs.push("remind", null, { when: "tomorrow" })', 'jobs.push takes no option "when": only at and key'];
        yield 'a moment that is none' => ['jobs.push("remind", null, { at: "soonish" })', '"soonish" is not a date or a moment'];
        yield 'null kept' => ['cache.set("k", null, 60)', 'null is not kept: cache.forget(key) drops a value'];
        yield 'kept too long' => ['cache.set("k", 1, 0)', 'A value is kept for 1 to 2592000 seconds (30 days)'];
        yield 'a key of nothing' => ['cache.get("")', 'A key is 1 to 200 characters'];
    }

    #[DataProvider('refusedInTests')]
    public function testATestRefusesWhatTheShopWould(string $body, string $message): void
    {
        $results = self::tests("test \"it\" { http: { \"https://other.test/x\": { status: 200 }, \"http://api.test/x\": { status: 200 }, \"https://api.test/x\": { status: 200 } } } fn() {\n  {$body}\n}");
        self::assertFalse($results[0]->ok);
        self::assertStringContainsString($message, (string) $results[0]->message);
    }

    public function testATestTakesWhatTheShopWould(): void
    {
        $results = self::tests("test \"it\" { now: \"2026-11-07 10:00:00\", http: { \"https://API.test/x?a=1\": { status: 200 } } } fn() {\n  assert http.get(\"https://API.test/x\", { query: { a: 1 } }).status == 200\n  jobs.push(\"remind\", { id: 1 }, { at: \"tomorrow\", key: \"one\" })\n  cache.set(\"k\", { a: 1 }, 60)\n  assert cache.get(\"k\").a == 1\n  assert cache.remember(\"n\", 60, fn() { return null }) == null\n  assert cache.remember(\"n\", 60, fn() { return 2 }) == 2\n}");
        self::assertTrue($results[0]->ok, (string) $results[0]->message);
        self::assertSame('tomorrow', $results[0]->jobs[0]['at']);
    }

    public function testARunsNowIsItsTestsOrTheClocks(): void
    {
        $context = new Context(HostCatalog::of([]));
        $clock = new \DateTimeImmutable('2026-12-12 09:00:00');
        self::assertSame($clock, $context->now($clock));
        $context->standAt($stood = new \DateTimeImmutable('2026-11-07 10:00:00'));
        self::assertSame($stood, $context->now($clock));
        // A job due "tomorrow" is due the day after the run's now.
        self::assertSame('2026-11-08', HostRules::jobOptions('tomorrow', $context->now($clock))[0]?->format('Y-m-d'));
        // What waits holds what it was given: within 90 days, not years (PLAN 881).
        self::assertSame('2027-02-05', HostRules::jobOptions('+90 days', $context->now($clock))[0]?->format('Y-m-d'));
        try {
            HostRules::jobOptions(['at' => '+2 years'], $context->now($clock));
            self::fail('Refused.');
        } catch (ScriptError $e) {
            self::assertStringContainsString('within 90 days', $e->getMessage());
        }
    }

    public function testAnHttpCallTakesItsOptionsAsAMap(): void
    {
        self::assertSame([], HostRules::httpOptions('http.post', null));
        self::assertSame(['json' => 1], HostRules::httpOptions('http.post', ['json' => 1]));
        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage('http.post takes its options as a map: { query, json, body, form, headers, timeout }');
        HostRules::httpOptions('http.post', 'a body');
    }

    /** @return iterable<string, array{mixed, bool}> */
    public static function booleans(): iterable
    {
        yield 'true' => [true, true];
        yield 'false' => [false, false];
        yield '1' => [1, true];
        yield '0' => [0, false];
        yield '"1"' => ['1', true];
        yield '"0"' => ['0', false];
        yield '"true"' => ['True', true];
        yield '"false"' => ['false', false];
        yield '"on"' => ['on', true];
        yield '"off"' => ['off', false];
        yield '"yes"' => ['yes', true];
        yield '"no"' => [' no ', false];
        yield 'nothing written' => ['', false];
    }

    #[DataProvider('booleans')]
    public function testABooleanFieldReadsWhatAFormSends(mixed $given, bool $kept): void
    {
        self::assertSame(['on' => $kept], ObjectDefinitions::check(['on' => ['boolean', []]], ['on' => $given], false, new \DateTimeImmutable()));
    }

    public function testABooleanFieldRefusesOtherText(): void
    {
        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage('The field "on" takes true or false, not "maybe".');
        ObjectDefinitions::check(['on' => ['boolean', []]], ['on' => 'maybe'], false, new \DateTimeImmutable());
    }

    public function testABooleanFieldRefusesAList(): void
    {
        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage('The field "on" takes true or false, not a list.');
        ObjectDefinitions::check(['on' => ['boolean', []]], ['on' => [1]], false, new \DateTimeImmutable());
    }

    /** @return list<\OrillaCartExtensions\Scripting\Application\Dto\TestResult> */
    private static function tests(string $tests): array
    {
        $never = static fn(): never => throw new \LogicException('The shop is not reached from a test.');
        $catalog = HostCatalog::of([
            ...new Builtins()->functions(),
            new HostFunction('http.get', $never, 1, 2, '', 'http', HostFunction::HTTP),
            new HostFunction('jobs.push', $never, 1, 3, ''),
            new HostFunction('cache.get', $never, 1, 1, ''),
            new HostFunction('cache.set', $never, 3, 3, ''),
            new HostFunction('cache.remember', $never, 3, 3, ''),
        ]);
        $source = "extension \"x\" { name: \"X\", needs: { http: [\"api.test\"] } }\njob \"remind\" fn(payload) { return payload }\n" . $tests . "\n";

        return new ScriptTests(new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), new \Symfony\Component\Clock\NativeClock())->run($source, 'rules_' . substr(md5($tests), 0, 12), new Grant('x', ['http'], ['api.test']));
    }
}
