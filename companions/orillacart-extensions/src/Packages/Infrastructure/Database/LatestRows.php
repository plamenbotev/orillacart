<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\Database;

use OrillaCart\Extension\Data\Database;

/** Lets an extension's oldest rows go, past the latest few it keeps. */
final class LatestRows
{
    /**
     * @param 'extension_runs'|'extension_recordings' $table
     * @param array{non-empty-string, list<string>}|null $where the column and its values, of the rows meant; null for all
     */
    public static function keep(Database $database, string $table, string $extension, int $most, ?array $where = null): void
    {
        $of = 'extension = ?' . ($where === null ? '' : " AND {$where[0]} IN (?)");
        $values = $where === null ? [$extension] : [$extension, $where[1]];
        $oldest = $database->rows("SELECT id FROM {{$table}} WHERE {$of} ORDER BY id DESC LIMIT 1 OFFSET ?", [...$values, $most - 1])[0] ?? null;
        if ($oldest !== null) {
            $database->execute("DELETE FROM {{$table}} WHERE {$of} AND id < ?", [...$values, new Row($oldest)->int('id')]);
        }
    }
}
