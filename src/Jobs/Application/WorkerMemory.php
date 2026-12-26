<?php

declare(strict_types=1);

namespace OrillaCart\Jobs\Application;

/**
 * How much memory a worker may use before it stops for a fresh one to start (PLAN 1024): what was asked for, but
 * never more than four fifths of what PHP allows the process. Past PHP's own limit the worker does not stop, it
 * is killed in the middle of a job. A command-line process with WordPress and the shop loaded starts near 80 MB,
 * so under PHP's usual 128 MB a worker would stop after a few hundred jobs: it asks PHP for the room first.
 */
final class WorkerMemory
{
    /**
     * @param int    $asked    bytes, as --memory gives them
     * @param string $phpLimit PHP's memory_limit as the ini writes it: "128M", "1G", bytes, or "-1" for none
     *
     * @return int bytes
     */
    public static function limit(int $asked, string $phpLimit): int
    {
        $allowed = self::allowed($phpLimit);

        return $allowed === null ? $asked : min($asked, intdiv($allowed, 5) * 4);
    }

    /**
     * What PHP's limit must be for the worker to use what was asked for: null when it is that already.
     *
     * @return int|null bytes
     */
    public static function wanted(int $asked, string $phpLimit): ?int
    {
        $allowed = self::allowed($phpLimit);
        $wanted = intdiv($asked, 4) * 5;

        return $allowed === null || $allowed >= $wanted ? null : $wanted;
    }

    /** PHP's limit in bytes; null for none ("-1"), or one written in a way not known here. */
    private static function allowed(string $phpLimit): ?int
    {
        if (preg_match('/^\s*([1-9][0-9]*)\s*([KMG]?)\s*$/iD', $phpLimit, $found) !== 1) {
            return null;
        }

        return (int) $found[1] * ['' => 1, 'K' => 1024, 'M' => 1024 ** 2, 'G' => 1024 ** 3][strtoupper($found[2])];
    }
}
