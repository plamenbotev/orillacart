<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Doctrine;

use Doctrine\ORM\EntityManagerInterface;
use OrillaCart\Shared\Persistence\OnceKept;

/**
 * Work that must wait until the database keeps what the transaction did, such as telling add-ons of an order:
 * it runs when the outermost transaction commits, and is dropped with a transaction or savepoint that rolls
 * back. Work that must be done whatever the outcome (an extension's failure counted, PLAN 1144) runs when the
 * outermost transaction ends, kept or rolled back. Outside any transaction both run at once. DoctrineTransactions
 * marks where transactions begin and end.
 *
 * The waiting work is the database handle's, not this container's (PLAN 1150): a second container on WordPress's
 * handle runs its work inside the first one's transaction (WordPressConnection), so what it defers waits for that
 * transaction too, not for its own savepoint. Made without the entity manager (a test), it keeps its own.
 */
final class AfterCommit implements OnceKept
{
    /** @var \WeakMap<object, WaitingWork>|null */
    private static ?\WeakMap $handles = null;

    private ?WaitingWork $own = null;
    /** @var list<WaitingWork> where each transaction this one began waits, innermost last */
    private array $began = [];

    public function __construct(private readonly ?EntityManagerInterface $entities = null) {}

    public function begin(): void
    {
        $waiting = $this->waiting();
        $waiting->open[] = ['kept' => [], 'ended' => [], 'last' => []];
        $this->began[] = $waiting;
    }

    /**
     * After the commit: the outermost one runs what waited for it, and what waited for the end.
     *
     * @return \Throwable|null the first failure of that work, passed back, not thrown: what the transaction did is
     *                         kept, and the caller must not be told otherwise (PLAN 1227)
     */
    public function commit(): ?\Throwable
    {
        return $this->end(true);
    }

    /**
     * After the rollback: the outermost one runs what waited for the end whatever its outcome.
     *
     * @return \Throwable|null the first failure of that work, passed back so it does not take the place of what
     *                         caused the rollback
     */
    public function rollBack(): ?\Throwable
    {
        return $this->end(false);
    }

    /**
     * @param \Closure(): void $work
     */
    public function defer(\Closure $work): void
    {
        $this->wait('kept', $work);
    }

    /**
     * @param \Closure(): void $work
     */
    public function afterwards(\Closure $work): void
    {
        $this->wait('ended', $work);
    }

    /** Gathers one more of what the outermost transaction writes last (Transactions::last()). */
    public function last(string $what, mixed $one, \Closure $write): void
    {
        $waiting = $this->innermost();
        $open = array_key_last($waiting->open) ?? throw new \LogicException('What is written last needs a transaction to be the last of.');
        $waiting->open[$open]['last'][$what] = ['write' => $write, 'all' => [...$waiting->open[$open]['last'][$what]['all'] ?? [], $one]];
    }

    /** @return list<mixed> */
    public function gathered(string $what): array
    {
        return array_merge(...array_map(static fn(array $open): array => $open['last'][$what]['all'] ?? [], $this->innermost()->open));
    }

    /** Before a transaction commits: the outermost writes what was gathered for it, a savepoint nothing yet. */
    public function writeLast(): void
    {
        $waiting = $this->innermost();
        // Again while writing it gathers more.
        while (\count($waiting->open) === 1 && $waiting->open[0]['last'] !== []) {
            $last = $waiting->open[0]['last'];
            $waiting->open[0]['last'] = [];
            foreach ($last as $gathered) {
                ($gathered['write'])($gathered['all']);
            }
        }
    }

    private function innermost(): WaitingWork
    {
        return $this->began === [] ? $this->waiting() : $this->began[array_key_last($this->began)];
    }

    /**
     * @param 'kept'|'ended'   $until
     * @param \Closure(): void $work
     */
    private function wait(string $until, \Closure $work): void
    {
        $waiting = $this->innermost();
        if ($waiting->open === []) {
            $work();

            return;
        }
        $waiting->open[array_key_last($waiting->open)][$until][] = $work;
    }

    private function end(bool $kept): ?\Throwable
    {
        $waiting = array_pop($this->began) ?? $this->waiting();
        $ended = array_pop($waiting->open) ?? ['kept' => [], 'ended' => [], 'last' => []];
        if ($waiting->open !== []) {
            // A savepoint: its work now waits for the transaction around it; what is done whatever the outcome
            // stays even when the savepoint rolled back.
            $around = array_key_last($waiting->open);
            if ($kept) {
                $waiting->open[$around]['kept'] = [...$waiting->open[$around]['kept'], ...$ended['kept']];
                foreach ($ended['last'] as $what => $gathered) {
                    $waiting->open[$around]['last'][$what] = ['write' => $gathered['write'], 'all' => [...$waiting->open[$around]['last'][$what]['all'] ?? [], ...$gathered['all']]];
                }
            }
            $waiting->open[$around]['ended'] = [...$waiting->open[$around]['ended'], ...$ended['ended']];

            return null;
        }
        $failure = null;
        foreach ([...$kept ? $ended['kept'] : [], ...$ended['ended']] as $run) {
            try {
                $run();
            } catch (\Throwable $e) {
                // The rest still runs: what one listener did wrong must not keep the news from the others.
                $failure ??= $e;
            }
        }

        return $failure;
    }

    /** What waits on the handle the shop's transactions run on, or this one's own list when it knows of none. */
    private function waiting(): WaitingWork
    {
        $handle = $this->entities === null ? null : SharedHandle::of($this->entities->getConnection());
        if ($handle === null) {
            return $this->own ??= new WaitingWork();
        }
        $handles = self::$handles ??= new \WeakMap();

        return $handles[$handle] ??= new WaitingWork();
    }
}
