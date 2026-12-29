<?php

declare(strict_types=1);

namespace OrillaCart\Shipping\Application;

use OrillaCart\Catalog\Application\Dto\QuoteRequest;
use OrillaCart\Catalog\Application\ProductQuotes;
use OrillaCart\Extension\ProviderUnavailable;
use OrillaCart\Extension\Settings;
use OrillaCart\Extension\Shipping\CreatesShipments;
use OrillaCart\Extension\Shipping\Shipment;
use OrillaCart\Extension\Shipping\ShipmentItem;
use OrillaCart\Extension\Shipping\ShipmentRefused;
use OrillaCart\Extension\Shipping\ShipmentRequest;
use OrillaCart\Extension\Shipping\ShippingMethod;
use OrillaCart\Extension\Shipping\Tracking;
use OrillaCart\Extension\Shipping\TracksShipments;
use OrillaCart\Ordering\Application\Dto\AddOrderNote;
use OrillaCart\Ordering\Application\Dto\ChangeOrderStatus;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Ordering\Domain\OrderRepository;
use OrillaCart\Ordering\Domain\OrderStatus;
use OrillaCart\Payment\Application\PaymentOptions;
use OrillaCart\Settings\Application\SettingsService;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shipping\Application\Dto\BookShipment;
use OrillaCart\Shipping\Application\Dto\ConsignmentView;
use OrillaCart\Shipping\Application\Dto\LabelView;
use OrillaCart\Shipping\Application\Dto\OrderShipmentsView;
use OrillaCart\Shipping\Application\Dto\SaveParcel;
use OrillaCart\Shipping\Application\Dto\SendShipment;
use OrillaCart\Shipping\Application\Dto\ShipItem;
use OrillaCart\Shipping\Application\Dto\ShipmentArrived;
use OrillaCart\Shipping\Application\Dto\ShippedItemView;
use OrillaCart\Shipping\Domain\Carrier;
use OrillaCart\Shipping\Domain\CarrierRepository;
use OrillaCart\Shipping\Domain\Consignment;
use OrillaCart\Shipping\Domain\ConsignmentNotFound;
use OrillaCart\Shipping\Domain\ConsignmentRepository;
use OrillaCart\Shipping\Domain\ConsignmentStatus;
use OrillaCart\Shipping\Domain\Event\ConsignmentBooked;
use OrillaCart\Shipping\Domain\Event\ConsignmentDelivered;
use OrillaCart\Shipping\Domain\Event\OrderReadyForPickup;
use OrillaCart\Shipping\Domain\ParcelTracking;
use OrillaCart\Shipping\Domain\ShippingRuleViolation;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;

/**
 * An order's shipments, from the order screen: booked with the courier of the carrier the customer chose, through
 * its shipping method (the label to print, cancelling one the courier has not picked up, and tracking), or sent by
 * the shop itself with each parcel's tracking number. A shipment carries some or all of the items; the order ships
 * once nothing is left to send, and completes once everything arrived.
 */
final readonly class Consignments
{
    private const string CASH_ON_DELIVERY = 'cash_on_delivery';
    private const int TRACKED_PER_RUN = 1000;
    /** How long a courier is given to answer a booking before the shipment waiting for it may be let go. */
    private const string BOOKING_ANSWERED_IN = '-10 minutes';
    /** The label kinds the admin opens to print, by type: everything else is a file to download. */
    private const array LABEL_TYPES = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/gif' => 'gif', 'image/jpeg' => 'jpg'];

    public function __construct(
        private ConsignmentRepository $consignments,
        private CarrierRepository $carriers,
        private ShippingMethods $methods,
        private OrderService $orders,
        private ProductQuotes $products,
        private SettingsService $settings,
        private ClockInterface $clock,
        private LoggerInterface $logger,
        private EventDispatcherInterface $events,
        private PaymentOptions $payments,
        private Transactions $transactions,
        private OrderRepository $orderRecords,
    ) {}

    /** The order a shipment is of; null for no such shipment. */
    public function orderOf(int $id): ?int
    {
        return $this->consignments->find($id)?->orderId();
    }

    /**
     * @throws OrderNotFound
     */
    public function forOrder(int $orderId): OrderShipmentsView
    {
        $order = $this->orders->order($orderId);
        $booking = $this->booking($order);
        $consignments = $this->consignments->forOrder($orderId);
        $left = self::left($order, $consignments);
        $pickup = self::isPickup($order);
        $ships = !OrderStatus::from($order->status)->isClosed() && $order->shippingAddress !== null && $left !== [] && !$pickup;

        return new OrderShipmentsView(
            $booking !== null && $ships,
            $booking === null ? null : $booking['carrier']->name(),
            array_map(static fn(Consignment $consignment): ConsignmentView => ConsignmentView::fromConsignment($consignment, self::names($order)), $consignments),
            array_map(static fn(int $line, int $quantity): ShippedItemView => new ShippedItemView($line, self::names($order)[$line] ?? '', $quantity), array_keys($left), $left),
            $ships,
            $pickup ? $order->pickupPoint : null,
            $pickup && \in_array($order->status, ['processing', 'shipped'], true),
        );
    }

    /**
     * An order to collect from one of the shop's places is ready there: the customer hears of it, with the place
     * and when it is open. The shop may say so again.
     *
     * @throws OrderNotFound
     * @throws ShippingRuleViolation for an order not collected from the shop, or not being fulfilled
     */
    public function readyForPickup(int $orderId, ?int $userId): void
    {
        $order = $this->collected($orderId);
        $this->transactions->run(function () use ($orderId, $order, $userId): void {
            $this->orders->addNote($orderId, new AddOrderNote(\sprintf('Ready to collect at %s.', $order->pickupPoint ?? '')), $userId);
            $this->events->dispatch(new OrderReadyForPickup($orderId));
        });
    }

    /**
     * The customer collected the order: it is completed.
     *
     * @throws OrderNotFound
     * @throws ShippingRuleViolation for an order not collected from the shop, or not being fulfilled
     */
    public function pickedUp(int $orderId, ?int $userId): void
    {
        $order = $this->collected($orderId);
        $this->orders->changeStatus($orderId, new ChangeOrderStatus('completed', note: \sprintf('Collected at %s.', $order->pickupPoint ?? '')), $userId);
    }

    /**
     * Everything arrived: the order is completed, which records its payment. Not so for an order still waiting for
     * a bank transfer or cheque that was sent first: arriving does not pay it, so it waits, shipped, for the shop to
     * mark it paid or complete it. Nor for one whose payment no courier's word is enough for (PaidOnWord).
     */
    private function delivered(OrderView $order, Consignment $consignment): void
    {
        $arrived = \sprintf($consignment->isSentByShop() ? 'Shipment %s arrived.' : 'The courier delivered shipment %s.', $consignment->number());
        if ($order->paidAt !== null || ($this->payments->collectsOnDelivery($order->paymentGateway) && $this->orders->paidOnWordRefusal($order->number, null) === null)) {
            $this->orders->changeStatus($order->number, new ChangeOrderStatus('completed', note: $arrived), null);

            return;
        }
        if ($order->status === 'processing') {
            $this->orders->changeStatus($order->number, new ChangeOrderStatus('shipped', note: $arrived), null);
        }
        $this->orders->addNote($order->number, new AddOrderNote($arrived . ' The order is not paid yet, so it stays shipped: mark it paid, or complete it, when the money comes.'), null);
    }

    private function collected(int $orderId): OrderView
    {
        $order = $this->orders->order($orderId);
        if (!self::isPickup($order) || !\in_array($order->status, ['processing', 'shipped'], true)) {
            throw new ShippingRuleViolation('Order #%d is not one to collect from the shop now.', 'orillacart_not_for_pickup', values: [$orderId]);
        }

        return $order;
    }

    private static function isPickup(OrderView $order): bool
    {
        return str_starts_with($order->shippingOption ?? '', 'pickup:');
    }

    /**
     * @throws OrderNotFound
     * @throws ShippingRuleViolation for an order its carrier cannot book, items it does not have left to send, or a courier that refused
     */
    public function book(int $orderId, BookShipment $command, ?int $userId): ConsignmentView
    {
        // Under the order's lock, what is left to send is read and the items held by a shipment being booked: a
        // second booking of the same items, sent at once from another tab, waits for this one and is then refused
        // instead of booking them twice. The courier is asked after that transaction, never inside one (PLAN 1073),
        // and its answer is recorded in a second.
        [$reserved, $request, $method, $settings] = $this->underOrderLock($orderId, fn(): array => $this->reserved($orderId, $command));
        try {
            $booked = $method->createShipment($request, $settings);
        } catch (ShipmentRefused $e) {
            // The courier said no: nothing was booked, and the items are free to book again.
            $this->transactions->run(function () use ($reserved): void {
                $this->consignments->remove($reserved);
            });

            throw new ShippingRuleViolation('The courier did not book the shipment: %s', 'orillacart_courier_refused', $e, values: [$e->getMessage()]);
        } catch (\Throwable $e) {
            // No answer that says it did not book it (PLAN 1138): it may have, so its items stay held and booking
            // again cannot book and pay for them twice. The shop checks with the courier, then cancels it here.
            throw $this->unanswered($reserved, $e, $userId);
        }

        $parcels = [];
        foreach ($booked->parcels as $number) {
            try {
                $parcels[] = new ParcelTracking($number);
            } catch (ShippingRuleViolation) {
                $this->logger->warning('{method} gave the parcel number "{number}", which is not one; it is left out.', ['method' => $method->name(), 'number' => mb_substr($number, 0, 100)]);
            }
        }

        return $this->transactions->run(function () use ($reserved, $booked, $parcels, $userId): ConsignmentView {
            $reserved->booked($booked->number, $booked->trackingUrl, $parcels, $this->clock->now());
            $this->consignments->save($reserved);
            $order = $this->orders->order($reserved->orderId());
            $this->orders->addNote($reserved->orderId(), new AddOrderNote(\sprintf('Shipment %s booked with %s%s.', $booked->number, $reserved->carrier(), self::partly($order, $reserved->items()))), $userId);
            $this->events->dispatch(new ConsignmentBooked($reserved->orderId(), $reserved->id(), $reserved->carrier(), $reserved->number()));

            return ConsignmentView::fromConsignment($reserved, self::names($order));
        });
    }

    /**
     * The courier was asked to book the shipment and no answer came that says it did not: kept unanswered, its
     * items held, with a note on the order of what to do.
     */
    private function unanswered(Consignment $reserved, \Throwable $e, ?int $userId): ShippingRuleViolation
    {
        $this->transactions->run(function () use ($reserved, $userId): void {
            $reserved->unanswered($this->clock->now());
            $this->consignments->save($reserved);
            $this->orders->addNote($reserved->orderId(), new AddOrderNote(\sprintf('%s was asked to book a shipment and did not answer whether it did. Check with the courier before booking these items again: if it booked them, use its shipment; if not, cancel the unanswered shipment to let them go.', $reserved->carrier())), $userId);
        });
        if (!$e instanceof ProviderUnavailable) {
            return $this->broken('booking', $e);
        }

        return new ShippingRuleViolation('The courier did not answer whether it booked the shipment (%s). Check with the courier before booking again; cancel the unanswered shipment to let its items go.', 'orillacart_courier_unanswered', $e, values: [$e->getMessage()]);
    }

    /**
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @param-immediately-invoked-callable $work
     *
     * @return T
     *
     * @throws OrderNotFound
     */
    private function underOrderLock(int $orderId, \Closure $work): mixed
    {
        return $this->transactions->run(function () use ($orderId, $work): mixed {
            $this->orderRecords->find($orderId, true) ?? throw new OrderNotFound();

            return $work();
        });
    }

    /**
     * The shipment being booked, holding its items, and what to ask the courier.
     *
     * @return array{Consignment, ShipmentRequest, ShippingMethod&CreatesShipments, Settings}
     */
    private function reserved(int $orderId, BookShipment $command): array
    {
        $order = $this->orders->order($orderId);
        $booking = $this->booking($order) ?? throw new ShippingRuleViolation('The order\'s way to ship does not book shipments with a courier.', 'orillacart_shipment_not_bookable');
        $items = $this->sending($order, $command->items);

        $address = $order->shippingAddress ?? $order->billing;
        $request = new ShipmentRequest(
            "Order #{$order->number}",
            $booking['service'],
            trim("{$address->firstName} {$address->lastName}"),
            $address->phone,
            $order->email,
            $address->street,
            $address->city,
            $address->postcode,
            $address->country,
            $address->state,
            $order->pickupPointId,
            $this->contents($order, $items),
            $order->paymentGateway === self::CASH_ON_DELIVERY && $order->paidAt === null && !$this->hasShipments($orderId) ? $order->amountDue : null,
            $this->worth($order, $items, true),
            $command->parcels,
        );
        $reserved = Consignment::booking($orderId, $booking['carrier']->id(), $booking['carrier']->name(), $booking['method']->id(), $this->clock->now(), $items);
        $this->consignments->save($reserved);

        return [$reserved, $request, $booking['method'], $booking['settings']];
    }

    /**
     * Records a shipment the shop sent itself, as with a courier it has no add-on for: on its way, and the
     * order ships once nothing is left to send.
     *
     * @throws OrderNotFound
     * @throws ShippingRuleViolation for an order that does not ship, or items it does not have left to send
     */
    public function send(int $orderId, SendShipment $command, ?int $userId): ConsignmentView
    {
        return $this->underOrderLock($orderId, fn(): ConsignmentView => $this->sent($orderId, $command, $userId));
    }

    private function sent(int $orderId, SendShipment $command, ?int $userId): ConsignmentView
    {
        $order = $this->orders->order($orderId);
        if ($order->shippingAddress === null) {
            throw new ShippingRuleViolation('Order #%d ships nothing.', 'orillacart_shipment_not_bookable', values: [$orderId]);
        }
        $items = $this->sending($order, $command->items);
        $parcels = array_map(static fn(SaveParcel $parcel): ParcelTracking => new ParcelTracking($parcel->number, $parcel->trackingUrl), $command->parcels);
        $consignment = Consignment::sent($orderId, $command->carrier, $parcels, $this->clock->now(), $items);
        $this->consignments->save($consignment);
        $this->orders->addNote($orderId, new AddOrderNote(\sprintf('Shipment %s sent with %s%s.', $consignment->number(), $consignment->carrier(), self::partly($order, $items))), $userId);
        $this->events->dispatch(new ConsignmentBooked($orderId, $consignment->id(), $consignment->carrier(), $consignment->number()));
        $this->orderFollows($consignment, ConsignmentStatus::OnTheWay);

        return ConsignmentView::fromConsignment($consignment, self::names($order));
    }

    /**
     * The shop says a shipment it sent itself arrived, or came back; the order completes once all it sent arrived.
     *
     * @throws ConsignmentNotFound
     * @throws ShippingRuleViolation for a shipment its courier follows, or one that arrived already
     */
    public function arrived(int $id, ShipmentArrived $command, ?int $userId): ConsignmentView
    {
        // The shipment, the order's note and the order following it together, or none of them.
        $consignment = $this->transactions->run(function () use ($id, $command, $userId): Consignment {
            $consignment = $this->get($id);
            $status = ConsignmentStatus::from($command->status);
            $consignment->arrived($status, $this->clock->now());
            $this->consignments->save($consignment);
            $this->orders->addNote($consignment->orderId(), new AddOrderNote(\sprintf($status === ConsignmentStatus::Delivered ? 'Shipment %s arrived.' : 'Shipment %s came back.', $consignment->number())), $userId);
            $this->orderFollows($consignment, $status);

            return $consignment;
        });

        return ConsignmentView::fromConsignment($consignment, self::names($this->orders->order($consignment->orderId())));
    }

    /**
     * @throws ConsignmentNotFound
     * @throws ShippingRuleViolation when the courier cannot give it
     */
    public function label(int $id): LabelView
    {
        $consignment = $this->get($id);
        [$method, $settings] = $this->methodOf($consignment);
        try {
            $label = $method->label($consignment->number(), $settings);
        } catch (ProviderUnavailable $e) {
            throw new ShippingRuleViolation('The courier did not give the label: %s', 'orillacart_courier_refused', $e, values: [$e->getMessage()]);
        } catch (\Throwable $e) {
            throw $this->broken('a label', $e);
        }
        [$type, $extension] = self::labelType($label->mimeType);

        return new LabelView("label-{$consignment->number()}.{$extension}", $type, base64_encode($label->content));
    }

    /**
     * A label's type and file extension as the admin gets them: a PDF or a PNG, GIF or JPEG image as it is; ZPL
     * and any other type (HTML, SVG: they would run as the admin who opens them) as a file to download.
     *
     * @return array{string, string}
     */
    public static function labelType(string $mimeType): array
    {
        $type = strtolower(trim(explode(';', $mimeType, 2)[0]));
        if ($type === 'image/jpg') {
            $type = 'image/jpeg';
        }
        if (isset(self::LABEL_TYPES[$type])) {
            return [$type, self::LABEL_TYPES[$type]];
        }

        return ['application/octet-stream', \in_array($type, ['application/zpl', 'application/x-zpl', 'text/zpl', 'x-application/zpl'], true) ? 'zpl' : 'bin'];
    }

    /**
     * @throws ConsignmentNotFound
     * @throws ShippingRuleViolation when the courier has it already, or refuses
     */
    public function cancel(int $id, ?int $userId): ConsignmentView
    {
        $consignment = $this->get($id);
        // Being booked: the courier may still answer; unanswered (PLAN 1138): its answer will not come.
        $unanswered = $consignment->status() === ConsignmentStatus::Booking || $consignment->status() === ConsignmentStatus::Unanswered;
        if ($consignment->status() === ConsignmentStatus::Booking && $consignment->bookedAt() > $this->clock->now()->modify(self::BOOKING_ANSWERED_IN)) {
            throw new ShippingRuleViolation('The courier is being asked to book this shipment now: wait a moment and look again.', 'orillacart_shipment_being_booked');
        }
        if ($consignment->status() !== ConsignmentStatus::Booked && !$unanswered) {
            throw new ShippingRuleViolation('Shipment %1$s is %2$s; only a booked one is cancelled.', 'orillacart_shipment_not_cancellable', values: [$consignment->number(), str_replace('_', ' ', $consignment->status()->value)]);
        }
        // One whose booking the courier never answered (the request was cut off) has no number to cancel with: it
        // only lets its items go, and the order's note says to check with the courier.
        if (!$unanswered) {
            [$method, $settings] = $this->methodOf($consignment);
            try {
                $method->cancelShipment($consignment->number(), $settings);
            } catch (ProviderUnavailable $e) {
                throw new ShippingRuleViolation('The courier did not cancel the shipment: %s', 'orillacart_courier_refused', $e, values: [$e->getMessage()]);
            } catch (\Throwable $e) {
                throw $this->broken('cancelling', $e);
            }
        }
        // The courier is asked outside the transaction; the shipment and the order's note are kept together.
        $this->transactions->run(function () use ($consignment, $userId, $unanswered): void {
            $consignment->cancel($this->clock->now());
            $this->consignments->save($consignment);
            $this->orders->addNote($consignment->orderId(), new AddOrderNote($unanswered
                ? \sprintf('A shipment with %s whose booking the courier never answered was let go: check with the courier that nothing was booked.', $consignment->carrier())
                : \sprintf('Shipment %s cancelled.', $consignment->number())), $userId);
        });

        return ConsignmentView::fromConsignment($consignment);
    }

    /**
     * The shipments on their way, for TrackConsignments to ask their couriers about.
     *
     * @return list<int>
     */
    public function onTheWay(): array
    {
        return array_map(static fn(Consignment $consignment): int => $consignment->id(), $this->consignments->open(self::TRACKED_PER_RUN));
    }

    /**
     * Asks the courier where the shipment is, and the order follows: the first word that it is on its way ships
     * an order being prepared (and tells the customer), delivery completes it, and a return is noted for the shop.
     *
     * @throws \Throwable when the courier cannot answer now: ask again later
     *
     * @return bool whether it changed
     */
    public function track(int $consignmentId): bool
    {
        $consignment = $this->consignments->find($consignmentId);
        if ($consignment === null) {
            return false;
        }
        try {
            [$method, $settings] = $this->methodOf($consignment);
        } catch (ShippingRuleViolation) {
            // Its add-on is gone: nobody to ask.
            $method = $settings = null;
        }
        if ($settings === null || !$method instanceof TracksShipments) {
            $consignment->checked($this->clock->now());
            $this->transactions->run(fn() => $this->consignments->save($consignment));

            return false;
        }
        $tracking = $method->track($consignment->number(), $settings);
        $status = match ($tracking->status) {
            Tracking::BOOKED => ConsignmentStatus::Booked,
            Tracking::DELIVERED => ConsignmentStatus::Delivered,
            Tracking::RETURNED => ConsignmentStatus::Returned,
            default => ConsignmentStatus::OnTheWay,
        };
        $changed = $consignment->track($status, $tracking->description, $this->clock->now());
        // The courier was asked outside the transaction; the shipment and the order following it are kept together.
        $this->transactions->run(function () use ($consignment, $status, $changed): void {
            $this->consignments->save($consignment);
            if ($changed) {
                $this->orderFollows($consignment, $status);
            }
        });

        return $changed;
    }

    /**
     * The order follows its shipments: it ships once everything is on its way (a courier's first word, or the
     * shop sending it), completes once everything arrived, and the shop hears of a shipment coming back.
     */
    private function orderFollows(Consignment $consignment, ConsignmentStatus $status): void
    {
        $orderId = $consignment->orderId();
        if ($status === ConsignmentStatus::Delivered) {
            $this->events->dispatch(new ConsignmentDelivered($orderId, $consignment->id()));
        }
        try {
            $order = $this->orders->order($orderId);
            $consignments = $this->consignments->forOrder($orderId);
            $everything = self::left($order, $consignments) === [];
            $all = static fn(ConsignmentStatus ...$statuses): bool => $everything && array_all(array_filter($consignments, static fn(Consignment $shipment): bool => $shipment->carries()), static fn(Consignment $shipment): bool => \in_array($shipment->status(), $statuses, true));
            match (true) {
                $status === ConsignmentStatus::OnTheWay && $order->status === 'processing' && $all(ConsignmentStatus::OnTheWay, ConsignmentStatus::Delivered) => $this->orders->changeStatus($orderId, new ChangeOrderStatus('shipped', note: \sprintf($consignment->isSentByShop() ? 'Shipment %s sent.' : 'The courier picked up shipment %s.', $consignment->number())), null),
                $status === ConsignmentStatus::Delivered && \in_array($order->status, ['processing', 'shipped'], true) && $all(ConsignmentStatus::Delivered) => $this->delivered($order, $consignment),
                $status === ConsignmentStatus::Returned && !$consignment->isSentByShop() => $this->orders->addNote($orderId, new AddOrderNote(\sprintf('The courier is bringing shipment %s back: %s', $consignment->number(), $consignment->tracking() === '' ? 'no reason given.' : $consignment->tracking())), null),
                default => null,
            };
        } catch (RuleViolation $e) {
            $this->logger->warning('Order {order} did not follow shipment {shipment}: {message}', ['order' => $orderId, 'shipment' => $consignment->number(), 'message' => $e->getMessage()]);
        }
    }

    /**
     * What is left to send of each line that ships: its items, less those refunded and those in a shipment that
     * still carries them.
     *
     * @param list<Consignment> $consignments
     *
     * @return array<int, int> quantities by line position, only those with some left
     */
    private static function left(OrderView $order, array $consignments): array
    {
        $carrying = array_filter($consignments, static fn(Consignment $consignment): bool => $consignment->carries());

        return $order->itemsLeft(array_map(static fn(Consignment $consignment): array => $consignment->items(), $carrying), shipsOnly: true);
    }

    /**
     * The items a new shipment carries: those asked for, or everything left when none are named (null). An empty
     * list names nothing, and is refused rather than read as everything (PLAN 1141).
     *
     * @param list<ShipItem>|null $asked
     *
     * @return array<int, int> quantities by line position
     *
     * @throws ShippingRuleViolation for a closed order, no items, or more of a line than is left to send
     */
    private function sending(OrderView $order, ?array $asked): array
    {
        if (OrderStatus::from($order->status)->isClosed()) {
            throw new ShippingRuleViolation('Order #%1$d is %2$s; it does not ship.', 'orillacart_shipment_not_bookable', values: [$order->number, $order->status]);
        }
        if ($asked === []) {
            throw new ShippingRuleViolation('Choose the items the shipment carries, or leave the items out to send everything left.', 'orillacart_nothing_to_ship');
        }
        $left = self::left($order, $this->consignments->forOrder($order->number));
        if ($asked === null) {
            return $left !== [] ? $left : throw new ShippingRuleViolation('Everything of order #%d is in a shipment already.', 'orillacart_nothing_to_ship', values: [$order->number]);
        }
        $items = [];
        foreach ($asked as $item) {
            $items[$item->line] = ($items[$item->line] ?? 0) + $item->quantity;
        }
        foreach ($items as $line => $quantity) {
            if ($quantity > ($left[$line] ?? 0)) {
                throw new ShippingRuleViolation('%1$d of "%2$s" are left to send.', 'orillacart_nothing_to_ship', values: [$left[$line] ?? 0, self::names($order)[$line] ?? (string) ($line + 1)]);
            }
        }
        ksort($items);

        return $items;
    }

    /**
     * ", with 2 of the 5 items", for a shipment that leaves some behind.
     *
     * @param array<int, int> $items quantities by line position
     */
    private static function partly(OrderView $order, array $items): string
    {
        $all = array_sum(array_map(static fn(OrderLineView $line): int => $line->ships ? $line->quantity - $line->refundedQuantity : 0, $order->lines));
        $sent = array_sum($items);

        return $sent < $all ? \sprintf(', with %d of the %d items', $sent, $all) : '';
    }

    /** @return array<int, string> the order's line names, by position */
    private static function names(OrderView $order): array
    {
        return array_map(static fn(OrderLineView $line): string => $line->name, $order->lines);
    }

    private function hasShipments(int $orderId): bool
    {
        return array_filter($this->consignments->forOrder($orderId), static fn(Consignment $consignment): bool => $consignment->carries()) !== [];
    }

    /**
     * The carrier, its method and the service the customer chose, when the method books shipments.
     *
     * @return array{carrier: Carrier, method: ShippingMethod&CreatesShipments, service: string, settings: Settings}|null
     */
    private function booking(OrderView $order): ?array
    {
        if ($order->shippingOption === null || preg_match('/^carrier:(\d+):([a-z0-9_]{1,40})$/D', $order->shippingOption, $parts) !== 1) {
            return null;
        }
        $carrier = $this->carriers->find((int) $parts[1]);
        $method = $carrier?->method() === null ? null : $this->methods->find($carrier->method());
        if ($carrier === null || !$method instanceof CreatesShipments) {
            return null;
        }
        $settings = ShippingMethods::settings($method, $carrier);
        if ($settings === null) {
            return null;
        }

        return ['carrier' => $carrier, 'method' => $method, 'service' => $parts[2], 'settings' => $settings];
    }

    /**
     * The shipping method of an add-on broke: logged, and told to the shop as the courier failing.
     */
    private function broken(string $doing, \Throwable $e): ShippingRuleViolation
    {
        $this->logger->error('The shipping method failed {doing}: {message}', ['doing' => $doing, 'message' => $e->getMessage(), 'exception' => $e]);

        return new ShippingRuleViolation('The shipping method failed: %s', 'orillacart_courier_failed', $e, values: [$e->getMessage()]);
    }

    /**
     * @return array{ShippingMethod&CreatesShipments, Settings}
     *
     * @throws ShippingRuleViolation when the carrier or its method is gone
     */
    private function methodOf(Consignment $consignment): array
    {
        $carrier = $consignment->carrierId() === null ? null : $this->carriers->find($consignment->carrierId());
        $method = $consignment->method() === null ? null : $this->methods->find($consignment->method());
        $settings = $method === null ? null : ShippingMethods::settings($method, $carrier);
        if ($settings === null || !$method instanceof CreatesShipments) {
            throw new ShippingRuleViolation($consignment->isSentByShop() ? 'Shipment %s was sent by the shop; it has no courier to ask.' : 'The shipping method that booked shipment %s is not active.', 'orillacart_unknown_shipping_method', values: [$consignment->number()]);
        }

        return [$method, $settings];
    }

    /**
     * What the shipment carries, measured as the catalog measures it now.
     *
     * @param array<int, int> $sending quantities by line position
     */
    private function contents(OrderView $order, array $sending): Shipment
    {
        $shop = $this->settings->current();
        $address = $order->shippingAddress ?? $order->billing;
        $items = [];
        foreach ($order->lines as $position => $line) {
            \assert($line instanceof OrderLineView);
            if (!isset($sending[$position])) {
                continue;
            }
            $line = new OrderLineView($line->productId, $line->variationId, $line->name, $line->sku, $line->options, $sending[$position], $line->unitPrice, $line->total, $line->tax, $line->optionIds, bundleChoices: $line->bundleChoices);
            try {
                $quote = $this->products->quote(new QuoteRequest($line->productId, $line->optionIds, bundleChoices: $line->bundleChoices));
            } catch (RuleViolation) {
                $items[] = new ShipmentItem($line->quantity, name: $line->name);
                continue;
            }
            if ($quote->type === 'physical') {
                $items[] = new ShipmentItem($line->quantity, $quote->weight, $quote->length, $quote->width, $quote->height, $line->name);
            }
        }

        return new Shipment($address->country, $address->state, $address->postcode, $items, $this->worth($order, $sending, false), $order->currency, $shop->weightUnit, $shop->dimensionUnit);
    }

    /**
     * What the items sent cost after what came off their price, each a share of its line.
     *
     * @param array<int, int> $sending quantities by line position
     * @param bool            $withTax as the customer pays for them, which is what the shop owes them for a lost
     *                                 parcel; otherwise before tax
     */
    private function worth(OrderView $order, array $sending, bool $withTax): string
    {
        $worth = Money::zero();
        foreach ($sending as $position => $quantity) {
            $line = $order->lines[$position];
            $paid = Money::of($line->total)->subtract(Money::of($line->discount));
            if ($withTax !== $order->pricesIncludeTax) {
                $paid = $withTax ? $paid->add(Money::of($line->tax)) : $paid->subtract(Money::of($line->tax));
            }
            $worth = $worth->add($paid->proportion(Money::of((string) $quantity), Money::of((string) $line->quantity)));
        }

        return (string) $worth->rounded($this->settings->current()->decimalsOf($order->currency));
    }

    private function get(int $id): Consignment
    {
        return $this->consignments->find($id) ?? throw new ConsignmentNotFound($id);
    }
}
