<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Order\OrderAddress;
use OrillaCart\Extension\Order\OrderLine;
use OrillaCart\Extension\Order\Orders;
use OrillaCart\Extension\Order\OrderSummary;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCartExtensions\Packages\Application\PackageService;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Application\TakenWithOrders;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Packages\Domain\Package;
use OrillaCartExtensions\Scripting\Application\Compiler;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Dto\HostFunction;
use OrillaCartExtensions\Scripting\Application\Host\Builtins;
use OrillaCartExtensions\Scripting\Application\HostCatalog;
use OrillaCartExtensions\Scripting\Application\Scripts;
use OrillaCartExtensions\Tests\Fixtures\Packages\InMemoryPackageRepository;
use OrillaCartExtensions\Tests\Fixtures\Scripting\InMemoryScriptStore;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Clock\NativeClock;

/** An adjuster's `take`: asked about its own adjustments of an order being placed, and what its answers do. */
final class TakenWithOrdersTest extends TestCase
{
    public function testItIsAskedWithItsOwnAdjustmentsPutTogether(): void
    {
        $taken = $this->taken('let said = [] for change in order.adjustments { said = said|merge([str(change.amount) ~ " " ~ change.reason]) } return str(order.number) ~ ": " ~ (said|join(", "))');

        self::assertSame('41: -2.0000 200 points', $taken->take(41));
    }

    public function testNothingSaidLetsTheOrderBe(): void
    {
        self::assertNull($this->taken('return null')->take(41));
    }

    public function testAnOrderItDidNotAdjustIsNotItsToRefuse(): void
    {
        self::assertNull($this->taken('return "No."', 'others')->take(41));
    }

    public function testARefusalIsItsWords(): void
    {
        self::assertSame('Too few points.', $this->taken('fail refused("Too few points.")')->take(41));
    }

    public function testOneThatBreaksOrAnswersSomethingElseIsNoYes(): void
    {
        $failed = [];
        foreach (['return 1 / 0', 'return false'] as $body) {
            try {
                $this->taken($body)->take(41);
            } catch (HandlerFailed $e) {
                $failed[] = $e->getMessage();
            }
        }
        self::assertSame(['Division by zero', '"take" answers null, or text that says why the order cannot be placed.'], $failed);
    }

    /** The shop's transaction waits for it. */
    public function testItCallsNoOtherServer(): void
    {
        $this->expectException(HandlerFailed::class);
        $this->expectExceptionMessage('http.get cannot be called while an order is being placed');
        $this->taken('http.get("https://points.example") return null')->take(41);
    }

    private function taken(string $body, string $adjustedBy = 'points'): TakenWithOrders
    {
        $catalog = HostCatalog::of([
            ...new Builtins()->functions(),
            new HostFunction('http.get', static fn(Context $c, mixed $url): string => 'called', 1, 1, 'x', null, HostFunction::HTTP, writes: true),
        ]);
        $script = "extension \"points\" { name: \"Points\", needs: { customers: read, prices: change } }\non person_erased fn() { return \"nothing\" }\norder_adjuster \"points\" {\n  fn adjust(query) { return [] }\n  fn take(order) {\n    " . str_replace([' for ', ' return ', ' }'], ["\n for ", "\n return ", "\n }"], $body) . "\n  }\n}\n";
        $clock = new NativeClock();
        $transactions = new ImmediateTransactions();
        $packages = new InMemoryPackageRepository();
        $scripts = new Scripts(new Compiler($catalog), $catalog, new InMemoryScriptStore());
        self::assertSame([], array_map(strval(...), $scripts->compile($script, 'points')->findings));
        $service = new PackageService($packages, $scripts, $clock, new NullLogger(), $transactions);
        $package = new Package('points', 'Points', $clock->now());
        $package->write('main.ocs', $script, $clock->now());
        $package->enable(['customers:read', 'prices:change'], ['customers:read', 'prices:change'], $clock->now());
        $transactions->run(static fn() => $packages->save($package));
        $orders = self::createStub(Orders::class);
        $orders->method('find')->willReturn(self::order($adjustedBy));

        return new TakenWithOrders(static fn(): PackageService => $service, new ScriptRunner($scripts, $service, new NullLogger(), $transactions, $clock), $orders);
    }

    private static function order(string $adjustedBy): OrderSummary
    {
        $line = static fn(string $amount): OrderLine => new OrderLine(1, null, null, 'Mug', 1, '10', '9', '0', adjustments: [
            ['kind' => 'coupon', 'source' => 'points', 'label' => 'A coupon', 'amount' => '-5', 'scope' => 'order', 'reason' => null],
            ['kind' => 'adjuster', 'source' => $adjustedBy, 'label' => 'Points', 'amount' => $amount, 'scope' => 'order', 'reason' => '200 points'],
        ]);

        return new OrderSummary(41, 'on_hold', new \DateTimeImmutable('2026-12-23 UTC'), null, 'ada@example.com', 7, new OrderAddress('Ada', 'Lovelace', '1 Navy Way', 'Sofia', '1000', 'BG', null, '555'), null, [$line('-1.50'), $line('-0.50')], '20', '0', '0', '0', '18', '0', 'EUR', null, null, null, '', []);
    }
}
