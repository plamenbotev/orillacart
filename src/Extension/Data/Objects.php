<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/**
 * The objects of one kind an add-on keeps (Store::objects(), objectsOf()). Since version 42.
 *
 *     $kept = $appointments->create(new Appointment(order: 17, startsAt: $at));
 *     $appointments->update($kept, ['note' => 'By the window']);
 *     $page = $appointments->query(new ObjectQuery(['startsAt >=' => $now], orderBy: 'startsAt'));
 *
 * @template T of object|array<string, mixed>
 */
interface Objects
{
    /**
     * @param T $data an object of the class declared, or the values by field: one not given is empty
     *
     * @return KeptObject<T>
     *
     * @throws \InvalidArgumentException for a value the field does not take, or an order, a product or a customer that is
     *                                   not in the shop
     */
    public function create(object|array $data): KeptObject;

    /** @return KeptObject<T>|null null when there is none, or it is another add-on's or of another kind */
    public function find(int $id): ?KeptObject;

    /**
     * As find(), and nobody else changes it until the transaction open now ends (Transactions::run()): an update of it
     * there is never refused as changed meanwhile.
     *
     * @return KeptObject<T>|null
     *
     * @throws \LogicException outside a transaction
     */
    public function locked(int $id): ?KeptObject;

    /**
     * Saves a change to an object as it was read: refused when it was changed or deleted since, so nobody's change is
     * written over.
     *
     * @param KeptObject<T>          $kept
     * @param T|array<string, mixed> $data an object of the class declared, or the values to change by field: the others stay
     *
     * @return KeptObject<T> as it is now
     *
     * @throws ChangedMeanwhile          read it again, and change that
     * @throws \InvalidArgumentException as create()
     */
    public function update(KeptObject $kept, object|array $data): KeptObject;

    /** Whether there was one. */
    public function delete(int $id): bool;

    /**
     * A page of the objects a query finds.
     *
     * @return ObjectPage<T>
     *
     * @throws \InvalidArgumentException for a field that is not indexed, or a value it is not compared with
     */
    public function query(ObjectQuery $query = new ObjectQuery()): ObjectPage;

    /**
     * How many match.
     *
     * @param array<string, mixed> $where as an ObjectQuery's
     *
     * @throws \InvalidArgumentException as query()
     */
    public function count(array $where = []): int;

    /**
     * Adds to a number field, below zero to take away: two that add at once both count.
     *
     * @return KeptObject<T>|null as it is now; null when there is none
     *
     * @throws \InvalidArgumentException when the field cannot hold the sum
     */
    public function increment(int $id, string $field, int|float $by = 1): ?KeptObject;
}
