<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Records;

use OrillaCart\Extension\Privacy\HeldEmail;
use OrillaCart\Records\Application\Dto\ObjectQuery;
use OrillaCart\Records\Application\Dto\StoredRecord;
use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Records\Domain\AddOnField;
use OrillaCart\Records\Domain\AddOnRecord;
use OrillaCart\Records\Domain\RecordChanged;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Records\Domain\RecordRefused;
use OrillaCart\Shared\Domain\Contract;
use OrillaCart\Tests\Fixtures\MappedKeys;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;
use Psr\Clock\ClockInterface;

/**
 * What add-ons keep, in memory: refused, found and sorted as the database does (ObjectStoreContract). A test names the
 * products and orders the shop has. Given the shop's transactions, a write outside one is refused.
 */
final class InMemoryObjectStore implements ObjectStore
{
    use WrittenInTransactions;

    /** @var array<string, list<int>> the shop's records, by kind */
    public array $shop = ['product' => [], 'order' => []];

    /** @var array<int, AddOnRecord> */
    private array $records = [];
    /** @var list<AddOnField> */
    private array $fields = [];
    private int $next = 1;

    public function __construct(private readonly ClockInterface $clock) {}

    public function create(RecordOwner $owner, string $type, array $data, array $indexed): StoredRecord
    {
        $this->written('An add-on\'s record');
        $this->referencesExist($data);
        $record = new AddOnRecord($owner, $type, self::asJson($data), $this->now());
        MappedKeys::refuseTooLong($record);
        $id = $this->next++;
        self::property($record, 'id')->setValue($record, $id);
        $this->records[$id] = $record;
        $this->index($record, $indexed);

        return self::stored($record);
    }

    public function find(RecordOwner $owner, string $type, int $id, bool $lock = false): ?StoredRecord
    {
        if ($lock) {
            $this->written('A record held');
        }
        $record = $this->record($owner, $type, $id);

        return $record === null ? null : self::stored($record);
    }

    public function update(RecordOwner $owner, string $type, int $id, array $data, array $indexed, ?int $version = null): ?StoredRecord
    {
        $this->written('An add-on\'s record');
        $record = $this->record($owner, $type, $id);
        if ($record === null) {
            return null;
        }
        if ($version !== null && $version !== $record->version()) {
            throw new RecordChanged('It was changed meanwhile.');
        }
        $this->referencesExist($data + $record->data());

        return $this->changed($record, $data + $record->data(), $indexed);
    }

    public function delete(RecordOwner $owner, string $type, int $id): bool
    {
        $this->written('An add-on\'s record');
        $record = $this->record($owner, $type, $id);
        if ($record !== null) {
            $this->remove([$record]);
        }

        return $record !== null;
    }

    public function query(RecordOwner $owner, string $type, ObjectQuery $query): array
    {
        return $this->page($owner, $type, $query)['records'];
    }

    public function count(RecordOwner $owner, string $type, ObjectQuery $query): int
    {
        return \count($this->matching($owner, $type, $query));
    }

    public function page(RecordOwner $owner, string $type, ObjectQuery $query): array
    {
        $way = $query->descending ? -1 : 1;
        $found = $this->matching($owner, $type, $query);
        usort($found, fn(AddOnRecord $one, AddOnRecord $other): int => $way * self::compareKeys($this->key($one, $query->orderBy), $this->key($other, $query->orderBy)));
        $cursor = $query->cursor;
        if ($cursor !== null) {
            if ($found !== [] && \count($cursor) !== \count($this->key($found[0], $query->orderBy))) {
                throw new RecordRefused(ObjectQuery::NO_CURSOR);
            }
            $found = array_values(array_filter($found, fn(AddOnRecord $one): bool => $way * self::compareKeys($this->key($one, $query->orderBy), $cursor) > 0));
        }
        $page = \array_slice($found, 0, $query->limit);
        $more = \count($found) > $query->limit;

        return ['records' => array_map(self::stored(...), $page), 'next' => $more && $page !== [] ? ObjectQuery::cursorAfter($query->orderBy, $this->key(end($page), $query->orderBy)) : null, 'has_more' => $more];
    }

    public function increment(RecordOwner $owner, string $type, int $id, string $field, int|float $by, array $indexed): ?StoredRecord
    {
        $this->written('An add-on\'s record');
        Contract::holds($this->transactions === null || $this->transactions->isOpen(), 'It adds inside a transaction.');
        $record = $this->record($owner, $type, $id);
        if ($record === null) {
            return null;
        }
        $current = $record->data()[$field] ?? 0;
        if (!\is_int($current) && !\is_float($current)) {
            throw new RecordRefused('"%s" is not a number to add to.', values: [$field]);
        }
        if (!is_finite((float) ($current + $by))) {
            throw new RecordRefused('The number is too large');
        }

        return $this->changed($record, [$field => $current + $by] + $record->data(), $indexed);
    }

    public function reindex(RecordOwner $owner, string $type, array $indexed, int $most = 5000): int
    {
        $this->written('An add-on\'s record');
        $missing = array_filter($this->records, fn(AddOnRecord $record): bool => self::isOf($record, $owner, $type) && array_any($indexed, fn(string $field): bool => $this->field($owner, AddOnField::OBJECT, $record->id(), $field) === null));
        $missing = \array_slice($missing, 0, $most);
        foreach ($missing as $record) {
            $this->index($record, $indexed);
        }

        return \count($missing);
    }

    public function fieldValue(RecordOwner $owner, string $kind, int $recordId, string $field): mixed
    {
        return $this->field($owner, $kind, $recordId, $field)?->value();
    }

    public function lockedField(RecordOwner $owner, string $kind, int $recordId, string $field): mixed
    {
        $this->written('An add-on\'s field, held');

        return $this->field($owner, $kind, $recordId, $field)?->value();
    }

    public function fieldsOf(RecordOwner $owner, string $kind, int $recordId): array
    {
        return $this->fieldsOfMany($owner, $kind, [$recordId])[$recordId] ?? [];
    }

    public function fieldsOfMany(RecordOwner $owner, string $kind, array $recordIds): array
    {
        $found = [];
        foreach ($this->fields as $field) {
            if (self::read($field, 'owner') === $owner->key() && self::read($field, 'kind') === $kind && \in_array($field->recordId(), $recordIds, true)) {
                $found[$field->recordId()][$field->field()] = $field->value();
            }
        }

        return $found;
    }

    public function setField(RecordOwner $owner, string $kind, int $recordId, string $field, mixed $value): void
    {
        $this->written('An add-on\'s field');
        $row = $this->field($owner, $kind, $recordId, $field);
        if ($value === null) {
            $this->fields = array_values(array_filter($this->fields, static fn(AddOnField $one): bool => $one !== $row));
        } elseif ($row !== null) {
            $row->set(self::asJson($value));
        } else {
            $this->keep(new AddOnField($owner, $kind, $recordId, $field, self::asJson($value)));
        }
    }

    public function exists(string $kind, int $id): bool
    {
        return \in_array($id, $this->shop[$kind] ?? throw new \InvalidArgumentException(\sprintf('No table keeps the shop\'s %ss.', $kind)), true);
    }

    public function takeTurn(RecordOwner $owner, string $type): void
    {
        // One request at a time here: only the transaction is asked for, as the database's asks.
        $this->written('A turn at an add-on\'s records');
    }

    public function forgetOwner(RecordOwner $owner): void
    {
        $this->written('An add-on\'s record');
        $this->records = array_filter($this->records, static fn(AddOnRecord $record): bool => $record->owner()->key() !== $owner->key());
        $this->fields = array_values(array_filter($this->fields, static fn(AddOnField $field): bool => self::read($field, 'owner') !== $owner->key()));
    }

    public function holdingEmail(RecordOwner $owner, string $email): array
    {
        return array_map(self::exported(...), $this->holding($email, $owner));
    }

    public function forgetHoldingEmail(string $email): void
    {
        $this->written('An add-on\'s record');
        $this->remove($this->holding($email, null));
        $this->fields = array_values(array_filter($this->fields, static fn(AddOnField $field): bool => self::read($field, 'kind') === AddOnField::OBJECT || !HeldEmail::in((string) json_encode($field->value()), $email)));
    }

    public function owners(): array
    {
        $keys = array_map(static fn(AddOnRecord $record): string => $record->owner()->key(), array_values($this->records));
        foreach ($this->fields as $field) {
            $owner = self::read($field, 'owner');
            $keys[] = \is_string($owner) ? $owner : '';
        }
        $keys = array_values(array_unique($keys));
        sort($keys);

        return array_map(RecordOwner::of(...), $keys);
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

    public function ofOrders(RecordOwner $owner, array $orderIds): array
    {
        return array_map(self::exported(...), $this->naming('order', $orderIds, $owner));
    }

    public function ofCustomer(RecordOwner $owner, int $customerId): array
    {
        return array_map(self::exported(...), $this->naming('customer', [$customerId], $owner));
    }

    public function all(RecordOwner $owner): array
    {
        return array_map(self::exported(...), array_values(array_filter($this->records, static fn(AddOnRecord $record): bool => $record->owner()->key() === $owner->key())));
    }

    private function now(): \DateTimeImmutable
    {
        // The columns keep whole seconds, in UTC.
        $now = $this->clock->now()->setTimezone(new \DateTimeZone('UTC'));

        return $now->setTime((int) $now->format('H'), (int) $now->format('i'), (int) $now->format('s'));
    }

    /**
     * @param array<string, mixed> $data
     * @param list<string>         $indexed
     */
    private function changed(AddOnRecord $record, array $data, array $indexed): StoredRecord
    {
        $record->change(self::asJson($data), $this->now());
        self::property($record, 'version')->setValue($record, $record->version() + 1);
        $this->index($record, $indexed);

        return self::stored($record);
    }

    private function record(RecordOwner $owner, string $type, int $id): ?AddOnRecord
    {
        $record = $this->records[$id] ?? null;

        return $record !== null && self::isOf($record, $owner, $type) ? $record : null;
    }

    private static function isOf(AddOnRecord $record, RecordOwner $owner, string $type): bool
    {
        return $record->owner()->key() === $owner->key() && MappedKeys::same($record->type(), $type);
    }

    private function field(RecordOwner $owner, string $kind, int $recordId, string $field): ?AddOnField
    {
        return array_find($this->fields, static fn(AddOnField $one): bool => self::read($one, 'owner') === $owner->key() && self::read($one, 'kind') === $kind && $one->recordId() === $recordId && MappedKeys::same($one->field(), $field));
    }

    private function keep(AddOnField $field): void
    {
        MappedKeys::refuseDuplicate($field, $this->fields);
        $this->fields[] = $field;
    }

    /** @param list<string> $indexed */
    private function index(AddOnRecord $record, array $indexed): void
    {
        foreach ($indexed as $name) {
            $row = $this->field($record->owner(), AddOnField::OBJECT, $record->id(), $name);
            if ($row === null) {
                $row = new AddOnField($record->owner(), AddOnField::OBJECT, $record->id(), $name, null);
                $this->keep($row);
            }
            $row->index($record->data()[$name] ?? null);
        }
    }

    /** @param array<string, mixed> $data */
    private function referencesExist(array $data): void
    {
        foreach (AddOnRecord::references($data) as [$kind, $id]) {
            if (($kind === 'product' || $kind === 'order') && !$this->exists($kind, $id)) {
                throw new RecordRefused('There is no %s %d in this shop.', values: [$kind, $id]);
            }
        }
    }

    /** @return list<AddOnRecord> */
    private function matching(RecordOwner $owner, string $type, ObjectQuery $query): array
    {
        return array_values(array_filter($this->records, fn(AddOnRecord $record): bool => self::isOf($record, $owner, $type) && array_all($query->where, function (array $filter) use ($record): bool {
            [$field, $operator, $value, $kind] = $filter;
            if ($kind !== 'id' && $kind !== 'moment' && $this->field($record->owner(), AddOnField::OBJECT, $record->id(), $field) === null) {
                // Not indexed: a query by the field does not see the record.
                return false;
            }
            $held = $this->held($record, $field, $kind);
            if ($value === null) {
                return ($operator === '=') === ($held === null);
            }
            if ($operator === 'in' || $operator === 'not in') {
                $among = array_any(\is_array($value) ? $value : [], static fn(mixed $one): bool => $one !== null && $held !== null && ($held <=> self::compared($kind, $one)) === 0);

                return ($operator === 'in') === $among;
            }
            $order = $held <=> self::compared($kind, $value);

            // What is empty compares with nothing, as NULL does.
            return $held !== null && match ($operator) {
                '=' => $order === 0,
                '!=' => $order !== 0,
                '<' => $order < 0,
                '<=' => $order <= 0,
                '>' => $order > 0,
                '>=' => $order >= 0,
                default => throw new \LogicException($operator),
            };
        })));
    }

    /** What the database compares of a record: the column the field's kind is kept in. */
    private function held(AddOnRecord $record, string $field, string $kind): int|float|string|null
    {
        if ($kind === 'id') {
            return $record->id();
        }
        if ($kind === 'moment') {
            return ($field === 'created_at' ? $record->createdAt() : $record->updatedAt())->getTimestamp();
        }
        $row = $this->field($record->owner(), AddOnField::OBJECT, $record->id(), $field);
        if ($row === null) {
            return null;
        }
        $held = self::read($row, self::column($kind));

        return match (true) {
            $held === null => null,
            $held instanceof \DateTimeImmutable => $held->getTimestamp(),
            self::column($kind) === 'valueNumber' => is_numeric($held) ? (float) $held : null,
            default => self::collated($held),
        };
    }

    private static function compared(string $kind, mixed $value): int|float|string
    {
        if ($kind === 'id' || $kind === 'moment') {
            return $kind === 'id' ? (is_numeric($value) ? (int) $value : 0) : new \DateTimeImmutable(\is_string($value) ? $value : '')->getTimestamp();
        }
        $row = new AddOnField(RecordOwner::plugin('compared'), AddOnField::OBJECT, 1, 'compared', null);
        $row->index($value);
        $held = self::read($row, self::column($kind));

        return $held instanceof \DateTimeImmutable ? $held->getTimestamp() : (self::column($kind) === 'valueNumber' ? (is_numeric($held) ? (float) $held : 0.0) : self::collated($held));
    }

    private static function column(string $kind): string
    {
        return match (true) {
            \in_array($kind, [...ObjectQuery::REFERENCES, 'number', 'money', 'boolean'], true) => 'valueNumber',
            \in_array($kind, ['date', 'datetime'], true) => 'valueDate',
            default => 'valueText',
        };
    }

    /** Letter case and the spaces at the end aside, as the _ci collations compare. */
    private static function collated(mixed $text): string
    {
        return mb_strtolower(rtrim(\is_string($text) ? $text : ''));
    }

    /**
     * What a record is sorted by: the number, then the text, then the id; one without a value first.
     *
     * @return list<int|float|string>
     */
    private function key(AddOnRecord $record, string $orderBy): array
    {
        if ($orderBy === 'id') {
            return [$record->id()];
        }
        if ($orderBy === 'created_at' || $orderBy === 'updated_at') {
            return [($orderBy === 'created_at' ? $record->createdAt() : $record->updatedAt())->format(\DATE_ATOM), $record->id()];
        }
        $row = $this->field($record->owner(), AddOnField::OBJECT, $record->id(), $orderBy);
        $number = $row === null ? null : self::read($row, 'valueNumber');

        return [is_numeric($number) ? (float) $number : -999999999999999.0, self::collated($row === null ? null : self::read($row, 'valueText')), $record->id()];
    }

    /**
     * @param list<mixed> $one
     * @param list<mixed> $other
     */
    private static function compareKeys(array $one, array $other): int
    {
        return $one <=> $other;
    }

    /** @return list<AddOnRecord> */
    private function holding(string $email, ?RecordOwner $owner): array
    {
        return trim($email) === '' ? [] : array_values(array_filter($this->records, static fn(AddOnRecord $record): bool => ($owner === null || $record->owner()->key() === $owner->key()) && HeldEmail::in((string) json_encode($record->data()), $email)));
    }

    /**
     * @param list<int> $ids
     *
     * @return list<AddOnRecord>
     */
    private function naming(string $kind, array $ids, ?RecordOwner $owner): array
    {
        return array_values(array_filter($this->records, static fn(AddOnRecord $record): bool => ($owner === null || $record->owner()->key() === $owner->key()) && array_any(AddOnRecord::references($record->data()), static fn(array $named): bool => $named[0] === $kind && \in_array($named[1], $ids, true))));
    }

    private function forgetAbout(string $kind, int $id): void
    {
        $this->written('An add-on\'s record');
        $this->remove($this->naming($kind, [$id], null));
        $this->fields = array_values(array_filter($this->fields, static fn(AddOnField $field): bool => self::read($field, 'kind') !== $kind || $field->recordId() !== $id));
    }

    /** @param list<AddOnRecord> $records */
    private function remove(array $records): void
    {
        foreach ($records as $record) {
            unset($this->records[$record->id()]);
            $this->fields = array_values(array_filter($this->fields, static fn(AddOnField $field): bool => self::read($field, 'kind') !== AddOnField::OBJECT || $field->recordId() !== $record->id()));
        }
    }

    private static function stored(AddOnRecord $record): StoredRecord
    {
        return new StoredRecord($record->id(), $record->type(), $record->version(), $record->createdAt(), $record->updatedAt(), $record->data());
    }

    /** @return array<string, mixed> */
    private static function exported(AddOnRecord $record): array
    {
        return self::stored($record)->toArray();
    }

    /**
     * As the column gives it back: what JSON cannot hold is refused, and an object is an array.
     *
     * @template T
     *
     * @param T $value
     *
     * @return T
     */
    private static function asJson(mixed $value): mixed
    {
        /** @var T $read */
        $read = json_decode(json_encode($value, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION), true, 512, \JSON_THROW_ON_ERROR);

        return $read;
    }

    private static function property(object $entity, string $name): \ReflectionProperty
    {
        return new \ReflectionProperty($entity, $name);
    }

    private static function read(AddOnField $field, string $name): mixed
    {
        return self::property($field, $name)->getValue($field);
    }
}
