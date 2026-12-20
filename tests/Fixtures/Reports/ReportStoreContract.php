<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Reports;

use OrillaCart\Reports\Application\ReportStore;
use OrillaCart\Reports\Domain\CollectedTax;
use OrillaCart\Reports\Domain\GivenRefund;
use OrillaCart\Reports\Domain\OrderFacts;
use OrillaCart\Reports\Domain\SoldLine;
use OrillaCart\Reports\Domain\SoldOrder;
use OrillaCart\Reports\Domain\UsedCoupon;
use OrillaCart\Shared\Domain\ContractBroken;
use OrillaCart\Shared\Domain\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the reports' facts does, MySQL's and the tests' alike (PLAN 1160): the facts of the orders a
 * batch covers replace what was kept of them, all of an order's at once (its lines, coupons, refunds and taxes); an
 * order the batch covers without facts (one gone) is forgotten; the orders it does not cover keep theirs; facts of
 * an order the batch does not name are a mistake of the code; and a batch rolled back keeps nothing.
 */
abstract class ReportStoreContract extends TestCase
{
    /** A guest no shopper is: its first paid order is the test's own business. */
    protected const string CUSTOMER = 'econtract1160';

    abstract protected function store(): ReportStore;

    /** Runs the work as the shop does: in a transaction. */
    abstract protected function inTransaction(\Closure $work): mixed;

    /** An order of the test's for the facts to be of: the n-th, a real one where the store keeps rows. */
    abstract protected function orderId(int $which): int;

    /**
     * What the store keeps of the order, as written: null when nothing.
     *
     * @return array{order: list<int|string|null>, lines: list<list<int|string|null>>, coupons: list<list<string>>, refunds: list<list<int|string>>, taxes: list<list<string>>}|null
     */
    abstract protected function kept(int $orderId): ?array;

    public function testTheFactsOfABatchReplaceWhatWasKeptOfItsOrders(): void
    {
        $store = $this->store();
        [$first, $second, $third] = [$this->orderId(0), $this->orderId(1), $this->orderId(2)];
        $store->replace([$first, $second, $third], [self::facts($first, 'paid', 2), self::facts($second, 'paid', 1), self::facts($third, 'paid', 2)]);

        self::assertSame([
            'order' => [$first, '2030-01-07', '2030-01-07 09:30:00', 1, 'paid', 'EUR', self::CUSTOMER, null, 'Ann Example', 'BG', 'stripe', 'Courier', 3, '30.00', '2.00', '5.00', '6.60', '39.60', null, 0, null, ''],
            'lines' => [
                [42, null, 'Lamp', 1, '10.00', '0.00', 0],
                [43, 9, 'Shade – Red', 2, '20.00', '5.00', 0],
            ],
            'coupons' => [['SPRING', '2.00']],
            'refunds' => [[self::refundOf($first), '6.00', '1.00', '5.00']],
            'taxes' => [['VAT', '6.60']],
        ], $this->kept($first), 'kept whole');

        // The first written again with one line, the second gone: the third keeps its own.
        $store->replace([$first, $second], [self::facts($first, 'refunded', 1)]);
        $kept = $this->keptNow($first);
        self::assertSame(['refunded', 1], [$kept['order'][4], \count($kept['lines'])], 'replaced, never added to');
        self::assertNull($this->kept($second), 'an order covered without facts is forgotten');
        self::assertCount(2, $this->keptNow($third)['lines'], 'an order not covered keeps its own');
    }

    public function testABatchRolledBackKeepsNothing(): void
    {
        $store = $this->store();
        $order = $this->orderId(0);
        $store->replace([$order], [self::facts($order, 'paid', 1)]);

        try {
            $this->inTransaction(static function () use ($store, $order): never {
                $store->replace([$order], []);

                throw new \RuntimeException('The batch failed.');
            });
        } catch (\RuntimeException) {
        }

        self::assertNotNull($this->kept($order), 'what was kept before stays');
    }

    public function testFactsOfAnOrderTheBatchDoesNotNameAreRefused(): void
    {
        $store = $this->store();
        [$named, $other] = [$this->orderId(0), $this->orderId(1)];

        try {
            $store->replace([$named], [self::facts($other, 'paid', 1)]);
            self::fail('refused');
        } catch (ContractBroken) {
        }
        self::assertNull($this->kept($other));
    }

    /**
     * What the store keeps of the order now: something.
     *
     * @return array{order: list<int|string|null>, lines: list<list<int|string|null>>, coupons: list<list<string>>, refunds: list<list<int|string>>, taxes: list<list<string>>}
     */
    private function keptNow(int $orderId): array
    {
        return $this->kept($orderId) ?? self::fail('kept');
    }

    /** Facts of a paid order with as many lines, a coupon, a refund and a tax. */
    private static function facts(int $orderId, string $status, int $lines): OrderFacts
    {
        $day = new \DateTimeImmutable('2030-01-07');

        return new OrderFacts(
            new SoldOrder($orderId, $day, new \DateTimeImmutable('2030-01-07 09:30:00', new \DateTimeZone('UTC')), true, $status, 'EUR', self::CUSTOMER, null, 'Ann Example', 'BG', 'stripe', 'Courier', 3, '30.00', '2.00', '5.00', '6.60', '39.60'),
            \array_slice([
                new SoldLine($orderId, $day, true, 'EUR', 42, null, 'Lamp', 1, '10.00'),
                new SoldLine($orderId, $day, true, 'EUR', 43, 9, 'Shade – Red', 2, '20.00', '5.00'),
            ], 0, $lines),
            [new UsedCoupon($orderId, $day, true, 'EUR', 'SPRING', '2.00')],
            [new GivenRefund(self::refundOf($orderId), $orderId, $day, 'EUR', '6.00', '1.00', '5.00')],
            [new CollectedTax($orderId, $day, true, 'EUR', 'BG', null, 'country', 'VAT', 'BG', '20', 'item', '33.00', '6.60', '0.00')],
        );
    }

    /** The id of the order's refund: past those a shop gives. */
    protected static function refundOf(int $orderId): int
    {
        return 2_100_000_000 + $orderId % 10_000_000;
    }

    /** An amount as the store keeps it, written with two decimals. */
    protected static function money(mixed $amount): string
    {
        return Money::of(\is_scalar($amount) ? (string) $amount : '0')->format(2);
    }
}
