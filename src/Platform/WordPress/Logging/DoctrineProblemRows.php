<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Logging;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * The problems kept on the shop's connection, in a transaction of the shop's of their own once the one open now has
 * ended, committed or rolled back (Transactions::afterwards(), PLAN 1172): a problem logged in work that failed is
 * kept, never rolled back with it, and the write check sees the statements (StrictMysqli\WritesInTransaction). Not
 * the entity manager, which a failure may have closed: statements on its connection. A database that is not there
 * (or a table not made yet) loses them, as debug.log has them.
 *
 * @phpstan-import-type Problem from ProblemRows
 */
final readonly class DoctrineProblemRows implements ProblemRows
{
    public function __construct(private EntityManagerInterface $entityManager, private Transactions $transactions) {}

    public function keep(array $problems): void
    {
        if ($problems === []) {
            return;
        }
        $this->transactions->afterwards(function () use ($problems): void {
            try {
                $this->transactions->run(fn() => $this->write($problems));
            } catch (\Throwable) {
                // Lost, as the log line of a database that went away: logging it would ask for this again.
            }
        });
    }

    /** @param list<Problem> $problems */
    private function write(array $problems): void
    {
        $connection = $this->entityManager->getConnection();
        $tables = [];
        foreach ($problems as $problem) {
            $table = $connection->quoteSingleIdentifier($problem['table']);
            $tables[$table] = true;
            $connection->executeStatement(
                "INSERT INTO {$table} (fingerprint, level, message, about, count, first_at, last_at) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE count = count + VALUES(count), last_at = VALUES(last_at), message = VALUES(message), about = VALUES(about)",
                [$problem['fingerprint'], $problem['level'], $problem['message'], $problem['about'], $problem['count'], $problem['first'], $problem['last']],
            );
        }
        // No more than MAX_ROWS a site: whatever makes a new problem of every request cannot fill the table.
        foreach (array_keys($tables) as $table) {
            $rows = $connection->fetchOne("SELECT COUNT(*) FROM {$table}");
            $rows = is_numeric($rows) ? (int) $rows : 0;
            if ($rows > ShopLogger::MAX_ROWS) {
                $connection->executeStatement(\sprintf('DELETE FROM %s ORDER BY last_at ASC, id ASC LIMIT %d', $table, $rows - ShopLogger::MAX_ROWS));
            }
        }
    }
}
