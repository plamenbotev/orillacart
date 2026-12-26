<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Data\KeptObject;
use OrillaCart\Extension\Data\ObjectQuery;
use OrillaCart\Extension\Data\Objects;
use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Data\Store;
use OrillaCart\Extension\Data\Transactions;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use Psr\Clock\ClockInterface;

/**
 * An extension's own objects, and its fields on the shop's records, as its script reads and writes them: values checked
 * by ObjectDefinitions go in, and come out as a script has them. A script changes a record as it is now, whoever changed
 * it since it was read: it is held, then changed. What the store refuses is the script's error.
 */
final readonly class ExtensionRecords
{
    /** @param ClockInterface $clock the shop's (ShopTimeClock): moments are given in its zone */
    public function __construct(private ExtensionStore $store, private ObjectDefinitions $definitions, private Transactions $transactions, private ClockInterface $clock) {}

    /**
     * @param array<string, mixed> $checked
     *
     * @return array<string, mixed>
     */
    public function create(string $extension, string $type, array $checked): array
    {
        return self::said(fn(): array => $this->given($extension, $type, $this->objects($extension, $type)->create($this->kept($extension, $type, $checked))));
    }

    /** @return array<string, mixed>|null */
    public function find(string $extension, string $type, int $id): ?array
    {
        $found = self::said(fn(): ?KeptObject => $this->objects($extension, $type)->find($id));

        return $found === null ? null : $this->given($extension, $type, $found);
    }

    /**
     * @param array<string, mixed> $checked the fields to change; the rest stay
     *
     * @return array<string, mixed>|null null when there is none
     */
    public function update(string $extension, string $type, int $id, array $checked): ?array
    {
        return self::said(fn(): ?array => $this->transactions->run(function () use ($extension, $type, $id, $checked): ?array {
            $objects = $this->objects($extension, $type);
            $held = $objects->locked($id);

            return $held === null ? null : $this->given($extension, $type, $objects->update($held, $this->kept($extension, $type, $checked)));
        }));
    }

    /**
     * Changes the record a query finds, the oldest when it finds several, or makes one: two that ask at once make one.
     *
     * @param array<string, mixed>            $change the fields to change; the rest stay
     * @param \Closure(): array<string, mixed> $new    the whole of a new one, checked
     *
     * @return array<string, mixed>
     */
    public function upsert(string $extension, string $type, ObjectQuery $query, array $change, \Closure $new): array
    {
        return self::said(fn(): array => $this->objects($extension, $type)->inTurn(function () use ($extension, $type, $query, $change, $new): array {
            foreach ($this->ids($extension, $type, $query) as $id) {
                $changed = $this->update($extension, $type, $id, $change);
                if ($changed !== null) {
                    return $changed;
                }
            }

            return $this->create($extension, $type, $new());
        }));
    }

    public function delete(string $extension, string $type, int $id): bool
    {
        return self::said(fn(): bool => $this->objects($extension, $type)->delete($id));
    }

    /** @return array{records: list<array<string, mixed>>, next: ?string} */
    public function page(string $extension, string $type, ObjectQuery $query): array
    {
        $page = self::said(fn() => $this->objects($extension, $type)->query($query));

        return ['records' => array_map(fn(KeptObject $one): array => $this->given($extension, $type, $one), $page->objects), 'next' => $page->next];
    }

    /** @return list<int> the ids of a page */
    public function ids(string $extension, string $type, ObjectQuery $query): array
    {
        return self::said(fn(): array => array_map(static fn(KeptObject $one): int => $one->id, $this->objects($extension, $type)->query($query)->objects));
    }

    public function count(string $extension, string $type, ObjectQuery $query): int
    {
        return self::said(fn(): int => $this->objects($extension, $type)->count($query->where));
    }

    /** @return array<string, mixed>|null */
    public function increment(string $extension, string $type, int $id, string $field, int|float $by): ?array
    {
        $names = StoredValues::names(array_keys($this->definitions->object($extension, $type)));
        $sum = self::said(fn(): ?KeptObject => $this->objects($extension, $type)->increment($id, $names[$field] ?? $field, $by));

        return $sum === null ? null : $this->given($extension, $type, $sum);
    }

    /** @return array<string, mixed> the fields set on the record */
    public function fields(string $extension, ShopRecord $record, int $id): array
    {
        $kept = $this->part($extension)->fields($record, $id);
        $fields = [];
        foreach ($this->declared($extension, $record) as $field) {
            if (isset($kept[$field->kept])) {
                $fields[$field->name] = StoredValues::given($field->kind, $kept[$field->kept], $this->clock->now()->getTimezone());
            }
        }

        return $fields;
    }

    /**
     * @param mixed $checked null clears it: where there is no such record, that does nothing
     *
     * @throws ScriptError for a record that is not in the shop
     */
    public function setField(string $extension, ShopRecord $record, int $id, string $name, mixed $checked): void
    {
        $field = $this->declared($extension, $record)[$name] ?? throw new ScriptError(\sprintf('No field "%s" is declared on %s.', $name, $record->value));
        try {
            $this->part($extension)->setFields($record, $id, [$field->kept => StoredValues::kept($field->kind, $checked)]);
        } catch (\InvalidArgumentException $e) {
            if ($checked !== null) {
                throw new ScriptError($e->getMessage(), 0, $e);
            }
        }
    }

    /** @throws ScriptError for a field that is no number, or a record that is not in the shop */
    public function incrementField(string $extension, ShopRecord $record, int $id, string $name, int|float $by): int|float
    {
        $field = $this->declared($extension, $record)[$name] ?? throw new ScriptError(\sprintf('No field "%s" is declared on %s.', $name, $record->value));

        return self::said(fn(): int|float => $this->part($extension)->increment($record, $id, $field->kept, $by));
    }

    private function part(string $extension): Store
    {
        return $this->store->of($this->definitions->part($extension));
    }

    /** @return array<string, DeclaredField> */
    private function declared(string $extension, ShopRecord $record): array
    {
        return DeclaredField::all($this->definitions->fields($extension, $record->value));
    }

    /** @return Objects<array<string, mixed>> */
    private function objects(string $extension, string $type): Objects
    {
        return $this->part($extension)->objects($this->definitions->kept($extension, $type));
    }

    /**
     * @param array<string, mixed> $checked
     *
     * @return array<string, mixed>
     */
    private function kept(string $extension, string $type, array $checked): array
    {
        $declared = $this->definitions->object($extension, $type);
        $values = [];
        foreach (StoredValues::names(array_keys($declared)) as $field => $kept) {
            if (\array_key_exists($field, $checked)) {
                $values[$kept] = StoredValues::kept($declared[$field][0], $checked[$field]);
            }
        }

        return $values;
    }

    /**
     * @param KeptObject<array<string, mixed>> $object
     *
     * @return array<string, mixed>
     */
    private function given(string $extension, string $type, KeptObject $object): array
    {
        $declared = $this->definitions->object($extension, $type);
        $zone = $this->clock->now()->getTimezone();
        $record = [];
        foreach (StoredValues::names(array_keys($declared)) as $field => $kept) {
            $record[$field] = StoredValues::given($declared[$field][0], $object->data[$kept] ?? null, $zone);
        }

        return $record + ['id' => $object->id, 'type' => $type, 'created_at' => $object->createdAt->setTimezone($zone)->format(\DATE_ATOM), 'updated_at' => $object->updatedAt->setTimezone($zone)->format(\DATE_ATOM)];
    }

    /**
     * @template T
     *
     * @param \Closure(): T $work
     * @param-immediately-invoked-callable $work
     *
     * @return T
     */
    private static function said(\Closure $work): mixed
    {
        try {
            return $work();
        } catch (\InvalidArgumentException $e) {
            throw new ScriptError($e->getMessage(), 0, $e);
        }
    }
}
