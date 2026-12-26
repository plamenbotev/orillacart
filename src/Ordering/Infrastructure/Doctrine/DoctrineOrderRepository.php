<?php

declare(strict_types=1);

namespace OrillaCart\Ordering\Infrastructure\Doctrine;

use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use OrillaCart\Catalog\Infrastructure\Doctrine\MarkRows;
use OrillaCart\Ordering\Domain\ChargeLine;
use OrillaCart\Ordering\Domain\DownloadGrant;
use OrillaCart\Ordering\Domain\MarkedOrder;
use OrillaCart\Ordering\Domain\Order;
use OrillaCart\Ordering\Domain\OrderFacet;
use OrillaCart\Ordering\Domain\OrderLine;
use OrillaCart\Ordering\Domain\OrderRepository;
use OrillaCart\Ordering\Domain\OrderSearch;
use OrillaCart\Ordering\Domain\OrderSeek;
use OrillaCart\Ordering\Domain\OrderSource;
use OrillaCart\Ordering\Domain\OrderStatus;
use OrillaCart\Shared\Domain\EmailAddress;
use OrillaCart\Shared\Persistence\Doctrine\LockedReads;
use OrillaCart\Shared\Persistence\FullTextQuery;

final readonly class DoctrineOrderRepository implements OrderRepository
{
    /** Near either end, reading a few extra rows costs less than asking for the page's numbers separately. */
    private const int READ_IDS_FIRST_AFTER = 100;

    /** The way an order ships as the shop names it: its own words where the customer read another language's. */
    private const string SHOP_SHIPPING = "COALESCE(JSON_VALUE(o.shopWords, '$.shipping_name'), o.shippingName)";

    public function __construct(private EntityManagerInterface $entityManager) {}

    /**
     * DQL has no JSON functions of its own; the shop's words are a JSON column. Named before a query that uses
     * them, not when the repository is made: that would start the database layer on every request that is only
     * handed the repository (PLAN 1026).
     */
    private function nameFunctions(): void
    {
        $this->entityManager->getConfiguration()->addCustomStringFunction(JsonValue::NAME, JsonValue::class);
        $this->entityManager->getConfiguration()->addCustomNumericFunction(MatchAgainst::NAME, MatchAgainst::class);
    }

    public function find(int $id, bool $lock = false): ?Order
    {
        return $lock ? LockedReads::find($this->entityManager, Order::class, $id) : $this->entityManager->find(Order::class, $id);
    }

    public function pendingPaymentSince(\DateTimeImmutable $before): array
    {
        /** @var list<Order> */
        return $this->entityManager->createQueryBuilder()
            ->select('o')
            ->from(Order::class, 'o')
            ->where('o.status = :status')
            ->andWhere('COALESCE(o.awaitingPaymentSince, o.placedAt) < :before')
            ->setParameter('status', OrderStatus::PendingPayment)
            ->setParameter('before', $before)
            ->orderBy('o.id')
            ->getQuery()
            ->getResult();
    }

    public function unpaidOnHold(\DateTimeImmutable $placedFrom, \DateTimeImmutable $placedUntil, array $gateways): array
    {
        if ($gateways === []) {
            return [];
        }

        $ids = $this->entityManager->createQueryBuilder()
            ->select('o.id')
            ->from(Order::class, 'o')
            ->where('o.status = :status')
            ->andWhere('o.paidAt IS NULL')
            ->andWhere('o.placedAt >= :from AND o.placedAt <= :until')
            ->andWhere('o.paymentGateway IN (:gateways)')
            ->setParameter('status', OrderStatus::OnHold)
            ->setParameter('from', $placedFrom)
            ->setParameter('until', $placedUntil)
            ->setParameter('gateways', $gateways)
            ->orderBy('o.id')
            ->getQuery()
            ->getSingleColumnResult();

        return array_values(array_map(static fn(mixed $id): int => is_numeric($id) ? (int) $id : 0, $ids));
    }

    /** The orders the search finds, as a query with no select yet. */
    private function filtered(OrderSearch $search): QueryBuilder
    {
        $this->nameFunctions();
        $query = $this->entityManager->createQueryBuilder()->from(Order::class, 'o');
        $text = $search->text;
        $lines = 'SELECT 1 FROM ' . OrderLine::class . ' %1$s WHERE %1$s.order = o AND (%2$s)';
        if ($search->attentionOnly) {
            // Set and cleared with the reason, and indexed.
            $query->andWhere('o.attentionSince IS NOT NULL');
        }
        if ($search->statuses !== []) {
            $query->andWhere('o.status IN (:statuses)')->setParameter('statuses', array_map(static fn(OrderStatus $status): string => $status->value, $search->statuses));
        }
        if ($search->customerId !== null) {
            $query->andWhere('o.customerId = :customer')->setParameter('customer', $search->customerId);
        }
        if ($search->test !== null) {
            $query->andWhere('o.test = :test')->setParameter('test', $search->test);
        }
        if ($search->who !== null) {
            $query->andWhere($search->who === OrderSearch::GUESTS ? 'o.customerId IS NULL' : 'o.customerId IS NOT NULL');
        }
        if ($search->placedFrom !== null) {
            $query->andWhere('o.placedAt >= :from')->setParameter('from', $search->placedFrom, 'datetime_immutable');
        }
        if ($search->placedBefore !== null) {
            $query->andWhere('o.placedAt < :before')->setParameter('before', $search->placedBefore, 'datetime_immutable');
        }
        if ($search->gateway !== null) {
            $query->andWhere('o.paymentGateway = :gateway')->setParameter('gateway', $search->gateway);
        }
        if ($search->minTotal !== null) {
            $query->andWhere('o.total >= :min')->setParameter('min', $search->minTotal->toFixed());
        }
        if ($search->maxTotal !== null) {
            $query->andWhere('o.total <= :max')->setParameter('max', $search->maxTotal->toFixed());
        }
        match ($search->paid) {
            OrderSearch::UNPAID => $query->andWhere('o.paidAt IS NULL'),
            OrderSearch::PAID => $query->andWhere('o.paidAt IS NOT NULL AND o.refundedTotal = 0'),
            OrderSearch::PARTLY_REFUNDED => $query->andWhere('o.refundedTotal > 0 AND o.refundedTotal < o.total'),
            OrderSearch::REFUNDED => $query->andWhere('o.refundedTotal > 0 AND o.refundedTotal >= o.total'),
            default => null,
        };
        if ($search->shipped !== null) {
            $query->andWhere($search->shipped ? 'o.fulfilledAt IS NOT NULL' : 'o.fulfilledAt IS NULL AND o.shippingName IS NOT NULL');
        }
        if ($search->shippingName !== null) {
            $query->andWhere(self::SHOP_SHIPPING . ' = :shipping')->setParameter('shipping', $search->shippingName);
        }
        if ($search->country !== null) {
            $query->andWhere('o.billing.country = :country OR o.shippingAddress.country = :country')->setParameter('country', $search->country);
        }
        if ($search->deliveryFrom !== null) {
            $query->andWhere('o.deliveryDate >= :deliveryFrom')->setParameter('deliveryFrom', $search->deliveryFrom, 'date_immutable');
        }
        if ($search->deliveryUntil !== null) {
            $query->andWhere('o.deliveryDate <= :deliveryUntil')->setParameter('deliveryUntil', $search->deliveryUntil, 'date_immutable');
        }
        if ($search->currency !== null) {
            $query->andWhere('o.currency = :currency')->setParameter('currency', $search->currency);
        }
        if ($search->source !== null) {
            // A kind alone finds every source of it: a kind holds no character LIKE reads as a wildcard but "_",
            // which is escaped.
            OrderSource::isKind($search->source)
                ? $query->andWhere("o.source LIKE :source ESCAPE '!'")->setParameter('source', str_replace('_', '!_', $search->source) . ':%')
                : $query->andWhere('o.source = :source')->setParameter('source', $search->source);
        }
        foreach ($search->facts as $fact) {
            match ($fact) {
                OrderSearch::GIFT_CARD => $query->andWhere('o.giftCardTotal > 0'),
                OrderSearch::BACKORDER => $query->andWhere('EXISTS (' . \sprintf($lines, 'bl', 'bl.backordered > 0') . ')'),
                OrderSearch::PERSONALISED => $query->andWhere('EXISTS (' . \sprintf($lines, 'pl', 'pl.personalisation IS NOT NULL') . ')'),
                OrderSearch::CUSTOMER_NOTE => $query->andWhere("o.note <> ''"),
                OrderSearch::DOWNLOADS => $query->andWhere('EXISTS (SELECT 1 FROM ' . DownloadGrant::class . ' g WHERE g.order = o)'),
                default => null,
            };
        }
        foreach (array_values($search->addOnMarks) as $index => $mark) {
            $query->andWhere('EXISTS (SELECT 1 FROM ' . MarkedOrder::class . " am{$index} WHERE am{$index}.orderId = o.id AND am{$index}.mark = :addOnMark{$index})")
                ->setParameter("addOnMark{$index}", $mark);
        }
        foreach (array_values($search->markedIds) as $index => $ids) {
            // None marked matches none: 0 is no order's id.
            $query->andWhere("o.id IN (:marked{$index})")->setParameter("marked{$index}", $ids === [] ? [0] : $ids);
        }
        if ($text !== null) {
            // The order's words (email, references, addresses, items by the shop's name and the customer's) in one
            // FULLTEXT-indexed column (design 55): each word searched starts a word there; the short ones, which
            // the index leaves out, appear in it.
            $matches = [];
            // An email address, or its start as far as it is typed past the "@", finds the orders of that email by
            // the email's own index: as words, "ann@gmail.com" asked the index for every order of gmail and of
            // com, a quarter of a second among 100 000 orders, and found "Ann Com" of Gmail Street too.
            $email = preg_match('/^[^\s@]+@[^\s@]*$/D', $text) === 1;
            if ($email) {
                $matches[] = 'o.email LIKE :email';
                $query->setParameter('email', addcslashes($text, '%_\\') . '%');
            }
            $words = $email || $search->onlyNumber() ? null : FullTextQuery::parse($text);
            $conditions = [];
            if ($words?->boolean !== null) {
                $conditions[] = 'MATCH_AGAINST(o.words, :words) > 0';
                $query->setParameter('words', $words->boolean);
            }
            foreach ($words->shortWords ?? [] as $index => $word) {
                $conditions[] = "o.words LIKE :short{$index}";
                $query->setParameter("short{$index}", '%' . addcslashes($word, '%_\\') . '%');
            }
            if ($conditions !== []) {
                $matches[] = '(' . implode(' AND ', $conditions) . ')';
            }
            $number = $search->number();
            if ($number !== null) {
                $matches[] = 'o.id = :number';
                $query->setParameter('number', $number);
            }
            if ($search->foundIds !== []) {
                $matches[] = 'o.id IN (:found)';
                $query->setParameter('found', $search->foundIds);
            }
            // Only stopwords, or only a number no order has: nothing matches.
            $query->andWhere($matches === [] ? '1 = 0' : implode(' OR ', $matches));
        }

        return $query;
    }

    public function search(OrderSearch $search, int $offset, int $limit): array
    {
        $query = $this->filtered($search);
        $total = (int) (clone $query)->select('COUNT(o.id)')->getQuery()->getSingleScalarResult();
        /** @var list<Order> $orders */
        $orders = self::seeking($query, $search, null, false)->select('o')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
        // A list shows how many items each order has: their lines in one query, not one per row.
        $this->load($orders, ['lines']);

        return [$orders, $total];
    }

    public function searchPage(OrderSearch $search, OrderSeek $seek, int $limit): array
    {
        $query = $this->filtered($search);
        $total = (int) (clone $query)->select('COUNT(o.id)')->getQuery()->getSingleScalarResult();
        $plan = $seek->plan($total, $limit);
        if ($plan['limit'] === 0) {
            return [[], $total];
        }
        $query = self::seeking($query, $search, $plan['anchor'], $plan['backwards'])->setMaxResults($plan['limit']);
        if ($plan['skip'] >= self::READ_IDS_FIRST_AFTER) {
            // Count past just the numbers, then read the whole orders for this page (PLAN 1186). Keep the
            // filters on the second read too: an order may have changed between the two. IN gives no order
            // of its own, so both reads use the same ordering, including the number that breaks a tie.
            $ids = (clone $query)->select('o.id')->setFirstResult($plan['skip'])->getQuery()->getSingleColumnResult();
            if ($ids === []) {
                return [[], $total];
            }
            $query->andWhere('o.id IN (:pageIds)')->setParameter('pageIds', $ids);
        } else {
            $query->setFirstResult($plan['skip']);
        }
        /** @var list<Order> $orders */
        $orders = $query->select('o')->getQuery()->getResult();
        $orders = $plan['backwards'] ? array_reverse($orders) : $orders;
        $this->load($orders, ['lines']);

        return [$orders, $total];
    }

    public function searchAfter(OrderSearch $search, ?Order $after, int $limit): array
    {
        /** @var list<Order> $orders */
        $orders = self::seeking($this->filtered($search), $search, $after, false)->select('o')->setMaxResults($limit)->getQuery()->getResult();
        $this->load($orders, ['lines', 'notes']);
        $this->loadLines($orders);

        return $orders;
    }

    /**
     * The search in its order, or in its order turned round, from past the anchor in that direction: the rows
     * after it, read by the index of the order rather than counted past (PLAN 1179).
     */
    private static function seeking(QueryBuilder $query, OrderSearch $search, ?Order $anchor, bool $backwards): QueryBuilder
    {
        $ascending = $search->ascending !== $backwards;
        $direction = $ascending ? 'ASC' : 'DESC';
        $beyond = $ascending ? '>' : '<';
        if ($search->sortBy === OrderSearch::BY_TOTAL) {
            $query->orderBy('o.total', $direction)->addOrderBy('o.id', $direction);
            if ($anchor !== null) {
                $query->andWhere("o.total {$beyond} :afterTotal OR (o.total = :afterTotal AND o.id {$beyond} :afterId)")
                    ->setParameter('afterTotal', $anchor->total()->toFixed())
                    ->setParameter('afterId', $anchor->id());
            }
        } else {
            $query->orderBy('o.id', $direction);
            if ($anchor !== null) {
                $query->andWhere("o.id {$beyond} :afterId")->setParameter('afterId', $anchor->id());
            }
        }

        return $query;
    }

    /**
     * Loads the orders' collections in one query each, instead of one per order as each is read.
     *
     * @param list<Order>  $orders
     * @param list<string> $collections
     */
    private function load(array $orders, array $collections): void
    {
        if ($orders === []) {
            return;
        }
        $ids = array_map(static fn(Order $order): int => $order->id(), $orders);
        foreach ($collections as $collection) {
            $this->entityManager->createQueryBuilder()->select('o', 'c')->from(Order::class, 'o')
                ->leftJoin("o.{$collection}", 'c')
                ->where('o.id IN (:ids)')->setParameter('ids', $ids)
                ->getQuery()->getResult();
        }
    }

    /**
     * Loads the taxes and adjustments of the orders' lines, one query each.
     *
     * @param list<Order> $orders
     */
    private function loadLines(array $orders): void
    {
        if ($orders === []) {
            return;
        }
        $ids = array_map(static fn(Order $order): int => $order->id(), $orders);
        foreach (['taxes', 'adjustments'] as $collection) {
            $this->entityManager->createQueryBuilder()->select('l', 'c')->from(OrderLine::class, 'l')
                ->leftJoin("l.{$collection}", 'c')
                ->where('IDENTITY(l.order) IN (:ids)')->setParameter('ids', $ids)
                ->getQuery()->getResult();
        }
    }

    public function mark(int $orderId, string $mark): bool
    {
        // Checked as the entity checks it, before the mark is written in its place.
        new MarkedOrder($orderId, $mark);

        return $this->marks()->mark($orderId, $mark);
    }

    public function unmark(int $orderId, string $mark): void
    {
        $this->marks()->unmark($orderId, $mark);
    }

    public function isMarked(int $orderId, string $mark): bool
    {
        return $this->marks()->isMarked($orderId, $mark);
    }

    private function marks(): MarkRows
    {
        return new MarkRows($this->entityManager, Order::class, MarkedOrder::class, 'orderId');
    }

    public function facets(): array
    {
        $facets = [OrderFacet::SHIPPING => [], OrderFacet::COUNTRY => [], OrderFacet::CURRENCY => [], OrderFacet::SOURCE => []];
        foreach ($this->entityManager->getConnection()->fetchAllAssociative('SELECT kind, value FROM ' . $this->facetTable() . ' ORDER BY kind, value') as $row) {
            if (\is_string($row['kind'] ?? null) && \is_string($row['value'] ?? null) && isset($facets[$row['kind']])) {
                $facets[$row['kind']][] = $row['value'];
            }
        }

        return ['shipping' => $facets[OrderFacet::SHIPPING], 'countries' => $facets[OrderFacet::COUNTRY], 'currencies' => $facets[OrderFacet::CURRENCY], 'sources' => $facets[OrderFacet::SOURCE]];
    }

    public function ofPerson(string $email, ?int $customerId, int $offset, int $limit): array
    {
        /** @var list<Order> */
        return $this->person($email, $customerId)->select('o')
            ->orderBy('o.id', 'ASC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()->getResult();
    }

    public function idsOfPerson(?string $email, ?int $customerId, int $offset, int $limit, bool $guestsOnly = false): array
    {
        if ($email === null && $customerId === null) {
            return [];
        }
        $query = $email === null
            ? $this->entityManager->createQueryBuilder()->from(Order::class, 'o')->where('o.customerId = :customer')->setParameter('customer', $customerId)
            : $this->person($email, $customerId);
        if ($guestsOnly) {
            $query->andWhere('o.customerId IS NULL');
        }
        $ids = $query->select('o.id')->orderBy('o.id', 'ASC')->setFirstResult($offset)->setMaxResults($limit)->getQuery()->getSingleColumnResult();

        return array_values(array_map(intval(...), array_filter($ids, is_numeric(...))));
    }

    /**
     * The orders of a person: by their email, or by their account. One query, the two indexes merged by the
     * database, so a person with thousands of orders is paged there and not in memory (design 55).
     */
    private function person(string $email, ?int $customerId): QueryBuilder
    {
        $query = $this->entityManager->createQueryBuilder()->from(Order::class, 'o');
        if ($customerId === null) {
            return $query->where('o.email = :email')->setParameter('email', $email);
        }

        return $query->where('o.email = :email OR o.customerId = :customer')->setParameter('email', $email)->setParameter('customer', $customerId);
    }

    public function remove(Order $order): void
    {
        $this->entityManager->remove($order);
        $this->entityManager->flush();
    }

    public function countByCustomers(array $customerIds): array
    {
        if ($customerIds === []) {
            return [];
        }
        $rows = $this->entityManager->createQueryBuilder()->select('o.customerId AS customer, COUNT(o.id) AS orders')->from(Order::class, 'o')
            ->where('o.customerId IN (:customers)')->setParameter('customers', $customerIds)
            ->groupBy('o.customerId')->getQuery()->getScalarResult();
        $counts = [];
        foreach ($rows as $row) {
            if (\is_array($row) && is_numeric($row['customer'] ?? null) && is_numeric($row['orders'] ?? null)) {
                $counts[(int) $row['customer']] = (int) $row['orders'];
            }
        }

        return $counts;
    }

    public function spendByCustomers(array $customerIds, string $currency): array
    {
        if ($customerIds === []) {
            return [];
        }
        $rows = $this->entityManager->createQueryBuilder()
            ->select('o.customerId AS customer, MIN(o.placedAt) AS first, MAX(o.placedAt) AS last')
            ->addSelect('SUM(CASE WHEN o.paidAt IS NOT NULL AND o.currency = :currency THEN 1 ELSE 0 END) AS paid_orders')
            ->addSelect('SUM(CASE WHEN o.paidAt IS NOT NULL AND o.currency = :currency THEN o.paidAmount ELSE 0 END) AS paid')
            ->addSelect('SUM(CASE WHEN o.paidAt IS NOT NULL AND o.currency = :currency THEN o.refundedTotal ELSE 0 END) AS refunded')
            ->from(Order::class, 'o')
            ->where('o.customerId IN (:customers)')->setParameter('customers', $customerIds)
            ->andWhere('o.status NOT IN (:unplaced)')->setParameter('unplaced', [OrderStatus::Cancelled, OrderStatus::Failed])
            // A test order is not a sale (design 62).
            ->andWhere('o.test = false')
            ->setParameter('currency', $currency)
            ->groupBy('o.customerId')->getQuery()->getScalarResult();
        $spend = [];
        foreach ($rows as $row) {
            if (!\is_array($row) || !is_numeric($row['customer'] ?? null)) {
                continue;
            }
            $spend[(int) $row['customer']] = [
                'paid_orders' => is_numeric($row['paid_orders'] ?? null) ? (int) $row['paid_orders'] : 0,
                'paid' => is_numeric($row['paid'] ?? null) ? (string) $row['paid'] : '0',
                'refunded' => is_numeric($row['refunded'] ?? null) ? (string) $row['refunded'] : '0',
                'first' => \is_string($row['first'] ?? null) ? new \DateTimeImmutable($row['first'], new \DateTimeZone('UTC')) : null,
                'last' => \is_string($row['last'] ?? null) ? new \DateTimeImmutable($row['last'], new \DateTimeZone('UTC')) : null,
            ];
        }

        return $spend;
    }

    public function hasStandingOrder(?int $customerId, string $email, ?int $exceptOrderId = null, bool $current = false): bool
    {
        // The email and the account each by its index: one query with OR between them reads every order.
        $standing = function (string $who, string $name, int|string $value) use ($exceptOrderId, $current): bool {
            $query = $this->entityManager->createQueryBuilder()->select('o.id')->from(Order::class, 'o')
                ->where($who)->setParameter($name, $value)
                ->andWhere('o.status NOT IN (:closed)')->setParameter('closed', [OrderStatus::Cancelled, OrderStatus::Failed])
                ->andWhere('o.test = false') // a test order makes no customer of anyone (design 62)
                ->setMaxResults(1);
            if ($exceptOrderId !== null) {
                $query->andWhere('o.id <> :except')->setParameter('except', $exceptOrderId);
            }

            $read = $query->getQuery();
            if ($current) {
                // A locking read sees the orders another request committed while this one waited for a lock.
                $read->setLockMode(LockMode::PESSIMISTIC_READ);
            }

            return $read->getSingleColumnResult() !== [];
        };

        return $standing('o.emailKey = :email', 'email', EmailAddress::key($email)) || ($customerId !== null && $standing('o.customerId = :customer', 'customer', $customerId));
    }

    public function countUnpaidOnHold(int $customerId, array $gateways): int
    {
        return $this->countOnHoldUnpaid('o.customerId = :whose', $customerId, $gateways);
    }

    public function countUnpaidOnHoldOfCaller(string $callerKey, array $gateways): int
    {
        return $this->countOnHoldUnpaid('o.callerKey = :whose', $callerKey, $gateways);
    }

    /** @param list<string> $gateways */
    private function countOnHoldUnpaid(string $whose, int|string $value, array $gateways): int
    {
        if ($gateways === []) {
            return 0;
        }
        $count = $this->entityManager->createQueryBuilder()->select('COUNT(o.id)')->from(Order::class, 'o')
            ->where($whose)->setParameter('whose', $value)
            ->andWhere('o.status = :status')->setParameter('status', OrderStatus::OnHold)
            ->andWhere('o.paidAt IS NULL')
            ->andWhere('o.test = false')
            ->andWhere('o.paymentGateway IN (:gateways)')->setParameter('gateways', $gateways)
            ->getQuery()->getSingleScalarResult();

        return is_numeric($count) ? (int) $count : 0;
    }

    public function boughtProducts(?int $customerId, string $email, array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }
        // The lines of the products, by the lines' product index, narrowed to the person's purchases: as
        // Order::isPurchase() tells one, paid, not called off, no test.
        $person = $customerId === null ? 'o.emailKey = :email' : '(o.emailKey = :email OR o.customerId = :customer)';
        $query = $this->entityManager->createQueryBuilder()->select('DISTINCT l.productId')->from(OrderLine::class, 'l')->join('l.order', 'o')
            ->where('l.productId IN (:products)')->setParameter('products', $productIds)
            ->andWhere($person)->setParameter('email', EmailAddress::key($email))
            ->andWhere('o.paidAt IS NOT NULL')
            ->andWhere('o.status NOT IN (:closed)')->setParameter('closed', Order::NOT_PURCHASED)
            ->andWhere('o.test = false');
        if ($customerId !== null) {
            $query->setParameter('customer', $customerId);
        }
        $ids = $query->getQuery()->getSingleColumnResult();

        return array_values(array_map(static fn(mixed $id): int => is_numeric($id) ? (int) $id : 0, $ids));
    }

    public function idsAfter(int $afterId, int $limit): array
    {
        $ids = $this->entityManager->createQueryBuilder()->select('o.id')->from(Order::class, 'o')
            ->where('o.id > :after')->setParameter('after', $afterId)
            ->orderBy('o.id')->setMaxResults($limit)
            ->getQuery()->getSingleColumnResult();

        return array_values(array_map(static fn(mixed $id): int => is_numeric($id) ? (int) $id : 0, $ids));
    }

    public function save(Order $order): void
    {
        $this->entityManager->persist($order);
        $this->entityManager->flush();
        $this->keepFacets($order);
    }

    /**
     * The order's values for the Orders screen's filters, added where they are new, in one statement: in the
     * order's transaction, so they go when it rolls back.
     */
    private function keepFacets(Order $order): void
    {
        $facets = OrderFacet::of($order);
        $this->entityManager->getConnection()->executeStatement(
            'INSERT IGNORE INTO ' . $this->facetTable() . ' (kind, value) VALUES ' . implode(', ', array_fill(0, \count($facets), '(?, ?)')),
            array_merge(...array_map(static fn(OrderFacet $facet): array => [$facet->kind, $facet->value], $facets)),
        );
    }

    private function facetTable(): string
    {
        return $this->entityManager->getClassMetadata(OrderFacet::class)->getTableName();
    }

    public function countChargesTaxedBy(int $taxGroupId): int
    {
        $count = $this->entityManager->createQuery('SELECT COUNT(l.id) FROM ' . ChargeLine::class . ' l JOIN l.order o WHERE l.chargeTaxGroupId = :group AND o.status IN (:open)')
            ->setParameter('group', $taxGroupId)
            ->setParameter('open', [OrderStatus::OnHold, OrderStatus::PendingPayment])
            ->getSingleScalarResult();

        return is_numeric($count) ? (int) $count : 0;
    }
}
