<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/**
 * What the add-on keeps in the shop's store, as it declared it (Registry::store()). No other add-on reads it here, and
 * it reads no other's. Each change is saved in the transaction open now (Registry::transactions()), or in one of its
 * own. Since version 42.
 */
interface Store
{
    /**
     * The add-on's fields on one of the shop's records: every one it declared there, null where nothing is set.
     *
     * @return array<string, mixed>
     */
    public function fields(ShopRecord $record, int $id): array;

    /**
     * Sets the fields given, all of them or none; the others stay, and null clears one.
     *
     * @param array<string, mixed> $values by field
     *
     * @throws \InvalidArgumentException for a value the field does not take, or a record that is not in the shop
     */
    public function setFields(ShopRecord $record, int $id, array $values): void;

    /**
     * Adds to a number field, at once for everyone: two adding together both count, and one that is not set counts from
     * 0. Take away with a number below 0 and look at the answer: below 0 there was not enough, so throw, and the
     * transaction it is in keeps nothing. Since version 43.
     *
     * @return int|float what it is now
     *
     * @throws \InvalidArgumentException for a field that is no number, a sum it does not take, or a record that is not in the shop
     */
    public function increment(ShopRecord $record, int $id, string $field, int|float $by = 1): int|float;

    /**
     * The add-on's objects of a kind declared without a class, as values by field.
     *
     * @return Objects<array<string, mixed>>
     *
     * @throws \LogicException when none is declared under the name, or it has a class
     */
    public function objects(string $name): Objects;

    /**
     * The add-on's objects of the kind declared with this class.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return Objects<T>
     *
     * @throws \LogicException when none is declared with it
     */
    public function objectsOf(string $class): Objects;

    /**
     * What one part of the add-on keeps, apart from the rest (StoreDeclaration::$parts), whether that part is on or not.
     *
     * @throws \LogicException for a mistake in the declaration, or from a part's store: a part has no parts
     */
    public function part(StorePart $part): self;

    /**
     * Every object kept here, of kinds no longer declared too, for a copy to hand out: its values by field as the shop
     * keeps them, with its id, type, created_at and updated_at.
     *
     * @return list<array<string, mixed>>
     */
    public function all(): array;

    /**
     * Makes the fields indexed now find the objects kept before they were. The shop does it for what the add-on
     * declares when it registers; call this when a part declares another indexed field.
     *
     * @param int $most how many objects of each kind at a call
     *
     * @return int how many it indexed: call again when it is no less than $most
     */
    public function index(int $most = 5000): int;

    /** Deletes everything kept here, objects and fields; of a part's store, that part's alone. */
    public function forget(): void;
}
