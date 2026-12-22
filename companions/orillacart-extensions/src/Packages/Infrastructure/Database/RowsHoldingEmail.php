<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\Database;

use OrillaCart\Extension\Data\Database;
use OrillaCart\Extension\Privacy\HeldEmail;

/**
 * Deletes the rows of a table that hold a person's email in one of the columns: the address whole, in any case and
 * form (HeldEmail). The database chooses the rows worth reading, the text read decides, so `ann@x.com` erased leaves
 * what was kept of `joann@x.com`.
 */
final class RowsHoldingEmail
{
    /** A recording may hold megabytes: few are read at once. */
    private const int AT_ONCE = 20;

    /**
     * @param 'extension_runs'|'extension_recordings' $table
     * @param non-empty-list<literal-string>          $columns
     */
    public static function forget(Database $database, string $table, array $columns, string $email): void
    {
        if (trim($email) === '') {
            return;
        }
        [$where, $values] = HeldEmail::where('LOWER(CONCAT_WS(\' \', ' . implode(', ', $columns) . '))', $email);
        $after = 0;
        do {
            $rows = $database->rows('SELECT id, ' . implode(', ', $columns) . " FROM {{$table}} WHERE id > ?" . ($where === '' ? '' : ' AND ' . $where) . ' ORDER BY id LIMIT ' . self::AT_ONCE, [$after, ...$values]);
            $holding = [];
            foreach ($rows as $row) {
                $read = new Row($row);
                $after = $read->int('id');
                if (HeldEmail::in(implode("\n", array_map($read->text(...), $columns)), $email)) {
                    $holding[] = $after;
                }
            }
            if ($holding !== []) {
                $database->execute("DELETE FROM {{$table}} WHERE id IN (?)", [$holding]);
            }
        } while (\count($rows) === self::AT_ONCE);
    }
}
