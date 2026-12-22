<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Packages;

use OrillaCart\Geography\Application\GeographyService;
use OrillaCart\Packages\Application\Dto\ObjectQuery;
use OrillaCart\Packages\Application\ExtensionCache;
use OrillaCart\Packages\Application\ExtensionLimits;
use OrillaCart\Packages\Application\ExtensionTranslations;
use OrillaCart\Packages\Application\ExtensionWordHolder;
use OrillaCart\Packages\Application\ExtensionWords;
use OrillaCart\Packages\Application\Host\ExtensionFunctions;
use OrillaCart\Packages\Application\Host\HourlyQuota;
use OrillaCart\Packages\Application\Host\JobFunctions;
use OrillaCart\Packages\Application\Host\ObjectFunctions;
use OrillaCart\Packages\Application\Host\PaymentFunctions;
use OrillaCart\Packages\Application\Host\RespondFunctions;
use OrillaCart\Packages\Application\Host\ShippingFunctions;
use OrillaCart\Packages\Application\Host\TextFunctions;
use OrillaCart\Packages\Application\Host\ViewFunctions;
use OrillaCart\Packages\Application\ObjectDefinitions;
use OrillaCart\Packages\Application\PackageService;
use OrillaCart\Packages\Domain\Package;
use OrillaCart\Packages\Domain\PackageRepository;
use OrillaCart\Packages\Infrastructure\WordPress\HttpFunctions;
use OrillaCart\Packages\Infrastructure\WordPress\ShopFunctions;
use OrillaCart\Platform\I18n\ShopMoneyText;
use OrillaCart\Platform\WordPress\Extensions\AddOnLimits;
use OrillaCart\Platform\WordPress\Extensions\AddOnRequests;
use OrillaCart\Records\Application\Dto\ObjectQuery;
use OrillaCart\Records\Application\Dto\StoredRecord;
use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Scripting\Application\Compiler;
use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Dto\Budget;
use OrillaCart\Scripting\Application\Dto\Grant;
use OrillaCart\Scripting\Application\Host\Builtins;
use OrillaCart\Scripting\Application\HostCatalog;
use OrillaCart\Scripting\Application\Scripts;
use OrillaCart\Scripting\Application\Views;
use OrillaCart\Shared\Http\RedirectTargets;
use OrillaCart\Shared\I18n\Language;
use OrillaCart\Tests\Fixtures\Customers\InMemoryAccounts;
use OrillaCart\Tests\Fixtures\Extension\KeptWords;
use OrillaCart\Tests\Fixtures\Extension\LimitsInMemory;
use OrillaCart\Tests\Fixtures\Extension\LoneRegistry;
use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use OrillaCart\Tests\Fixtures\Extension\ShopInMemory;
use OrillaCart\Tests\Fixtures\FakeLanguages;
use OrillaCart\Tests\Fixtures\I18n\FakeContentLanguages;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Jobs\TestJobs;
use OrillaCart\Tests\Fixtures\Payment\FixedExtensions;
use OrillaCart\Tests\Fixtures\Scripting\HostMemory;
use OrillaCart\Tests\Fixtures\Scripting\InMemoryScriptStore;
use OrillaCart\Tests\Fixtures\Scripting\MarkupInMemory;
use OrillaCart\Tests\Fixtures\Scripting\TemplatesInMemory;
use OrillaCart\Tests\Fixtures\Shared\CountingRateLimiter;
use OrillaCart\Translations\Application\WordLists;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * The extension packages' host functions (objects, fields, cache, settings, log, jobs, http, respond, shop, payment,
 * shipping and the words), each given the largest input the budget allows and shaped to make the most of it, in a
 * PHP of 128 MB: it answers, or stops the run, and never takes PHP past its memory (PLAN 1161). What a function
 * sends to the shop or past it (the catalogue, a provider) stops at a stand-in once it was made; the HTTP calls,
 * jobs, emails and orders stop at the extension's hour, which comes after what they send was made.
 */
final class PackageHostMemoryTest extends TestCase
{
    private const string SCRIPT = <<<'OCS'
        extension "big" { name: "Big", needs: { orders: [read, write, create], customers: [read, create], products: [read, write, publish], email: send, http: ["api.big.example"] } }
        settings { token: text { label: "Token" } }
        object "ticket" { fields: { title: text, state: text, tags: list, data: map, count: number }, index: [state] }
        fields on product { extra: map }
        job "sync" fn(payload) { }
        order_filter "flagged" {
          label: "Flagged"
          fn find(text) { return [] }
        }
        product_filter "picked" {
          label: "Picked"
          fn find(text) { return [] }
        }

        OCS;

    /**
     * The cases whose input could make many times its size, and that no cap refuses first: these must stop the
     * run, not answer. A kept value, a payload or a field over its cap is refused before it is written.
     */
    private const array STOPPED = [
        'respond.json of control characters', 'http.get of a query of control characters',
        'http.post of control characters as JSON', 'http.put of a form of control characters',
        // Within the language's 16 MB of JSON, and past the room the run has left.
        'http.post of a long text as JSON',
    ];

    public function testEveryPackageHostFunctionStopsWithinItsBudgetInA128MegabytePhp(): void
    {
        HostMemory::check([self::class, 'child'], self::STOPPED);
    }

    public function testEveryPackageHostFunctionHasACase(): void
    {
        self::assertSame([], HostMemory::uncovered(self::catalog(), self::cases()), 'give each host function a case of its largest input');
    }

    /** A value logged is written only as far as its line shows it: one too long is named, not written (PLAN 1161). */
    public function testALoggedValueTooLongToShowIsNamedNotWritten(): void
    {
        $context = new Context(self::catalog(), new Budget(), new Grant('big'));
        $context->call('log.info', ['synced', array_fill(0, 100000, 1)]);
        $context->call('log.info', ['synced', [1, 2]]);

        self::assertSame(['synced (a list too long to show)', 'synced [1,2]'], array_column($context->log(), 'message'));
    }

    /** Runs in the child PHP. */
    public static function child(): void
    {
        HostMemory::run(self::catalog(), self::cases(), new Grant('big', ['orders:read', 'orders:write', 'orders:create', 'customers:read', 'customers:create', 'products:read', 'products:write', 'products:publish', 'email:send', 'http'], ['api.big.example']));
    }

    /** The extension's templates: one that prints a list, one that prints it many times over. */
    private static function views(): Views
    {
        return new Views(new TemplatesInMemory('big', [
            'list.html' => '<ul>{{#items}}<li>{{ . }}</li>{{/items}}</ul>',
            'many.html' => str_repeat('{{> list.html }}', 64),
        ]), MarkupInMemory::with(), ShopInMemory::with());
    }

    /** The packages' host functions, with stand-ins of the shop that say where a case reached them. */
    private static function catalog(): HostCatalog
    {
        $clock = new MockClock('2026-12-19 10:00:00', 'Europe/Sofia');
        $repository = self::repository();
        $packages = self::packages($repository, $clock);
        $limiter = new CountingRateLimiter();
        $limiter->limits = array_fill_keys(array_map(static fn(string $name): string => AddOnLimits::PREFIX . $name, [HourlyQuota::HTTP, HourlyQuota::JOBS, HourlyQuota::EMAILS, HourlyQuota::ORDERS]), 0);
        $quota = new HourlyQuota(LimitsInMemory::with(ExtensionLimits::register(...), $limiter));
        $shop = static fn(): never => throw new \LogicException(HostMemory::REACHED . 'the catalogue');
        $namespaces = [
            new ObjectFunctions(self::store(), new ObjectDefinitions($packages), new InMemoryAccounts(), new ImmediateTransactions(), $clock),
            new ExtensionFunctions(self::cache(), new NullLogger(), static fn(): PackageService => $packages),
            new JobFunctions(new TestJobs()->jobs, $packages, $quota, $clock),
            new PaymentFunctions(),
            new ShippingFunctions(),
            new RespondFunctions(new class implements RedirectTargets {
                public function sameSite(string $url): ?string
                {
                    return str_starts_with($url, '/') ? $url : null;
                }
            }, self::views()),
            new ViewFunctions(self::views(), MarkupInMemory::with()),
            new TextFunctions(self::words($repository)),
            new HttpFunctions($quota, new AddOnRequests()),
            new ShopFunctions($shop, $quota, static fn(): PackageService => $packages, $clock),
        ];

        return new HostCatalog($namespaces);
    }

    /**
     * @return array<string, array{string, \Closure(int): list<mixed>}> each case's function as a script calls it,
     *                                                                   and its arguments made to about so many bytes
     */
    private static function cases(): array
    {
        $a = static fn(int $size): string => str_repeat('a', $size);
        $controls = static fn(int $size): string => str_repeat("\x01", $size);
        $ints = static fn(int $size): array => array_fill(0, intdiv($size, 16), 1);
        $values = static fn(int $size): array => array_fill(0, intdiv($size, 64), "\x01");

        return [
            'objects.create of a list of control characters' => ['objects.ticket.create', static fn(int $size): array => [['tags' => [$controls($size)]]]],
            'objects.create of a long title' => ['objects.ticket.create', static fn(int $size): array => [['title' => $a($size)]]],
            'objects.find of a long id' => ['objects.ticket.find', static fn(int $size): array => [str_repeat('9', $size)]],
            'objects.update of a map of control characters' => ['objects.ticket.update', static fn(int $size): array => [1, ['data' => ['x' => $controls($size)]]]],
            'objects.delete of a long id' => ['objects.ticket.delete', static fn(int $size): array => [str_repeat('9', $size)]],
            'objects.query of many values' => ['objects.ticket.query', static fn(int $size): array => [['where' => ['state in' => $values($size)]]]],
            'objects.page of a long cursor' => ['objects.ticket.page', static fn(int $size): array => [['after' => $a($size)]]],
            'objects.count of a long value' => ['objects.ticket.count', static fn(int $size): array => [['where' => ['state' => $a($size)]]]],
            'objects.delete_where of a long value' => ['objects.ticket.delete_where', static fn(int $size): array => [['state' => $a($size)]]],
            'objects.update_where of a map of control characters' => ['objects.ticket.update_where', static fn(int $size): array => [['state' => 'open'], ['data' => ['x' => $controls($size)]]]],
            'objects.upsert of a list of control characters' => ['objects.ticket.upsert', static fn(int $size): array => ['state', ['state' => 'open', 'tags' => [$controls(intdiv($size, 2))]]]],
            'objects.increment of a long field' => ['objects.ticket.increment', static fn(int $size): array => [1, $a($size)]],
            'fields.get of a long field' => ['fields.get', static fn(int $size): array => ['product', 1, $a($size)]],
            'fields.of of a long kind' => ['fields.of', static fn(int $size): array => [$a($size), 1]],
            'fields.set of a map of control characters' => ['fields.set', static fn(int $size): array => ['product', 1, 'extra', ['x' => $controls($size)]]],
            'cache.get of a long key' => ['cache.get', static fn(int $size): array => [$a($size)]],
            'cache.set of control characters' => ['cache.set', static fn(int $size): array => ['k', $controls($size), 60]],
            'cache.set of a long list' => ['cache.set', static fn(int $size): array => ['k', $ints($size), 60]],
            'cache.forget of a long key' => ['cache.forget', static fn(int $size): array => [$a($size)]],
            'cache.remember of control characters' => ['cache.remember', static fn(int $size): array => ['k', 60, static fn(): string => $controls($size)]],
            'settings.set of a long value' => ['settings.set', static fn(int $size): array => ['token', $a($size)]],
            'log.info of control characters' => ['log.info', static fn(int $size): array => ['x', $controls($size)]],
            'log.warn of a long list' => ['log.warn', static fn(int $size): array => ['x', $ints($size)]],
            'log.error of a long message' => ['log.error', static fn(int $size): array => [$a($size), $values($size)]],
            'jobs.push of control characters' => ['jobs.push', static fn(int $size): array => ['sync', $controls($size)]],
            'jobs.push of a long key' => ['jobs.push', static fn(int $size): array => ['sync', null, ['key' => $a($size)]]],
            'jobs.cancel of a long id' => ['jobs.cancel', static fn(int $size): array => ['sync:' . $a($size)]],
            'payment.redirect of a long address' => ['payment.redirect', static fn(int $size): array => ['https://api.big.example/' . $a($size), $a(1000)]],
            'payment.completed of long texts' => ['payment.completed', static fn(int $size): array => [$a(intdiv($size, 2)), $a(intdiv($size, 2)), str_repeat('9', 1000)]],
            'payment.held of long texts' => ['payment.held', static fn(int $size): array => [$a(intdiv($size, 2)), $a(intdiv($size, 2))]],
            'payment.failed of long texts' => ['payment.failed', static fn(int $size): array => [$a(intdiv($size, 2)), $a(intdiv($size, 2))]],
            'payment.cancelled of a long reference' => ['payment.cancelled', static fn(int $size): array => [$a($size)]],
            'payment.pending of a long reference' => ['payment.pending', static fn(int $size): array => [$a($size)]],
            'payment.disputed of long texts' => ['payment.disputed', static fn(int $size): array => [$a(intdiv($size, 3)), $a(intdiv($size, 3)), $a(intdiv($size, 3))]],
            'payment.refunded of long texts' => ['payment.refunded', static fn(int $size): array => [$a(intdiv($size, 4)), $a(intdiv($size, 4)), '1.00', 'EUR', $a(intdiv($size, 4)), $a(intdiv($size, 4))]],
            'payment.refund_done of a long reference' => ['payment.refund_done', static fn(int $size): array => [$a($size)]],
            'payment.refund_pending of a long reference' => ['payment.refund_pending', static fn(int $size): array => [$a($size)]],
            'shipping.rate of long texts' => ['shipping.rate', static fn(int $size): array => [$a(intdiv($size, 2)), $a(intdiv($size, 2)), '1.00']],
            'shipping.pickup_point of long texts' => ['shipping.pickup_point', static fn(int $size): array => [$a(intdiv($size, 4)), $a(intdiv($size, 4)), $a(intdiv($size, 4)), $a(intdiv($size, 4))]],
            'shipping.booked of many parcels' => ['shipping.booked', static fn(int $size): array => ['1', null, array_fill(0, intdiv($size, 64), 'p')]],
            'shipping.label of a long file' => ['shipping.label', static fn(int $size): array => [$a($size)]],
            'shipping.tracking of a long description' => ['shipping.tracking', static fn(int $size): array => ['booked', $a($size)]],
            'respond.json of control characters' => ['respond.json', static fn(int $size): array => [[$controls($size)]]],
            'respond.html of a long list' => ['respond.html', static fn(int $size): array => ['list.html', ['items' => $values($size)]]],
            'view of a long list' => ['view', static fn(int $size): array => ['list.html', ['items' => $values($size)]]],
            'view of a long list printed many times' => ['view', static fn(int $size): array => ['many.html', ['items' => $values(intdiv($size, 8))]]],
            'html.clean of long HTML' => ['html.clean', static fn(int $size): array => [str_repeat('<b>x</b>', intdiv($size, 8))]],
            'price.text of the largest money' => ['price.text', static fn(int $size): array => [\OrillaCart\Shared\Domain\Money::of('-99999999999.9999')]],
            'respond.redirect of a long address' => ['respond.redirect', static fn(int $size): array => ['/' . $a($size)]],
            'respond.error of a long message' => ['respond.error', static fn(int $size): array => [400, $a($size)]],
            '__ of a long text' => ['__', static fn(int $size): array => [$a($size)]],
            '_x of a long text' => ['_x', static fn(int $size): array => [$a(intdiv($size, 2)), $a(intdiv($size, 2))]],
            '_n of long texts' => ['_n', static fn(int $size): array => [$a(intdiv($size, 2)), $a(intdiv($size, 2)), 2]],
            '_nx of long texts' => ['_nx', static fn(int $size): array => [$a(intdiv($size, 3)), $a(intdiv($size, 3)), 2, $a(intdiv($size, 3))]],
            'http.get of a query of control characters' => ['http.get', static fn(int $size): array => ['https://api.big.example/', ['query' => ['q' => $controls($size)]]]],
            'http.post of control characters as JSON' => ['http.post', static fn(int $size): array => ['https://api.big.example/', ['json' => $controls($size)]]],
            'http.post of a long text as JSON' => ['http.post', static fn(int $size): array => ['https://api.big.example/', ['json' => $a($size)]]],
            'http.put of a form of control characters' => ['http.put', static fn(int $size): array => ['https://api.big.example/', ['form' => ['q' => $controls($size)]]]],
            'http.patch of a long body' => ['http.patch', static fn(int $size): array => ['https://api.big.example/', ['body' => $a($size)]]],
            'http.delete of long headers' => ['http.delete', static fn(int $size): array => ['https://api.big.example/', ['headers' => ['X-A' => $a($size)]]]],
            'shop.orders.search of a long text' => ['shop.orders.search', static fn(int $size): array => [['text' => $a($size)]]],
            'shop.orders.find of a long number' => ['shop.orders.find', static fn(int $size): array => [str_repeat('9', $size)]],
            'shop.orders.mark of a long filter' => ['shop.orders.mark', static fn(int $size): array => [1, $a($size)]],
            'shop.orders.unmark of a long filter' => ['shop.orders.unmark', static fn(int $size): array => [1, $a($size)]],
            'shop.orders.is_marked of a long filter' => ['shop.orders.is_marked', static fn(int $size): array => [1, $a($size)]],
            'shop.products.mark of a long filter' => ['shop.products.mark', static fn(int $size): array => [1, $a($size)]],
            'shop.products.unmark of a long filter' => ['shop.products.unmark', static fn(int $size): array => [1, $a($size)]],
            'shop.products.is_marked of a long filter' => ['shop.products.is_marked', static fn(int $size): array => [1, $a($size)]],
            'shop.products.find of a long id' => ['shop.products.find', static fn(int $size): array => [str_repeat('9', $size)]],
            'shop.customers.find of a long id' => ['shop.customers.find', static fn(int $size): array => [str_repeat('9', $size)]],
            'shop.customers.create of a long name' => ['shop.customers.create', static fn(int $size): array => [['email' => 'a@shop.example', 'first_name' => $a($size)]]],
            'shop.customers.search of long words' => ['shop.customers.search', static fn(int $size): array => [['words' => $a($size)]]],
            'shop.email.send of a long body' => ['shop.email.send', static fn(int $size): array => ['a@shop.example', 'Hello', $a($size)]],
            'shop.orders.create of many items' => ['shop.orders.create', static fn(int $size): array => [['email' => 'a@shop.example', 'items' => array_fill(0, intdiv($size, 1024), ['product_id' => 1, 'quantity' => 1])]]],
            'shop.orders.quote of a long note' => ['shop.orders.quote', static fn(int $size): array => [['email' => 'a@shop.example', 'note' => $a($size)]]],
            'shop.products.create of a long description' => ['shop.products.create', static fn(int $size): array => [['name' => 'Cup', 'description' => $a($size)]]],
            'shop.products.change of many tags' => ['shop.products.change', static fn(int $size): array => [1, ['tags' => $values($size)]]],
            'shop.products.add_variation of a long sku' => ['shop.products.add_variation', static fn(int $size): array => [1, ['sku' => $a($size)]]],
            'shop.products.change_variation of a long sku' => ['shop.products.change_variation', static fn(int $size): array => [1, 2, ['sku' => $a($size)]]],
            'shop.products.publish of a long id' => ['shop.products.publish', static fn(int $size): array => [str_repeat('9', $size)]],
            'shop.products.unpublish of a long id' => ['shop.products.unpublish', static fn(int $size): array => [str_repeat('9', $size)]],
            'shop.products.trash of a long id' => ['shop.products.trash', static fn(int $size): array => [str_repeat('9', $size)]],
            'shop.attributes.save_set of many options' => ['shop.attributes.save_set', static fn(int $size): array => [['name' => 'Size', 'attributes' => [['name' => 'Size', 'options' => $values($size)]]]]],
            'shop.categories.ensure of a long path' => ['shop.categories.ensure', static fn(int $size): array => [str_repeat('a > ', intdiv($size, 4))]],
            'shop.products.search of long words' => ['shop.products.search', static fn(int $size): array => [['words' => $a($size)]]],
            'shop.catalog.list of many filters' => ['shop.catalog.list', static fn(int $size): array => [['filters' => ['colour' => $values($size)]]]],
            'shop.categories.list of a long limit' => ['shop.categories.list', static fn(int $size): array => [['limit' => str_repeat('9', $size)]]],
            'shop.attributes.sets of a long key' => ['shop.attributes.sets', static fn(int $size): array => [[$a($size) => 1]]],
        ];
    }

    /** The extension's package, enabled, as the shop keeps it. */
    private static function repository(): PackageRepository
    {
        $at = new \DateTimeImmutable('2026-12-19');
        $package = new Package('big', 'Big', $at);
        new \ReflectionProperty(Package::class, 'id')->setValue($package, 7);
        $package->write('main.ocs', self::SCRIPT, $at);
        $package->enable([], [], $at);

        return new class ($package) implements PackageRepository {
            public function __construct(private readonly Package $package) {}

            public function all(): array
            {
                return [$this->package];
            }

            public function find(string $slug): ?Package
            {
                return $slug === $this->package->slug() ? $this->package : null;
            }

            public function save(Package $package): void {}

            public function remove(Package $package): void {}
        };
    }

    private static function packages(PackageRepository $repository, MockClock $clock): PackageService
    {
        $catalog = HostCatalog::of(new Builtins()->functions());

        return new PackageService($repository, new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore()), $clock, new NullLogger(), new ImmediateTransactions(), settingRules: PlainSettingRules::make());
    }

    /** The extension's records: what is written comes back as it was given, nothing is found. */
    private static function store(): ObjectStore
    {
        return new class implements ObjectStore {
            public function create(RecordOwner $owner, string $type, array $data, array $indexed): StoredRecord
            {
                return self::stored(1, $data);
            }

            public function find(RecordOwner $owner, string $type, int $id): ?StoredRecord
            {
                return null;
            }

            public function update(RecordOwner $owner, string $type, int $id, array $data, array $indexed, ?int $version = null): StoredRecord
            {
                return self::stored($id, $data);
            }

            /** @param array<string, mixed> $data */
            private static function stored(int $id, array $data): StoredRecord
            {
                $at = new \DateTimeImmutable('2026-12-22 10:00:00');

                return new StoredRecord($id, 'thing', 1, $at, $at, $data);
            }

            public function delete(RecordOwner $owner, string $type, int $id): bool
            {
                return false;
            }

            public function query(RecordOwner $owner, string $type, ObjectQuery $query): array
            {
                return [self::stored(1, [])];
            }

            public function count(RecordOwner $owner, string $type, ObjectQuery $query): int
            {
                return 0;
            }

            public function page(RecordOwner $owner, string $type, ObjectQuery $query): array
            {
                return ['records' => [], 'next' => null, 'has_more' => false];
            }

            public function increment(RecordOwner $owner, string $type, int $id, string $field, int|float $by, array $indexed): ?StoredRecord
            {
                return null;
            }

            public function reindex(RecordOwner $owner, string $type, array $indexed, int $most = 5000): int
            {
                return 0;
            }

            public function fieldValue(RecordOwner $owner, string $kind, int $recordId, string $field): mixed
            {
                return null;
            }

            public function fieldsOf(RecordOwner $owner, string $kind, int $recordId): array
            {
                return [];
            }

            public function fieldsOfMany(RecordOwner $owner, string $kind, array $recordIds): array
            {
                return [];
            }

            public function setField(RecordOwner $owner, string $kind, int $recordId, string $field, mixed $value): void {}

            public function exists(string $kind, int $id): bool
            {
                return true;
            }

            public function isolated(\Closure $work): mixed
            {
                return $work();
            }

            public function intact(): bool
            {
                return true;
            }

            public function forgetOwner(RecordOwner $owner): void {}

            public function holdingEmail(RecordOwner $owner, string $email): array
            {
                return [];
            }

            public function owners(): array
            {
                return [];
            }

            public function forgetHoldingEmail(string $email): void {}

            public function forgetCustomer(int $customerId): void {}

            public function forgetOrder(int $orderId): void {}

            public function forgetProduct(int $productId): void {}

            public function ofOrders(RecordOwner $owner, array $orderIds): array
            {
                return [];
            }

            public function ofCustomer(RecordOwner $owner, int $customerId): array
            {
                return [];
            }

            public function all(RecordOwner $owner): array
            {
                return [];
            }
        };
    }

    /** The extension's cache, keeping nothing. */
    private static function cache(): ExtensionCache
    {
        return new class implements ExtensionCache {
            public function get(string $extension, string $key): mixed
            {
                return null;
            }

            public function put(string $extension, string $key, mixed $value, int $seconds): void {}

            public function forget(string $extension, string $key): void {}

            public function forgetMentioning(string $extension, string $email): void {}

            public function forgetExtension(string $extension): void {}
        };
    }

    /** The extension's words, none translated. */
    private static function words(PackageRepository $repository): ExtensionTranslations
    {
        $locale = new FakeLanguages('en_US');
        $shop = KeptWords::asWritten();
        $holder = new ExtensionWordHolder($repository, new ExtensionWords(new Scripts(new Compiler(HostCatalog::of([])), HostCatalog::of([]), new InMemoryScriptStore())), new FixedExtensions());
        LoneRegistry::with(new NullLogger(), [$holder], words: static fn(): WordLists => new KeptWords(new FakeContentLanguages([new Language('en', 'en_US', 'English')]), $locale)->lists)->heldWords();

        return new ExtensionTranslations($holder, $shop, $locale);
    }
}
