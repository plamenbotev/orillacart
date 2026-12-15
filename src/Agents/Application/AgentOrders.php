<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

use OrillaCart\Agents\Application\Dto\LinkedBuyer;
use OrillaCart\Agents\Domain\AgentCheckout;
use OrillaCart\Agents\Domain\AgentCheckoutRepository;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Application\OrderLinks;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Payment\Application\Dto\RefundView;
use OrillaCart\Payment\Application\Refunds;
use OrillaCart\Settings\Application\Currencies;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shipping\Application\Dto\ConsignmentView;
use OrillaCart\Shipping\Application\ShipmentTracking;

/**
 * UCP's order capability (PLAN 683): the order a buyer placed from an agent's checkout session, as it is now, for
 * the agent whose session it was and no other. What the order holds of the buyer beyond what the agent needs to
 * tell them where it is (their name, street, phone, email, how they paid) is left out: the buyer may have changed
 * at the shop's checkout what the agent gave.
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
        private Currencies $currencies,
    ) {}

    /**
     * @param string $id    the order's id, as the completed session gave it
     * @param string|null      $agent the profile that asks, when its signature proved it
     * @param LinkedBuyer|null $buyer the buyer whose account link the request came with, allowed to read orders
     *
     * @return array<string, mixed>
     *
     * @throws UcpError 404 for no such order, and for an order of another agent's session or another buyer's: the answer
     *                  does not say which
     */
    public function get(string $id, ?string $agent, ?LinkedBuyer $buyer = null): array
    {
        $none = new UcpError(404, 'not_found', 'There is no order here.');
        if (preg_match('/^[1-9][0-9]{0,17}$/D', $id) !== 1) {
            throw $none;
        }
        $sessions = $this->sessions->ofOrder((int) $id);
        // The session the one who asks made: the agent's own, or one made through the buyer's link.
        $session = array_values(array_filter($sessions, static fn(AgentCheckout $session): bool => ($agent !== null && hash_equals($session->agent(), $agent))
            || ($buyer !== null && $session->linkId() === $buyer->linkId)))[0] ?? null;
        try {
            $order = $this->orders->order((int) $id);
        } catch (OrderNotFound) {
            throw $none;
        }
        // An order of the agent's own session, or one of the buyer whose link the request came with (design 76),
        // wherever they placed it.
        $ofAgent = $session !== null && $agent !== null && hash_equals($session->agent(), $agent);
        if (!$ofAgent && ($buyer === null || $order->customerId !== $buyer->customerId)) {
            throw $none;
        }
        $shipments = $this->shipments->forOrder($order->number);
        $lines = array_values(array_filter($order->lines, static fn(OrderLineView $line): bool => \in_array($line->type, self::ITEMS, true)));
        $gone = \in_array($order->status, ['cancelled', 'failed'], true);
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
                'item' => ['id' => 'prod_' . $line->productId . ($line->variationId === null ? '' : '_var_' . $line->variationId), 'title' => $line->name, 'price' => $this->minor($line->unitPrice, $order->currency)],
                'quantity' => ['original' => $line->quantity, 'total' => $total, 'fulfilled' => $fulfilled],
                'totals' => [['type' => 'subtotal', 'amount' => $this->minor($line->total, $order->currency)], ['type' => 'total', 'amount' => $this->minor($line->total, $order->currency)]],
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
            'adjustments' => array_map(fn(RefundView $refund): array => $this->refund($refund, $order->currency), $this->refunds->forOrder($order->number)->refunds),
            'currency' => $order->currency,
            'totals' => $this->totals($order),
        ];
        if ($gone) {
            $answer['messages'] = [['type' => 'info', 'code' => 'order_' . $order->status, 'content' => $order->status === 'cancelled' ? 'The order was cancelled.' : 'The order\'s payment failed.']];
        }
        // An order the buyer placed at the shop themselves came from no session the one who asks knows.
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
     * Where each shipment is now, or, for a shop that keeps no shipments, that the order left.
     *
     * @param list<OrderLineView>   $lines
     * @param list<ConsignmentView> $shipments
     *
     * @return list<array<string, mixed>>
     */
    private function events(OrderView $order, array $lines, array $shipments, bool $sent): array
    {
        $events = [];
        foreach ($shipments as $shipment) {
            if (!isset(self::SHIPMENT_EVENTS[$shipment->status])) {
                continue;
            }
            $event = [
                'id' => 'shipment_' . $shipment->id,
                'occurred_at' => $shipment->bookedAt,
                'type' => self::SHIPMENT_EVENTS[$shipment->status],
                'line_items' => array_values(array_map(static fn($item): array => ['id' => 'li_' . $item->line, 'quantity' => $item->quantity], array_filter($shipment->items, static fn($item): bool => $item->quantity > 0))),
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

    /** @return array<string, mixed> */
    private function refund(RefundView $refund, string $currency): array
    {
        $adjustment = [
            'id' => 'refund_' . $refund->id,
            'type' => 'refund',
            'occurred_at' => $refund->settledAt ?? $refund->createdAt,
            'status' => self::REFUND_STATUSES[$refund->status],
            // Money back to the buyer is written below zero.
            'totals' => [['type' => 'total', 'amount' => -$this->minor($refund->amount, $currency)]],
        ];
        $lines = array_values(array_map(static fn(array $line): array => ['id' => 'li_' . $line['line'], 'quantity' => -$line['quantity']], array_filter($refund->lines, static fn(array $line): bool => $line['quantity'] > 0)));

        return $lines === [] ? $adjustment : $adjustment + ['line_items' => $lines];
    }

    /** @return list<array{type: string, amount: int}> */
    private function totals(OrderView $order): array
    {
        $totals = [['type' => 'subtotal', 'amount' => $this->minor($order->subtotal, $order->currency)]];
        if (!Money::of($order->discountTotal)->isZero()) {
            $totals[] = ['type' => 'discount', 'amount' => -abs($this->minor($order->discountTotal, $order->currency))];
        }
        if ($order->shipping !== null) {
            $totals[] = ['type' => 'fulfillment', 'amount' => $this->minor($order->shippingTotal, $order->currency)];
        }
        if (!Money::of($order->feesTotal)->isZero()) {
            $totals[] = ['type' => 'fee', 'amount' => $this->minor($order->feesTotal, $order->currency)];
        }
        $totals[] = ['type' => 'tax', 'amount' => $this->minor($order->tax, $order->currency)];
        $totals[] = ['type' => 'total', 'amount' => $this->minor($order->total, $order->currency)];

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

    /** An amount in the currency's smallest unit, as UCP counts it. */
    private function minor(string $amount, string $currency): int
    {
        return (int) str_replace(['.', '-'], '', Money::of($amount)->format($this->currencies->decimals($currency))) * (str_starts_with(trim($amount), '-') ? -1 : 1);
    }
}
