<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application\Plugin;

use OrillaCart\Customers\Application\Accounts;
use OrillaCart\Extension\Data\ChangedMeanwhile;
use OrillaCart\Extension\Data\Field;
use OrillaCart\Extension\Data\KeptObject;
use OrillaCart\Extension\Data\Kind;
use OrillaCart\Extension\Data\ObjectPage;
use OrillaCart\Extension\Data\ObjectQuery;
use OrillaCart\Extension\Data\Objects;
use OrillaCart\Extension\Data\ObjectType;
use OrillaCart\Records\Application\Dto\ObjectQuery as StoreQuery;
use OrillaCart\Records\Application\Dto\StoredRecord;
use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Records\Domain\RecordChanged;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Records\Domain\RecordRefused;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * A plugin's objects of one kind, over the shop's store: each value checked against the declaration on the way in, and
 * the plugin's own class filled on the way out.
 *
 * @template T of object|array<string, mixed>
 *
 * @implements Objects<T>
 */
final readonly class PluginObjects implements Objects
{
    /** @var array<string, Field> */
    private array $fields;

    /** @param ObjectShape<T> $shape */
    public function __construct(
        private RecordOwner $owner,
        private ObjectType $type,
        private ObjectShape $shape,
        private ObjectStore $store,
        private Accounts $accounts,
        private Transactions $transactions,
    ) {
        $this->fields = array_column($type->fields, null, 'name');
    }

    public function create(object|array $data): KeptObject
    {
        return $this->saved(function () use ($data): KeptObject {
            $values = $this->checked($this->shape->values($data));

            return $this->given($this->store->create($this->owner, $this->type->name, $values, self::indexed($this->type)));
        });
    }

    public function find(int $id): ?KeptObject
    {
        $found = $this->store->find($this->owner, $this->type->name, $id);

        return $found === null ? null : $this->given($found);
    }

    public function locked(int $id): ?KeptObject
    {
        if (!$this->transactions->isOpen()) {
            throw new \LogicException('An object is held only inside a transaction: Transactions::run().');
        }
        $found = $this->store->find($this->owner, $this->type->name, $id, true);

        return $found === null ? null : $this->given($found);
    }

    public function update(KeptObject $kept, object|array $data): KeptObject
    {
        return $this->saved(function () use ($kept, $data): KeptObject {
            $values = $this->checked(\is_array($data) ? $data : $this->shape->values($data));
            try {
                $updated = $this->store->update($this->owner, $this->type->name, $kept->id, $values, self::indexed($this->type), $kept->version);
            } catch (RecordChanged $e) {
                throw new ChangedMeanwhile(\sprintf('The object "%s" %d was changed meanwhile.', $this->type->name, $kept->id), 0, $e);
            }

            return $this->given($updated ?? throw new ChangedMeanwhile(\sprintf('The object "%s" %d is no longer there.', $this->type->name, $kept->id)));
        });
    }

    public function inTurn(\Closure $work): mixed
    {
        return $this->transactions->run(function () use ($work): mixed {
            $this->store->takeTurn($this->owner, $this->type->name);

            return $work();
        });
    }

    public function delete(int $id): bool
    {
        return $this->saved(fn(): bool => $this->store->delete($this->owner, $this->type->name, $id));
    }

    public function query(ObjectQuery $query = new ObjectQuery()): ObjectPage
    {
        return self::told(function () use ($query): ObjectPage {
            $page = $this->store->page($this->owner, $this->type->name, $this->asked($query));

            return new ObjectPage(array_map($this->given(...), $page['records']), $page['next']);
        });
    }

    public function count(array $where = []): int
    {
        return self::told(fn(): int => $this->store->count($this->owner, $this->type->name, $this->asked(new ObjectQuery($where))));
    }

    public function increment(int $id, string $field, int|float $by = 1): ?KeptObject
    {
        if (($this->fields[$field] ?? null)?->kind !== Kind::Number) {
            throw new \InvalidArgumentException(\sprintf('The object "%s" has no number "%s" to add to.', $this->type->name, $field));
        }

        return $this->saved(function () use ($id, $field, $by): ?KeptObject {
            $sum = $this->store->increment($this->owner, $this->type->name, $id, $field, $by, self::indexed($this->type));
            if ($sum === null) {
                return null;
            }
            // Checked once added, under the record's lock; what throws takes the sum back with it.
            $this->checked([$field => $sum->data[$field] ?? null]);

            return $this->given($sum);
        });
    }

    /**
     * The fields the store indexes: those declared so, and every record named, which queries, a person's export and
     * erasure find the object by.
     *
     * @return list<string>
     */
    public static function indexed(ObjectType $type): array
    {
        return array_column(array_filter($type->fields, static fn(Field $field): bool => $field->indexed || self::names($field->kind)), 'name');
    }

    private static function names(Kind $kind): bool
    {
        return \in_array($kind, [Kind::Order, Kind::Product, Kind::Customer], true);
    }

    /**
     * @param array<mixed> $values
     *
     * @return array<string, mixed> as the store keeps them
     */
    private function checked(array $values): array
    {
        $checked = [];
        foreach ($values as $name => $value) {
            $field = $this->fields[$name] ?? throw new RecordRefused('The object "%s" has no field "%s".', values: [$this->type->name, $name]);
            $this->shape->check($field->name, $value);
            $checked[$field->name] = PluginValues::kept($field->name, $field->kind, $field->of, $value, $field->longest, $field->indexed);
            if ($field->kind === Kind::Customer && \is_int($value) && !$this->accounts->isShopCustomer($value)) {
                throw new RecordRefused('There is no customer %d in this shop.', values: [$value]);
            }
        }

        return $checked;
    }

    private function asked(ObjectQuery $query): StoreQuery
    {
        $indexed = [];
        foreach (self::indexed($this->type) as $field) {
            $indexed[$field] = PluginValues::kind($this->fields[$field]->kind);
        }

        return StoreQuery::of(
            $indexed,
            $query->where,
            $query->orderBy,
            $query->limit,
            $query->after === null ? null : StoreQuery::cursorOf($query->after, ltrim($query->orderBy, '-')),
            fn(string $field, string $kind, mixed $value): mixed => match ($kind) {
                'id' => \is_int($value) ? $value : throw new RecordRefused('"id" is compared with a whole number.'),
                'moment' => PluginValues::kept($field, Kind::Date, [], $value),
                default => self::compared($this->fields[$field], $value),
            },
        );
    }

    /** A value a query compares a field with, as the store keeps the field's. */
    private static function compared(Field $field, mixed $value): mixed
    {
        // No order has the number 0: that finds nothing, and is no mistake.
        if ((self::names($field->kind) && \is_int($value)) || ($field->kind === Kind::Money && \is_string($value) && PluginValues::isAmount($value))) {
            return $value;
        }

        return PluginValues::kept($field->name, $field->kind, $field->of, $value, $field->longest);
    }

    /** @return KeptObject<T> */
    private function given(StoredRecord $record): KeptObject
    {
        $values = [];
        foreach ($this->fields as $name => $field) {
            // One added since the record was kept is left to the shape: a class may have a default.
            if (\array_key_exists($name, $record->data)) {
                $values[$name] = PluginValues::given($field->kind, $record->data[$name]);
            }
        }
        $utc = new \DateTimeZone('UTC');

        return new KeptObject($record->id, $record->version, $record->createdAt->setTimezone($utc), $record->updatedAt->setTimezone($utc), $this->shape->make($values));
    }

    /**
     * @template R
     *
     * @param \Closure(): R $work
     *
     * @return R
     */
    private function saved(\Closure $work): mixed
    {
        return self::told(fn(): mixed => $this->transactions->run($work));
    }

    /**
     * What the shop refuses, said with what the plugin knows.
     *
     * @template R
     *
     * @param \Closure(): R $work
     *
     * @return R
     */
    private static function told(\Closure $work): mixed
    {
        try {
            return $work();
        } catch (RecordRefused $e) {
            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }
}
