<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application\Plugin;

use OrillaCart\Customers\Application\Accounts;
use OrillaCart\Customers\Domain\CustomerNotFound;
use OrillaCart\Extension\Data\Kind;
use OrillaCart\Extension\Data\Objects;
use OrillaCart\Extension\Data\ObjectType;
use OrillaCart\Extension\Data\RecordField;
use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Data\Store;
use OrillaCart\Extension\Data\StorePart;
use OrillaCart\Records\Application\ObjectStore;
use OrillaCart\Records\Application\RecordFieldWriting;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Records\Domain\RecordRefused;
use OrillaCart\Shared\Persistence\Transactions;

/** What one plugin, or one part of it, keeps in the shop's store: every call is for that one alone, whatever name it gives. */
final readonly class PluginStore implements Store
{
    /** @throws \LogicException for a class that does not fit its fields */
    public function __construct(
        private RecordOwner $owner,
        private StorePart $declaration,
        private ObjectStore $store,
        private RecordFieldWriting $writing,
        private Accounts $accounts,
        private Transactions $transactions,
    ) {
        $classes = array_filter(array_column($declaration->objects, 'class'), is_string(...));
        if ($classes !== array_unique($classes)) {
            throw new \LogicException(\sprintf('Two objects of the store "%s" are of one class.', $declaration->name));
        }
        foreach ($declaration->objects as $type) {
            if ($type->class !== null) {
                PluginObjectClass::of($type, $type->class);
            }
        }
    }

    public function fields(ShopRecord $record, int $id): array
    {
        $kept = $this->store->fieldsOf($this->owner, $record->value, $id);
        $fields = [];
        foreach ($this->declared($record) as $name => $field) {
            $fields[$name] = PluginValues::given($field->kind, $kept[$name] ?? null);
        }

        return $fields;
    }

    public function setFields(ShopRecord $record, int $id, array $values): void
    {
        $declared = $this->declared($record);
        $checked = [];
        $filters = false;
        $shared = [];
        try {
            foreach ($values as $name => $value) {
                $field = $declared[$name] ?? throw new RecordRefused('The store "%s" declares no field "%s" on this record.', values: [$this->declaration->name, $name]);
                $checked[$field->name] = PluginValues::kept($field->name, $field->kind, $field->of, $value, $field->longest);
                $filters = $filters || $field->filter !== null;
                if ($field->shared) {
                    $shared[] = $field->name;
                }
            }
            $this->writing->write($this->owner, $record->value, $id, $checked, $filters, $shared);
        } catch (RecordRefused|CustomerNotFound $e) {
            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }

    public function increment(ShopRecord $record, int $id, string $field, int|float $by = 1): int|float
    {
        if (($this->declared($record)[$field] ?? null)?->kind !== Kind::Number) {
            throw new \InvalidArgumentException(\sprintf('The store "%s" has no number "%s" on this record to add to.', $this->declaration->name, $field));
        }

        return $this->transactions->run(function () use ($record, $id, $field, $by): int|float {
            $kept = $this->store->lockedField($this->owner, $record->value, $id, $field);
            $sum = (\is_int($kept) || \is_float($kept) ? $kept : 0) + $by;
            $this->setFields($record, $id, [$field => $sum]);

            return $sum;
        });
    }

    public function objects(string $name): Objects
    {
        $type = array_find($this->declaration->objects, static fn(ObjectType $type): bool => $type->name === $name && $type->class === null)
            ?? throw new \LogicException(\sprintf('The store "%s" declares no object "%s" without a class; one with a class is asked for by it (objectsOf()).', $this->declaration->name, $name));

        return new PluginObjects($this->owner, $type, new PlainObjects($type), $this->store, $this->accounts, $this->transactions);
    }

    public function objectsOf(string $class): Objects
    {
        $type = array_find($this->declaration->objects, static fn(ObjectType $type): bool => $type->class === $class)
            ?? throw new \LogicException(\sprintf('The store "%s" declares no object of the class %s.', $this->declaration->name, $class));

        return new PluginObjects($this->owner, $type, PluginObjectClass::of($type, $class), $this->store, $this->accounts, $this->transactions);
    }

    public function part(StorePart $part): Store
    {
        if ($this->owner->part !== null) {
            throw new \LogicException(\sprintf('"%s" is a part itself, and has none.', $this->declaration->name));
        }

        return new self(RecordOwner::plugin($this->owner->plugin, $part->name), $part, $this->store, $this->writing, $this->accounts, $this->transactions);
    }

    public function all(): array
    {
        return $this->store->all($this->owner);
    }

    public function index(int $most = 5000): int
    {
        return $this->transactions->run(fn(): int => max([0, ...array_map(fn(ObjectType $type): int => $this->store->reindex($this->owner, $type->name, PluginObjects::indexed($type), max(1, $most)), $this->declaration->objects)]));
    }

    public function forget(): void
    {
        $this->transactions->run(fn() => $this->store->forgetOwner($this->owner));
    }

    /** @return array<string, RecordField> */
    private function declared(ShopRecord $record): array
    {
        return array_column(array_filter($this->declaration->fields, static fn(RecordField $field): bool => $field->on === $record), null, 'name');
    }
}
