<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform\Doctrine;

use PHPUnit\Framework\TestCase;

/**
 * A record changed under its lock is locked at its first read, through LockedReads (design 79, PLAN 1070). Read
 * first and locked after (a find(), then refresh() with a lock mode), MySQL had fixed what the transaction reads at
 * that first read: what was loaded after the wait for the lock was as it was before another's change. Outside
 * LockedReads a lock mode is left only to a read of plain values (a count, a stamp), which loads no record.
 */
final class LockOnFirstReadTest extends TestCase
{
    public function testEveryRecordIsLockedAtItsFirstRead(): void
    {
        $found = [];
        $files = new \RegexIterator(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 4) . '/src')), '/\.php$/');
        foreach ($files as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            $path = $file->getPathname();
            if (!str_ends_with($path, '/Shared/Persistence/Doctrine/LockedReads.php')) {
                $found = [...$found, ...self::lockedOtherwise($path, (string) file_get_contents($path))];
            }
        }

        self::assertSame([], $found, 'lock a record with LockedReads::find(), one() or all(): read first and locked after, what is read next is from before the wait');
    }

    public function testAFindThenARefreshUnderALockIsFound(): void
    {
        $code = <<<'PHP'
            public function find(int $id, bool $lock = false): ?Order
            {
                $order = $this->entityManager->find(Order::class, $id);
                if ($order !== null && $lock) {
                    $this->entityManager->refresh($order, LockMode::PESSIMISTIC_WRITE);
                }

                return $order;
            }

            public function lockedUpdatedAt(int $id): ?string
            {
                return $this->entityManager->createQuery('SELECT p.updatedAt FROM Product p WHERE p.id = :id')->setLockMode(LockMode::PESSIMISTIC_WRITE)->getScalarResult();
            }
            PHP;

        self::assertSame(['Repository.php: find()'], self::lockedOtherwise('Repository.php', $code), 'the read of a plain value is left alone');
    }

    /**
     * PLAN 1154: a lock taken in the SQL itself (FOR UPDATE, FOR SHARE) was not seen, and a plain read anywhere in a
     * function let every lock in it through. Each lock is now judged by the read it is on.
     */
    public function testARawLockAndALockBesideAPlainReadAreFound(): void
    {
        $code = <<<'PHP'
            public function claim(int $id): ?Order
            {
                // Locked as it is read: SELECT … FOR UPDATE.
                return $this->entityManager->createNativeQuery('SELECT * FROM orders WHERE id = ? FOR UPDATE', $this->mapping)->setParameter(1, $id)->getOneOrNullResult();
            }

            public function lockedWithACount(int $id): array
            {
                $count = $this->entityManager->createQuery('SELECT COUNT(o.id) FROM Order o')->getSingleScalarResult();

                return $this->entityManager->createQuery('SELECT o FROM Order o WHERE o.id = :id')->setLockMode(LockMode::PESSIMISTIC_WRITE)->getResult();
            }

            public function uses(int $id): int
            {
                $query = $this->entityManager->createQuery('SELECT COUNT(r.id) FROM Redemption r');
                $query->setLockMode(LockMode::PESSIMISTIC_READ);

                return (int) $query->getSingleScalarResult();
            }

            public function row(int $id): mixed
            {
                return $this->connection->fetchOne('SELECT data FROM objects WHERE id = ? FOR UPDATE', [$id]);
            }
            PHP;

        self::assertSame(['Repository.php: claim()', 'Repository.php: lockedWithACount()'], self::lockedOtherwise('Repository.php', $code), 'a lock on a read of plain values (a count, a row\'s columns) is left alone');
    }

    /**
     * The functions of the code that take a lock other than through LockedReads: a lock mode, or a lock in the SQL,
     * on a read that loads records. A read of plain values (a count, a stamp, a row's columns through DBAL) loads
     * none, so its lock is left alone; each lock is judged by the read it is on, not by another in the function.
     *
     * @return list<string>
     */
    private static function lockedOtherwise(string $path, string $code): array
    {
        $found = [];
        // Comments say "SELECT … FOR UPDATE" to explain; only the code takes locks.
        $code = (string) preg_replace(['#/\*.*?\*/#s', '#(?<![:"\'])//[^\n]*#'], '', $code);
        $functions = preg_split('/(?=\bfunction\s+\w+\s*\()/', $code);
        foreach (\is_array($functions) ? $functions : [] as $function) {
            if (preg_match_all('/LockMode::PESSIMISTIC_\w+|\bFOR\s+(?:UPDATE|SHARE)\b|\bLOCK\s+IN\s+SHARE\s+MODE\b/', $function, $locks, \PREG_OFFSET_CAPTURE) === 0) {
                continue;
            }
            foreach ($locks[0] as [, $at]) {
                if (!self::readsPlainValues($function, $at)) {
                    $found[] = $path . ': ' . (preg_match('/^function\s+(\w+)/', $function, $name) === 1 ? $name[1] . '()' : '(outside a function)');

                    break;
                }
            }
        }

        return $found;
    }

    /**
     * Whether the lock at the offset is on a read of plain values: its own statement reads them, or it is set on a
     * query kept in a variable whose every read further on does.
     */
    private static function readsPlainValues(string $function, int $at): bool
    {
        $plain = '(?:get(?:Single)?ScalarResult|getSingleColumnResult|fetch(?:One|Associative|AllAssociative|FirstColumn|AllKeyValue|Numeric|AllNumeric))\(';
        // The statement starts after the last ";" or block's "{" before the lock (a "{" inside a string is not one).
        preg_match_all('/;|\{(?=\s*\n)/', substr($function, 0, $at), $ends, \PREG_OFFSET_CAPTURE);
        $last = end($ends[0]);
        $start = $last === false ? 0 : $last[1];
        $end = strpos($function, ';', $at);
        $statement = substr($function, $start, ($end === false ? \strlen($function) : $end) - $start);
        if (preg_match('/->' . $plain . '/', $statement) === 1) {
            return true;
        }
        if (preg_match('/^[;{]\s*(\$\w+)->setLockMode\(/', $statement, $variable) !== 1) {
            return false;
        }
        $after = substr($function, $end === false ? \strlen($function) : $end);
        $reads = preg_match_all('/' . preg_quote($variable[1], '/') . '->(get\w*Result|execute)\(/', $after, $calls);

        return $reads > 0 && preg_match_all('/' . preg_quote($variable[1], '/') . '->' . $plain . '/', $after) === $reads;
    }
}
