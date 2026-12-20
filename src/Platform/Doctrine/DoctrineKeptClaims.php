<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Shared\Domain\Contract;
use OrillaCart\Shared\Persistence\KeptClaims;
use OrillaCart\Shared\Persistence\Transactions;

/** KeptClaims on the shop's Doctrine connection, in the shop's transactions (PLAN 1172). */
final readonly class DoctrineKeptClaims implements KeptClaims
{
    public function __construct(private EntityManagerInterface $entityManager, private Transactions $transactions) {}

    public function claim(string $prefix, string $key, int $until, int $now, string $value = ''): bool
    {
        return $this->kept(function () use ($prefix, $key, $until, $now, $value): bool {
            $connection = $this->entityManager->getConnection();
            $connection->executeStatement(
                "DELETE FROM {$this->table()} WHERE option_name LIKE ? AND CAST(SUBSTRING_INDEX(option_value, ':', 1) AS UNSIGNED) < ?",
                [addcslashes($prefix, '\\%_') . '%', $now],
            );

            return $connection->executeStatement(
                "INSERT IGNORE INTO {$this->table()} (option_name, option_value, autoload) VALUES (?, ?, 'off')",
                [self::name($prefix, $key), self::stored($until, $value)],
            ) === 1;
        });
    }

    public function value(string $prefix, string $key): ?string
    {
        $stored = $this->entityManager->getConnection()->fetchOne("SELECT option_value FROM {$this->table()} WHERE option_name = ?", [self::name($prefix, $key)]);
        if (!\is_string($stored)) {
            return null;
        }
        $at = strpos($stored, ':');

        return $at === false ? '' : substr($stored, $at + 1);
    }

    public function keep(string $prefix, string $key, int $until, string $value): void
    {
        $this->kept(fn(): int|string => $this->entityManager->getConnection()->executeStatement(
            "UPDATE {$this->table()} SET option_value = ? WHERE option_name = ?",
            [self::stored($until, $value), self::name($prefix, $key)],
        ));
    }

    public function release(string $prefix, string $key): void
    {
        $this->kept(fn(): int|string => $this->entityManager->getConnection()->executeStatement(
            "DELETE FROM {$this->table()} WHERE option_name = ?",
            [self::name($prefix, $key)],
        ));
    }

    /**
     * @template T
     *
     * @param \Closure(): T $write
     *
     * @return T
     */
    private function kept(\Closure $write): mixed
    {
        Contract::holds(!$this->transactions->isOpen(), 'A claim is kept whatever becomes of the work it guards: take it before that work\'s transaction, not inside one, whose rollback would give it back.');

        return $this->transactions->run($write);
    }

    /** The site's options table as it is now, while a process going through a network's sites is on this one. */
    private function table(): string
    {
        global $wpdb;
        if (!$wpdb instanceof \wpdb) {
            throw new \LogicException('WordPress\'s database is not loaded.');
        }

        return $wpdb->options;
    }

    /** Until when, then the value after a colon when there is one. */
    private static function stored(int $until, string $value): string
    {
        return $value === '' ? (string) $until : $until . ':' . $value;
    }

    private static function name(string $prefix, string $key): string
    {
        return $prefix . hash('sha256', $key);
    }
}
