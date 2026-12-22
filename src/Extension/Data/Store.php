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
}
