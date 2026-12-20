<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine\StrictMysqli;

use OrillaCart\Shared\Domain\Contract;

/**
 * Every statement that changes the database runs in a transaction of the shop's (design 79, PLAN 1159): one written
 * by hand (an UPDATE of a counter, a DELETE of a list, a DQL bulk update) as much as an entity saved, which
 * FlushInTransaction checks. A write outside one is kept on its own at once, whatever becomes of the work around it,
 * so a change made of several steps could be kept half done. Every statement of the shop's goes through the strict
 * connection, which asks here; WordPress's own statements go through wpdb, never through it, and are not seen. Nor
 * are a test's own (the rows it makes and cleans up): only the plugin's code is held to it.
 *
 * Only Transactions::run() counts, as for a flush (PLAN 1149): DoctrineTransactions marks where the shop's
 * transactions begin and end, on the database handle, which the shop's containers may share (PLAN 1150). A
 * transaction a repository began itself is not the shop's.
 *
 * What is let through is an allow-list of what changes no row: reads, the session's settings, the transactions'
 * own statements. Anything else is a write. What must be kept whatever the outcome (a failure counted, a run's log)
 * waits for Transactions::afterwards() and writes in its own transaction there. The schema is changed apart
 * (apart()): MySQL commits around a change to a table, so no transaction can hold one.
 */
final class WritesInTransaction
{
    /** The first word of a statement that changes no row. */
    private const array CHANGES_NOTHING = ['SELECT', 'SHOW', 'DESCRIBE', 'DESC', 'EXPLAIN', 'SET', 'DO', 'SIGNAL', 'START', 'BEGIN', 'COMMIT', 'ROLLBACK', 'SAVEPOINT', 'RELEASE'];

    /** @var \WeakMap<object, int>|null how deep the shop's transactions are on each handle */
    private static ?\WeakMap $open = null;
    private static int $apart = 0;

    /** A transaction of the shop's began on the handle. */
    public static function begun(object $handle): void
    {
        $open = self::open();
        $open[$handle] = ($open[$handle] ?? 0) + 1;
    }

    /** A transaction of the shop's on the handle was committed or rolled back. */
    public static function ended(object $handle): void
    {
        $open = self::open();
        $depth = ($open[$handle] ?? 0) - 1;
        if ($depth > 0) {
            $open[$handle] = $depth;
        } else {
            unset($open[$handle]);
        }
    }

    /**
     * Runs the work's statements apart from the shop's transactions: the schema's changes and the rows the same
     * migration moves, which MySQL commits one by one whatever is open. For the migrations and the uninstall alone.
     *
     * @template T
     *
     * @param \Closure(): T $work
     *
     * @return T
     */
    public static function apart(\Closure $work): mixed
    {
        ++self::$apart;
        try {
            return $work();
        } finally {
            --self::$apart;
        }
    }

    /** Refuses a statement that changes the database while no transaction of the shop's is open on the handle. */
    public static function check(object $handle, string $sql): void
    {
        if (!self::outside($handle, $sql) || !self::fromThePlugin()) {
            return;
        }
        Contract::holds(false, \sprintf('A statement that changes the database ran outside a transaction of the shop\'s (%s): run it inside Transactions::run(), so a change is kept whole or not at all; what must be kept whatever the outcome goes to Transactions::afterwards().', self::firstWords($sql)));
    }

    /** Whether the statement changes the database outside a transaction of the shop's on the handle, not apart. */
    public static function outside(object $handle, string $sql): bool
    {
        return self::$apart === 0 && self::changes($sql) && (self::open()[$handle] ?? 0) === 0;
    }

    /**
     * Whether the statement comes from the plugin's own code: the first caller past Doctrine and this database layer
     * is in src/. A test's own statements (its rows made and cleaned up) are the test's, not the shop's; WordPress
     * writes through wpdb and never comes here. Asked only of a write about to be refused, so it costs nothing else.
     */
    private static function fromThePlugin(): bool
    {
        $plugin = \dirname(__DIR__, 4) . \DIRECTORY_SEPARATOR;
        $layer = \dirname(__DIR__) . \DIRECTORY_SEPARATOR;
        foreach (debug_backtrace(\DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
            $file = $frame['file'] ?? '';
            if ($file === '' || str_starts_with($file, $layer) || str_starts_with($file, $plugin . 'vendor' . \DIRECTORY_SEPARATOR)) {
                continue;
            }

            return str_starts_with($file, $plugin . 'src' . \DIRECTORY_SEPARATOR);
        }

        return false;
    }

    /** Whether the statement may change a row: anything but what is known to change none. */
    public static function changes(string $sql): bool
    {
        // Comments and opening brackets before the first word: "(SELECT …) UNION (SELECT …)", "/* note */ UPDATE …".
        $start = preg_replace('~^(?:\s+|\(|/\*.*?\*/|(?:--\s|#)[^\n]*(?:\n|$))*~s', '', $sql) ?? $sql;

        return preg_match('/^([A-Za-z]+)\b/', $start, $word) !== 1 || !\in_array(strtoupper($word[1]), self::CHANGES_NOTHING, true);
    }

    /** What the broken contract names of the statement: its first three words (INSERT INTO a table), no values. */
    private static function firstWords(string $sql): string
    {
        $words = preg_split('/\s+/', trim($sql), 4);

        return implode(' ', \array_slice($words === false ? [] : $words, 0, 3));
    }

    /** @return \WeakMap<object, int> */
    private static function open(): \WeakMap
    {
        return self::$open ??= new \WeakMap();
    }
}
