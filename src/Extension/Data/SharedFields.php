<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/**
 * What the active add-ons and script extensions keep on the shop's products, orders and customers and let others read
 * (RecordField::$shared): to group customers by it, or to put it in a report. A field that does not say so is not here.
 * The action orillacart_record_fields_changed tells of each that changes. Since version 71.
 *
 * What is copied from here may be a person's: whoever keeps a copy gives it to their export and deletes it at their
 * erasure (Registry::personalData()).
 */
interface SharedFields
{
    /** @return list<SharedField> none of an add-on that is off */
    public function on(ShopRecord $record): array;

    /**
     * The shared fields of one record.
     *
     * @return array<string, mixed> by SharedField::$key, as Store::fields() answers them; the default where nothing is set
     */
    public function of(ShopRecord $record, int $id): array;

    /**
     * One field of many records, a page at a time: those that have it set, by their id, from the lowest after $after.
     *
     * @param string $key   a SharedField::$key
     * @param int    $limit 1 to 500
     *
     * @return array<int, mixed> by the record's id; fewer than $limit on the last page
     *
     * @throws \InvalidArgumentException for a field nobody shares, or another limit
     */
    public function values(ShopRecord $record, string $key, int $after = 0, int $limit = 500): array;
}
