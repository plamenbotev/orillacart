<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\Exception\NoIdentityValue;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\ParameterType;
use OrillaCart\Extension\Data\Database;
use OrillaCart\Shared\Persistence\Doctrine\UtcDateTimeType;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * An add-on's tables, on the connection the shop's own transactions run on. What it may run is a list of what fits in
 * a transaction: MySQL commits around anything that changes a table itself, the shop's open work with it.
 */
final readonly class AddOnDatabase implements Database
{
    /** @param \Closure(): Connection $connection a closure: a request that asks no table anything starts no database layer */
    public function __construct(
        private \Closure $connection,
        private Transactions $transactions,
        private TableNames $names,
    ) {}

    public function table(string $name): string
    {
        return $this->names->full($name);
    }

    public function execute(string $sql, array $values = []): int
    {
        if (preg_match('/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql) !== 1) {
            throw new \LogicException('execute() runs one INSERT, UPDATE, DELETE or REPLACE; the tables themselves are changed by their steps.');
        }

        return $this->saved(fn(): int => (int) ($this->connection)()->executeStatement($this->names->fill($sql), self::bound($values), self::types($values)));
    }

    public function insert(string $table, array $row): int
    {
        foreach (array_keys($row) as $column) {
            if (preg_match('/\A[A-Za-z][A-Za-z0-9_]*\z/', $column) !== 1) {
                throw new \LogicException(\sprintf('"%s" is not a column\'s name.', $column));
            }
        }
        $sql = \sprintf('INSERT INTO `%s` (%s) VALUES (%s)', $this->table($table), implode(', ', array_map(static fn(string $column): string => "`{$column}`", array_keys($row))), implode(', ', array_fill(0, \count($row), '?')));
        $values = array_values($row);

        // The id is read before the transaction ends, as committing forgets it.
        return $this->saved(function () use ($sql, $values): int {
            ($this->connection)()->executeStatement($sql, self::bound($values), self::types($values));
            try {
                return (int) ($this->connection)()->lastInsertId();
            } catch (DriverException $e) {
                return $e->getPrevious() instanceof NoIdentityValue ? 0 : throw $e;
            }
        });
    }

    public function rows(string $sql, array $values = []): array
    {
        if (preg_match('/\A[\s(]*SELECT\b/i', $sql) !== 1) {
            throw new \LogicException('rows() runs one SELECT.');
        }

        return ($this->connection)()->fetchAllAssociative($this->names->fill($sql), self::bound($values), self::types($values));
    }

    /**
     * @template T
     *
     * @param \Closure(): T $write
     *
     * @return T
     */
    private function saved(\Closure $write): mixed
    {
        return $this->transactions->isOpen() ? $write() : $this->transactions->run($write);
    }

    /**
     * @template K of int<0, max>|string
     *
     * @param array<K, mixed> $values
     *
     * @return array<K, mixed>
     */
    private static function bound(array $values): array
    {
        return array_map(static fn(mixed $value): mixed => match (true) {
            $value instanceof \DateTimeInterface => UtcDateTimeType::text($value),
            \is_bool($value) => (int) $value,
            default => $value,
        }, $values);
    }

    /**
     * @template K of int<0, max>|string
     *
     * @param array<K, mixed> $values
     *
     * @return array<K, ParameterType|ArrayParameterType>
     */
    private static function types(array $values): array
    {
        return array_map(static fn(mixed $value): ParameterType|ArrayParameterType => match (true) {
            $value === null => ParameterType::NULL,
            \is_int($value), \is_bool($value) => ParameterType::INTEGER,
            \is_string($value), \is_float($value), $value instanceof \DateTimeInterface => ParameterType::STRING,
            \is_array($value) && array_all($value, static fn(mixed $one): bool => \is_int($one)) => ArrayParameterType::INTEGER,
            \is_array($value) && array_all($value, static fn(mixed $one): bool => \is_string($one)) => ArrayParameterType::STRING,
            default => throw new \LogicException(\sprintf('A value is a text, a number, true or false, null, a moment, or a list of texts or of whole numbers, not %s.', get_debug_type($value))),
        }, $values);
    }
}
