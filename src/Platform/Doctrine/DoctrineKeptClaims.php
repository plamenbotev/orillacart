<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Shared\Domain\Contract;
use OrillaCart\Shared\Persistence\ClaimPrefix;
use OrillaCart\Shared\Persistence\KeptClaims;
use OrillaCart\Shared\Persistence\Transactions;

/** KeptClaims on the shop's Doctrine connection, in the shop's transactions (PLAN 1172). */
final readonly class DoctrineKeptClaims implements KeptClaims
{
    public function __construct(private EntityManagerInterface $entityManager, private Transactions $transactions) {}

    public function claim(ClaimPrefix $prefix, string $key, int $until, int $now, string $value = ''): bool
    {
        // One statement the database decides (PLAN 1223): the claim is inserted, or takes the place of its key's claim
        // that ran out (2 rows changed); one held still is left as it is (0). Clearing what had run out first, then
        // inserting, took locks that crossed with another request's claim at the same moment, and one of them died
        // in a deadlock. What ran out of the other keys is cleared daily (forgetRunOut()).
        $stored = self::stored($until, $value);

        return $this->kept(fn(): bool => \in_array($this->entityManager->getConnection()->executeStatement(
            "INSERT INTO {$this->table()} (option_name, option_value, autoload) VALUES (?, ?, 'off')"
            . " ON DUPLICATE KEY UPDATE option_value = IF(CAST(SUBSTRING_INDEX(option_value, ':', 1) AS UNSIGNED) < ?, ?, option_value)",
            [self::name($prefix, $key), $stored, $now, $stored],
        ), [1, 2], true));
    }

    public function value(ClaimPrefix $prefix, string $key): ?string
    {
        $stored = $this->entityManager->getConnection()->fetchOne("SELECT option_value FROM {$this->table()} WHERE option_name = ?", [self::name($prefix, $key)]);
        if (!\is_string($stored)) {
            return null;
        }
        $at = strpos($stored, ':');

        return $at === false ? '' : substr($stored, $at + 1);
    }

    public function keep(ClaimPrefix $prefix, string $key, int $until, string $value): void
    {
        $this->kept(fn(): int|string => $this->entityManager->getConnection()->executeStatement(
            "UPDATE {$this->table()} SET option_value = ? WHERE option_name = ?",
            [self::stored($until, $value), self::name($prefix, $key)],
        ));
    }

    public function release(ClaimPrefix $prefix, string $key): void
    {
        $this->kept(fn(): int|string => $this->entityManager->getConnection()->executeStatement(
            "DELETE FROM {$this->table()} WHERE option_name = ?",
            [self::name($prefix, $key)],
        ));
    }

    public function forgetRunOut(int $now, int $atMost): int
    {
        return $this->kept(function () use ($now, $atMost): int {
            $removed = 0;
            foreach (ClaimPrefix::cases() as $prefix) {
                if ($removed >= $atMost) {
                    break;
                }
                $removed += $this->removeRunOut($prefix, $now, $atMost - $removed);
            }

            return $removed;
        });
    }

    /**
     * Deletes the prefix's claims that ran out before the moment, all of them or at most so many: how many. A claim
     * is a row named as name() names it, the prefix then a digest, and nothing else whose name starts so.
     */
    private function removeRunOut(ClaimPrefix $prefix, int $now, ?int $atMost): int
    {
        return (int) $this->entityManager->getConnection()->executeStatement(
            "DELETE FROM {$this->table()} WHERE option_name LIKE ? AND option_name REGEXP ? AND CAST(SUBSTRING_INDEX(option_value, ':', 1) AS UNSIGNED) < ?" . ($atMost === null ? '' : ' LIMIT ' . $atMost),
            [addcslashes($prefix->value, '\\%_') . '%', '^' . preg_quote($prefix->value) . '[0-9a-f]{64}$', $now],
        );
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

    private static function name(ClaimPrefix $prefix, string $key): string
    {
        return $prefix->value . hash('sha256', $key);
    }
}
