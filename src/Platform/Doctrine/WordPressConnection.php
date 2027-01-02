<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine;

use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Mysqli\Connection as MysqliConnection;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;
use OrillaCart\Platform\Doctrine\StrictMysqli\LostTransaction;

/**
 * WordPress's own database connection, for Doctrine: one connection a request instead of two, so a transaction
 * of the shop's holds what WordPress writes in it (posts, meta, options) and both share the session's settings
 * (the SQL mode wpdb sets). Each call takes wpdb's connection as it is then, as wpdb connects again when the
 * server has dropped it (a long-running worker).
 *
 * On a network whose tables are spread over several servers by a database drop-in (HyperDB, LudicrousDB), wpdb
 * holds one handle per server and `dbh` is only the one its last query used. The drop-in is then asked which
 * server holds this site's shop tables, as it would be for a write to them (design 54), and that handle is kept
 * for as long as the drop-in keeps it open: a transaction stays on one server, and so does a read after a write.
 *
 * Two of these connections can share one handle: a container per site on a network whose sites share a server, or
 * a test's own container beside the plugin's. MySQL's START TRANSACTION commits what is open on the handle, so the
 * second one beginning there kept the first one's work half done, where it was meant to be kept whole or rolled
 * back (design 79). A connection that begins where another's transaction is open begins a savepoint in it instead,
 * and ends that. How deep the transaction is, and whether the database gave it up (no savepoint is left to go back
 * to then), is the handle's (LostTransaction::on()), which the strict connection around this one keeps as each
 * connection begins and ends (PLAN 1150).
 */
final class WordPressConnection implements Connection
{
    /** A shop table of the site, as the drop-in parses it out of a statement to choose the server; never run. */
    private const string ROUTING_TABLE = 'orders';

    private ?MysqliConnection $connection = null;
    private ?\mysqli $for = null;

    /**
     * @param string|null $tables the prefix of the shop tables this connection is for ("wp_3_orillacart_"): those
     *                            of its container's site (DatabaseConfig), so the drop-in is asked for their server
     *                            whatever site the process is switched to; null for the site the process is on
     */
    public function __construct(private readonly ?string $tables = null) {}

    /** Whether WordPress has a connection to share. */
    public static function available(): bool
    {
        return new self()->mysqli() !== null;
    }

    public function prepare(string $sql): Statement
    {
        return $this->current()->prepare($sql);
    }

    public function query(string $sql): Result
    {
        return $this->current()->query($sql);
    }

    public function quote(string $value): string
    {
        return $this->current()->quote($value);
    }

    public function exec(string $sql): int|string
    {
        return $this->current()->exec($sql);
    }

    public function lastInsertId(): int|string
    {
        return $this->current()->lastInsertId();
    }

    public function beginTransaction(): void
    {
        $connection = $this->current();
        $transaction = LostTransaction::on($connection->getNativeConnection());
        $depth = $transaction->depth();
        if ($depth === 0) {
            $connection->beginTransaction();
        } elseif (!$transaction->isLost()) {
            $connection->exec('SAVEPOINT ' . self::savepoint($depth));
        }
    }

    public function commit(): void
    {
        $this->ended(static fn(MysqliConnection $connection) => $connection->commit(), 'RELEASE SAVEPOINT');
    }

    public function rollBack(): void
    {
        $this->ended(static fn(MysqliConnection $connection) => $connection->rollBack(), 'ROLLBACK TO SAVEPOINT');
    }

    /** @param \Closure(MysqliConnection): void $outermost */
    private function ended(\Closure $outermost, string $inner): void
    {
        $connection = $this->current();
        $transaction = LostTransaction::on($connection->getNativeConnection());
        $depth = $transaction->depth();
        if ($depth <= 1) {
            $outermost($connection);
        } elseif (!$transaction->isLost()) {
            // A savepoint the database gave up with the whole transaction is not there to go back to.
            $connection->exec($inner . ' ' . self::savepoint($depth - 1));
        }
    }

    /** Not Doctrine's own names (DOCTRINE_n), which each connection counts for itself. */
    private static function savepoint(int $depth): string
    {
        return 'ORILLACART_HANDLE_' . $depth;
    }

    public function getServerVersion(): string
    {
        return $this->current()->getServerVersion();
    }

    public function getNativeConnection(): \mysqli
    {
        return $this->current()->getNativeConnection();
    }

    private function current(): MysqliConnection
    {
        $mysqli = $this->mysqli() ?? throw new \LogicException('WordPress has no database connection to share.');
        if ($mysqli !== $this->for || $this->connection === null) {
            $this->for = $mysqli;
            $this->connection = new MysqliConnection($mysqli);
        }

        return $this->connection;
    }

    /**
     * The handle for this site's tables: the one pinned while the drop-in keeps it open, the drop-in's answer
     * otherwise, or wpdb's single handle when there is no drop-in.
     */
    private function mysqli(): ?\mysqli
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!$wpdb instanceof \wpdb) {
            return null;
        }
        // Only the drop-ins keep several handles; core wpdb has one.
        if (!property_exists($wpdb, 'dbhs')) {
            // Protected, but wpdb lets it be read (wpdb::__get(), "for backward compatibility").
            $mysqli = $wpdb->__get('dbh');

            return $mysqli instanceof \mysqli ? $mysqli : null;
        }
        /** @var mixed $open */
        $open = $wpdb->dbhs;
        if ($this->for !== null && \is_array($open) && \in_array($this->for, $open, true)) {
            return $this->for;
        }

        return self::askDropIn($wpdb, $this->tables ?? $wpdb->prefix . DatabaseConfig::TABLE_PREFIX_SUFFIX);
    }

    /**
     * Asks the drop-in for the server that holds the site's shop tables, with a write-shaped statement it only
     * parses: a write names the dataset's primary, never a replica.
     */
    private static function askDropIn(\wpdb $wpdb, string $tables): \mysqli
    {
        $statement = \sprintf('UPDATE %s%s SET id = id WHERE 0', $tables, self::ROUTING_TABLE);
        $first = new \ReflectionMethod($wpdb, 'db_connect')->getParameters()[0] ?? null;
        // HyperDB: db_connect($query). LudicrousDB keeps core's first parameter: db_connect($allow_bail, $query).
        $handle = self::handle(
            $first?->getName() === 'query'
                ? $wpdb->db_connect($statement) // @phpstan-ignore argument.type
                : $wpdb->db_connect(true, $statement), // @phpstan-ignore arguments.count
        );

        return $handle ?? throw new \LogicException(\sprintf('The database drop-in (%s) named no server for the tables %s*.', $wpdb::class, $tables));
    }

    /** What a drop-in answered: a handle, or false when it could not connect. */
    private static function handle(mixed $answer): ?\mysqli
    {
        return $answer instanceof \mysqli ? $answer : null;
    }
}
