<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\Database;

use OrillaCart\Extension\Data\Database;

/** Lets an extension's oldest rows go, past the latest few it keeps. */
final class LatestRows
{
    /** @param 'extension_runs'|'extension_recordings' $table */
    public static function keep(Database $database, string $table, string $extension, int $most): void
    {
        $oldest = $database->rows("SELECT id FROM {{$table}} WHERE extension = ? ORDER BY id DESC LIMIT 1 OFFSET ?", [$extension, $most - 1])[0] ?? null;
        if ($oldest !== null) {
            $database->execute("DELETE FROM {{$table}} WHERE extension = ? AND id < ?", [$extension, new Row($oldest)->int('id')]);
        }
    }
}
