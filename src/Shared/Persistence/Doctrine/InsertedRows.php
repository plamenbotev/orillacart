<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Persistence\Doctrine;

use Doctrine\DBAL\Connection;

/**
 * Many rows written at once (PLAN 1218): one INSERT for each chunk of them, so a long list neither runs a statement
 * per row nor makes one statement longer than the server takes. The table and the columns are the caller's own
 * names, never what came from outside; the values go as parameters.
 */
final class InsertedRows
{
    /**
     * @param list<string>                $columns
     * @param list<list<int|string|null>> $rows    each in the order of the columns
     * @param int                         $chunk   rows in one statement
     */
    public static function insert(Connection $connection, string $table, array $columns, array $rows, int $chunk): void
    {
        $row = '(' . implode(', ', array_fill(0, \count($columns), '?')) . ')';
        foreach (array_chunk($rows, max(1, $chunk)) as $part) {
            $connection->executeStatement(
                \sprintf('INSERT INTO %s (%s) VALUES %s', $table, implode(', ', $columns), implode(', ', array_fill(0, \count($part), $row))),
                array_merge(...$part),
            );
        }
    }
}
