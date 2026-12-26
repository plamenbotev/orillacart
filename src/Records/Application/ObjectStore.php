<?php

declare(strict_types=1);

namespace OrillaCart\Records\Application;

use OrillaCart\Records\Application\Dto\ObjectQuery;
use OrillaCart\Records\Application\Dto\StoredRecord;
use OrillaCart\Records\Domain\RecordChanged;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Records\Domain\RecordRefused;

/**
 * The records an add-on keeps, a plugin or a part of one: its own objects, and its fields on the shop's products, orders
 * and customers.
 * Every call is scoped to one owner; one owner never sees another's records.
 */
interface ObjectStore
{
    /**
     * @param array<string, mixed> $data
     * @param list<string>         $indexed the fields to index, from the declaration
     *
     * @throws RecordRefused for a product or an order that is not in the shop
     */
    public function create(RecordOwner $owner, string $type, array $data, array $indexed): StoredRecord;

    /** @param bool $lock held for the transaction open now, until it ends: nobody else changes it meanwhile */
    public function find(RecordOwner $owner, string $type, int $id, bool $lock = false): ?StoredRecord;

    /**
     * @param array<string, mixed> $data    the fields to change; the rest stay
     * @param list<string>         $indexed
     * @param int|null             $version the version the change was made from; null for one made from what is there now
     *
     * @return StoredRecord|null as saved, null when there is none
     *
     * @throws RecordChanged when it has another version by now
     * @throws RecordRefused as create()
     */
    public function update(RecordOwner $owner, string $type, int $id, array $data, array $indexed, ?int $version = null): ?StoredRecord;

    public function delete(RecordOwner $owner, string $type, int $id): bool;

    /**
     * @return list<StoredRecord>
     */
    public function query(RecordOwner $owner, string $type, ObjectQuery $query): array;

    public function count(RecordOwner $owner, string $type, ObjectQuery $query): int;

    /**
     * A page of the records that match: the records, where the next page starts (null after the last), and whether
     * there are more.
     *
     * @return array{records: list<StoredRecord>, next: ?string, has_more: bool}
     */
    public function page(RecordOwner $owner, string $type, ObjectQuery $query): array;

    /**
     * Adds a number to a number field of a record, atomically: two runs adding at once both count.
     *
     * @param list<string> $indexed
     *
     * @return StoredRecord|null as saved, null when there is none
     *
     * @throws RecordRefused for a field that holds no number, or a sum too large to be one
     */
    public function increment(RecordOwner $owner, string $type, int $id, string $field, int|float $by, array $indexed): ?StoredRecord;

    /**
     * Indexes the records of the type that miss a value of one of the fields (an index added in a later version),
     * at most $most of them; how many it indexed.
     *
     * @param list<string> $indexed
     */
    public function reindex(RecordOwner $owner, string $type, array $indexed, int $most = 5000): int;

    /** A field of the owner's on one of the shop's records. */
    public function fieldValue(RecordOwner $owner, string $kind, int $recordId, string $field): mixed;

    /** The field as it is kept now, held until the transaction ends: another that would change it waits. */
    public function lockedField(RecordOwner $owner, string $kind, int $recordId, string $field): mixed;

    /** @return array<string, mixed> every field of the owner's on the record */
    public function fieldsOf(RecordOwner $owner, string $kind, int $recordId): array;

    /**
     * The owner's fields on many records at once, for a list or an export.
     *
     * @param list<int> $recordIds
     *
     * @return array<int, array<string, mixed>> by record, the fields set on it
     */
    public function fieldsOfMany(RecordOwner $owner, string $kind, array $recordIds): array;

    public function setField(RecordOwner $owner, string $kind, int $recordId, string $field, mixed $value): void;

    /**
     * Waits for the turn at the owner's records of the type, and holds it until the transaction ends: of two that look
     * for a record and make it when there is none, the second finds the first's. Taken before the look.
     */
    public function takeTurn(RecordOwner $owner, string $type): void;

    /** Whether the shop has the product or order (kind "product" or "order") of the id. */
    public function exists(string $kind, int $id): bool;

    /** Everything of the owner's: on uninstalling. */
    public function forgetOwner(RecordOwner $owner): void;

    /**
     * The owner's records that hold the email in one of their fields, the address whole and in any form
     * (Extension\Privacy\HeldEmail): a record that refers to nobody and still is about a person, for the export.
     *
     * @return list<array<string, mixed>>
     */
    public function holdingEmail(RecordOwner $owner, string $email): array;

    /**
     * The records, of every owner, that hold the email of a person erased, and the add-ons' fields on the
     * shop's records that do.
     */
    public function forgetHoldingEmail(string $email): void;

    /** @return list<RecordOwner> who keeps anything */
    public function owners(): array;

    /** Everything about a customer, across owners: on erasure. */
    public function forgetCustomer(int $customerId): void;

    /**
     * Everything about an order, across owners: its fields and the records that refer to it, when its customer
     * is erased from it, or it is deleted.
     */
    public function forgetOrder(int $orderId): void;

    /** Everything about a product, across owners: when it is deleted for good. */
    public function forgetProduct(int $productId): void;

    /**
     * The owner's records that refer to one of the orders, for the personal data export.
     *
     * @param list<int> $orderIds
     *
     * @return list<array<string, mixed>>
     */
    public function ofOrders(RecordOwner $owner, array $orderIds): array;

    /**
     * The owner's records that refer to a customer, for the personal data export.
     *
     * @return list<array<string, mixed>>
     */
    public function ofCustomer(RecordOwner $owner, int $customerId): array;

    /**
     * Everything of the owner's, for export.
     *
     * @return list<array<string, mixed>>
     */
    public function all(RecordOwner $owner): array;
}
