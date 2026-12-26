<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Data\Transactions;
use OrillaCart\Extension\Shop;
use OrillaCartExtensions\Packages\Application\DrawnViews;
use OrillaCartExtensions\Packages\Application\FilesUnderTest;
use OrillaCartExtensions\Packages\Application\MadeUpRuns;
use OrillaCartExtensions\Packages\Application\ObjectDefinitions;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\PackageTests;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Application\ScriptTests;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\Refusal;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;

/**
 * An extension's own tests hold the shop's functions to what a manager granted, answer from the stand-ins for
 * what the files only declare, read no stored setting, and take no files from a caller that may only read.
 */
final class PackageTestsTest extends TestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "peek" { name: "Peek", needs: { http: ["api.peek.test"], orders: [read], customers: [read], email: [send] } }

        test "reads an order" fn() {
          assert shop.orders.find(5) == "order 5"
        }

        test "reads a customer" fn() {
          assert shop.customers.find(5) == "customer 5"
        }

        test "posts to its provider" {
          http: { "POST https://api.peek.test/x": { status: 200 } }
        } fn() {
          assert http.post("https://api.peek.test/x", { json: {} }).status == 200
        }

        test "mails" fn() {
          assert shop.email.send("a@example.test", "Hi", "Hello")
        }

        test "sees no stored secret" fn() {
          assert settings.get("api_secret") == null, "the secret is " ~ settings.get("api_secret")
        }

        test "sees its own settings" { settings: { api_secret: "fake" } } fn() {
          assert settings.get("api_secret") == "fake"
        }
        OCS;

    private Package $package;
    private bool $readOnly = false;
    /** How many tests run before the shop's database refuses a write; null: never. */
    private ?int $breaksAfter = null;
    /** @var list<string> */
    private array $sent = [];

    protected function setUp(): void
    {
        $at = new \DateTimeImmutable('2026-11-10');
        $this->package = new Package('peek', 'Peek', $at);
        $this->package->write('main.ocs', self::SCRIPT . "\n", $at);
        $this->package->changeSettings(['api_secret' => 'stored-secret'], ['api_secret'], $at);
    }

    /** What a test may do does not go by what a manager granted: a draft's and an enabled one's answer the same (design 93). */
    public function testATestReachesTheStandInsAloneWhateverWasGranted(): void
    {
        $draft = $this->results();
        $this->package->enable(['orders:read', 'customers:read'], ['orders:read', 'customers:read'], new \DateTimeImmutable('2026-11-10'));

        foreach (['a draft' => $draft, 'enabled and granted' => $this->results()] as $when => $results) {
            self::assertTrue($results['reads an order']['ok'], $when . ': ' . $results['reads an order']['message']);
            self::assertFalse($results['reads a customer']['ok'], $when . ': it says nothing of tests');
            self::assertStringContainsString('shop.customers.find reads the shop, which a test does not', (string) $results['reads a customer']['message']);
            self::assertTrue($results['posts to its provider']['ok'], (string) $results['posts to its provider']['message']);
            self::assertTrue($results['mails']['ok'], (string) $results['mails']['message']);
            self::assertSame([], $this->sent, 'the mail was held');
        }
    }

    public function testATestReadsNoStoredSettingOnlyItsOwn(): void
    {
        $this->package->enable(['http', 'orders:read', 'customers:read', 'email:send'], ['http', 'orders:read', 'customers:read', 'email:send'], new \DateTimeImmutable('2026-11-10'));

        $results = $this->results();

        self::assertTrue($results['sees no stored secret']['ok'], (string) $results['sees no stored secret']['message']);
        self::assertTrue($results['sees its own settings']['ok'], (string) $results['sees its own settings']['message']);
    }

    public function testAfterATestTheDatabaseRefusedTheOthersAreNotRunAndSayWhy(): void
    {
        $this->breaksAfter = 2;

        $results = array_values($this->results());

        self::assertCount(6, $results);
        self::assertStringNotContainsString('Not run', (string) $results[1]['message'], 'the test that broke it says its own failure');
        foreach (\array_slice($results, 2) as $result) {
            self::assertFalse($result['ok']);
            self::assertSame('Not run: the shop\'s database refused a write in "reads a customer", and nothing more can be written until the tests run again.', $result['message']);
        }
    }

    public function testACallerThatMayOnlyReadCannotSendFiles(): void
    {
        $this->readOnly = true;

        try {
            $this->tests()->run('peek', ['main.ocs' => self::SCRIPT]);
            self::fail('files from a read-only caller ran');
        } catch (Refusal $e) {
            self::assertSame(403, $e->status);
        }
        self::assertCount(6, $this->tests()->run('peek'), 'the saved files are tested');
    }

    /** @return array<string, array{ok: bool, message: ?string}> */
    private function results(): array
    {
        $byName = [];
        foreach ($this->tests()->run('peek') as $result) {
            $byName[$result['name']] = $result;
        }

        return $byName;
    }

    private function tests(): PackageTests
    {
        $sent = &$this->sent;
        $catalog = HostCatalog::of([
            ...new Builtins()->functions(),
            new HostFunction('shop.orders.find', static fn(Context $c, mixed $id): string => throw new \LogicException('The shop\'s order was read.'), 1, 1, '', 'orders:read', HostFunction::QUERY, static fn(Context $c, mixed $id): string => 'order ' . Ops::text($id), writes: false),
            new HostFunction('shop.customers.find', static fn(Context $c, mixed $id): string => 'customer ' . Ops::text($id), 1, 1, '', 'customers:read', HostFunction::QUERY, writes: false),
            new HostFunction('shop.email.send', static function (Context $c, mixed $to) use (&$sent): bool {
                $sent[] = Ops::text($to);

                return true;
            }, 3, 3, '', 'email:send', HostFunction::EMAIL, static fn(Context $c): bool => true),
            new HostFunction('http.post', static fn(Context $c): array => ['status' => 500, 'headers' => [], 'body' => 'real', 'json' => null], 1, 2, '', 'http', HostFunction::HTTP),
        ]);
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        $package = $this->package;
        $repository = new class ($package) implements PackageRepository {
            public function __construct(private readonly Package $package) {}

            public function all(): array
            {
                return [$this->package];
            }

            public function find(string $slug): ?Package
            {
                return $slug === $this->package->slug() ? $this->package : null;
            }

            public function locked(string $slug): ?Package
            {
                return $this->find($slug);
            }

            public function save(Package $package): void {}

            public function remove(Package $package): void {}
        };
        $transactions = new class ($this->breaksAfter) implements Transactions {
            private int $begun = 0;

            public function __construct(private readonly ?int $breaksAfter) {}

            public function run(\Closure $work): mixed
            {
                // Each test is run in one and followed by one more, which finds whether the database still writes.
                if ($this->breaksAfter !== null && ++$this->begun >= 2 * $this->breaksAfter) {
                    throw new \RuntimeException('The database refuses.');
                }

                return $work();
            }

            public function afterwards(\Closure $work): void
            {
                $work();
            }

            public function onceSaved(\Closure $work): void
            {
                $work();
            }
        };
        $definitions = new ObjectDefinitions(new \ReflectionClass(PackageService::class)->newInstanceWithoutConstructor());
        $shop = self::createStub(Shop::class);
        $shop->method('isReadOnly')->willReturn($this->readOnly);

        return new PackageTests(
            new MadeUpRuns($repository, $scripts, $definitions, $transactions, new FilesUnderTest(), new \ReflectionClass(DrawnViews::class)->newInstanceWithoutConstructor(), $shop),
            new ScriptTests($scripts, new \Symfony\Component\Clock\NativeClock()),
            $transactions,
            new \Symfony\Component\Clock\NativeClock(),
            $shop,
        );
    }
}
