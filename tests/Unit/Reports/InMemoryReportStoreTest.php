<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Reports;

use OrillaCart\Reports\Application\ReportStore;
use OrillaCart\Reports\Domain\CollectedTax;
use OrillaCart\Reports\Domain\GivenRefund;
use OrillaCart\Reports\Domain\SoldLine;
use OrillaCart\Reports\Domain\UsedCoupon;
use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\Reports\InMemoryReportStore;
use OrillaCart\Tests\Fixtures\Reports\ReportStoreContract;

/** The tests' reports' facts, to the same contract as MySQL's (DbalReportStoreTest). */
final class InMemoryReportStoreTest extends ReportStoreContract
{
    private ImmediateTransactions $transactions;
    private InMemoryReportStore $store;

    protected function setUp(): void
    {
        $this->transactions = new ImmediateTransactions();
        $this->store = new InMemoryReportStore();
        $this->store->transactions = $this->transactions;
    }

    protected function store(): ReportStore
    {
        return $this->store;
    }

    protected function inTransaction(\Closure $work): mixed
    {
        return $this->transactions->run($work);
    }

    protected function orderId(int $which): int
    {
        return 1000 + $which;
    }

    protected function kept(int $orderId): ?array
    {
        $facts = $this->store->facts[$orderId] ?? null;
        if ($facts === null) {
            return null;
        }
        $order = $facts->order;

        return [
            'order' => [$order->orderId, $order->day->format('Y-m-d'), $order->placedAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'), (int) $order->counted, $order->status, $order->currency, $order->customerKey, $order->customerId, $order->customerName, $order->country, $order->payment, $order->shipping, $order->items, self::money($order->gross), self::money($order->discount), self::money($order->shippingTotal), self::money($order->tax), self::money($order->total), $order->region, (int) $order->reverseCharge, $order->exchangeRate, $order->source],
            'lines' => array_map(static fn(SoldLine $line): array => [$line->productId, $line->variationId, $line->name, $line->quantity, self::money($line->net), self::money($line->refunded), (int) $line->given], $facts->lines),
            'coupons' => array_map(static fn(UsedCoupon $coupon): array => [$coupon->code, self::money($coupon->amount)], $facts->coupons),
            'refunds' => array_map(static fn(GivenRefund $refund): array => [$refund->refundId, self::money($refund->amount), self::money($refund->tax), self::money($refund->items)], $facts->refunds),
            'taxes' => array_map(static fn(CollectedTax $tax): array => [$tax->code, self::money($tax->amount)], $facts->taxes),
        ];
    }
}
