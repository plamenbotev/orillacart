<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine;

/**
 * How every table of the shop's and of its add-ons' is made, whatever the server's defaults are: they differ from host
 * to host. An older row format (COMPACT) has no room for an order's row, nor for the longer keys. And one collation in
 * all of them, WordPress's own tables' where it can be: MySQL refuses to compare texts of two.
 */
final class TableOptions
{
    /** What WordPress gives its own tables on any server the shop runs on. */
    private const string COLLATION = 'utf8mb4_unicode_520_ci';

    /**
     * @param string $site the collation of the site's tables (wpdb's); one the shop's texts do not fit in, or that
     *                     tells capitals apart, as the shop's keys must not, is not taken
     */
    public static function collation(string $site): string
    {
        return preg_match('/\Autf8mb4_\w+_ci\z/', $site) === 1 ? $site : self::COLLATION;
    }

    /** What ends a CREATE TABLE. InnoDB: another engine would not take part in a transaction. */
    public static function ending(string $collation): string
    {
        return 'DEFAULT CHARACTER SET utf8mb4 COLLATE ' . self::collation($collation) . ' ENGINE = InnoDB ROW_FORMAT = DYNAMIC';
    }

    /** A CREATE TABLE as Doctrine writes one, with that ending in place of its own; any other statement as it is. */
    public static function in(string $sql, string $collation): string
    {
        if (preg_match('/\A\s*CREATE TABLE\b/i', $sql) !== 1) {
            return $sql;
        }

        $made = preg_replace('/\)\s*DEFAULT CHARACTER SET utf8mb4(?: COLLATE `?\w+`?)?(?: ENGINE = InnoDB)?(?: COMMENT = \'\')?\s*\z/', ') ' . self::ending($collation), $sql, count: $endings);
        if ($made === null || $endings !== 1) {
            throw new \LogicException('A migration\'s CREATE TABLE ends with ") DEFAULT CHARACTER SET utf8mb4", as Doctrine writes it: ' . $sql);
        }

        return $made;
    }
}
