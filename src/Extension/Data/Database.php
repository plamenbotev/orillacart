<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Data;

/**
 * Reads and writes an add-on's own tables on the database connection the shop's transactions run on, so what is
 * written inside Transactions::run() is saved with the shop's changes or not at all. WordPress's $wpdb gives no such
 * promise: where a site's tables are spread over several servers, it chooses one for each query.
 *
 * SQL names the add-on's tables in braces, as its steps do, and never holds a value: each is a ? or a :name, given
 * beside it. A value is a text, a number, true or false, null, a moment (kept in UTC as DATETIME), or a list of texts
 * or of whole numbers for IN (?). Since version 42.
 *
 *     $db->rows('SELECT * FROM {appointments} WHERE order_id = ? AND at > ?', [$order, $now]);
 */
interface Database
{
    /** A table's full name on this site, without quotes. */
    public function table(string $name): string;

    /**
     * Runs one INSERT, UPDATE, DELETE or REPLACE: in the transaction open now, or in one of its own.
     *
     * @param array<int<0, max>|string, mixed> $values
     *
     * @return int how many rows it changed
     */
    public function execute(string $sql, array $values = []): int;

    /**
     * Adds one row.
     *
     * @param array<string, mixed> $row values by column
     *
     * @return int the id MySQL gave it; 0 where the table gives none
     */
    public function insert(string $table, array $row): int;

    /**
     * What one SELECT finds. One that ends in FOR UPDATE, inside a transaction, keeps others from changing the rows
     * until it ends.
     *
     * @param array<int<0, max>|string, mixed> $values
     *
     * @return list<array<string, mixed>>
     */
    public function rows(string $sql, array $values = []): array;
}
