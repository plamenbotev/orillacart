<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * PLAN 1340: InnoDB refuses an index longer than 1536 bytes in a database of 8 KB pages, and the table with it, so
 * the shop could not be installed on one.
 */
final class IndexLengthTest extends TestCase
{
    private const int MOST_BYTES = 1536;

    public function testNoIndexIsLongerThanADatabaseOfSmallPagesTakes(): void
    {
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $like = $wpdb->esc_like($wpdb->prefix . 'orillacart_') . '%';
        // A character counts as the bytes its character set may need, a number as the eight of the longest.
        $lengths = $wpdb->get_results($wpdb->prepare(
            'SELECT CONCAT(s.TABLE_NAME, ".", s.INDEX_NAME) AS name,
                SUM(IF(c.CHARACTER_MAXIMUM_LENGTH IS NULL, 8, COALESCE(s.SUB_PART, c.CHARACTER_MAXIMUM_LENGTH) * COALESCE(k.MAXLEN, 1) + 2)) AS bytes
            FROM information_schema.STATISTICS s
            JOIN information_schema.COLUMNS c ON c.TABLE_SCHEMA = s.TABLE_SCHEMA AND c.TABLE_NAME = s.TABLE_NAME AND c.COLUMN_NAME = s.COLUMN_NAME
            LEFT JOIN information_schema.CHARACTER_SETS k ON k.CHARACTER_SET_NAME = c.CHARACTER_SET_NAME
            WHERE s.TABLE_SCHEMA = DATABASE() AND s.TABLE_NAME LIKE %s AND s.INDEX_TYPE = "BTREE"
            GROUP BY s.TABLE_NAME, s.INDEX_NAME',
            $like,
        ), ARRAY_A);
        self::assertIsArray($lengths);
        self::assertGreaterThan(100, \count($lengths), 'the shop\'s indexes were found');

        $tooLong = [];
        foreach ($lengths as $index) {
            self::assertIsArray($index);
            self::assertIsNumeric($index['bytes']);
            if ((int) $index['bytes'] > self::MOST_BYTES) {
                $tooLong[] = $index;
            }
        }
        self::assertSame([], $tooLong);
    }
}
