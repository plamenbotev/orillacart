<?php

declare(strict_types=1);

namespace OrillaCart\Reports\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use OrillaCart\Reports\Application\ReportStore;
use OrillaCart\Reports\Domain\CollectedTax;
use OrillaCart\Reports\Domain\GivenRefund;
use OrillaCart\Reports\Domain\OrderFacts;
use OrillaCart\Reports\Domain\SoldLine;
use OrillaCart\Reports\Domain\UsedCoupon;
use OrillaCart\Shared\Persistence\Doctrine\InsertedRows;
use OrillaCart\Shared\Persistence\Doctrine\UtcDateTimeType;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * Writes a batch of orders' facts in a few statements: one delete per table for the whole batch, then multi-row
 * inserts, all in one transaction, so a report never sees an order half written. It also keeps which order is each
 * customer's first paid one (PLAN 1034), for the customers they had and have now: the reports read that mark
 * instead of telling every order of a period from the customer's others.
 */
final readonly class DbalReportStore implements ReportStore
{
    private const int CHUNK = 500;
    private const string DAY = 'Y-m-d';

    public function __construct(private ReportTables $tables, private Transactions $transactions) {}

    public function rebuildDays(string $currency = '', string $through = ''): ?array
    {
        return $this->transactions->run(fn(): ?array => new ReportDays($this->tables)->rebuild($currency, $through));
    }

    public function replace(array $orderIds, array $facts): void
    {
        OrderFacts::coveredBy($orderIds, $facts);
        if ($orderIds === []) {
            return;
        }
        $connection = $this->tables->connection();
        // In the shop's transaction (PLAN 1159): the work's own when one is open, else one of its own.
        $this->transactions->run(function () use ($connection, $orderIds, $facts): void {
            // Whose first paid order may change: the customers the orders were of, and those they are of now.
            $days = new ReportDays($this->tables);
            $customers = [];
            foreach ($facts as $fact) {
                $customers[] = $fact->order->customerKey;
                if ($fact->order->counted) {
                    $days->include($fact->order->orderId);
                }
            }
            sort($orderIds);
            foreach (array_chunk($orderIds, self::CHUNK) as $ids) {
                $in = implode(', ', array_fill(0, \count($ids), '?'));
                $paid = [];
                foreach ($connection->fetchAllAssociative("SELECT order_id, customer_key, counted FROM {$this->tables->orders()} WHERE order_id IN ({$in}) FOR UPDATE", $ids) as $row) {
                    $customers[] = \is_scalar($row['customer_key']) ? (string) $row['customer_key'] : '';
                    if ((bool) $row['counted']) {
                        $paid[] = self::orderId($row['order_id']);
                    }
                }
                $days->remove($paid);
                foreach ([$this->tables->orders(), $this->tables->lines(), $this->tables->coupons(), $this->tables->refunds(), $this->tables->taxes()] as $table) {
                    $connection->executeStatement("DELETE FROM {$table} WHERE order_id IN ({$in})", $ids);
                }
            }
            $this->insert($this->tables->orders(), ['order_id', 'day', 'placed_at', 'counted', 'status', 'currency', 'customer_key', 'customer_id', 'customer_name', 'country', 'payment', 'shipping', 'items', 'gross', 'discount', 'shipping_total', 'tax', 'total', 'region', 'reverse_charge', 'exchange_rate', 'source'], array_map(static fn(OrderFacts $facts): array => [
                $facts->order->orderId,
                $facts->order->day->format(self::DAY),
                UtcDateTimeType::text($facts->order->placedAt),
                (int) $facts->order->counted,
                $facts->order->status,
                $facts->order->currency,
                $facts->order->customerKey,
                $facts->order->customerId,
                $facts->order->customerName,
                $facts->order->country,
                $facts->order->payment,
                $facts->order->shipping,
                $facts->order->items,
                $facts->order->gross,
                $facts->order->discount,
                $facts->order->shippingTotal,
                $facts->order->tax,
                $facts->order->total,
                $facts->order->region,
                (int) $facts->order->reverseCharge,
                $facts->order->exchangeRate,
                $facts->order->source,
            ], $facts));
            $this->insert($this->tables->lines(), ['order_id', 'day', 'counted', 'currency', 'product_id', 'variation_id', 'name', 'quantity', 'net', 'refunded', 'given'], array_map(static fn(SoldLine $line): array => [
                $line->orderId, $line->day->format(self::DAY), (int) $line->counted, $line->currency, $line->productId, $line->variationId, $line->name, $line->quantity, $line->net, $line->refunded, (int) $line->given,
            ], array_merge(...array_map(static fn(OrderFacts $facts): array => $facts->lines, $facts))));
            $this->insert($this->tables->coupons(), ['order_id', 'day', 'counted', 'currency', 'code', 'amount'], array_map(static fn(UsedCoupon $coupon): array => [
                $coupon->orderId, $coupon->day->format(self::DAY), (int) $coupon->counted, $coupon->currency, $coupon->code, $coupon->amount,
            ], array_merge(...array_map(static fn(OrderFacts $facts): array => $facts->coupons, $facts))));
            $this->insert($this->tables->refunds(), ['refund_id', 'order_id', 'day', 'currency', 'amount', 'tax', 'items'], array_map(static fn(GivenRefund $refund): array => [
                $refund->refundId, $refund->orderId, $refund->day->format(self::DAY), $refund->currency, $refund->amount, $refund->tax, $refund->items,
            ], array_merge(...array_map(static fn(OrderFacts $facts): array => $facts->refunds, $facts))));
            $this->insert($this->tables->taxes(), ['order_id', 'day', 'counted', 'currency', 'country', 'region', 'level', 'code', 'jurisdiction', 'percent', 'kind', 'taxable', 'amount', 'refunded', 'exempt'], array_map(static fn(CollectedTax $tax): array => [
                $tax->orderId, $tax->day->format(self::DAY), (int) $tax->counted, $tax->currency, $tax->country, $tax->region, $tax->level, $tax->code, $tax->jurisdiction, $tax->percent, $tax->kind, $tax->taxable, $tax->amount, $tax->refunded, (int) $tax->exempt,
            ], array_merge(...array_map(static fn(OrderFacts $facts): array => $facts->taxes, $facts))));
            $this->markFirstPaid($customers, $days);
            $days->finish();
        });
    }

    /**
     * Marks each customer's first paid order, the earliest placed (the lower number first on the same second), and
     * no other of theirs. Their paid orders are read locked, so a batch writing an order of the same customer at
     * the same time waits for this one and then sees its orders. A key is letters and digits ("c42", "e" and a
     * hash, "o" and a number), so the database's order of them groups each customer's orders together.
     *
     * @param list<string> $customers
     */
    private function markFirstPaid(array $customers, ReportDays $days): void
    {
        $customers = array_values(array_unique($customers));
        sort($customers);
        $connection = $this->tables->connection();
        foreach (array_chunk($customers, self::CHUNK) as $keys) {
            $set = $clear = [];
            $previous = null;
            foreach ($connection->fetchAllAssociative(
                "SELECT order_id, customer_key, first_paid FROM {$this->tables->orders()}
                 WHERE customer_key IN (?) AND counted = 1
                 ORDER BY customer_key, counted, placed_at, order_id FOR UPDATE",
                [$keys],
                [ArrayParameterType::STRING],
            ) as $row) {
                $first = $row['customer_key'] !== $previous;
                $previous = $row['customer_key'];
                $marked = (bool) $row['first_paid'];
                if ($first && !$marked) {
                    $set[] = self::orderId($row['order_id']);
                } elseif (!$first && $marked) {
                    $clear[] = self::orderId($row['order_id']);
                }
            }
            $days->remarking([...$set, ...$clear]);
            foreach ([1 => $set, 0 => $clear] as $value => $ids) {
                if ($ids !== []) {
                    $connection->executeStatement("UPDATE {$this->tables->orders()} SET first_paid = {$value} WHERE order_id IN (?)", [$ids], [ArrayParameterType::INTEGER]);
                }
            }
        }
    }

    private static function orderId(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : throw new \UnexpectedValueException('Missing report order id.');
    }

    /**
     * @param list<string>                $columns
     * @param list<list<int|string|null>> $rows
     */
    private function insert(string $table, array $columns, array $rows): void
    {
        InsertedRows::insert($this->tables->connection(), $table, $columns, $rows, self::CHUNK);
    }
}
