<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Application;

use OrillaCart\Extension\Order\OrderAddress;
use OrillaCart\Extension\Order\OrderLine;
use OrillaCart\Extension\Order\OrderQuery;
use OrillaCart\Extension\Order\Orders;
use OrillaCart\Extension\Order\OrderSummary;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Application\Dto\AdjustmentView;
use OrillaCart\Ordering\Application\Dto\NewOrderFee;
use OrillaCart\Ordering\Application\Dto\OrderFieldView;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Domain\MarkedOrder;
use OrillaCart\Ordering\Domain\Order;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Ordering\Domain\OrderRepository;
use OrillaCart\Ordering\Domain\OrderSearch;
use OrillaCart\Ordering\Domain\OrderStatus;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\ShopTime;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * Orders as the extension API shows them to add-ons, and the marks add-ons put on them for their filters.
 */
final readonly class OrderSummaries implements Orders
{
    public function __construct(
        private OrderService $orders,
        private OrderRepository $records,
        private Transactions $transactions,
    ) {}

    public function mark(int $number, string $filterId): bool
    {
        if (preg_match(MarkedOrder::MARK, $filterId) !== 1) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not an order filter\'s id: lowercase letters, digits and underscores, up to 40.', $filterId));
        }

        return $this->transactions->run(fn(): bool => $this->records->mark($number, $filterId));
    }

    public function unmark(int $number, string $filterId): void
    {
        $this->transactions->run(fn() => $this->records->unmark($number, $filterId));
    }

    public function isMarked(int $number, string $filterId): bool
    {
        return $this->records->isMarked($number, $filterId);
    }

    public function find(int $number): ?OrderSummary
    {
        try {
            return self::summary($this->orders->order($number));
        } catch (OrderNotFound) {
            return null;
        }
    }

    public function search(OrderQuery $query): array
    {
        $statuses = [];
        foreach ($query->statuses as $status) {
            $statuses[] = OrderStatus::tryFrom($status) ?? throw new \InvalidArgumentException(\sprintf('"%s" is not an order status: %s.', $status, implode(', ', array_map(static fn(OrderStatus $s): string => $s->value, OrderStatus::cases()))));
        }
        if ($query->paid !== null && !\in_array($query->paid, OrderQuery::PAYMENT_STATES, true)) {
            throw new \InvalidArgumentException(\sprintf('"%s" is not a payment state: %s.', $query->paid, implode(', ', OrderQuery::PAYMENT_STATES)));
        }
        $search = new OrderSearch(
            statuses: $statuses,
            text: $query->text === null || trim($query->text) === '' ? null : trim($query->text),
            customerId: $query->customerId,
            placedFrom: $query->placedFrom,
            placedBefore: $query->placedBefore,
            paid: $query->paid,
            test: $query->test,
        );
        $after = $query->before === null ? null : $this->records->find($query->before);
        if ($query->before !== null && $after === null) {
            return [];
        }
        $orders = $this->records->searchAfter($search, $after, max(1, min(OrderQuery::MOST, $query->limit)));

        return array_map(static fn(Order $order): OrderSummary => self::summary(OrderView::listed($order)), $orders);
    }

    /**
     * Every order the search finds, in its order, a batch at a time: each batch's orders are read in a few queries
     * and handed over together, and the next batch starts after the last of them, so an order placed or deleted
     * meanwhile neither repeats one nor skips one. Forget what was loaded between batches, as $write may.
     *
     * @param \Closure(list<OrderSummary>): void $write
     */
    public function each(OrderSearch $search, int $batch, \Closure $write): void
    {
        $after = null;
        do {
            $orders = $this->records->searchAfter($search, $after, $batch);
            if ($orders === []) {
                return;
            }
            // A summary shows no downloads: their links are not made.
            $write(array_map(static fn(Order $order): OrderSummary => self::summary(OrderView::listed($order)), $orders));
            $after = $orders[\count($orders) - 1];
        } while (\count($orders) === $batch);
    }

    public static function summary(OrderView $order): OrderSummary
    {
        return new OrderSummary(
            $order->number,
            $order->status,
            ShopTime::kept($order->placedAt),
            $order->paidAt === null ? null : ShopTime::kept($order->paidAt),
            $order->email,
            $order->customerId,
            self::address($order->billing),
            $order->shippingAddress === null ? null : self::address($order->shippingAddress),
            array_map(static fn(OrderLineView $line): OrderLine => new OrderLine($line->productId, $line->variationId, $line->sku, $line->name, $line->quantity, $line->unitPrice, $line->total, $line->tax, array_map(static fn(array $answer): array => ['label' => $answer['label'], 'answer' => $answer['answer'], 'price' => $answer['price']], $line->personalisation), $line->type, $line->addOn['type'] ?? null, array_map(static fn(AdjustmentView $adjustment): array => ['kind' => $adjustment->kind, 'source' => $adjustment->source, 'label' => $adjustment->label, 'amount' => $adjustment->amount, 'scope' => $adjustment->scope, 'reason' => $adjustment->reason], $line->adjustments)), $order->lines),
            $order->subtotal,
            $order->discountTotal,
            $order->shippingTotal,
            (string) Money::of($order->itemsTax)->add(Money::of($order->shippingTax))->add(Money::of($order->feesTax)),
            $order->total,
            $order->refundedTotal,
            $order->currency,
            $order->paymentGateway,
            $order->transactionId,
            $order->shipping,
            $order->note,
            array_column(array_map(static fn(OrderFieldView $field): array => [$field->id, $field->answer], $order->fields), 1, 0),
            array_column(array_map(static fn(NewOrderFee $fee): array => [$fee->label, $fee->amount], $order->fees), 1, 0),
            $order->test,
            $order->shippingOption,
            $order->source,
        );
    }

    private static function address(AddressData $address): OrderAddress
    {
        return new OrderAddress($address->firstName, $address->lastName, $address->street, $address->city, $address->postcode, $address->country, $address->state, $address->phone);
    }
}
