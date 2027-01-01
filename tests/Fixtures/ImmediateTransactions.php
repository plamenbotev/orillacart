<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures;

use Doctrine\DBAL\Exception\RetryableException;
use OrillaCart\Extension\Data\Transactions as AddOnTransactions;
use OrillaCart\Shared\Persistence\Contention;
use OrillaCart\Shared\Persistence\OnceKept;
use OrillaCart\Shared\Persistence\Transactions;

/**
 * Runs the work as it is, and keeps count of how deep it runs, so in-memory repositories can refuse a lock outside a
 * transaction as Doctrine does. The stores as strict as the database (WrittenInTransactions) are rolled back as the
 * database rolls back (PLAN 1144): what they held when a transaction or savepoint began is put back when its work
 * throws, so a test sees what MySQL would keep. Other stores keep their writes.
 */
final class ImmediateTransactions implements Transactions, OnceKept, AddOnTransactions
{
    public int $runs = 0;
    /** How many transactions were begun outside any other: what the database would commit. */
    public int $outermost = 0;
    public int $depth = 0;
    /** @var list<\Throwable> what failed after a commit: the shop logs it, the work's answer stands */
    public array $failedAfterCommit = [];
    /** @var list<array{int, string}> the rows locked, by the outermost transaction they were locked in: [n, 'order:5'] */
    public array $locks = [];
    /** @var list<list<\Closure(): void>> what waits for each open transaction to be kept, innermost last */
    private array $kept = [];
    /** @var list<list<\Closure(): void>> what waits for each open transaction to end, whatever its outcome */
    private array $ended = [];
    /** @var list<array<string, array{write: \Closure, all: list<mixed>}>> what each open transaction writes last, innermost last */
    private array $last = [];
    /** @var array<string, int> the rows read without a lock, by the outermost transaction they were read in */
    private array $readUnlocked = [];
    /** @var array<string, int> the rows locked, by the outermost transaction that holds them */
    private array $lockedIn = [];
    /** @var array<string, string> where in the shop's code each of those was read, for the message that refuses its lock */
    private array $readAt = [];
    /** @var \WeakMap<object, true> the stores rolled back with a transaction */
    private \WeakMap $stores;
    /** @var list<list<list<array{object, array<string, mixed>}>>> what the stores held when each open transaction began */
    private array $held = [];
    /** How many transactions are open now, of every test's: for the fakes of what leaves the shop (Outbound). */
    private static int $open = 0;

    public function __construct()
    {
        $this->stores = new \WeakMap();
    }

    /** As DoctrineTransactions: once, a transaction the database gave up answered Contention (PLAN 1227). */
    public function run(\Closure $work): mixed
    {
        ++$this->runs;
        if ($this->depth === 0) {
            ++$this->outermost;
        }
        ++$this->depth;
        ++self::$open;
        $this->kept[] = [];
        $this->ended[] = [];
        $this->last[] = [];
        $this->held[] = $this->holding();
        try {
            $result = $work();
            $this->writeLast();
        } catch (\Throwable $e) {
            // Rolled back (to its savepoint): the stores hold again what they held when it began, and what waited
            // for it to be kept goes with it.
            --$this->depth;
            --self::$open;
            array_pop($this->kept);
            array_pop($this->last);
            foreach (array_pop($this->held) ?? [] as $state) {
                self::restore($state);
            }
            // As AfterCommit: a failure of what waited is logged there, never told in place of the work's own.
            $this->end([], array_pop($this->ended) ?? []);

            throw $this->depth === 0 && $e instanceof RetryableException ? new Contention($e) : $e;
        }
        --$this->depth;
        --self::$open;
        array_pop($this->held);
        array_pop($this->last);
        $failure = $this->end(array_pop($this->kept) ?? [], array_pop($this->ended) ?? []);
        // As DoctrineTransactions: the work is kept, so its answer stands; what failed after it is logged there,
        // and kept here for the test to read (PLAN 1227).
        if ($failure !== null) {
            $this->failedAfterCommit[] = $failure;
        }

        return $result;
    }

    /**
     * What waited for a transaction that ended: in a savepoint it waits for the one around it; when it was the
     * outermost, each runs, the rest too when one fails, as AfterCommit does (PLAN 1160).
     *
     * @param list<\Closure(): void> $kept  what waited for it to be kept: nothing when it rolled back
     * @param list<\Closure(): void> $ended what waited for it to end
     *
     * @return \Throwable|null the first failure of that work
     */
    private function end(array $kept, array $ended): ?\Throwable
    {
        $around = array_key_last($this->ended);
        if ($around !== null) {
            // A savepoint: kept only if the transaction around it is (both lists grow and shrink together).
            $this->kept[$around] = [...$this->kept[$around] ?? [], ...$kept];
            $this->ended[$around] = [...$this->ended[$around], ...$ended];

            return null;
        }
        $failure = null;
        foreach ([...$kept, ...$ended] as $then) {
            try {
                $then();
            } catch (\Throwable $e) {
                $failure ??= $e;
            }
        }

        return $failure;
    }

    public function last(string $what, mixed $one, \Closure $write): void
    {
        $this->requireOpen();
        $open = \count($this->last) - 1;
        $this->last[$open][$what] = ['write' => $write, 'all' => [...$this->last[$open][$what]['all'] ?? [], $one]];
    }

    public function gathered(string $what): array
    {
        return array_merge(...array_map(static fn(array $open): array => $open[$what]['all'] ?? [], $this->last));
    }

    /** As AfterCommit: the outermost transaction writes it, a savepoint hands it on to the one around it. */
    private function writeLast(): void
    {
        $open = \count($this->last) - 1;
        while (($this->last[$open] ?? []) !== []) {
            $last = $this->last[$open];
            $this->last[$open] = [];
            foreach ($last as $what => $gathered) {
                if ($open === 0) {
                    ($gathered['write'])($gathered['all']);
                } else {
                    $this->last[$open - 1][$what] = ['write' => $gathered['write'], 'all' => [...$this->last[$open - 1][$what]['all'] ?? [], ...$gathered['all']]];
                }
            }
        }
    }

    public function afterwards(\Closure $work): void
    {
        if ($this->ended === []) {
            $work();

            return;
        }
        $this->ended[array_key_last($this->ended)][] = $work;
    }

    public function onceSaved(\Closure $work): void
    {
        $this->whenKept($work);
    }

    /** As the shop's OnceKept: run once the outermost transaction is kept. */
    public function defer(\Closure $work): void
    {
        $this->whenKept($work);
    }

    /**
     * A store as strict as the database: rolled back with the transactions open now and those begun later
     * (WrittenInTransactions registers itself when it is given these transactions).
     */
    public function keeps(object $store): void
    {
        $this->stores[$store] = true;
        $state = self::state($store);
        foreach (array_keys($this->held) as $open) {
            $this->held[$open][] = $state;
        }
    }

    /** @return list<list<array{object, array<string, mixed>}>> */
    private function holding(): array
    {
        $held = [];
        foreach ($this->stores as $store => $_) {
            $held[] = self::state($store);
        }

        return $held;
    }

    /**
     * What the store holds, and what each object it holds holds, as they are now: put back in place on a rollback,
     * the same objects with their values as they were, as a test that keeps an entity it saved still has it.
     *
     * @return list<array{object, array<string, mixed>}>
     */
    private static function state(object $store): array
    {
        $states = [];
        $seen = new \SplObjectStorage();
        $walk = static function (mixed $value) use (&$walk, &$states, $seen): void {
            if (\is_array($value)) {
                array_walk($value, $walk);

                return;
            }
            if (!\is_object($value) || $value instanceof \UnitEnum || $value instanceof \Closure || $seen->offsetExists($value) || $value instanceof self || $value instanceof \Psr\Clock\ClockInterface || new \ReflectionClass($value)->isInternal()) {
                return;
            }
            $seen->offsetSet($value);
            $values = [];
            foreach (self::properties($value) as $property) {
                $values[$property->getName()] = $property->getValue($value);
                $walk($values[$property->getName()]);
            }
            $states[] = [$value, $values];
        };
        $walk($store);

        return $states;
    }

    /** @param list<array{object, array<string, mixed>}> $state */
    private static function restore(array $state): void
    {
        foreach ($state as [$object, $values]) {
            foreach (self::properties($object) as $property) {
                if (\array_key_exists($property->getName(), $values) && !$property->isReadOnly()) {
                    $property->setValue($object, $values[$property->getName()]);
                }
            }
        }
    }

    /** @return list<\ReflectionProperty> what an object holds: for a store, not the transactions it is given */
    private static function properties(object $store): array
    {
        $properties = [];
        for ($class = new \ReflectionClass($store); $class !== false; $class = $class->getParentClass()) {
            foreach ($class->getProperties() as $property) {
                if ($property->getDeclaringClass()->getName() !== $class->getName() || $property->isStatic() || $property->hasHooks() || $property->getName() === 'transactions' || !$property->isInitialized($store)) {
                    continue;
                }
                $properties[] = $property;
            }
        }

        return $properties;
    }

    /**
     * Runs the work as another request would, outside the transactions open now: for a test that plays a second
     * request arriving while the first waits (a race), so what that one reads and locks is its own transaction's.
     *
     * @template T
     *
     * @param \Closure(): T $work
     * @param-immediately-invoked-callable $work
     *
     * @return T
     */
    public function apart(\Closure $work): mixed
    {
        $saved = [$this->depth, $this->kept, $this->ended, $this->held, $this->last];
        [$this->depth, $this->kept, $this->ended, $this->held, $this->last] = [0, [], [], [], []];
        self::$open -= $saved[0];
        try {
            return $work();
        } finally {
            self::$open += $saved[0];
            [$this->depth, $this->kept, $this->ended, $this->held, $this->last] = $saved;
        }
    }

    public function isOpen(): bool
    {
        return $this->depth > 0;
    }

    /** Whether any test transaction is open now, whoever made it. */
    public static function anyOpen(): bool
    {
        return self::$open > 0;
    }

    /**
     * Runs $then once the outermost transaction open now is kept, at once when none is; never when it is rolled
     * back. What a fake does that the database would keep or drop with the transaction (a mail queued with it).
     *
     * @param \Closure(): void $then
     */
    public function whenKept(\Closure $then): void
    {
        if ($this->kept === []) {
            $then();

            return;
        }
        $this->kept[array_key_last($this->kept)][] = $then;
    }

    /**
     * A repository locked a row, as SELECT … FOR UPDATE would: kept, to check the order rows are locked in.
     */
    public function locked(string $row): void
    {
        $this->lockedFirst($row);
        $this->locks[] = [$this->outermost, $row];
    }

    /**
     * A repository read a row without locking it: inside a transaction, kept, so a later lock of the same row in it
     * is refused (PLAN 1127).
     */
    public function read(string $row): void
    {
        // A row this transaction holds locked is read as it is: only a read before its lock fixes an older view.
        if ($this->depth > 0 && ($this->lockedIn[$row] ?? null) !== $this->outermost) {
            $this->readUnlocked[$row] = $this->outermost;
            $this->readAt[$row] = implode(' < ', array_map(static fn(array $frame): string => basename($frame['file'] ?? '?') . ':' . ($frame['line'] ?? 0), \array_slice(array_values(array_filter(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 12), static fn(array $frame): bool => str_contains($frame['file'] ?? '', '/src/'))), 0, 4)));
        }
    }

    /**
     * A row is locked: refused when the same transaction read it without a lock before. Under MySQL's REPEATABLE
     * READ that first read fixed what the transaction sees: what it reads besides the locked row after waiting for
     * the lock is as it was before another's change it waited for. The first read of a row the work locks is the
     * locking one (design 79).
     */
    public function lockedFirst(string $row): void
    {
        $this->requireOpen();
        if (($this->readUnlocked[$row] ?? null) === $this->outermost && ($this->lockedIn[$row] ?? null) !== $this->outermost) {
            throw new \LogicException(\sprintf('%s was read without a lock, then locked, in one transaction: read it locked the first time (PLAN 1127). Read at %s.', $row, $this->readAt[$row] ?? ''));
        }
        $this->lockedIn[$row] = $this->outermost;
    }

    /**
     * A repository saved or removed something (PLAN 732): work that changes the shop's carts, orders and payments
     * runs in a transaction, so what is done in several steps is saved whole or not at all. A write outside one
     * fails the test that made it; a test that writes to a repository itself does so inside run().
     */
    public function written(string $what): void
    {
        if ($this->depth === 0) {
            throw new \LogicException(\sprintf('%s was written outside a transaction: change it through its service, or inside Transactions::run().', $what));
        }
    }

    /**
     * What Doctrine does for a pessimistic lock with no transaction open.
     */
    public function requireOpen(): void
    {
        if ($this->depth === 0) {
            throw new \LogicException('A lock was asked for outside a transaction.');
        }
    }
}
