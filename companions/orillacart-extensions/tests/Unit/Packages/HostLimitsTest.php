<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Shared\Http\Security\RateLimiter;
use OrillaCart\Tests\Fixtures\Extension\LimitsInMemory;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\ExtensionLimits;
use OrillaCartExtensions\Packages\Application\Host\HourlyQuota;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptedRouteHandler;
use OrillaCartExtensions\Packages\Application\ScriptedRoutes;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Application\WhoAsks;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Packages\Domain\PackageRepository;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Scripting\Domain\LimitReached;
use OrillaCartExtensions\Scripting\Domain\Refusal;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryFailures;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\MockClock;

/**
 * A limit the host holds is one a script cannot catch (design 79, decision 6; PLAN 1085): a visitor over the
 * extension's limit, or the extension over its hour's mail, stops the run where it is, so a `try` around the call
 * that was refused cannot go on writing or sending. The run ends as unavailable, not as the extension failing.
 */
final class HostLimitsTest extends TestCase
{
    /** @var list<string> what the stand-in shop did */
    private array $did = [];

    public function testAVisitorOverTheLimitCannotCatchItAndGoOnWriting(): void
    {
        $handler = $this->handler(<<<'OCS'
            extension "shopx" { name: "Shop X", needs: { orders: [create] } }
            on person_erased fn() { return "nothing" }
            route GET "/hit" { who: public } fn(request) {
              try {
                shop.orders.create({ email: "a@example.com" })
              } catch e {
                log.info("caught")
              }
              shop.orders.create({ email: "b@example.com" })
              return { went_on: true }
            }

            OCS, ['orders:create']);

        try {
            $handler->handle('GET', ScriptedRoutes::PREFIX . 'shopx/hit', self::request(), 'ip:203.0.113.7');
            self::fail('The visitor over the limit was answered.');
        } catch (Refusal $e) {
            self::assertSame([429, ['retry_after' => 60]], [$e->status, $e->details]);
        }
        self::assertSame([], $this->did, 'nothing was written past the limit');
        self::assertSame([], $this->failures->since(new \DateTimeImmutable('@0')), 'a visitor over the limit is no failure of the extension');
    }

    public function testAnExtensionOverItsHoursMailCannotCatchItAndGoOnWriting(): void
    {
        $handler = $this->handler(<<<'OCS'
            extension "shopx" { name: "Shop X", needs: { orders: [create], email: send } }
            on person_erased fn() { return "nothing" }
            route GET "/mail" { who: manager } fn(request) {
              try {
                shop.email.send("a@example.com", "Hello", "Hello")
              } catch e {
                log.info("caught")
              }
              shop.orders.create({ email: "b@example.com" })
              return { went_on: true }
            }

            OCS, ['orders:create', 'email:send']);

        $answer = $handler->handle('GET', ScriptedRoutes::PREFIX . 'shopx/mail', self::request(), null);

        self::assertSame([503, 'The extension made its emails for this hour; try again in 1 minutes'], [$answer->status, $answer->message]);
        self::assertSame([], $this->did, 'nothing was written after the mail it could not send');
        self::assertSame([], $this->failures->since(new \DateTimeImmutable('@0')));
    }

    public function testASpendingCheckThatRefusedIsAskedAgainAtTheNextCall(): void
    {
        $counts = new class {
            public int $asked = 0;
            public int $wrote = 0;

            /** @return array{int, int} how often the check was asked, and the note written */
            public function seen(): array
            {
                return [$this->asked, $this->wrote];
            }
        };
        $context = new Context(HostCatalog::of([new HostFunction('note.write', static function () use ($counts): bool {
            ++$counts->wrote;

            return true;
        }, 0, 0, '', null, HostFunction::CALL, writes: true)]));
        $context->whenSpending(static function () use ($counts): void {
            if (++$counts->asked === 1) {
                throw new LimitReached('Over the limit', ['retry_after' => 60]);
            }
        });

        try {
            $context->call('note.write', []);
            self::fail('The first write went past the limit.');
        } catch (LimitReached) {
        }
        self::assertSame([1, 0], $counts->seen());
        // Whoever calls on after a refusal (the host, never the script) is checked again, not let through.
        $context->call('note.write', []);
        self::assertSame([2, 1], $counts->seen());
    }

    private Package $package;
    private InMemoryFailures $failures;

    /** @param list<string> $needs */
    private function handler(string $source, array $needs): ScriptedRouteHandler
    {
        $refuseAll = LimitsInMemory::with(ExtensionLimits::register(...), new class implements RateLimiter {
            public function hit(string $guard, string $caller, ?array $limit = null): int
            {
                return 60;
            }
        });
        $quota = new HourlyQuota($refuseAll, self::createStub(WhoAsks::class));
        $catalog = HostCatalog::of([
            ...new Builtins()->functions(),
            new HostFunction('log.info', static fn(Context $c, mixed $message): bool => $c->logged('info', \is_string($message) ? $message : ''), 1, 1, '', writes: false),
            new HostFunction('shop.orders.create', function (Context $c, mixed $order): array {
                $this->did[] = 'order';

                return ['number' => 1];
            }, 1, 1, '', 'orders:create', HostFunction::QUERY, writes: true),
            // As the shop's own: the hour's mail is counted before it is sent (ShopFunctions).
            new HostFunction('shop.email.send', function (Context $c, mixed $to, mixed $subject, mixed $body) use ($quota): bool {
                $quota->take($c, HourlyQuota::EMAILS, 'emails');
                $this->did[] = 'mail';

                return true;
            }, 3, 3, '', 'email:send', HostFunction::EMAIL, writes: true),
        ]);
        $at = new \DateTimeImmutable('2026-12-19');
        $this->package = new Package('shopx', 'Shop X', $at);
        $this->package->write('main.ocs', $source, $at);
        $this->package->enable($needs, $needs, $at);
        $packages = new class ($this->package) implements PackageRepository {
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
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        $service = new PackageService($packages, $scripts, new MockClock('2026-12-19 12:00:00'), new NullLogger(), new ImmediateTransactions(), failures: $this->failures = new InMemoryFailures());

        return new ScriptedRouteHandler(new ScriptedRoutes($service), new ScriptRunner($scripts, $service, new NullLogger(), new ImmediateTransactions(), new \Symfony\Component\Clock\NativeClock()), $refuseAll);
    }

    /** @return array<string, mixed> */
    private static function request(): array
    {
        return ['method' => 'GET', 'path' => 'shopx/hit', 'params' => [], 'query' => [], 'body' => null, 'headers' => [], 'user' => ['id' => 0, 'logged_in' => false, 'manager' => false]];
    }
}
