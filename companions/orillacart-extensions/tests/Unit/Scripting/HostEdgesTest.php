<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Scripting;

use OrillaCart\Extension\Customer\Customers;
use OrillaCart\Extension\Customer\CustomersFound;
use OrillaCart\Extension\Customer\CustomerSummary;
use OrillaCart\Extension\Registry;
use OrillaCart\Shared\Http\Security\RateLimiter;
use OrillaCart\Tests\Fixtures\Extension\LimitsInMemory;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedFieldColumn;
use OrillaCartExtensions\Packages\Application\Dto\ScriptResponse;
use OrillaCartExtensions\Packages\Application\ExtensionLimits;
use OrillaCartExtensions\Packages\Application\FilesUnderTest;
use OrillaCartExtensions\Packages\Application\Host\ExtensionFunctions;
use OrillaCartExtensions\Packages\Application\Host\HourlyQuota;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Packages\Application\WhoAsks;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\ShopFunctions;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\Budget;
use OrillaCartExtensions\Scripting\Application\Dto\Finding;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\ExtensionDeclarations;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\Host\EncodingFunctions;
use OrillaCartExtensions\Scripting\Application\Host\HostRules;
use OrillaCartExtensions\Scripting\Application\Host\RegexFunctions;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Domain\EmptyMap;
use OrillaCartExtensions\Scripting\Domain\Language;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Tests\Fixtures\Packages\ShopInTests;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use OrillaCartExtensions\Tests\Fixtures\Scripting\MarkupInMemory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * What was left open when the language's meaning was decided (PLAN 868–879): a yes or no is true or false, an
 * extension's cache has a bound, an http call's options are of their kinds, a search that reads what it found
 * counts it, and a map in a route's answer stays a map.
 */
final class HostEdgesTest extends TestCase
{
    public function testAYesOrNoIsTrueOrFalse(): void
    {
        self::assertTrue(Ops::flag(true, 'paid'));
        $order = ['email' => 'ada@shop.example', 'billing' => ['first_name' => 'Ada'], 'items' => [['product_id' => 5]]];
        self::assertTrue(Values::orderRequest(['paid' => true] + $order)->paid);
        self::assertTrue(Values::catalogQuery(['in_stock' => true])->inStock);
        foreach ([
            [static fn(): mixed => Values::orderRequest(['paid' => 'false'] + $order), 'paid is true or false, not "false"'],
            [static fn(): mixed => Values::orderRequest(['test' => 0] + $order), 'test is true or false, not "0"'],
            // It was no filter at all: every product, in stock or not.
            [static fn(): mixed => Values::catalogQuery(['in_stock' => 1]), 'in_stock is true or false, not "1"'],
            [static fn(): mixed => Values::catalogQuery(['on_sale' => 'yes']), 'on_sale is true or false, not "yes"'],
            [static fn(): mixed => Values::productDraft(['name' => 'Cup', 'featured' => 'no']), 'featured is true or false, not "no"'],
            [static fn(): mixed => Ops::flag([], 'active'), 'active is true or false, not a list'],
        ] as [$work, $message]) {
            try {
                $work();
                self::fail('Taken: ' . $message);
            } catch (ScriptError $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }
        $context = new Context(HostCatalog::of(new EncodingFunctions()->functions()), new Budget(), new Grant('x', []));
        self::assertSame('YT8-', $context->call('base64.encode', ['a?>', true]));
        $this->expectExceptionMessage('for_urls is true or false, not "url"');
        $context->call('base64.encode', ['a?>', 'url']);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function wrongOptions(): iterable
    {
        yield 'headers as a text' => [['headers' => 'Authorization: Bearer x'], 'takes headers as a map'];
        yield 'headers as a list' => [['headers' => ['a', 'b']], 'takes headers as a map'];
        yield 'a form as a text' => [['form' => 'a=1'], 'takes form as a map'];
        yield 'a body that is a map' => [['body' => ['a' => 1]], 'takes body as a text'];
        yield 'two bodies' => [['json' => ['a' => 1], 'body' => 'a=1'], 'sends one body: json and body were given'];
        yield 'a form and JSON' => [['json' => null, 'form' => ['a' => 1]], 'sends one body: json and form were given'];
    }

    #[DataProvider('wrongOptions')]
    public function testAnHttpCallsOptionsAreOfTheirKinds(mixed $options, string $message): void
    {
        self::assertSame([], HostRules::httpOptions('http.post', EmptyMap::value()));
        self::assertSame(['headers' => [], 'form' => []], HostRules::httpOptions('http.post', ['headers' => EmptyMap::value(), 'form' => EmptyMap::value()]));
        self::assertSame([['X-A' => '1'], 'a=1'], HostRules::httpSent(HostRules::httpOptions('http.post', ['headers' => ['X-A' => 1], 'body' => 'a=1'])));
        $this->expectException(ScriptError::class);
        $this->expectExceptionMessage($message);
        HostRules::httpOptions('http.post', $options);
    }

    public function testAMatchWithNoNamedGroupHasAnEmptyMapOfThem(): void
    {
        $context = new Context(HostCatalog::of(new RegexFunctions()->functions()), new Budget(), new Grant('x', []));
        $match = $context->call('regex.find', ['order 12', '/(\d+)/']);
        self::assertIsArray($match);
        self::assertInstanceOf(EmptyMap::class, $match['named']);
        self::assertSame('{"at":6,"text":"12","groups":["12"],"named":{}}', Ops::json($match));
        $named = $context->call('regex.find', ['order 12', '/(?<number>\d+)/']);
        self::assertIsArray($named);
        self::assertSame(['number' => '12'], $named['named']);
    }

    public function testASearchOfCustomersCountsWhatItRead(): void
    {
        $limiter = new class implements RateLimiter {
            public function hit(string $guard, string $caller, ?array $limit = null): ?int
            {
                return null;
            }
        };
        $customers = self::createStub(Customers::class);
        $twenty = array_map(static fn(int $id): CustomerSummary => new CustomerSummary($id, "c{$id}@shop.example", 'Ada', 'L', new \DateTimeImmutable('2026-01-01'), null, null, [], 0), range(1, 20));
        // Page 1 has more after it; a page of 19 with more after it; the 100th page of 100, where the reach ends; the last.
        $customers->method('found')->willReturnCallback(static fn(?string $email, ?string $words, int $limit, int $page): CustomersFound => match (true) {
            $page === 1 => new CustomersFound($twenty, true),
            $page === 2 => new CustomersFound(\array_slice($twenty, 1), true),
            $page === 100 => new CustomersFound($twenty, true),
            default => new CustomersFound(\array_slice($twenty, 0, 3), false),
        });
        $registry = self::createStub(Registry::class);
        $registry->method('customers')->willReturn($customers);
        $functions = new ShopFunctions(static fn(): Registry => $registry, new HourlyQuota(LimitsInMemory::with(ExtensionLimits::register(...), $limiter), self::createStub(WhoAsks::class)), static fn(): never => throw new \LogicException('Not in this test.'), new MockClock(), MarkupInMemory::with(), new FilesUnderTest(), ShopInTests::with());
        $context = new Context(HostCatalog::of($functions->functions()), new Budget(), new Grant('crm', ['customers:read']));

        $found = (array) $context->call('shop.customers.search', [['words' => 'ada']]);
        self::assertCount(20, (array) $found['customers']);
        self::assertSame(2, $found['next'], 'a full page says where the next is (PLAN 880)');
        self::assertSame(5, $context->used()['queries'], 'the search, and one for every five it read');
        self::assertSame(3, ((array) $context->call('shop.customers.search', [['words' => 'ada', 'page' => 2]]))['next'], 'a page one short (an account that is no customer) is not the last');
        self::assertNull(((array) $context->call('shop.customers.search', [['words' => 'ada', 'limit' => 50, 'page' => 3]]))['next'], 'no more: the last page');
        self::assertNull(((array) $context->call('shop.customers.search', [['words' => 'ada', 'limit' => 100, 'page' => 100]]))['next'], 'where the first 10 000 end there is no next, which the search would refuse');

        foreach ([[['page' => 0], 'page is 1 or more'], [['page' => 101, 'limit' => 100], 'reaches the first 10000 found'], [['page' => 'soon'], 'whole number']] as [$query, $says]) {
            try {
                $context->call('shop.customers.search', [$query]);
                self::fail('Refused: ' . json_encode($query));
            } catch (ScriptError $e) {
                self::assertStringContainsString($says, $e->getMessage());
            }
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function handlersGivenPeople(): iterable
    {
        yield 'an order column' => ['order_column "vat" { label: "VAT" fn value(order) { return order.email } }', 'order_column vat is given the order, with its customer\'s email and addresses: ask for it with needs: { orders: read }'];
        yield 'an order action' => ['order_action "ship" { label: "Ship" fn available(order) { return true } fn run(order) { return "ok" } }', 'needs: { orders: read }'];
        yield 'an adjuster' => ['order_adjuster "club" { fn adjust(query) { return [] } }', 'needs: { customers: read }'];
        yield 'an adjuster, for the money' => ['order_adjuster "club" { fn adjust(query) { return [] } }', 'order_adjuster club changes what customers pay: ask for it with needs: { prices: change }'];
        yield 'a price' => ['price_adjuster "club" { fn adjust(query) { return null } }', 'needs: { prices: change }'];
        yield 'a fee' => ['order_fee "club" { fn fee(query) { return null } }', 'needs: { prices: change }'];
        yield 'a gateway' => ['payment_gateway "pay" { fn start(session, settings) { return null } }', 'payment_gateway pay takes customers\' payments: ask for it with needs: { payments: take }'];
        yield 'a checkout field that checks' => ['checkout_field "vat" { label: "VAT", kind: text, section: billing fn check(answer, context) { return null } }', 'needs: { customers: read }'];
        yield 'the account slot' => ['slot "account_after" fn(arguments) { return "" }', 'needs: { customers: read }'];
        yield 'a person erased' => ["on person_erased fn(event) { return true }\npersonal_data fn(person) { return [] }", 'on person_erased is given the email of the person erased: ask for it with needs: { customers: read }'];
        yield 'a person\'s data' => ['personal_data fn(person) { return [] }', 'personal_data is given the email and id of the person who asks for their data: ask for it with needs: { customers: read }'];
    }

    #[DataProvider('handlersGivenPeople')]
    public function testAHandlerGivenAnOrderOrACustomerAsksForThePermission(string $declaration, string $finding): void
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $findings = static fn(string $needs): string => implode("\n", array_map(
            static fn(Finding $found): string => $found->message,
            new Scripts(new Compiler($catalog, new ExtensionDeclarations()), $catalog, new InMemoryScriptStore())->compile("extension \"x\" { name: \"X\"{$needs} }\n{$declaration}\n", 'given_' . md5($needs . $declaration))->findings,
        ));
        self::assertStringContainsString($finding, $findings(''));
        self::assertSame('', $findings(', needs: { orders: read, customers: read, prices: change, payments: take }'));
    }

    /** What is forgotten of a person is also given to them; and one that keeps nothing has nothing to give. */
    #[TestWith(['on person_erased fn(event) { return true }', 'add personal_data fn(person)'])]
    #[TestWith(["on person_erased nothing\npersonal_data fn(person) { return [] }", 'forget it in on person_erased fn(event)'])]
    #[TestWith(["on person_erased nothing\non person_erased fn(event) { return true }\npersonal_data fn(person) { return [] }", 'keep the one that is true'])]
    #[TestWith(['on person_erased nothing', ''])]
    public function testForgettingAPersonAndGivingTheirDataGoTogether(string $declarations, string $finding): void
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $needs = str_contains($declarations, 'event') || str_contains($declarations, 'person)') ? ', needs: { customers: read }' : '';
        $findings = implode("\n", array_map(static fn(Finding $found): string => $found->message, new Scripts(new Compiler($catalog, new ExtensionDeclarations()), $catalog, new InMemoryScriptStore())->compile("extension \"x\" { name: \"X\"{$needs} }\n{$declarations}\n", 'people_' . md5($declarations))->findings));

        $finding === '' ? self::assertSame('', $findings) : self::assertStringContainsString($finding, $findings);
    }

    /** PLAN 1446: an erasure never rests on a typo, which is found before the extension is enabled. */
    #[TestWith(['on person_erased nohting', 'says on person_erased nothing'])]
    #[TestWith(['on person_erased', 'says on person_erased nothing'])]
    #[TestWith(['on person_erased nothing fn(event) { return true }', 'says on person_erased nothing'])]
    #[TestWith(['on person_erased fn() { return true }', 'says on person_erased nothing'])]
    #[TestWith(['on person_erased fn(event) { return "erased" }', 'answers true once'])]
    #[TestWith(['on person_erased fn(event) { if event.person == "" { return 1 } return true }', 'answers true once'])]
    #[TestWith(['on person_erased fn(event) { if event.person == "" { return } return true }', 'answers true once'])]
    #[TestWith(['on person_erased fn(event) { log.info("gone") }', 'never says whether it is done'])]
    #[TestWith(['on person_erased fn(event) { let done = [1]|map(fn(one) { return true }) }', 'never says whether it is done'])]
    #[TestWith(['on person_erased fn(event) { let left = 0 return left == 0 }', ''])]
    #[TestWith(['on person_erased fn(event) { if event.person == "" { return false } return true }', ''])]
    public function testWhatAnExtensionSaysOfAPersonIsCheckedBeforeItIsEnabled(string $declaration, string $finding): void
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $source = "extension \"x\" { name: \"X\", needs: { customers: read } }\n" . str_replace([' let ', ' return left', ' } return '], ["\nlet ", "\nreturn left", " }\nreturn "], $declaration) . "\npersonal_data fn(person) { return [] }\n";
        $findings = implode("\n", array_map(static fn(Finding $found): string => $found->message, new Scripts(new Compiler($catalog, new ExtensionDeclarations()), $catalog, new InMemoryScriptStore())->compile($source, 'said_' . md5($declaration))->findings));

        $finding === '' ? self::assertSame('', $findings) : self::assertStringContainsString($finding, $findings);
    }

    /** One that names nobody is given nobody: a wrong word is said to be wrong, and no permission is asked for it. */
    #[TestWith(['on person_erased never'])]
    #[TestWith(['on person_erased'])]
    #[TestWith(['on person_erased fn() { return true }'])]
    public function testAWrongWordForNothingAsksForNoPermission(string $declaration): void
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $findings = array_map(static fn(Finding $found): string => $found->message, new Scripts(new Compiler($catalog, new ExtensionDeclarations()), $catalog, new InMemoryScriptStore())->compile("extension \"x\" { name: \"X\" }\n{$declaration}\n", 'word_' . md5($declaration))->findings);

        self::assertCount(1, $findings, implode("\n", $findings));
        self::assertStringContainsString('says on person_erased nothing', $findings[0]);
    }

    public function testAHandlerGivenNoOneAsksForNothing(): void
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $source = "extension \"x\" { name: \"X\" }\nproduct_column \"w\" { label: \"W\" fn value(item) { return item.sku } }\ncheckout_field \"gift\" { label: \"Gift\", kind: checkbox, section: order }\nslot \"cart_after\" fn(arguments) { return \"\" }\n";
        self::assertSame([], new Scripts(new Compiler($catalog, new ExtensionDeclarations()), $catalog, new InMemoryScriptStore())->compile($source, 'given_none')->findings);
    }

    public function testAnExtensionSaysTheVersionOfTheLanguageItWasWrittenFor(): void
    {
        $catalog = HostCatalog::of(new Builtins()->functions());
        $findings = static fn(string $language): array => array_map(strval(...), new Scripts(new Compiler($catalog, new ExtensionDeclarations()), $catalog, new InMemoryScriptStore())->compile("extension \"x\" { name: \"X\", language: {$language} }\n", 'versioned')->findings);

        self::assertSame([], $findings((string) Language::VERSION));
        self::assertStringContainsString('this shop reads version ' . Language::VERSION . ': update OrillaCart', implode(' ', $findings((string) (Language::VERSION + 1))));
        foreach (['"1"', '1.5', '0', 'true'] as $odd) {
            self::assertStringContainsString('a whole number: language: ' . Language::VERSION, implode(' ', $findings($odd)), $odd);
        }
    }

    public function testTwoFieldsNeverShareAnExportColumn(): void
    {
        self::assertSame('x_loyalty_points', ScriptedFieldColumn::idOf('loyalty', 'points'));
        self::assertNotSame(ScriptedFieldColumn::idOf('a', 'b_c'), ScriptedFieldColumn::idOf('a_b', 'c'));
        $long = str_repeat('l', 30);
        $first = ScriptedFieldColumn::idOf($long, 'delivery_window_from');
        self::assertNotSame($first, ScriptedFieldColumn::idOf($long, 'delivery_window_to'), 'cut at forty they were one');
        self::assertMatchesRegularExpression('/^[a-z][a-z0-9_]{0,39}$/', $first);
        self::assertMatchesRegularExpression('/^[a-z][a-z0-9_]{0,39}$/', ScriptedFieldColumn::idOf('a_b', 'c'));
    }

    public function testOnlyTheLinesARunKeepsReachTheShopsLog(): void
    {
        $logger = new class extends \Psr\Log\AbstractLogger {
            public int $lines = 0;

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                ++$this->lines;
            }
        };
        $functions = new ExtensionFunctions($logger, static fn(): never => throw new \LogicException('Not in this test.'));
        $context = new Context(HostCatalog::of($functions->functions()), new Budget(), new Grant('crm', []));
        for ($line = 0; $line < 60; ++$line) {
            $context->call('log.error', ['line ' . $line]);
        }

        self::assertCount(21, $context->log());
        self::assertSame('40 more lines were logged and not kept: a run keeps 20 of log.info and 20 of log.warn and log.error.', $context->log()[20]['message']);
        self::assertSame(21, $logger->lines, 'a loop that logs does not fill the shop\'s log: the 20 kept, and once that there were more');
    }

    /** A renewed token logged before it was saved: known only then, and gone from the line all the same. */
    public function testASecretLearnedAfterItWasLoggedIsHiddenInTheLine(): void
    {
        $context = new Context(HostCatalog::of(new ExtensionFunctions(new NullLogger(), static fn(): never => throw new \LogicException('Not in this test.'))->functions()), new Budget(), new Grant('crm', []));
        $context->call('log.info', [str_repeat('x', 495) . 'tok-renewed-1']);
        $context->logged('warn', 'got tok-renewed-1');
        $context->grant->secrets->learn('tok-renewed-1');

        self::assertSame([str_repeat('x', 495) . '•••', 'got •••'], array_column($context->log(), 'message'));
    }

    public function testWhatARunToldAboutDoesNotPushOutWhatWentWrong(): void
    {
        $logger = new class extends \Psr\Log\AbstractLogger {
            /** @var list<string> */
            public array $lines = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->lines[] = \is_string($context['message'] ?? null) ? $context['message'] : (string) $message;
            }
        };
        $functions = new ExtensionFunctions($logger, static fn(): never => throw new \LogicException('Not in this test.'));
        $context = new Context(HostCatalog::of($functions->functions()), new Budget(), new Grant('crm', []));
        for ($line = 0; $line < 25; ++$line) {
            $context->call('log.info', ['synced item ' . $line]);
        }
        $context->call('log.error', ['The payment provider refused the capture of order 12']);

        self::assertSame(['The payment provider refused the capture of order 12'], $logger->lines);
        self::assertContains('error', array_column($context->log(), 'level'), 'twenty lines of log.info before it, and the error is still in the run\'s record');
        self::assertSame('5 more lines were logged and not kept: a run keeps 20 of log.info and 20 of log.warn and log.error.', $context->log()[21]['message']);
    }

    public function testAMapInARoutesAnswerStaysAMap(): void
    {
        $answer = ScriptResponse::json(Ops::plain(['by_row' => Ops::mapOf([0 => 'a', 1 => 'b']), 'none' => EmptyMap::value(), 'list' => ['a', 'b']]));
        self::assertSame('{"by_row":{"0":"a","1":"b"},"none":{},"list":["a","b"]}', json_encode($answer->data));
        // At the top the answer is its items: no `result` around a map.
        self::assertSame([], ScriptResponse::json(Ops::plain(EmptyMap::value()))->data);
        self::assertSame(['0' => 'a'], ScriptResponse::json(Ops::plain(Ops::mapOf([0 => 'a'])))->data);
        self::assertSame(['result' => 5], ScriptResponse::json(5)->data);
        self::assertSame(201, ScriptResponse::json(['a' => 1], 201)->status);
    }
}
