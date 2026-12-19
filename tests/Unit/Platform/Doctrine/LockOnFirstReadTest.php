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
     * The functions of the code that take a lock other than through LockedReads.
     *
     * @return list<string>
     */
    private static function lockedOtherwise(string $path, string $code): array
    {
        $found = [];
        $functions = preg_split('/(?=\bfunction\s+\w+\s*\()/', $code);
        foreach (\is_array($functions) ? $functions : [] as $function) {
            if (preg_match('/LockMode::PESSIMISTIC_\w+/', $function) === 1 && preg_match('/ScalarResult\(/', $function) !== 1) {
                $found[] = $path . ': ' . (preg_match('/^function\s+(\w+)/', $function, $name) === 1 ? $name[1] . '()' : '(outside a function)');
            }
        }

        return $found;
    }
}
