<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\Descriptions;

use OrillaCart\Assistant\Application\NotShownToCaller;
use OrillaCart\Exchange\Application\Dto\ImportView;
use OrillaCart\Exchange\Application\ProductImports;
use OrillaCart\GiftCards\Application\Dto\GiftCardDetailView;
use OrillaCart\GiftCards\Application\GiftCardService;
use OrillaCart\Notifications\Application\OrderEmails;
use OrillaCart\Notifications\Domain\EmailKind;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\OrderStatus;
use OrillaCart\Ordering\Domain\StatusMove;
use OrillaCart\Payment\Application\Dto\OrderRefundsView;
use OrillaCart\Payment\Application\Refunds;
use OrillaCart\Returns\Application\Dto\OrderReturnsView;
use OrillaCart\Returns\Application\Dto\RefundWorthQuery;
use OrillaCart\Returns\Application\Dto\RefundWorthView;
use OrillaCart\Returns\Application\ItemRefunds;
use OrillaCart\Returns\Application\Returns;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Shared\Http\Security\RouteAccess;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shipping\Application\Consignments;
use OrillaCart\Shipping\Application\Dto\OrderShipmentsView;

/**
 * What a description reads of the shop where no route's read shows it (RouteReads, which the HTTP kernel holds):
 * the one way to the shop's services from a description. Every answer is held to the rights its views name
 * (#[Shows], by RouteAccess::mayShow() as a tool's answer is), and what is no view (an order's id, an address an
 * email goes to) to the right named here. A tool's own right is enough only for a view that says so
 * (Shows::ROUTES_RIGHT): a call under one right is not told the records of another. DescriptionsReadThroughTheirOwnersTest refuses a description that reaches a service itself.
 *
 * @throws NotShownToCaller from every read, for a caller without the right
 */
final readonly class ShownReads
{
    public function __construct(
        private Authorization $authorization,
        private OrderService $orders,
        private Refunds $refunds,
        private ItemRefunds $itemRefunds,
        private Returns $returns,
        private Consignments $consignments,
        private OrderEmails $emails,
        private GiftCardService $giftCards,
        private ProductImports $imports,
    ) {}

    public function order(int $id): OrderView
    {
        return $this->shown($this->orders->order($id));
    }

    /** What moving the order to the status would do. */
    public function statusMove(int $orderId, OrderStatus $to): StatusMove
    {
        return $this->of(Capability::VIEW_ORDERS, $this->orders->statusMove($orderId, $to));
    }

    /** Where an email of the order goes. */
    public function emailRecipient(int $orderId, EmailKind $kind): string
    {
        return $this->of(Capability::VIEW_ORDERS, $this->emails->recipient($orderId, $kind));
    }

    public function refunds(int $orderId): OrderRefundsView
    {
        return $this->shown($this->refunds->forOrder($orderId));
    }

    /** The order a refund is of; null for no such refund. */
    public function orderOfRefund(int $refundId): ?int
    {
        return $this->of(Capability::VIEW_ORDERS, $this->refunds->orderOf($refundId));
    }

    /** The order a payment is of; null for no such payment. */
    public function orderOfPayment(int $paymentId): ?int
    {
        return $this->of(Capability::VIEW_ORDERS, $this->refunds->orderOfPayment($paymentId));
    }

    public function refundWorth(int $orderId, RefundWorthQuery $query): RefundWorthView
    {
        return $this->shown($this->itemRefunds->worth($orderId, $query));
    }

    public function returns(int $orderId): OrderReturnsView
    {
        return $this->shown($this->returns->forOrder($orderId));
    }

    /** The order a return is of; null for no such return. */
    public function orderOfReturn(int $returnId): ?int
    {
        return $this->of(Capability::VIEW_ORDERS, $this->returns->orderOf($returnId));
    }

    public function shipments(int $orderId): OrderShipmentsView
    {
        return $this->shown($this->consignments->forOrder($orderId));
    }

    /** The order a shipment is of; null for no such shipment. */
    public function orderOfShipment(int $shipmentId): ?int
    {
        return $this->of(Capability::VIEW_ORDERS, $this->consignments->orderOf($shipmentId));
    }

    public function giftCard(int $id): GiftCardDetailView
    {
        return $this->shown($this->giftCards->card($id));
    }

    public function storeCredit(int $customerId): GiftCardDetailView
    {
        return $this->shown($this->giftCards->storeCredit($customerId));
    }

    public function import(int $id): ImportView
    {
        return $this->shown($this->imports->import($id));
    }

    /**
     * The first rows of an import's file, as ProductImports::peek() reads them.
     *
     * @return array{list<array<string, string>>, string}
     */
    public function importRows(int $id, int $most): array
    {
        return $this->of(Capability::VIEW_CATALOG, $this->imports->peek($id, $most));
    }

    /**
     * @template T
     *
     * @param T $view
     *
     * @return T
     */
    private function shown(mixed $view): mixed
    {
        if (!new RouteAccess($this->authorization)->mayShow($view)) {
            throw new NotShownToCaller();
        }

        return $view;
    }

    /**
     * What is no view, under the right of what it is about.
     *
     * @template T
     *
     * @param T $read
     *
     * @return T
     */
    private function of(string $right, mixed $read): mixed
    {
        if (!$this->authorization->isGranted($right)) {
            throw new NotShownToCaller();
        }

        return $read;
    }
}
