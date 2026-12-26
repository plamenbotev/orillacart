<?php

declare(strict_types=1);

namespace OrillaCart\Records\Infrastructure\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use OrillaCart\Extension\Privacy\HeldEmail;
use OrillaCart\Records\Application\Dto\ObjectQuery;
use OrillaCart\Records\Application\Dto\StoredRecord;
use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Records\Domain\AddOnField;
use OrillaCart\Records\Domain\AddOnRecord;
use OrillaCart\Records\Domain\RecordChanged;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Records\Domain\RecordRefused;
use OrillaCart\Records\Domain\RecordTurn;
use OrillaCart\Shared\Domain\Contract;
use OrillaCart\Shared\Domain\ShopTime;
use OrillaCart\Shared\Persistence\Doctrine\LockedReads;
use OrillaCart\Shared\Persistence\Doctrine\UtcDateTimeType;
use OrillaCart\Shared\Persistence\LoadedEntities;
use OrillaCart\Shared\Persistence\Transactions;
use Psr\Clock\ClockInterface;

/**
 * The add-ons' records in two tables: the objects with their data and references, and the indexed values the
 * queries filter and sort by, kept beside each write.
 */
final readonly class DoctrineObjectStore implements ObjectStore
{
    public function __construct(private EntityManagerInterface $entityManager, private ClockInterface $clock, private Transactions $transactions, private LoadedEntities $loaded) {}

    public function create(RecordOwner $owner, string $type, array $data, array $indexed): StoredRecord
    {
        $this->referencesExist($data);
        $object = new AddOnRecord($owner, $type, $data, $this->now());
        $this->entityManager->persist($object);
        $this->entityManager->flush();
        $this->index($object, $indexed);

        return self::stored($object);
    }

    /** Now in UTC, as the moments are kept: Doctrine writes a moment's wall clock and drops its zone. */
    private function now(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->setMicrosecond(0);
    }

    public function find(RecordOwner $owner, string $type, int $id, bool $lock = false): ?StoredRecord
    {
        $object = $this->object($owner, $type, $id, $lock);

        return $object === null ? null : self::stored($object);
    }

    public function update(RecordOwner $owner, string $type, int $id, array $data, array $indexed, ?int $version = null): ?StoredRecord
    {
        // The fields not given are kept as they are now, read under the row's lock as increment() reads them: an
        // earlier read of this request (the record found, then changed) may be older than another's increment, which
        // writing it back would undo. Another change or increment at once waits for this one's transaction. Locked at
        // the first read (PLAN 1070): read first, what this transaction read next (its index rows) was as before.
        $object = $this->object($owner, $type, $id, true);
        if ($object === null) {
            return null;
        }
        if ($version !== null && $version !== $object->version()) {
            throw new RecordChanged('It was changed meanwhile: read it again, and change that.');
        }
        $this->referencesExist($data + $object->data());
        $object->change($data + $object->data(), $this->now());
        $this->entityManager->flush();
        $this->index($object, $indexed);

        return self::stored($object);
    }

    public function delete(RecordOwner $owner, string $type, int $id): bool
    {
        $object = $this->object($owner, $type, $id);
        if ($object === null) {
            return false;
        }
        $this->entityManager->remove($object);
        $this->entityManager->createQuery('DELETE FROM ' . AddOnField::class . ' v WHERE v.owner = :e AND v.kind = :k AND v.recordId = :id')
            ->setParameter('e', $owner->key())->setParameter('k', AddOnField::OBJECT)->setParameter('id', $id)->execute();
        $this->loaded->reread(AddOnField::class);
        $this->entityManager->flush();

        return true;
    }

    public function query(RecordOwner $owner, string $type, ObjectQuery $query): array
    {
        return $this->page($owner, $type, $query)['records'];
    }

    public function page(RecordOwner $owner, string $type, ObjectQuery $query): array
    {
        $builder = $this->filtered($owner, $type, $query);
        $keys = $this->sorted($builder, $query);
        if ($query->cursor !== null) {
            if (\count($query->cursor) !== \count($keys)) {
                throw new RecordRefused(ObjectQuery::NO_CURSOR);
            }
            $this->after($builder, $keys, $query->cursor, $query->descending);
        }
        /** @var list<array<int|string, mixed>|AddOnRecord> $rows */
        $rows = $builder->setMaxResults($query->limit + 1)->getQuery()->getResult();
        $more = \count($rows) > $query->limit;
        $rows = \array_slice($rows, 0, $query->limit);
        $records = [];
        $last = null;
        foreach ($rows as $row) {
            $object = $row instanceof AddOnRecord ? $row : $row[0];
            \assert($object instanceof AddOnRecord);
            $records[] = self::stored($object);
            $last = [$object, \is_array($row) ? $row : []];
        }
        $next = null;
        if ($more && $last !== null) {
            [$object, $scalars] = $last;
            $next = ObjectQuery::cursorAfter($query->orderBy, match ($query->orderBy) {
                'id' => [$object->id()],
                'created_at' => [$object->createdAt()->format(\DATE_ATOM), $object->id()],
                'updated_at' => [$object->updatedAt()->format(\DATE_ATOM), $object->id()],
                default => [self::numberKey($scalars['sortNumber'] ?? null), self::textKey($scalars['sortText'] ?? null), $object->id()],
            });
        }

        return ['records' => $records, 'next' => $next, 'has_more' => $more];
    }

    /**
     * Orders the query and says by what: the expressions, in order, the last always the id.
     *
     * @return list<string>
     */
    private function sorted(QueryBuilder $builder, ObjectQuery $query): array
    {
        $direction = $query->descending ? 'DESC' : 'ASC';
        $keys = match ($query->orderBy) {
            'id' => ['o.id'],
            'created_at' => ['o.createdAt', 'o.id'],
            'updated_at' => ['o.updatedAt', 'o.id'],
            default => [self::NUMBER_KEY, self::TEXT_KEY, 'o.id'],
        };
        if (\count($keys) === 3) {
            // Null values sort first, as the cursor reads them: what the COALESCEs make of them.
            $builder->leftJoin(AddOnField::class, 's', 'WITH', 's.owner = o.owner AND s.kind = :objectKind AND s.recordId = o.id AND s.field = :sortField')
                ->setParameter('objectKind', AddOnField::OBJECT)->setParameter('sortField', $query->orderBy)
                ->addSelect('s.valueNumber AS sortNumber', 's.valueText AS sortText')
                // DQL orders by a path or an alias, not by COALESCE: the keys as hidden aliases.
                ->addSelect(self::NUMBER_KEY . ' AS HIDDEN sortNumberKey', self::TEXT_KEY . ' AS HIDDEN sortTextKey');
        }
        $ordered = [self::NUMBER_KEY => 'sortNumberKey', self::TEXT_KEY => 'sortTextKey'];
        foreach ($keys as $index => $key) {
            $index === 0 ? $builder->orderBy($ordered[$key] ?? $key, $direction) : $builder->addOrderBy($ordered[$key] ?? $key, $direction);
        }

        return $keys;
    }

    private const string NUMBER_KEY = 'COALESCE(s.valueNumber, -999999999999999)';
    private const string TEXT_KEY = "COALESCE(s.valueText, '')";

    private static function numberKey(mixed $number): string
    {
        return is_numeric($number) ? number_format((float) $number, 4, '.', '') : '-999999999999999.0000';
    }

    private static function textKey(mixed $text): string
    {
        return \is_string($text) ? $text : '';
    }

    /**
     * Only what comes after the cursor in the query's order: (a > x) or (a = x and b > y) or …
     *
     * @param list<string> $keys
     * @param list<mixed>  $cursor
     */
    private function after(QueryBuilder $builder, array $keys, array $cursor, bool $descending): void
    {
        $comparison = $descending ? '<' : '>';
        $ors = [];
        foreach ($keys as $index => $key) {
            $ands = [];
            for ($before = 0; $before < $index; ++$before) {
                $ands[] = "{$keys[$before]} = :cursor{$before}";
            }
            $ands[] = "{$key} {$comparison} :cursor{$index}";
            $ors[] = '(' . implode(' AND ', $ands) . ')';
        }
        $builder->andWhere('(' . implode(' OR ', $ors) . ')');
        foreach ($keys as $index => $key) {
            $value = $cursor[$index] ?? null;
            if (\in_array($key, ['o.createdAt', 'o.updatedAt'], true)) {
                try {
                    $value = ShopTime::kept(\is_string($value) ? $value : '@0')->setTimezone(new \DateTimeZone('UTC'));
                } catch (\Exception) {
                    throw new RecordRefused(ObjectQuery::NO_CURSOR);
                }
            } elseif ($key === 'o.id') {
                $value = \is_int($value) ? $value : 0;
            } elseif ($key === self::NUMBER_KEY) {
                $value = self::numberKey($value);
            } else {
                $value = self::textKey($value);
            }
            $builder->setParameter('cursor' . $index, $value);
        }
    }

    public function count(RecordOwner $owner, string $type, ObjectQuery $query): int
    {
        $count = $this->filtered($owner, $type, $query)->select('COUNT(o.id)')->getQuery()->getSingleScalarResult();

        return is_numeric($count) ? (int) $count : 0;
    }

    public function increment(RecordOwner $owner, string $type, int $id, string $field, int|float $by, array $indexed): ?StoredRecord
    {
        $connection = $this->entityManager->getConnection();
        $table = $this->entityManager->getClassMetadata(AddOnRecord::class)->getTableName();
        // In the caller's transaction, the shop's (PLAN 1173): the row's lock holds until that work is kept or undone,
        // and the sum is kept or undone with it. A transaction of its own here was a savepoint inside the caller's at
        // best, and outside one a sum kept whatever became of the work it was part of.
        Contract::holds($this->transactions->isOpen(), 'objects.increment() adds inside the shop\'s transaction: run it in Transactions::run().');
        // The row locked at the first read, while it is read and written: another run adding at once waits, then
        // adds to this, and what is read after it (the object, its index rows) is as that run left it (PLAN 1070).
        $json = $connection->fetchOne("SELECT data FROM {$table} WHERE id = ? AND owner = ? AND type = ? FOR UPDATE", [$id, $owner->key(), $type]);
        if ($json === false) {
            return null;
        }
        $data = \is_string($json) ? json_decode($json, true) : null;
        $data = \is_array($data) ? $data : [];
        $current = $data[$field] ?? 0;
        if (!\is_int($current) && !\is_float($current)) {
            throw new RecordRefused('"%s" is not a number to add to.', values: [$field]);
        }
        $sum = $current + $by;
        if (\is_float($sum) && !is_finite($sum)) {
            throw new RecordRefused('The number is too large');
        }
        $data[$field] = $sum;
        // The version moves with it, so a save of a copy read before this is refused, not written over it.
        $connection->executeStatement("UPDATE {$table} SET data = ?, updated_at = ?, version = version + 1 WHERE id = ?", [(string) json_encode($data), UtcDateTimeType::text($this->now()), $id]);
        $object = $this->object($owner, $type, $id);
        if ($object === null) {
            return null;
        }
        $this->entityManager->refresh($object);
        $this->index($object, $indexed);

        return self::stored($object);
    }

    public function reindex(RecordOwner $owner, string $type, array $indexed, int $most = 5000): int
    {
        $done = [];
        foreach ($indexed as $field) {
            /** @var list<AddOnRecord> $missing */
            $missing = $this->entityManager->createQuery('SELECT o FROM ' . AddOnRecord::class . ' o WHERE o.owner = :e AND o.type = :t AND NOT EXISTS (SELECT v.id FROM ' . AddOnField::class . ' v WHERE v.owner = o.owner AND v.kind = :k AND v.recordId = o.id AND v.field = :f) ORDER BY o.id')
                ->setParameter('e', $owner->key())->setParameter('t', $type)->setParameter('k', AddOnField::OBJECT)->setParameter('f', $field)
                ->setMaxResults(max(1, $most - \count($done)))->getResult();
            foreach ($missing as $object) {
                if (!isset($done[$object->id()])) {
                    $this->index($object, $indexed);
                    $done[$object->id()] = true;
                }
            }
            if (\count($done) >= $most) {
                break;
            }
        }

        return \count($done);
    }

    public function fieldValue(RecordOwner $owner, string $kind, int $recordId, string $field): mixed
    {
        $value = $this->entityManager->getRepository(AddOnField::class)->findOneBy(['owner' => $owner->key(), 'kind' => $kind, 'recordId' => $recordId, 'field' => $field]);

        return $value?->value();
    }

    public function lockedField(RecordOwner $owner, string $kind, int $recordId, string $field): mixed
    {
        Contract::holds($this->transactions->isOpen(), 'A field is held inside the shop\'s transaction: run it in Transactions::run().');

        return LockedReads::one($this->entityManager, AddOnField::class, $this->entityManager->createQuery('SELECT v FROM ' . AddOnField::class . ' v WHERE v.owner = :o AND v.kind = :k AND v.recordId = :r AND v.field = :f')
            ->setParameter('o', $owner->key())->setParameter('k', $kind)->setParameter('r', $recordId)->setParameter('f', $field))?->value();
    }

    public function fieldsOf(RecordOwner $owner, string $kind, int $recordId): array
    {
        $fields = [];
        foreach ($this->entityManager->getRepository(AddOnField::class)->findBy(['owner' => $owner->key(), 'kind' => $kind, 'recordId' => $recordId]) as $value) {
            $fields[$value->field()] = $value->value();
        }

        return $fields;
    }

    public function fieldsOfMany(RecordOwner $owner, string $kind, array $recordIds): array
    {
        $fields = [];
        foreach ($this->entityManager->getRepository(AddOnField::class)->findBy(['owner' => $owner->key(), 'kind' => $kind, 'recordId' => $recordIds]) as $value) {
            $fields[$value->recordId()][$value->field()] = $value->value();
        }

        return $fields;
    }

    public function setField(RecordOwner $owner, string $kind, int $recordId, string $field, mixed $value): void
    {
        $row = $this->entityManager->getRepository(AddOnField::class)->findOneBy(['owner' => $owner->key(), 'kind' => $kind, 'recordId' => $recordId, 'field' => $field]);
        if ($value === null) {
            if ($row !== null) {
                $this->entityManager->remove($row);
                $this->entityManager->flush();
            }

            return;
        }
        if ($row === null) {
            $row = new AddOnField($owner, $kind, $recordId, $field, $value);
            $this->entityManager->persist($row);
        } else {
            $row->set($value);
        }
        $this->entityManager->flush();
    }

    /**
     * A record's product and order must be the shop's: the database would refuse one that is not, and nothing could
     * be written after it in the request. Refused here instead, with which.
     *
     * @param array<string, mixed> $data
     */
    private function referencesExist(array $data): void
    {
        foreach (AddOnRecord::references($data) as $field => [$kind, $id]) {
            if (($kind === 'product' || $kind === 'order') && !$this->exists($kind, $id)) {
                throw new RecordRefused('There is no %s %d in this shop: the record\'s "%s" is one of the shop\'s %ss.', values: [$kind, $id, $field, $kind]);
            }
        }
    }

    public function exists(string $kind, int $id): bool
    {
        $table = match ($kind) {
            'product' => 'products',
            'order' => 'orders',
            default => throw new \InvalidArgumentException(\sprintf('No table keeps the shop\'s %ss.', $kind)),
        };
        $prefix = substr($this->entityManager->getClassMetadata(AddOnRecord::class)->getTableName(), 0, -\strlen('addon_records'));

        return $this->entityManager->getConnection()->fetchOne('SELECT 1 FROM ' . $prefix . $table . ' WHERE id = ?', [$id]) !== false;
    }

    public function takeTurn(RecordOwner $owner, string $type): void
    {
        Contract::holds($this->transactions->isOpen(), 'A turn at an add-on\'s records is held until the shop\'s transaction ends: take it in Transactions::run().');
        // The row's lock is the turn: inserted, or found and updated, it is held until the transaction ends.
        $this->entityManager->getConnection()->executeStatement("INSERT INTO {$this->turns()} (owner, type) VALUES (?, ?) ON DUPLICATE KEY UPDATE type = type", [$owner->key(), $type]);
    }

    private function turns(): string
    {
        return $this->entityManager->getClassMetadata(RecordTurn::class)->getTableName();
    }

    public function forgetOwner(RecordOwner $owner): void
    {
        $this->entityManager->getConnection()->executeStatement("DELETE FROM {$this->turns()} WHERE owner = ?", [$owner->key()]);
        $this->entityManager->createQuery('DELETE FROM ' . AddOnField::class . ' v WHERE v.owner = :e')->setParameter('e', $owner->key())->execute();
        $this->entityManager->createQuery('DELETE FROM ' . AddOnRecord::class . ' o WHERE o.owner = :e')->setParameter('e', $owner->key())->execute();
        $this->loaded->reread(AddOnField::class, AddOnRecord::class);
    }

    public function owners(): array
    {
        $records = $this->entityManager->getClassMetadata(AddOnRecord::class)->getTableName();
        $fields = $this->entityManager->getClassMetadata(AddOnField::class)->getTableName();
        $keys = $this->entityManager->getConnection()->fetchFirstColumn("SELECT DISTINCT owner FROM {$records} UNION SELECT DISTINCT owner FROM {$fields} ORDER BY owner");

        return array_map(RecordOwner::of(...), array_values(array_filter($keys, \is_string(...))));
    }

    public function forgetCustomer(int $customerId): void
    {
        $this->forgetAbout('customer', $customerId);
    }

    public function forgetOrder(int $orderId): void
    {
        $this->forgetAbout('order', $orderId);
    }

    public function forgetProduct(int $productId): void
    {
        $this->forgetAbout('product', $productId);
    }

    /**
     * The records that name one of the shop's records, and the add-ons' fields on it; and what was indexed of a record the
     * database took already, with the product or order it named.
     */
    private function forgetAbout(string $kind, int $id): void
    {
        $this->forgetReferring($kind, $id);
        $naming = $this->entityManager->createQuery('SELECT v.recordId FROM ' . AddOnField::class . ' v WHERE v.kind = :k AND v.valueText = :reference AND v.valueNumber = :id')
            ->setParameter('k', AddOnField::OBJECT)->setParameter('reference', AddOnField::REFERENCE . $kind)->setParameter('id', number_format($id, 4, '.', ''))->getSingleColumnResult();
        foreach (array_chunk($naming, 500) as $chunk) {
            $this->entityManager->createQuery('DELETE FROM ' . AddOnField::class . ' v WHERE v.kind = :k AND v.recordId IN (:ids)')->setParameter('k', AddOnField::OBJECT)->setParameter('ids', $chunk)->execute();
        }
        $this->entityManager->createQuery('DELETE FROM ' . AddOnField::class . ' v WHERE v.kind = :k AND v.recordId = :id')->setParameter('k', $kind)->setParameter('id', $id)->execute();
        $this->loaded->reread(AddOnField::class);
    }

    public function holdingEmail(RecordOwner $owner, string $email): array
    {
        return array_map(static fn(AddOnRecord $object): array => self::stored($object)->toArray(), $this->holding($owner, $email));
    }

    public function forgetHoldingEmail(string $email): void
    {
        $this->forgetObjects($this->holding(null, $email));
        // The add-ons' fields on the shop's records: a text or a list that holds the address.
        $values = $this->entityManager->getClassMetadata(AddOnField::class);
        $ids = $this->idsHolding($values->getTableName(), [$values->getColumnName('valueText'), $values->getColumnName('value')], $email, $values->getColumnName('kind') . ' <> ?', [AddOnField::OBJECT]);
        foreach (array_chunk($ids, 500) as $chunk) {
            $this->entityManager->getConnection()->executeStatement('DELETE FROM ' . $values->getTableName() . ' WHERE id IN (?)', [$chunk], [ArrayParameterType::INTEGER]);
        }
        $this->loaded->reread(AddOnField::class);
    }

    /**
     * The records whose fields hold the email: the database chooses the rows worth reading, the text read decides.
     *
     * @return list<AddOnRecord>
     */
    private function holding(?RecordOwner $owner, string $email): array
    {
        $objects = $this->entityManager->getClassMetadata(AddOnRecord::class);
        $ids = $this->idsHolding($objects->getTableName(), [$objects->getColumnName('data')], $email, $owner === null ? null : $objects->getColumnName('owner') . ' = ?', $owner === null ? [] : [$owner->key()]);
        /** @var list<AddOnRecord> $found */
        $found = $ids === [] ? [] : $this->entityManager->getRepository(AddOnRecord::class)->findBy(['id' => $ids], ['id' => 'ASC']);

        return $found;
    }

    /**
     * @param list<string> $columns
     * @param list<string> $values  what the condition's `?` stand for
     *
     * @return list<int>
     */
    private function idsHolding(string $table, array $columns, string $email, ?string $condition, array $values): array
    {
        if (trim($email) === '') {
            return [];
        }
        $all = "LOWER(CONCAT_WS(' ', " . implode(', ', array_map(static fn(string $column): string => 'CAST(' . $column . ' AS CHAR)', $columns)) . '))';
        [$holding, $likes] = HeldEmail::where($all, $email);
        $where = [...($condition === null ? [] : [$condition]), ...($holding === '' ? [] : [$holding])];
        $ids = [];
        $rows = $this->entityManager->getConnection()->iterateAssociative('SELECT id, ' . implode(', ', $columns) . ' FROM ' . $table . ($where === [] ? '' : ' WHERE ' . implode(' AND ', $where)), [...$values, ...$likes]);
        foreach ($rows as $row) {
            $id = $row['id'];
            unset($row['id']);
            if (is_numeric($id) && HeldEmail::in(implode("\n", array_filter($row, \is_string(...))), $email)) {
                $ids[] = (int) $id;
            }
        }

        return $ids;
    }

    /** The records, of every owner, that name the customer or order in any of their fields, with their values. */
    private function forgetReferring(string $kind, int $id): void
    {
        $this->forgetObjects($this->referring(null, $kind, [$id]));
    }

    /** @param list<AddOnRecord> $objects */
    private function forgetObjects(array $objects): void
    {
        foreach ($objects as $object) {
            $this->entityManager->createQuery('DELETE FROM ' . AddOnField::class . ' v WHERE v.owner = :e AND v.kind = :k AND v.recordId = :id')
                ->setParameter('e', $object->owner()->key())->setParameter('k', AddOnField::OBJECT)->setParameter('id', $object->id())->execute();
            $this->entityManager->remove($object);
        }
        $this->loaded->reread(AddOnField::class);
        $this->entityManager->flush();
    }

    /**
     * The records that name one of the ids of the kind, in their own column (the first reference) or in any
     * reference field (indexed as `ref:<kind>`).
     *
     * @param list<int> $ids
     *
     * @return list<AddOnRecord>
     */
    private function referring(?RecordOwner $owner, string $kind, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $builder = $this->entityManager->createQueryBuilder()->select('o')->from(AddOnRecord::class, 'o')
            ->where("o.{$kind}Id IN (:ids) OR o.id IN (SELECT r.recordId FROM " . AddOnField::class . ' r WHERE r.owner = o.owner AND r.kind = :objectKind AND r.valueText = :reference AND r.valueNumber IN (:numbers))')
            ->setParameter('ids', $ids)->setParameter('objectKind', AddOnField::OBJECT)->setParameter('reference', AddOnField::REFERENCE . $kind)
            ->setParameter('numbers', array_map(static fn(int $id): string => number_format($id, 4, '.', ''), $ids))
            ->orderBy('o.id', 'ASC');
        if ($owner !== null) {
            $builder->andWhere('o.owner = :owner')->setParameter('owner', $owner->key());
        }
        /** @var list<AddOnRecord> $objects */
        $objects = $builder->getQuery()->getResult();

        return $objects;
    }

    public function ofOrders(RecordOwner $owner, array $orderIds): array
    {
        return array_map(static fn(AddOnRecord $object): array => self::stored($object)->toArray(), $this->referring($owner, 'order', array_values($orderIds)));
    }

    public function ofCustomer(RecordOwner $owner, int $customerId): array
    {
        return array_map(static fn(AddOnRecord $object): array => self::stored($object)->toArray(), $this->referring($owner, 'customer', [$customerId]));
    }

    public function all(RecordOwner $owner): array
    {
        /** @var list<AddOnRecord> $objects */
        $objects = $this->entityManager->getRepository(AddOnRecord::class)->findBy(['owner' => $owner->key()], ['id' => 'ASC']);

        return array_map(static fn(AddOnRecord $object): array => self::stored($object)->toArray(), $objects);
    }

    private static function stored(AddOnRecord $object): StoredRecord
    {
        return new StoredRecord($object->id(), $object->type(), $object->version(), $object->createdAt(), $object->updatedAt(), $object->data());
    }

    private static function json(mixed $value): string
    {
        $json = json_encode($value);

        return $json === false ? '' : $json;
    }

    private function object(RecordOwner $owner, string $type, int $id, bool $lock = false): ?AddOnRecord
    {
        if (!$lock) {
            return $this->entityManager->getRepository(AddOnRecord::class)->findOneBy(['id' => $id, 'owner' => $owner->key(), 'type' => $type]);
        }
        return LockedReads::one($this->entityManager, AddOnRecord::class, $this->entityManager->createQuery('SELECT o FROM ' . AddOnRecord::class . ' o WHERE o.id = :id AND o.owner = :e AND o.type = :t')
            ->setParameter('id', $id)->setParameter('e', $owner->key())->setParameter('t', $type));
    }

    /**
     * Keeps the indexed values of an object as its data is now: one row for each indexed field, an empty one for a
     * field without a value (so `where: { f: null }` finds it, and a record missing a row is one to index again).
     *
     * @param list<string> $indexed
     */
    private function index(AddOnRecord $object, array $indexed): void
    {
        $data = $object->data();
        $rows = [];
        foreach ($this->entityManager->getRepository(AddOnField::class)->findBy(['owner' => $object->owner()->key(), 'kind' => AddOnField::OBJECT, 'recordId' => $object->id()]) as $row) {
            $rows[$row->field()] = $row;
        }
        foreach ($indexed as $field) {
            $row = $rows[$field] ?? null;
            if ($row === null) {
                $row = new AddOnField($object->owner(), AddOnField::OBJECT, $object->id(), $field, null);
                $this->entityManager->persist($row);
            }
            $row->index($data[$field] ?? null);
        }
        $this->entityManager->flush();
    }

    private function filtered(RecordOwner $owner, string $type, ObjectQuery $query): QueryBuilder
    {
        $builder = $this->entityManager->createQueryBuilder()->select('o')->from(AddOnRecord::class, 'o')
            ->where('o.owner = :owner')->andWhere('o.type = :type')
            ->setParameter('owner', $owner->key())->setParameter('type', $type);
        foreach ($query->where as $index => [$field, $operator, $value, $kind]) {
            $parameter = 'w' . $index;
            if ($kind === 'id' || $kind === 'moment') {
                $column = $kind === 'id' ? 'o.id' : ($field === 'created_at' ? 'o.createdAt' : 'o.updatedAt');
                $convert = $kind === 'id' ? self::id(...) : static fn(mixed $v): \DateTimeImmutable => self::moment($field, $v);
            } else {
                $alias = 'f' . $index;
                $builder->join(AddOnField::class, $alias, 'WITH', "{$alias}.owner = o.owner AND {$alias}.kind = :objectKind AND {$alias}.recordId = o.id AND {$alias}.field = :{$parameter}f")
                    ->setParameter('objectKind', AddOnField::OBJECT)->setParameter($parameter . 'f', $field);
                // The column follows the field's declared kind, as the value was indexed: "2" in a text field is text.
                [$column, $convert] = match (true) {
                    \in_array($kind, ObjectQuery::REFERENCES, true) => ["{$alias}.valueNumber", static fn(mixed $v): string => number_format(self::id($v), 4, '.', '')],
                    \in_array($kind, ['number', 'money', 'boolean'], true) => ["{$alias}.valueNumber", self::number(...)],
                    \in_array($kind, ['date', 'datetime'], true) => ["{$alias}.valueDate", static fn(mixed $v): \DateTimeImmutable => self::moment($field, $v)],
                    default => ["{$alias}.valueText", static fn(mixed $v): string => AddOnField::indexedText(\is_string($v) ? $v : self::json($v))],
                };
            }
            if ($value === null) {
                $builder->andWhere($operator === '=' ? "{$column} IS NULL" : "{$column} IS NOT NULL");
            } elseif ($operator === 'in' || $operator === 'not in') {
                $values = array_map($convert, array_values(array_filter(\is_array($value) ? $value : [], static fn(mixed $v): bool => $v !== null)));
                if ($values === []) {
                    // in nothing: nothing; not in nothing: everything.
                    $operator === 'in' ? $builder->andWhere('1 = 0') : null;
                    continue;
                }
                $builder->andWhere($operator === 'in' ? "{$column} IN (:{$parameter})" : "({$column} NOT IN (:{$parameter}) OR {$column} IS NULL)")->setParameter($parameter, $values);
            } else {
                $builder->andWhere("{$column} {$operator} :{$parameter}")->setParameter($parameter, $convert($value));
            }
        }

        return $builder;
    }

    private static function id(mixed $value): int
    {
        $id = \is_array($value) ? ($value['id'] ?? ($value['number'] ?? 0)) : $value;

        return is_numeric($id) ? (int) $id : 0;
    }

    private static function number(mixed $value): string
    {
        $number = \is_array($value) ? ($value['$money'] ?? ($value['id'] ?? 0)) : $value;
        $number = \is_bool($number) ? (int) $number : (is_numeric($number) ? (float) $number : (\in_array($number, ['', []], true) ? 0 : 1));

        return number_format($number, 4, '.', '');
    }

    /**
     * A date or a moment as the query gives it (ObjectDefinitions::query: a day, or a moment in UTC), in UTC as the
     * columns keep them: Doctrine writes a moment's wall clock and drops its zone.
     */
    private static function moment(string $field, mixed $value): \DateTimeImmutable
    {
        try {
            $utc = new \DateTimeZone('UTC');

            // A number or an empty text is no date: it was 1970, or now, and matched everything or nothing.
            return \is_string($value) && trim($value) !== '' ? new \DateTimeImmutable($value, $utc)->setTimezone($utc) : throw new \InvalidArgumentException('not a date');
        } catch (\Exception) {
            throw new RecordRefused('The field "%s" is compared with a date, not "%s".', values: [$field, \is_scalar($value) ? (string) $value : get_debug_type($value)]);
        }
    }
}
