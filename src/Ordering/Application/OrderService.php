<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Application;

use OrillaCart\Catalog\Application\Dto\QuotedDownload;
use OrillaCart\Customers\Application\Dto\LifetimeValueView;
use OrillaCart\Inventory\Application\Dto\StockItemRef;
use OrillaCart\Inventory\Application\Dto\StockNote;
use OrillaCart\Inventory\Application\Dto\TakenStock;
use OrillaCart\Inventory\Application\StockService;
use OrillaCart\Inventory\Domain\StockReason;
use OrillaCart\Ordering\Application\Dto\AddOrderNote;
use OrillaCart\Ordering\Application\Dto\AdjustmentView;
use OrillaCart\Ordering\Application\Dto\ChangeDownloadAllowance;
use OrillaCart\Ordering\Application\Dto\ChangeOrderContact;
use OrillaCart\Ordering\Application\Dto\ChangeOrderStatus;
use OrillaCart\Ordering\Application\Dto\LineTaxView;
use OrillaCart\Ordering\Application\Dto\NewOrder;
use OrillaCart\Ordering\Application\Dto\NewOrderItems;
use OrillaCart\Ordering\Application\Dto\NewOrderLine;
use OrillaCart\Ordering\Application\Dto\NewShipping;
use OrillaCart\Ordering\Application\Dto\OrderFacetsView;
use OrillaCart\Ordering\Application\Dto\OrderFieldView;
use OrillaCart\Ordering\Application\Dto\OrderLineView;
use OrillaCart\Ordering\Application\Dto\OrderPageView;
use OrillaCart\Ordering\Application\Dto\OrderQuery;
use OrillaCart\Ordering\Application\Dto\OrderSummaryView;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Ordering\Domain\Charge;
use OrillaCart\Ordering\Domain\DeliveryChoice;
use OrillaCart\Ordering\Domain\Event\OrderAnonymised;
use OrillaCart\Ordering\Domain\Event\OrderCancelling;
use OrillaCart\Ordering\Domain\Event\OrderChanged;
use OrillaCart\Ordering\Domain\Event\OrderDeleted;
use OrillaCart\Ordering\Domain\Event\OrderDeleting;
use OrillaCart\Ordering\Domain\Event\OrderMarkingPaid;
use OrillaCart\Ordering\Domain\Event\OrderNeedsAttention;
use OrillaCart\Ordering\Domain\Event\OrderNoteAdded;
use OrillaCart\Ordering\Domain\Event\OrderPlaced;
use OrillaCart\Ordering\Domain\Event\OrderPlacing;
use OrillaCart\Ordering\Domain\Event\OrderReaddressing;
use OrillaCart\Ordering\Domain\Event\OrderRepricing;
use OrillaCart\Ordering\Domain\FieldAnswer;
use OrillaCart\Ordering\Domain\GivenBy;
use OrillaCart\Ordering\Domain\ItemsPriced;
use OrillaCart\Ordering\Domain\KeptBy;
use OrillaCart\Ordering\Domain\LineDownload;
use OrillaCart\Ordering\Domain\LineDraft;
use OrillaCart\Ordering\Domain\LineTax;
use OrillaCart\Ordering\Domain\LineType;
use OrillaCart\Ordering\Domain\Order;
use OrillaCart\Ordering\Domain\OrderDraft;
use OrillaCart\Ordering\Domain\OrderNote;
use OrillaCart\Ordering\Domain\OrderNotFound;
use OrillaCart\Ordering\Domain\OrderRepository;
use OrillaCart\Ordering\Domain\OrderRuleViolation;
use OrillaCart\Ordering\Domain\OrderSearch;
use OrillaCart\Ordering\Domain\OrderSeek;
use OrillaCart\Ordering\Domain\OrderStatus;
use OrillaCart\Ordering\Domain\PriceAdjustment;
use OrillaCart\Ordering\Domain\ShippingChoice;
use OrillaCart\Ordering\Domain\StatusMove;
use OrillaCart\Ordering\Domain\TakenItem;
use OrillaCart\Settings\Application\ShopCalendar;
use OrillaCart\Shared\Domain\Money;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Domain\ShopTime;
use OrillaCart\Shared\Domain\TaxJurisdiction;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Shared\Privacy\PersonalDataErasers;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Recording placed orders, reading them, and the shop's own changes to them: status, contact, customer, notes,
 * items, erasure. Their money is OrderPayments', what is given back OrderRefunds'. Every change runs through
 * OrderChanges: one transaction with the order's row locked, so the stock it gives back, the coupon uses it
 * releases, its history and its events stand or fall together, and two changes of one order (a webhook and the
 * shop, say) wait for each other.
 */
final readonly class OrderService
{
    /** How long an order is left as it is before a manager erases its customer by hand. */
    public const int QUIET_DAYS = 30;

    public function __construct(
        private OrderRepository $orders,
        private StockService $stock,
        private EventDispatcherInterface $events,
        private ClockInterface $clock,
        private OrderChanges $changes,
        private Transactions $transactions,
        private ReceiptLinks $receipts,
        private OrderLookups $lookups,
        // Asked for, with no default: an order service built without the erasers would erase from orders only.
        private PersonalDataErasers $erasers,
        private ShopCalendar $calendar,
        private PaidOnWord $paidOnWord,
    ) {}

    /** The shop's zone: text without a zone is read in it (design 79, "Time"). */
    private function zone(): \DateTimeZone
    {
        return $this->calendar->timezone();
    }

    public function place(NewOrder $command): OrderView
    {
        return $this->transactions->run(fn(): OrderView => $this->placed($command));
    }

    private function placed(NewOrder $command): OrderView
    {
        $order = new Order(new OrderDraft(
            $command->customerId,
            $command->email,
            OrderAddresses::address($command->billing),
            ($command->shippingAddress === null ? null : OrderAddresses::address($command->shippingAddress)),
            self::lineDrafts($command->lines),
            self::shippingChoice($command->shipping),
            Money::of($command->total),
            $command->currency,
            $command->paymentGateway,
            $command->paymentName,
            $command->paymentNote,
            $command->note,
            $this->clock->now(),
            array_map(static fn(OrderFieldView $field): FieldAnswer => $field->toAnswer(), $command->fields),
            $command->pricesIncludeTax,
            $command->vatNumber,
            $command->reverseCharge,
            $command->locale,
            $command->deliveryDate === null ? null : new DeliveryChoice(ShopTime::day($command->deliveryDate, $this->zone()), $command->deliverySlot, $command->deliveryKey),
            $command->taxExemption,
            $command->taxProvider,
            $command->importScheme,
            $command->importNumber,
            $command->shopCurrency,
            $command->exchangeRate,
            $command->buyerReference,
            $command->shopPaymentName,
            $command->shopFields,
            $command->downloadsNow,
        ));
        $order->record('Order placed.', $this->clock->now());
        if ($command->downloadsNow) {
            $order->record('The customer asked for the downloads at once, and accepted that they lose the right to withdraw from a download once they start it.', $this->clock->now());
        }
        if ($command->test) {
            $order->markAsTest();
            $order->record('A test order: it is not emailed and not counted.', $this->clock->now());
        }
        if ($command->callerKey !== null) {
            $order->placedByCaller($command->callerKey);
        }
        $this->orders->save($order);
        $this->stock->record(self::takenOf($command->lines), new StockNote(StockReason::Sale, $order->id()));
        $this->events->dispatch(new OrderPlacing($order->id()));
        $this->events->dispatch(new OrderPlaced($order->id()));

        return $this->changes->view($order);
    }

    /**
     * The receipt of an order, for whoever holds a link to it the shop made.
     *
     * @throws OrderNotFound      for a link the shop never made, or an order deleted since
     * @throws ReceiptLinkExpired for a link too old: a new one goes to the order's email
     */
    public function byReceipt(#[\SensitiveParameter] string $token): OrderView
    {
        [$number, $expired] = $this->receipts->read($token) ?? throw new OrderNotFound();
        if ($expired) {
            throw new ReceiptLinkExpired();
        }

        // As the customer sees it: without the shop's own notes.
        return $this->changes->view($this->changes->get($number));
    }

    /**
     * An order as the shop sees it, with all its notes.
     *
     * @throws OrderNotFound
     */
    public function order(int $id): OrderView
    {
        return $this->changes->view($this->changes->get($id), true);
    }

    /**
     * What moving the order to the status would do, as changeStatus() would do it: for telling of it first.
     *
     * @throws OrderNotFound
     */
    public function statusMove(int $id, OrderStatus $to): StatusMove
    {
        return $this->changes->get($id)->move($to);
    }

    /**
     * An order as the shop sees it, in the words the customer read (design 51): for what the shop sends them, its
     * emails and invoices.
     *
     * @throws OrderNotFound
     */
    public function inCustomerWords(int $id): OrderView
    {
        return $this->changes->view($this->changes->get($id), true, false);
    }

    /**
     * How many orders each customer has, for a list of customers, in one query.
     *
     * @param list<int> $customerIds
     *
     * @return array<int, int> by customer id; 0 for those without orders
     */
    public function orderCounts(array $customerIds): array
    {
        return $this->orders->countByCustomers($customerIds) + array_fill_keys($customerIds, 0);
    }

    /**
     * Customers' lifetime value in the shop's currency: one query for them all.
     *
     * @param list<int> $customerIds
     *
     * @return array<int, LifetimeValueView> by customer id, for each of them
     */
    public function lifetimeValues(array $customerIds, string $currency, int $decimals): array
    {
        $spend = $this->orders->spendByCustomers($customerIds, $currency);
        $values = [];
        foreach ($customerIds as $id) {
            $of = $spend[$id] ?? ['paid_orders' => 0, 'paid' => '0', 'refunded' => '0', 'first' => null, 'last' => null];
            $spent = Money::of($of['paid'])->subtract(Money::of($of['refunded']))->atLeastZero();
            $values[$id] = new LifetimeValueView(
                $currency,
                (string) $spent->rounded($decimals),
                $of['paid_orders'],
                (string) $spent->proportion(Money::of('1'), Money::of((string) max(1, $of['paid_orders'])))->rounded($decimals),
                $of['first']?->format(\DATE_ATOM),
                $of['last']?->format(\DATE_ATOM),
            );
        }

        return $values;
    }

    /**
     * An order of a customer, as they see it; another customer's order is not found.
     *
     * @throws OrderNotFound
     */
    public function customerOrder(int $customerId, int $id): OrderView
    {
        $order = $this->changes->get($id);
        if ($order->customerId() !== $customerId) {
            throw new OrderNotFound();
        }

        return $this->changes->view($order);
    }

    /**
     * A tax service recorded the order's sale under its reference, for later refunds.
     *
     * @throws OrderNotFound
     */
    public function taxRecorded(int $number, string $provider, string $reference): void
    {
        $this->transactions->run(function () use ($number, $provider, $reference): void {
            $order = $this->orders->find($number, true) ?? throw new OrderNotFound();
            $order->taxRecorded($provider, $reference);
            $order->record(\sprintf('The tax service %s recorded the sale as %s.', $provider, $reference), $this->clock->now());
            $this->orders->save($order);
        });
    }

    /**
     * Records where an order came from (OrderSource), once: an order that has a source keeps it.
     *
     * @throws OrderNotFound
     * @throws \InvalidArgumentException for a kind or a name that is not written as one
     */
    public function cameFrom(int $id, string $kind, string $name): void
    {
        $this->transactions->run(function () use ($id, $kind, $name): void {
            $order = $this->orders->find($id, true) ?? throw new OrderNotFound();
            $order->cameFrom($kind, $name);
            $this->orders->save($order);
        });
    }

    /**
     * The choices the shop's order filters offer.
     */
    public function facets(): OrderFacetsView
    {
        $facets = $this->orders->facets();
        $has = [
            ['value' => OrderSearch::GIFT_CARD, 'label' => 'Paid with a gift card'],
            ['value' => OrderSearch::BACKORDER, 'label' => 'Backordered items'],
            ['value' => OrderSearch::PERSONALISED, 'label' => 'Personalised items'],
            ['value' => OrderSearch::CUSTOMER_NOTE, 'label' => 'A note from the customer'],
            ['value' => OrderSearch::DOWNLOADS, 'label' => 'Downloads'],
        ];
        foreach ([...$this->lookups->marks(), ...$this->lookups->addOnFilters()] as $key => $label) {
            $has[] = ['value' => $key, 'label' => $label];
        }

        return new OrderFacetsView($facets['shipping'], $facets['countries'], $facets['currencies'], $has, $facets['sources']);
    }

    /**
     * @param bool $forShop the shop's list, which marks orders it has to look at, and finds them by what other
     *                      areas keep (tracking, invoice and coupon numbers)
     */
    public function orders(OrderQuery $query, bool $forShop = false): OrderPageView
    {
        [$orders, $total] = $this->orders->searchPage($this->search($query, $forShop), $this->seek($query), $query->perPage);

        return new OrderPageView(array_map(static fn(Order $order): OrderSummaryView => OrderSummaryView::fromOrder($order, $forShop), $orders), $total, $query->page, max(1, (int) ceil($total / $query->perPage)));
    }

    /**
     * Where the page starts: after or before an order the list showed, when it still is; else by its number.
     */
    private function seek(OrderQuery $query): OrderSeek
    {
        $anchor = $query->after ?? $query->before;
        $order = $anchor === null ? null : $this->orders->find($anchor);

        return match (true) {
            $order === null => OrderSeek::page($query->page),
            $query->after !== null => OrderSeek::after($order),
            default => OrderSeek::before($order),
        };
    }

    /**
     * What the list asks the orders for: its filters as the records search them, for orders() and for an export
     * that walks every match.
     *
     * @param bool $forShop as orders() has it
     */
    public function search(OrderQuery $query, bool $forShop = false): OrderSearch
    {
        $search = $query->search === null || trim($query->search) === '' ? null : trim($query->search);
        // Orders keep when they were placed in UTC.
        $moment = fn(?string $at): ?\DateTimeImmutable => $at === null ? null : ShopTime::moment($at, $this->zone());
        $date = fn(?string $day): ?\DateTimeImmutable => $day === null ? null : ShopTime::day($day, $this->zone());
        $has = $query->has();
        $addOnFilters = $forShop ? $this->lookups->addOnFilters() : [];
        $markedIds = [];
        foreach (array_diff($has, OrderSearch::FACTS, array_keys($addOnFilters)) as $mark) {
            // A mark no area gives finds nothing.
            $markedIds[] = $this->lookups->marked($mark) ?? [];
        }
        return new OrderSearch(
            statuses: array_map(OrderStatus::from(...), $query->statuses()),
            text: $search,
            customerId: $query->customerId,
            attentionOnly: $forShop && $query->attention,
            placedFrom: $moment($query->placedFrom),
            placedBefore: $moment($query->placedBefore),
            gateway: $query->payment,
            minTotal: $query->minTotal === null ? null : Money::of($query->minTotal),
            maxTotal: $query->maxTotal === null ? null : Money::of($query->maxTotal),
            who: $query->placedBy,
            sortBy: $query->orderBy,
            ascending: $query->order === 'asc',
            foundIds: $search === null || !$forShop ? [] : $this->lookups->ordersMatching($search),
            paid: $query->paid,
            shipped: $query->shipped === null ? null : $query->shipped === 'yes',
            shippingName: $query->shipping,
            country: $query->country,
            deliveryFrom: $date($query->deliveryFrom),
            deliveryUntil: $date($query->deliveryUntil),
            facts: array_values(array_intersect($has, OrderSearch::FACTS)),
            markedIds: $markedIds,
            currency: $query->currency,
            addOnMarks: array_values(array_intersect($has, array_keys($addOnFilters))),
            test: $query->test === null ? null : $query->test === 'yes',
            source: $forShop ? $query->source : null,
        );
    }

    /**
     * Erases the customer from the order, as a privacy request asks; the books keep what they must (see
     * Order::anonymise()).
     *
     * By hand, without a privacy request the person confirmed, an order is erased only once it has been left as
     * it is for QUIET_DAYS: the change log keeps what a manager changed on an order until the order is erased, and
     * a change made just before (a new email for its downloads, then the order cancelled) stays to be seen for that
     * long whatever is done to the order after.
     *
     * @param \DateTimeImmutable|null $openUnlessPlacedBefore by hand: an order still open (not completed,
     *                                                      cancelled, refunded or failed) placed since then is
     *                                                      refused, and so is any order changed in the last
     *                                                      QUIET_DAYS
     *
     * @throws OrderNotFound
     * @throws OrderRuleViolation
     */
    public function anonymise(int $id, ?int $userId, ?\DateTimeImmutable $openUnlessPlacedBefore = null): OrderView
    {
        return $this->changes->changing($id, function (Order $order) use ($userId, $openUnlessPlacedBefore): OrderView {
            if ($openUnlessPlacedBefore !== null && $order->anonymisedAt() === null) {
                if (!self::settled($order->status()) && $order->placedAt() >= $openUnlessPlacedBefore) {
                    throw new OrderRuleViolation('Order #%d is still open: erase its customer once it is completed, cancelled, refunded or failed.', 'orillacart_order_open', values: [$order->id()]);
                }
                $quietSince = $this->clock->now()->modify('-' . self::QUIET_DAYS . ' days');
                // Each change to an order leaves a note: its status, its customer's details, its items, a payment.
                $notes = $order->notes();
                $last = $notes === [] ? $order->placedAt() : max(array_map(static fn(OrderNote $note): \DateTimeImmutable => $note->createdAt(), $notes));
                if ($last > $quietSince) {
                    throw new OrderRuleViolation('Order #%d changed in the last %d days: erase its customer once it has been left as it is that long.', 'orillacart_order_recent', values: [$order->id(), self::QUIET_DAYS]);
                }
            }
            $email = $order->email();
            if ($order->anonymise($this->clock->now())) {
                $order->record('The customer\'s details were erased, as a privacy request asked.', $this->clock->now(), $userId);
                $this->orders->save($order);
                $this->erasers->erasedFromOrder($order->id(), $email);
                $this->events->dispatch(new OrderAnonymised($order->id(), $email));
                $this->events->dispatch(new OrderChanged($order->id()));
            }

            return $this->changes->view($order, true);
        });
    }

    /**
     * The ids of the first orders of a person, by their email or their account, without reading the orders: for
     * changing each, read first under its lock (PLAN 1127).
     *
     * @return list<int>
     */
    public function idsOfPerson(string $email, ?int $customerId, int $limit): array
    {
        return $this->orders->idsOfPerson($email, $customerId, 0, $limit);
    }

    /**
     * A page of a person's orders, by their email or their account, for a privacy export.
     *
     * @return list<OrderView>
     */
    public function ofPerson(string $email, ?int $customerId, int $page, int $perPage): array
    {
        return array_map(fn(Order $order): OrderView => $this->changes->view($order, true), $this->orders->ofPerson($email, $customerId, ($page - 1) * $perPage, $perPage));
    }

    /**
     * Flags the order for the shop to look at, whatever its status, and tells the shop.
     *
     * @throws OrderNotFound
     */
    public function needsAttention(int $id, string $reason): void
    {
        $this->changes->changing($id, function (Order $order) use ($reason): void {
            // Flagged already for something else: the shop still reads this in the history.
            $flagged = $order->needsAttention($reason, $this->clock->now());
            // It may quote the customer: what they ask, whose address an email could not reach.
            $order->addNote($reason, false, $this->clock->now());
            $this->orders->save($order);
            if ($flagged) {
                $this->events->dispatch(new OrderNeedsAttention($order->id(), trim($reason)));
            }
        });
    }

    /**
     * The shop looked at what the order needed attention for.
     *
     * @throws OrderNotFound
     */
    public function attended(int $id, ?int $userId): OrderView
    {
        return $this->changes->changing($id, function (Order $order) use ($userId): OrderView {
            $reason = $order->attention();
            if ($order->attended()) {
                $order->record('Marked as handled.', $this->clock->now(), $userId, (string) $reason);
                $this->orders->save($order);
                $this->events->dispatch(new OrderChanged($order->id()));
            }

            return $this->changes->view($order, true);
        });
    }

    /**
     * A note of the shop's own workings, for the customer to see too when they should: a sentence that names nobody,
     * with what somebody else said of it apart (Order::record()).
     *
     * @throws OrderNotFound
     */
    public function note(int $id, string $sentence, ?int $userId = null, string $words = '', bool $forCustomer = false): void
    {
        $this->changes->changing($id, function (Order $order) use ($sentence, $userId, $words, $forCustomer): void {
            $note = $order->record($sentence, $this->clock->now(), $userId, $words, $forCustomer);
            $this->orders->save($order);
            $this->events->dispatch(new OrderNoteAdded($order->id(), $note->text(), $forCustomer, $note->id()));
        });
    }

    /**
     * @throws OrderNotFound
     */
    public function cancel(int $id, string $note = ''): void
    {
        $this->changes->changing($id, function (Order $order) use ($note): void {
            $previous = $order->status();
            $this->changes->changed($order, $previous, $order->cancel(), $note);
        });
    }

    /**
     * Why the order may not be recorded as paid on this person's word (PaidOnWord), or on nobody's; null when it
     * may. A test order pays for nothing and makes nothing.
     *
     * @throws OrderNotFound
     */
    public function paidOnWordRefusal(int $id, ?int $userId): ?string
    {
        $order = $this->order($id);

        return $order->test ? null : $this->paidOnWord->refusal(array_map(static fn(OrderLineView $line): int => $line->productId, $order->lines), $userId);
    }

    /**
     * The shop moves an order along from its admin screen.
     *
     * @param string $sentence the shop's own, of what brought it; the command's note is what somebody wrote
     *
     * @throws OrderNotFound
     * @throws RuleViolation for a move the order's status does not allow, or a cancelling refused (OrderCancelling)
     */
    public function changeStatus(int $id, ChangeOrderStatus $command, ?int $userId, string $sentence = ''): OrderView
    {
        return $this->changes->changing($id, function (Order $order) use ($command, $userId, $sentence): OrderView {
            $previous = $order->status();
            $to = OrderStatus::from($command->status);
            // Asked before anything changes, and only of a move the order allows.
            if ($to === OrderStatus::Cancelled && $order->move($to)->allowed) {
                $this->events->dispatch(new OrderCancelling($order->id()));
            }
            $move = $order->move($to);
            $refusal = $move->allowed && $move->recordsPayment ? $this->paidOnWordRefusal($order->id(), $userId) : null;
            if ($refusal !== null) {
                throw new OrderRuleViolation($refusal, 'orillacart_not_paid_on_word');
            }
            $transactionId = null;
            if ($move->allowed && $move->recordsPayment) {
                $paying = new OrderMarkingPaid($order->id());
                $this->events->dispatch($paying);
                $transactionId = $paying->transactionId;
            }
            $taken = $order->moveTo($to, $this->clock->now(), $transactionId);
            if (trim($command->note) !== '') {
                $order->addNote($command->note, false, $this->clock->now(), $userId);
            }
            $this->changes->changed($order, $previous, $taken, $sentence, $userId);

            return $this->changes->view($order, true);
        });
    }

    /**
     * @throws OrderNotFound
     * @throws OrderRuleViolation
     */
    public function changeContact(int $id, ChangeOrderContact $command, ?int $userId): OrderView
    {
        return $this->changes->changing($id, function (Order $order) use ($command, $userId): OrderView {
            $shippingAddress = ($command->shippingAddress === null ? null : OrderAddresses::address($command->shippingAddress));
            // Asked before anything changes: a shipment booked to the old address refuses it.
            if ($order->shipsElsewhere($shippingAddress)) {
                $this->events->dispatch(new OrderReaddressing($order->id()));
            }
            $order->changeContact($command->email, OrderAddresses::address($command->billing), $shippingAddress);
            $order->answer($command->fields);
            $order->record('The customer\'s details were changed.', $this->clock->now(), $userId);
            $this->orders->save($order);
            $this->events->dispatch(new OrderChanged($order->id()));

            return $this->changes->view($order, true);
        });
    }

    /**
     * A note somebody wrote: it goes when the customer is erased (design 95).
     *
     * @throws OrderNotFound
     */
    public function addNote(int $id, AddOrderNote $command, ?int $userId): OrderView
    {
        return $this->changes->changing($id, function (Order $order) use ($command, $userId): OrderView {
            $note = $order->addNote($command->text, $command->forCustomer, $this->clock->now(), $userId);
            $this->orders->save($order);
            $this->events->dispatch(new OrderNoteAdded($order->id(), trim($command->text), $command->forCustomer, $note->id()));

            return $this->changes->view($order, true);
        });
    }

    /**
     * Moves the order to a customer's account, or makes it a guest's order; the history says so.
     *
     * @throws OrderNotFound
     */
    public function changeCustomer(int $id, ?int $customerId, ?int $userId): OrderView
    {
        return $this->changes->changing($id, function (Order $order) use ($customerId, $userId): OrderView {
            if ($order->customerId() !== $customerId) {
                $order->changeCustomer($customerId);
                $order->record(
                    $customerId === null ? 'Made a guest order.' : \sprintf('Moved to the account of customer #%d.', $customerId),
                    $this->clock->now(),
                    $userId,
                );
                $this->orders->save($order);
                $this->events->dispatch(new OrderChanged($order->id()));
            }

            return $this->changes->view($order, true);
        });
    }

    /**
     * The customer's account was deleted: their orders stay, as guest orders under the email they gave.
     *
     * @return int how many orders changed
     */
    public function forgetCustomer(int $customerId): int
    {
        $changed = 0;
        do {
            // Their ids, not the orders: each is read first under its lock (PLAN 1127).
            $orders = $this->orders->idsOfPerson(null, $customerId, 0, 100);
            foreach ($orders as $orderId) {
                $this->changes->changing($orderId, function (Order $order) use ($customerId): void {
                    $order->changeCustomer(null);
                    $order->record(\sprintf('Made a guest order: the account of customer #%d was deleted.', $customerId), $this->clock->now());
                    $this->orders->save($order);
                    $this->events->dispatch(new OrderChanged($order->id()));
                });
                ++$changed;
            }
        } while ($orders !== []);

        return $changed;
    }

    /**
     * Changes how many times, and until when, the buyer may download one of the order's files.
     *
     * @throws OrderNotFound   also for a download the order does not have
     * @throws OrderRuleViolation
     */
    public function changeDownloadAllowance(int $id, int $grantId, ChangeDownloadAllowance $command, ?int $userId): OrderView
    {
        return $this->changes->changing($id, function (Order $order) use ($grantId, $command, $userId): OrderView {
            foreach ($order->grants() as $grant) {
                if ($grant->id() === $grantId) {
                    // The last day the buyer may download, in the shop's calendar: until the end of that day there.
                    $expires = $command->expiresAt === null ? null : ShopTime::moment($command->expiresAt . ' 23:59:59', $this->zone());
                    $grant->allow($command->remaining, $expires);
                    $order->record(
                        \sprintf('Downloads of %s: %s left, %s.', $grant->name(), $command->remaining ?? 'no limit', $command->expiresAt === null ? 'no end' : 'until ' . $command->expiresAt),
                        $this->clock->now(),
                        $userId,
                    );
                    $this->orders->save($order);

                    return $this->changes->view($order, true);
                }
            }

            throw new OrderNotFound();
        });
    }

    /**
     * The orders placed with the email by a guest: those a new account of the email takes.
     *
     * @return list<int>
     */
    public function guestOrdersOf(string $email): array
    {
        // Their ids, not the orders: whoever gives them to the account reads each first under its lock (PLAN 1127).
        $ids = [];
        for ($offset = 0; ; $offset += 100) {
            $found = $this->orders->idsOfPerson($email, null, $offset, 100, guestsOnly: true);
            array_push($ids, ...$found);
            if (\count($found) < 100) {
                return $ids;
            }
        }
    }

    /**
     * A customer who made an account after ordering gets the order in their account.
     *
     * @throws OrderNotFound
     */
    public function giveTo(int $id, int $customerId): void
    {
        $this->changes->changing($id, function (Order $order) use ($customerId): void {
            $order->belongTo($customerId);
            $this->orders->save($order);
            $this->events->dispatch(new OrderChanged($order->id()));
        });
    }

    /**
     * Deletes an order for good: only one that was cancelled or failed, so its stock is back already. One that was
     * ever paid stays, since it has an invoice the books must keep; so does one another area still holds, such as
     * a payment open at its provider or a shipment booked (see OrderDeleting).
     *
     * @throws OrderNotFound
     * @throws RuleViolation for an order that must stay
     */
    public function delete(int $id): void
    {
        $this->changes->changing($id, function (Order $order) use ($id): void {
            if ($order->paidAt() !== null) {
                throw new OrderRuleViolation('Order #%d was paid: it stays, with its invoice, for the books.', 'orillacart_order_paid', values: [$id]);
            }
            if (!$order->status()->isCalledOff()) {
                throw new OrderRuleViolation('Order #%d is still open: cancel it first, then delete it.', 'orillacart_order_open', values: [$id]);
            }
            $this->events->dispatch(new OrderDeleting($id));
            $this->orders->remove($order);
            $this->events->dispatch(new OrderDeleted($id));
        });
    }

    /**
     * Removes a test order (design 62), whatever its status: the stock it holds comes back, paid or not, an unpaid one
     * is cancelled, then it goes with all it kept. A sale is never removed this way.
     *
     * @throws OrderNotFound
     * @throws OrderRuleViolation for an order that is not a test order
     */
    public function removeTest(int $id): void
    {
        // One transaction: an order another area keeps (a refund on its way, credit spent since) is not left cancelled.
        $this->transactions->run(fn() => $this->removeTestNow($id));
    }

    private function removeTestNow(int $id): void
    {
        $this->changes->changing($id, function (Order $order) use ($id): void {
            // The stock it still holds comes back whatever its payment (Order::stockHeld()): a paid one is never
            // cancelled, yet it goes. One shipped or completed keeps its stock as sold. Refused for a sale.
            $previous = $order->status();
            $held = $order->discardTest();
            if ($previous->holdsStock()) {
                // Unpaid, it is cancelled too, as any order is: its coupons' and gift cards' uses go back with it.
                $order->cancel();
                $this->changes->changed($order, $previous, [], 'Removed with the test data.');
            }
            $this->changes->giveBack($held, new StockNote(StockReason::Release, $id));
            $this->events->dispatch(new OrderDeleting($id, test: true));
            $this->orders->remove($order);
            $this->events->dispatch(new OrderDeleted($id, test: true));
        });
    }

    /**
     * The test orders' numbers, a page at a time (design 62).
     *
     * @return list<int>
     */
    public function testOrders(int $limit = 200, int $offset = 0): array
    {
        [$orders] = $this->orders->search(new OrderSearch(test: true), $offset, $limit);

        return array_map(static fn(Order $order): int => $order->id(), $orders);
    }

    /**
     * The unpaid orders on hold placed in the time given, with one of the payment methods: those to remind.
     *
     * @param list<string> $gateways
     *
     * @return list<int> their ids
     */
    public function unpaidOnHold(\DateTimeImmutable $placedFrom, \DateTimeImmutable $placedUntil, array $gateways): array
    {
        return $this->orders->unpaidOnHold($placedFrom, $placedUntil, $gateways);
    }

    /**
     * The delivery slot an order holds a place in, by its key ("5:morning") and day: none for an order without one,
     * and none for a test order, which takes no customer's place (design 62).
     *
     * @return array{key: string, day: \DateTimeImmutable}|null
     */
    public function deliveryHeld(int $id): ?array
    {
        // Read through the owner of an order's reads: locked in a transaction, as its change will lock it (PLAN 1127).
        try {
            $order = $this->changes->get($id);
        } catch (OrderNotFound) {
            $order = null;
        }
        $delivery = $order?->delivery();
        if ($order === null || $order->isTest() || $delivery?->key === null) {
            return null;
        }

        return ['key' => $delivery->key, 'day' => $delivery->date];
    }

    /**
     * The ids of the orders after the given id, in order: for going through every order a batch at a time.
     *
     * @return list<int>
     */
    public function ids(int $afterId, int $limit): array
    {
        return $this->orders->idsAfter($afterId, $limit);
    }

    /**
     * How many orders of the customer's account are on hold unpaid, waiting for a payment by one of the gateways:
     * each holds its stock until the money comes or the shop cancels it.
     *
     * @param list<string> $gateways
     */
    public function countUnpaidOnHold(int $customerId, array $gateways): int
    {
        return $gateways === [] ? 0 : $this->orders->countUnpaidOnHold($customerId, $gateways);
    }

    /**
     * How many guests' orders placed from one place (NewOrder::$callerKey) are on hold unpaid, waiting for a
     * payment by one of the gateways.
     *
     * @param list<string> $gateways
     */
    public function countUnpaidOnHoldOfCaller(string $callerKey, array $gateways): int
    {
        return $gateways === [] ? 0 : $this->orders->countUnpaidOnHoldOfCaller($callerKey, $gateways);
    }

    /**
     * Whether the customer, by account or by email, ordered before: an order that stands, not cancelled or failed.
     *
     * @param int|null $exceptOrderId an order not to count: the one being priced again
     */
    public function hasOrdered(?int $customerId, string $email, ?int $exceptOrderId = null, bool $current = false): bool
    {
        return $this->orders->hasStandingOrder($customerId, $email, $exceptOrderId, $current);
    }

    /**
     * Which of the products the customer paid for, by account or by email.
     *
     * @param list<int> $productIds
     *
     * @return list<int>
     */
    public function boughtProducts(?int $customerId, string $email, array $productIds): array
    {
        return $this->orders->boughtProducts($customerId, $email, $productIds);
    }

    /**
     * Frees the stock of an order on hold whose items the shop is about to change; replaceItems() takes the
     * new stock. Run both in one transaction.
     *
     * @param list<StockItemRef> $taking the items the order will take: their stock is locked with its own, in one
     *                                  order, as checkout locks it, before anything else is (PLAN 1146)
     *
     * @throws OrderNotFound
     * @throws OrderRuleViolation for an order not on hold
     */
    public function releaseStock(int $id, array $taking = []): void
    {
        $this->changes->changing($id, function (Order $order) use ($taking): void {
            $taken = $order->releaseStock();
            $this->stock->lock([...array_map(static fn(TakenItem $item): StockItemRef => StockItemRef::fromString($item->item), $taken), ...$taking]);
            $this->changes->giveBack($taken, new StockNote(StockReason::Release, $order->id()));
            $this->orders->save($order);
        });
    }

    /**
     * @throws OrderNotFound
     * @throws OrderRuleViolation for an order not on hold
     */
    public function replaceItems(int $id, NewOrderItems $command, ?int $userId): OrderView
    {
        return $this->changes->changing($id, fn(Order $order): OrderView => $this->itemsReplaced($order, $command, $userId));
    }

    private function itemsReplaced(Order $order, NewOrderItems $command, ?int $userId): OrderView
    {
        $this->events->dispatch(new OrderRepricing($order->id()));
        $before = (string) $order->total();
        $order->replaceItems(
            self::lineDrafts($command->lines),
            self::shippingChoice($command->shipping),
            ($command->shippingAddress === null ? null : OrderAddresses::address($command->shippingAddress)),
            new ItemsPriced(Money::of($command->total), $command->pricesIncludeTax, $command->taxExemption, $command->taxProvider, $command->importScheme, $command->importNumber),
        );
        $order->record(\sprintf('The items were changed; the total went from %s to %s %s.', $before, (string) $order->total(), $order->currency()), $this->clock->now(), $userId);
        $this->orders->save($order);
        $this->stock->record(self::takenOf($command->lines), new StockNote(StockReason::Sale, $order->id(), $userId));
        $this->events->dispatch(new OrderChanged($order->id()));

        return $this->changes->view($order, true);
    }

    /**
     * @param list<NewOrderLine> $lines
     *
     * @return list<LineDraft>
     */
    private static function lineDrafts(array $lines): array
    {
        return array_map(static fn(NewOrderLine $line): LineDraft => new LineDraft(
            $line->productId,
            $line->variationId,
            $line->optionIds,
            $line->options,
            $line->name,
            $line->sku,
            $line->quantity,
            Money::of($line->unitPrice),
            Money::of($line->total),
            array_map(static fn(LineTaxView $tax): LineTax => new LineTax($tax->name, $tax->percent, new TaxJurisdiction($tax->country, $tax->region, $tax->level, $tax->code, $tax->jurisdiction), Money::of($tax->taxable), Money::of($tax->amount), $tax->compound, $tax->exempt), $line->taxes),
            $line->ships,
            array_map(static fn(TakenStock $taken): TakenItem => new TakenItem($taken->item, $taken->stockroomId, $taken->quantity), $line->taken),
            array_map(static fn(QuotedDownload $file): LineDownload => new LineDownload($file->fileId, $file->name, $file->storageKey, $file->mimeType), $line->downloads),
            $line->downloadLimit,
            $line->downloadExpiryDays,
            $line->backordered,
            $line->backorderShown,
            array_map(static fn(AdjustmentView $adjustment): PriceAdjustment => new PriceAdjustment($adjustment->kind, $adjustment->source, $adjustment->label, Money::of($adjustment->amount), $adjustment->scope, $adjustment->freeShipping, $adjustment->reason, $adjustment->change), $line->adjustments),
            $line->contents,
            $line->bundleChoices,
            $line->personalisation,
            LineType::from($line->type),
            $line->shopWords,
            $line->givenCode === null ? null : new GivenBy($line->givenCode, $line->givenDescription, $line->givenOwn),
            $line->addOnType === null ? null : new KeptBy($line->addOnType, $line->addOnLabel),
            $line->chargeSource === null ? null : new Charge($line->chargeSource, $line->chargeTaxable, $line->chargeTaxGroupId, $line->chargeFor),
            $line->priceSet,
        ), $lines);
    }

    private static function shippingChoice(?NewShipping $shipping): ?ShippingChoice
    {
        return $shipping === null ? null : new ShippingChoice($shipping->option, $shipping->carrier, $shipping->rate, $shipping->pickupPointId, $shipping->pickupPoint, $shipping->shopCarrier, $shipping->shopRate, $shipping->shopPickupPoint);
    }

    /**
     * Runs work about an order, such as another area's records of it, in one transaction with the order's row
     * locked: two requests about the same order then run one after the other.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     *
     * @throws OrderNotFound
     */
    public function whileLocked(int $id, \Closure $work): mixed
    {
        return $this->changes->changing($id, static fn(): mixed => $work());
    }

    /**
     * @param list<NewOrderLine> $lines
     *
     * @return list<TakenStock> what the lines took, as they were priced
     */
    private static function takenOf(array $lines): array
    {
        return array_merge(...array_map(static fn(NewOrderLine $line): array => $line->taken, $lines));
    }

    /** Whether nothing more happens to an order of the status: completed, cancelled, refunded, failed. */
    private static function settled(OrderStatus $status): bool
    {
        return $status === OrderStatus::Completed || $status->isClosed();
    }
}
