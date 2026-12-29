<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use OrillaCart\Agents\Application\Dto\AgentCaller;
use OrillaCart\Agents\Domain\AgentCheckout;
use OrillaCart\Agents\Domain\AgentCheckoutRepository;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Application\OrderLinks;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Ordering\Domain\OrderStatus;
use OrillaCart\Payment\Application\Dto\RefundView;
use OrillaCart\Payment\Application\Refunds;
use OrillaCart\Shared\Domain\MinorUnits;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shipping\Application\Dto\ConsignmentView;
use OrillaCart\Shipping\Application\ShipmentTracking;

/**
 * UCP's order capability (PLAN 683): the order a buyer placed from an agent's checkout session, as it is now, for
 * the agent whose session it was and no other. What the order holds of the buyer beyond what the agent needs to
 * tell them where it is (their name, street, phone, email, how they paid) is left out: the buyer may have changed
 * at the shop's checkout what the agent gave.
 *
 * What the buyer added to the session's items is theirs, and the agent is told of its own alone (PLAN 1331): their
 * lines, shipments, refunds and what they come to, without the shipping and the fees, which are the whole order's.
 * An order of nothing but the session's items is told whole.
 */
final readonly class AgentOrders
{
    /** The kinds of order lines that are things ordered; shipping and fees are among the totals. */
    private const array ITEMS = ['item', 'given', 'add_on'];
    private const array SHIPMENT_EVENTS = ['booked' => 'processing', 'on_the_way' => 'shipped', 'delivered' => 'delivered', 'returned' => 'returned_to_sender'];
    private const array REFUND_STATUSES = ['pending' => 'pending', 'accepted' => 'pending', 'done' => 'completed', 'failed' => 'failed'];

    public function __construct(
        private AgentCheckoutRepository $sessions,
        private OrderService $orders,
        private ShipmentTracking $shipments,
        private Refunds $refunds,
        private OrderLinks $links,
    ) {}

    /**
     * The order as the one who asks may see it: the session's own items of it for the agent whose session it came
     * from, the whole of it for the buyer's own link that reads orders (design 76), wherever they placed it.
     *
     * @param string      $id     the order's id, as the completed session gave it
     * @param AgentCaller $caller the profile that asks, heard only when its signature proved it, and the buyer whose
     *                            account link the request came with, allowed to read orders
     *
     * @return array<string, mixed>
     *
     * @throws UcpError 404 for no such order, and for an order of another agent's session or another buyer's: the answer
     *                  does not say which
     */
    public function get(string $id, AgentCaller $caller): array
    {
        if (preg_match('/^[1-9][0-9]{0,17}$/D', $id) !== 1) {
            throw self::none();
        }
        $order = $this->order((int) $id);
        $sessions = $this->sessions->ofOrder((int) $id);
        $own = array_find($sessions, static fn(AgentCheckout $session): bool => $caller->proven && hash_equals($session->agent(), $caller->agent));
        $buyer = $caller->buyer;
        if ($buyer !== null && $order->customerId === $buyer->customerId) {
            // An order the buyer placed at the shop themselves came from no session the one who asks knows.
            return $this->told($order, $own ?? array_find($sessions, static fn(AgentCheckout $session): bool => $session->linkId() === $buyer->linkId), self::items($order));
        }
        if ($own === null) {
            throw self::none();
        }

        return $this->told($order, $own, self::ofSessionsItems($own, $order));
    }

    /**
     * The order a session became, as its platform is told of it: the session's own items.
     *
     * @return array<string, mixed>
     *
     * @throws UcpError 404 when there is no such order any more
     */
    public function forSession(AgentCheckout $session): array
    {
        $order = $this->order($session->orderId() ?? 0);

        return $this->told($order, $session, self::ofSessionsItems($session, $order));
    }

    /**
     * The lines of an order that are a session's own (PLAN 1331): of the items it held when the agent last saw its
     * cart. What the buyer added is theirs. With nothing added, all of them, what a discount or an add-on put in
     * included.
     *
     * @return list<OrderLineView>
     */
    public static function ofSessionsItems(AgentCheckout $session, OrderView $order): array
    {
        $lines = self::items($order);
        $sold = array_filter($lines, static fn(OrderLineView $line): bool => $line->type === 'item');
        $own = array_filter($sold, static fn(OrderLineView $line): bool => isset($session->items()[Ucp::itemId($line->productId, $line->variationId)]));

        return $own !== [] && \count($own) === \count($sold) ? $lines : array_values($own);
    }

    /** @return list<OrderLineView> the things ordered */
    private static function items(OrderView $order): array
    {
        return array_values(array_filter($order->lines, static fn(OrderLineView $line): bool => \in_array($line->type, self::ITEMS, true)));
    }

    private function order(int $id): OrderView
    {
        try {
            return $this->orders->order($id);
        } catch (OrderNotFound) {
            throw self::none();
        }
    }

    private static function none(): UcpError
    {
        return new UcpError(404, 'not_found', 'There is no order here.');
    }

    /**
     * @param list<OrderLineView> $lines the lines told of
     *
     * @return array<string, mixed>
     */
    private function told(OrderView $order, ?AgentCheckout $session, array $lines): array
    {
        $whole = \count($lines) === \count(self::items($order));
        $shipments = $this->shipments->forOrder($order->number);
        $gone = OrderStatus::from($order->status)->isCalledOff();
        $sent = \in_array($order->status, ['shipped', 'completed'], true);
        $items = [];
        foreach ($lines as $line) {
            $total = $gone ? 0 : max(0, $line->quantity - $line->refundedQuantity);
            $carried = 0;
            foreach ($shipments as $shipment) {
                foreach (\in_array($shipment->status, ['on_the_way', 'delivered'], true) ? $shipment->items : [] as $item) {
                    $carried += $item->line === $line->position ? $item->quantity : 0;
                }
            }
            // What ships is fulfilled as its shipments say, or all at once where the shop keeps none; what does not
            // ship (a download, a service) once the order is paid.
            $fulfilled = min($total, match (true) {
                !$line->ships => $order->paidAt === null ? 0 : $total,
                $shipments === [] => $sent ? $total : 0,
                default => $carried,
            });
            $items[] = [
                'id' => self::lineId($line),
                'item' => ['id' => Ucp::itemId($line->productId, $line->variationId), 'title' => $line->name, 'price' => MinorUnits::of(Money::of($line->unitPrice), $order->currency)],
                'quantity' => ['original' => $line->quantity, 'total' => $total, 'fulfilled' => $fulfilled],
                'totals' => [['type' => 'subtotal', 'amount' => MinorUnits::of(Money::of($line->total), $order->currency)], ['type' => 'total', 'amount' => MinorUnits::of(Money::of($line->total), $order->currency)]],
                'status' => match (true) {
                    $total === 0 => 'removed',
                    $fulfilled === $total => 'fulfilled',
                    $fulfilled > 0 => 'partial',
                    default => 'processing',
                },
            ];
        }
        $answer = [
            'id' => (string) $order->number,
            'permalink_url' => $this->links->ordersUrl(),
            'line_items' => $items,
            'fulfillment' => ['expectations' => $this->expectations($order, $lines), 'events' => $this->events($order, $lines, $shipments, $sent)],
            'adjustments' => $this->adjustments($order, $lines, $whole),
            'currency' => $order->currency,
            'totals' => $whole ? $this->totals($order) : self::totalsOf($lines, $order),
        ];
        $messages = [];
        if (!$whole) {
            $messages[] = ['type' => 'info', 'code' => 'items_of_the_session', 'content' => 'The buyer ordered other items too. These are the items of your checkout, and what they come to without the order\'s shipping and fees.'];
        }
        if ($gone) {
            $messages[] = ['type' => 'info', 'code' => 'order_' . $order->status, 'content' => $order->status === 'cancelled' ? 'The order was cancelled.' : 'The order\'s payment failed.'];
        }
        if ($messages !== []) {
            $answer['messages'] = $messages;
        }
        if ($session !== null) {
            $answer = ['id' => $answer['id'], 'checkout_id' => $session->id()] + $answer;
            if ($session->attribution() !== []) {
                $answer['attribution'] = $session->attribution();
            }
        }

        return $answer;
    }

    /**
     * @param list<OrderLineView> $lines
     *
     * @return list<array<string, mixed>>
     */
    private function expectations(OrderView $order, array $lines): array
    {
        $of = static fn(bool $ships): array => array_values(array_map(
            static fn(OrderLineView $line): array => ['id' => self::lineId($line), 'quantity' => $line->quantity],
            array_filter($lines, static fn(OrderLineView $line): bool => $line->ships === $ships && $line->quantity > 0),
        ));
        $expectations = [];
        if ($of(true) !== []) {
            $expectations[] = ['id' => 'exp_shipping', 'line_items' => $of(true), 'method_type' => $order->pickupPointId === null ? 'shipping' : 'pickup', 'destination' => self::place($order->shippingAddress ?? $order->billing)]
                + ($order->shipping === null ? [] : ['description' => $order->shipping]);
        }
        if ($of(false) !== []) {
            $expectations[] = ['id' => 'exp_digital', 'line_items' => $of(false), 'method_type' => 'digital', 'destination' => ['address_country' => $order->billing->country], 'fulfillable_on' => 'now'];
        }

        return $expectations;
    }

    /**
     * Where each shipment with any of the lines is now, or, for a shop that keeps no shipments, that the order left.
     *
     * @param list<OrderLineView>   $lines
     * @param list<ConsignmentView> $shipments
     *
     * @return list<array<string, mixed>>
     */
    private function events(OrderView $order, array $lines, array $shipments, bool $sent): array
    {
        $events = [];
        $told = self::positions($lines);
        foreach ($shipments as $shipment) {
            $carried = array_filter($shipment->items, static fn($item): bool => $item->quantity > 0 && isset($told[$item->line]));
            if (!isset(self::SHIPMENT_EVENTS[$shipment->status]) || ($carried === [] && $shipment->items !== [])) {
                continue;
            }
            $event = [
                'id' => 'shipment_' . $shipment->id,
                'occurred_at' => $shipment->bookedAt,
                'type' => self::SHIPMENT_EVENTS[$shipment->status],
                'line_items' => array_values(array_map(static fn($item): array => ['id' => 'li_' . $item->line, 'quantity' => $item->quantity], $carried)),
            ];
            if ($shipment->number !== '') {
                $event['tracking_number'] = $shipment->number;
            }
            if ($shipment->trackingUrl !== null && preg_match('#^https://#', $shipment->trackingUrl) === 1) {
                $event['tracking_url'] = $shipment->trackingUrl;
            }
            if ($shipment->carrier !== '') {
                $event['carrier'] = $shipment->carrier;
            }
            $events[] = $event;
        }
        $shipped = array_values(array_filter($lines, static fn(OrderLineView $line): bool => $line->ships && $line->quantity > 0));
        if ($events === [] && $sent && $order->fulfilledAt !== null && $shipped !== []) {
            $events[] = ['id' => 'sent', 'occurred_at' => $order->fulfilledAt, 'type' => 'shipped', 'line_items' => array_map(static fn(OrderLineView $line): array => ['id' => self::lineId($line), 'quantity' => $line->quantity], $shipped)];
        }

        return $events;
    }

    /**
     * The refunds that gave back any of the lines; all of them for a whole order, also those of no line.
     *
     * @param list<OrderLineView> $lines
     *
     * @return list<array<string, mixed>>
     */
    private function adjustments(OrderView $order, array $lines, bool $whole): array
    {
        $told = self::positions($lines);
        $adjustments = [];
        foreach ($this->refunds->forOrder($order->number)->refunds as $refund) {
            $of = array_values(array_filter($refund->lines, static fn(array $line): bool => $line['quantity'] > 0 && isset($told[$line['line']])));
            if ($whole || $of !== []) {
                // What was given back with the buyer's other items, or the shipping, is not said as theirs.
                $adjustments[] = self::refund($refund, $order->currency, $of, $whole || (\count($of) === \count($refund->lines) && !$refund->shipping));
            }
        }

        return $adjustments;
    }

    /**
     * @param list<OrderLineView> $lines
     *
     * @return array<int, true> their places in the order
     */
    private static function positions(array $lines): array
    {
        return array_fill_keys(array_map(static fn(OrderLineView $line): int => $line->position, $lines), true);
    }

    /**
     * @param list<array{line: int, quantity: int}> $of     what of it is told
     * @param bool                                  $priced whether its amount is for that alone
     *
     * @return array<string, mixed>
     */
    private static function refund(RefundView $refund, string $currency, array $of, bool $priced): array
    {
        $adjustment = [
            'id' => 'refund_' . $refund->id,
            'type' => 'refund',
            'occurred_at' => $refund->settledAt ?? $refund->createdAt,
            'status' => self::REFUND_STATUSES[$refund->status],
        ];
        if ($priced) {
            // Money back to the buyer is written below zero.
            $adjustment['totals'] = [['type' => 'total', 'amount' => -MinorUnits::of(Money::of($refund->amount), $currency)]];
        }
        $lines = array_map(static fn(array $line): array => ['id' => 'li_' . $line['line'], 'quantity' => -$line['quantity']], $of);

        return $lines === [] ? $adjustment : $adjustment + ['line_items' => $lines];
    }

    /** @return list<array{type: string, amount: int}> */
    private function totals(OrderView $order): array
    {
        $totals = [['type' => 'subtotal', 'amount' => MinorUnits::of(Money::of($order->subtotal), $order->currency)]];
        if (!Money::of($order->discountTotal)->isZero()) {
            $totals[] = ['type' => 'discount', 'amount' => -abs(MinorUnits::of(Money::of($order->discountTotal), $order->currency))];
        }
        if ($order->shipping !== null) {
            $totals[] = ['type' => 'fulfillment', 'amount' => MinorUnits::of(Money::of($order->shippingTotal), $order->currency)];
        }
        if (!Money::of($order->feesTotal)->isZero()) {
            $totals[] = ['type' => 'fee', 'amount' => MinorUnits::of(Money::of($order->feesTotal), $order->currency)];
        }
        $totals[] = ['type' => 'tax', 'amount' => MinorUnits::of(Money::of($order->tax), $order->currency)];
        $totals[] = ['type' => 'total', 'amount' => MinorUnits::of(Money::of($order->total), $order->currency)];

        return $totals;
    }

    /**
     * What some of an order's lines come to: before discounts, what was taken off them, their tax, and the sum.
     *
     * @param list<OrderLineView> $lines
     *
     * @return list<array{type: string, amount: int}>
     */
    private static function totalsOf(array $lines, OrderView $order): array
    {
        $subtotal = Money::sum($lines, static fn(OrderLineView $line): Money => Money::of($line->total));
        $discount = Money::sum($lines, static fn(OrderLineView $line): Money => Money::of($line->discount));
        $tax = Money::sum($lines, static fn(OrderLineView $line): Money => Money::of($line->tax));
        $total = $subtotal->subtract($discount);
        $totals = [['type' => 'subtotal', 'amount' => MinorUnits::of($subtotal, $order->currency)]];
        if (!$discount->isZero()) {
            $totals[] = ['type' => 'discount', 'amount' => -abs(MinorUnits::of($discount, $order->currency))];
        }
        $totals[] = ['type' => 'tax', 'amount' => MinorUnits::of($tax, $order->currency)];
        $totals[] = ['type' => 'total', 'amount' => MinorUnits::of($order->pricesIncludeTax ? $total : $total->add($tax), $order->currency)];

        return $totals;
    }

    /**
     * Where it goes, as far as following it needs: the town, not the door.
     *
     * @return array<string, string>
     */
    private static function place(AddressData $address): array
    {
        return array_filter(['address_locality' => $address->city, 'address_region' => $address->state ?? '', 'postal_code' => $address->postcode, 'address_country' => $address->country], static fn(string $part): bool => $part !== '');
    }

    private static function lineId(OrderLineView $line): string
    {
        return 'li_' . $line->position;
    }
}
