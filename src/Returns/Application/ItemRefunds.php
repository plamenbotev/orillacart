<?php

declare(strict_types=1);

namespace OrillaCart\Returns\Application;

use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Application\Dto\RefundLine;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Ordering\Domain\OrderRuleViolation;
use OrillaCart\Payment\Application\Dto\MakeRefund;
use OrillaCart\Payment\Application\Dto\OrderRefundsView;
use OrillaCart\Payment\Application\Refunds;
use OrillaCart\Payment\Domain\PaymentRuleViolation;
use OrillaCart\Returns\Application\Dto\RefundWorthQuery;
use OrillaCart\Returns\Application\Dto\RefundWorthView;
use OrillaCart\Shared\Domain\Money;

/**
 * A refund the shop makes of an order's items, outside a return: what they are worth is what a return of them would
 * give back (ReturnAmounts, the one owner), so the admin's form, the REST API and the assistant never work it out
 * again (PLAN 1133). Free items, a coupon whose least order what is kept no longer meets, the cent a line's last
 * item takes, and the charges that go with the items (a deposit for the bottles) come out as for a return.
 */
final readonly class ItemRefunds
{
    public function __construct(
        private OrderService $orders,
        private ReturnAmounts $amounts,
        private Refunds $refunds,
    ) {}

    /**
     * What refunding the items, and the shipping when asked, would give back, and the charges that go with them.
     *
     * @throws OrderNotFound
     */
    public function worth(int $orderId, RefundWorthQuery $query): RefundWorthView
    {
        $order = $this->orders->order($orderId);
        $lines = $this->withCharges($order, $query->lines);

        return new RefundWorthView((string) $this->amount($order, $lines, $query->shipping), self::listed($lines), $query->shipping);
    }

    /**
     * Gives money back for the order (Refunds::refund()): the items it names go back with the charges for them,
     * and an amount left out is what they and the shipping are worth.
     *
     * @throws OrderNotFound
     * @throws OrderRuleViolation   for a refund the order does not allow
     * @throws PaymentRuleViolation when the provider refused it, did not answer, or another refund waits
     */
    public function refund(int $orderId, MakeRefund $command, ?int $userId): OrderRefundsView
    {
        $order = $this->orders->order($orderId);
        $lines = $this->withCharges($order, $command->lines);

        return $this->refunds->refund($orderId, new MakeRefund(
            $command->amount ?? (string) $this->amount($order, $lines, $command->shipping),
            array_map(static fn(int $line, int $quantity): RefundLine => new RefundLine($line, $quantity), array_keys($lines), array_values($lines)),
            $command->shipping,
            $command->restock,
            $command->reason,
            $command->outside,
            $command->storeCredit,
        ), $userId);
    }

    /**
     * The items named with the charges that go with them; a charge the shop named itself stays as it named it.
     *
     * @param list<RefundLine> $named
     *
     * @return array<int, int> quantities by line position, in order
     */
    private function withCharges(OrderView $order, array $named): array
    {
        $items = [];
        $charges = [];
        foreach ($named as $line) {
            if ($order->lineAt($line->line)?->type === 'charge') {
                $charges[$line->line] = ($charges[$line->line] ?? 0) + $line->quantity;
            } else {
                $items[$line->line] = ($items[$line->line] ?? 0) + $line->quantity;
            }
        }
        $lines = $charges + ($items === [] ? [] : $this->amounts->withCharges($order, $items));
        ksort($lines);

        return $lines;
    }

    /**
     * What the items and the shipping are worth, as a return of them would give back; no more than is left.
     *
     * @param array<int, int> $lines quantities by line position
     */
    private function amount(OrderView $order, array $lines, bool $shipping): Money
    {
        $amount = $lines === [] ? Money::zero() : $this->amounts->amount($order, $lines);
        if ($shipping && !$order->shippingRefunded) {
            $amount = $amount->add(Money::of($order->shippingTotal))->add($order->pricesIncludeTax ? Money::zero() : Money::of($order->shippingTax));
        }
        $left = Money::of($order->refundable);

        return $amount->compare($left) > 0 ? $left : $amount;
    }

    /**
     * @param array<int, int> $lines
     *
     * @return list<array{line: int, quantity: int}>
     */
    private static function listed(array $lines): array
    {
        return array_map(static fn(int $line, int $quantity): array => ['line' => $line, 'quantity' => $quantity], array_keys($lines), array_values($lines));
    }
}
