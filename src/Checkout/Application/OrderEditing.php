<?php

declare(strict_types=1);

namespace OrillaCart\Checkout\Application;

use OrillaCart\Checkout\Application\Dto\AddOrderCharge;
use OrillaCart\Checkout\Application\Dto\AdjustOrderPrice;
use OrillaCart\Checkout\Application\Dto\EditOrderItems;
use OrillaCart\Checkout\Application\Dto\OutsideAnswers;
use OrillaCart\Checkout\Application\Dto\PricingRequest;
use OrillaCart\Checkout\Application\Dto\ShippingChoiceView;
use OrillaCart\Checkout\Domain\CheckoutRuleViolation;
use OrillaCart\Coupons\Application\Discounts;
use OrillaCart\Coupons\Application\Dto\AppliedCoupon;
use OrillaCart\Ordering\Application\Dto\AddOrderNote;
use OrillaCart\Ordering\Application\Dto\NewOrderItems;
use OrillaCart\Ordering\Application\Dto\OrderDiscountView;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Application\Dto\PriceChangeView;
use OrillaCart\Ordering\Application\OrderService;
use OrillaCart\Ordering\Domain\Charge;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Ordering\Domain\OrderRuleViolation;
use OrillaCart\Ordering\Domain\PriceAdjustment;
use OrillaCart\Shared\Lifecycle\Languages;
use OrillaCart\Shared\Persistence\ChangedMeanwhile;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shipping\Application\Dto\PickupPointView;
use OrillaCart\Shipping\Application\ShippingQuotes;

/**
 * The shop changes the items of an order that waits for an offline payment, as when the customer calls:
 * the order's stock is put back, the new items are priced as checkout prices them (with the shop's own unit
 * prices where it set them) and their stock is taken, all at once or not at all. The order keeps its coupons,
 * priced again; one that no longer holds is dropped, and the history says why.
 *
 * @phpstan-import-type Priced from OrderPricing
 */
final readonly class OrderEditing
{
    public function __construct(
        private OrderService $orders,
        private OrderPricing $pricing,
        private PricedOrderLines $orderLines,
        private Transactions $transactions,
        private ShippingQuotes $shipping,
        private Discounts $discounts,
        private Languages $languages,
        private CheckoutFields $fields,
    ) {}

    /**
     * The ways an order on hold can ship to its address, with its items as they are: the choices the shop has
     * when it changes how the order ships.
     *
     * @return list<ShippingChoiceView>
     *
     * @throws OrderNotFound
     */
    public function shippingOptions(int $orderId): array
    {
        // Priced as kept, its gift and add-on lines, changes, charges and answers with it (PricingRequest::forOrder()).
        return $this->pricing->price($this->request($this->orders->order($orderId)))['options'];
    }

    /**
     * The offices or lockers a service delivers the order to near its address, for changing how it ships.
     *
     * @return list<PickupPointView>
     *
     * @throws OrderNotFound
     */
    public function pickupPoints(int $orderId, string $shippingOption): array
    {
        $order = $this->orders->order($orderId);
        $address = $order->shippingAddress ?? $order->billing;

        return $this->shipping->pickupPoints($shippingOption, $address->country, $address->postcode, $address->city);
    }

    /**
     * @throws OrderNotFound
     * @throws OrderRuleViolation    for an order not on hold
     * @throws CheckoutRuleViolation for items not sold or not in stock, or a shipping rate that is not offered
     */
    public function edit(int $orderId, EditOrderItems $command, ?int $userId): OrderView
    {
        $order = $this->orderOnHold($orderId);

        return $this->reprice($order, $this->request($order)->withEdits($command), $userId, $command->pickupPoint);
    }

    /**
     * Changes the price of an order on hold, or of one of its items, and prices it again: its taxes follow. The
     * order keeps who changed it and why.
     *
     * @param string $kind   PriceAdjustment::MANUAL for the shop's, ADD_ON for an add-on's
     * @param string $source the shop manager's user id, or the add-on's id
     *
     * @throws OrderNotFound
     * @throws OrderRuleViolation    for an order not on hold
     * @throws CheckoutRuleViolation for an item it does not have, or a change taking off more than an item costs
     */
    public function adjust(int $orderId, AdjustOrderPrice $command, ?int $userId, string $kind = PriceAdjustment::MANUAL, ?string $source = null): OrderView
    {
        $order = $this->orderOnHold($orderId);
        if ($command->line !== null && !isset($order->lines[$command->line])) {
            throw new CheckoutRuleViolation('Order #%1$d has no item %2$d.', 'orillacart_invalid_price_change', values: [$orderId, $command->line + 1]);
        }
        $request = $this->request($order)->plusChange([
            'kind' => $kind,
            'source' => $source ?? ($userId === null ? 'shop' : (string) $userId),
            'label' => trim($command->label),
            'amount' => $command->amount,
            'line' => $command->line,
            'reason' => trim($command->reason) === '' ? null : trim($command->reason),
            'change' => null,
        ]);
        // The note is the shop's: the item in its own words, not the customer's (design 51).
        $shopWords = $this->orders->order($orderId);
        $this->reprice($order, $request, $userId);
        $this->orders->addNote($orderId, new AddOrderNote(\sprintf(
            '%s: %s %s%s%s.',
            trim($command->label),
            $command->amount,
            $order->currency,
            $command->line === null ? ' on the whole order' : \sprintf(' on %s', $shopWords->lines[$command->line]->name),
            trim($command->reason) === '' ? '' : ' (' . trim($command->reason) . ')',
        )), $userId);

        return $this->orders->order($orderId);
    }

    /**
     * Takes a change to the price off an order on hold, and prices it again; one for the whole order goes from
     * every item.
     *
     * @param string $change the change's key
     *
     * @throws OrderNotFound
     * @throws OrderRuleViolation    for an order not on hold
     * @throws CheckoutRuleViolation for a change the order does not have, or one that is not the shop's or an add-on's
     */
    public function removeAdjustment(int $orderId, string $change, ?int $userId): OrderView
    {
        $order = $this->orderOnHold($orderId);
        $removed = array_values(array_filter($order->priceChanges, static fn(PriceChangeView $made): bool => $made->change === $change && $made->removable))[0] ?? null;
        if ($removed === null) {
            throw new CheckoutRuleViolation('The order has no such change to its price; coupons go with their codes.', 'orillacart_unknown_price_change');
        }
        $this->reprice($order, $this->request($order)->withoutChange($change), $userId);
        $this->orders->addNote($orderId, new AddOrderNote(\sprintf('The change "%s" to the price was taken off.', $removed->label)), $userId);

        return $this->orders->order($orderId);
    }

    /**
     * Adds a price of its own to an order on hold, the shop's: gift wrapping, so much each. It prices the order
     * again, its taxes too.
     *
     * @throws OrderNotFound
     * @throws OrderRuleViolation for an order not on hold
     */
    public function addCharge(int $orderId, AddOrderCharge $command, ?int $userId): OrderView
    {
        $order = $this->orderOnHold($orderId);
        $this->reprice($order, $this->request($order)->plusCharge(['label' => trim($command->label), 'amount' => $command->amount, 'quantity' => $command->quantity, 'taxable' => $command->taxable, 'tax_group_id' => $command->taxGroupId, 'source' => Charge::SHOP, 'given' => true]), $userId);
        $this->orders->addNote($orderId, new AddOrderNote(\sprintf('%s added: %d × %s %s.', trim($command->label), $command->quantity, $command->amount, $order->currency)), $userId);

        return $this->orders->order($orderId);
    }

    /**
     * Takes a charge the shop added off an order on hold, by its place in the order; an add-on's stays.
     *
     * @throws OrderNotFound
     * @throws OrderRuleViolation    for an order not on hold
     * @throws CheckoutRuleViolation for a place that is not one of the shop's charges
     */
    public function removeCharge(int $orderId, int $position, ?int $userId): OrderView
    {
        $order = $this->orderOnHold($orderId);
        $removed = array_find($order->charges, static fn(OrderLineView $line): bool => $line->position === $position && ($line->charge['source'] ?? null) === Charge::SHOP);
        if ($removed === null) {
            throw new CheckoutRuleViolation('The order has no charge of the shop\'s there; an add-on\'s charges go with what they came with.', 'orillacart_unknown_charge');
        }
        $this->reprice($order, $this->request($order)->withoutCharge($position), $userId);
        $this->orders->addNote($orderId, new AddOrderNote(\sprintf('%s was taken off.', $removed->name)), $userId);

        return $this->orders->order($orderId);
    }

    /**
     * Prices the order again as the request says, all at once or not at all: its stock and its coupons' uses are
     * let go of, then taken again as priced. Retried whole on a deadlock: it builds what it saves from the request.
     *
     * @param string|null $pickupPoint another office or locker the shop chose; null keeps the order's
     */
    private function reprice(OrderView $order, PricingRequest $request, ?int $userId, ?string $pickupPoint = null): OrderView
    {
        $orderId = $order->number;
        $shippingAddress = $order->shippingAddress ?? $order->billing;
        $point = $pickupPoint ?? $order->pickupPointId;
        // The couriers and the tax service are asked before the transaction, never in it (design 79): priced here,
        // refused here for what it refuses, and priced in the transaction from their answers alone. How much stock
        // there is for it is decided there, once the order has let go of its own.
        $answers = OutsideAnswers::gathering();
        $request = $request->answeredBy($answers);
        $first = $this->pricing->price($request);
        $this->pricing->pickupPoint($first, $shippingAddress->country, $shippingAddress->postcode, $point);
        $answers->seal();
        $taking = $this->orderLines->stockOf($first);

        // Priced in the customer's language, so the order's lines read as theirs did (design 51). The rows are
        // locked as checkout locks them: the order, the stock (its own and what it will take, at once), the
        // customer's turn at a first order, the coupons; two at once wait for each other, and a deadlock with
        // other work is tried again (PLAN 1146).
        return $this->languages->in($order->locale, fn(): OrderView => $this->transactions->runRetrying(function () use ($order, $orderId, $request, $shippingAddress, $userId, $point, $taking): OrderView {
            // The order read again, locked at this first read in the transaction (PLAN 1127): what was priced above
            // came from a copy read before it, which another change may have overtaken while this one waited.
            $current = $this->orderOnHold($orderId);
            if (json_encode($this->request($current), JSON_THROW_ON_ERROR) !== json_encode($this->request($order), JSON_THROW_ON_ERROR)) {
                throw new ChangedMeanwhile();
            }
            $order = $current;
            $this->orders->releaseStock($orderId, $taking);
            $this->discounts->lockFor(array_map(static fn(OrderDiscountView $discount): string => $discount->code, $order->discounts), $order->customerId, $order->email);
            // In the order's currency, with its own automatic discounts: not ones the shop started since. Its own
            // coupons' uses do not count against their limits (Discounts::apply()).
            $priced = $this->pricing->price($request);
            if ($priced['needs_shipping'] && $priced['chosen']?->id !== $request->shippingOption) {
                throw new CheckoutRuleViolation($priced['options'] === [] ? 'The order cannot be shipped to its address.' : 'Choose how the order ships.', 'orillacart_shipping_required');
            }
            $bill = $priced['bill'];
            // The order keeps its office or locker unless the shop chose another.
            $chosenPoint = $this->pricing->pickupPoint($priced, $shippingAddress->country, $shippingAddress->postcode, $point);
            // The new items' stock taken, then the coupons counted again.
            $lines = $this->orderLines->orderLines($priced);
            $this->discounts->redeemAgain($orderId, $priced['discounts']->coupons, $order->customerId, $order->email);
            foreach ($priced['discounts']->refused as $code => $reason) {
                $this->orders->addNote($orderId, new AddOrderNote(\sprintf('The code %s no longer applies, so the order lost it: %s', $code, $reason)), $userId);
            }
            $kept = array_map(static fn(AppliedCoupon $coupon): string => $coupon->code, $priced['discounts']->coupons);
            foreach ($order->discounts as $discount) {
                if ($discount->automatic && !\in_array($discount->code, $kept, true)) {
                    $this->orders->addNote($orderId, new AddOrderNote(\sprintf('The automatic discount %s no longer applies to the items, so the order lost it.', $discount->description === '' ? $discount->code : $discount->description)), $userId);
                }
            }

            return $this->orders->replaceItems($orderId, new NewOrderItems(
                $lines,
                $this->pricing->shipping($priced, $chosenPoint),
                $priced['needs_shipping'] ? $shippingAddress : null,
                (string) $bill->total(),
                $bill->includesTax(),
                $this->pricing->exemption($priced),
                $this->pricing->taxProvider($priced),
                $priced['import']->scheme,
                $priced['import']->charges ? $priced['import']->number : null,
            ), $userId);
        }));
    }

    /** The order as kept, priced again: its answers read as the form sent them (PLAN 1130). */
    private function request(OrderView $order): PricingRequest
    {
        return PricingRequest::forOrder($order, $this->fields->keptValues($order->fields));
    }

    /**
     * @throws OrderNotFound
     * @throws OrderRuleViolation for an order not on hold
     */
    private function orderOnHold(int $orderId): OrderView
    {
        // In the words the customer read: kept answers stay theirs, and the shop's are kept beside them again.
        $order = $this->orders->inCustomerWords($orderId);
        if ($order->status !== 'on_hold') {
            throw new OrderRuleViolation('Only orders on hold can change their items; order #%1$d is %2$s.', 'orillacart_order_not_editable', values: [$orderId, str_replace('_', ' ', $order->status)]);
        }

        return $order;
    }
}
