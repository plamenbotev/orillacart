<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Packages;

use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;
use OrillaCartExtensions\Packages\Application\Failures;
use OrillaCartExtensions\Packages\Domain\ExtensionRun;
use OrillaCartExtensions\Packages\Domain\FailedFunction;

/** Held to FailuresContract with the database's. */
final class InMemoryFailures implements Failures
{
    use WrittenInTransactions;

    /** @var list<FailedFunction> */
    private array $failed = [];
    /** @var array<string, \DateTimeImmutable> when the owner was last told, by extension */
    private array $told = [];

    public function __construct(?ImmediateTransactions $transactions = null)
    {
        $this->transactions = $transactions;
    }

    public function knownSince(string $extension, string $what, \DateTimeImmutable $since): bool
    {
        return array_any($this->failed, static fn(FailedFunction $one): bool => $one->extension === $extension && $one->what === self::cut($what) && $one->lastAt > $since);
    }

    public function record(string $extension, string $what, \DateTimeImmutable $at): void
    {
        $this->written('A failure');
        foreach ($this->failed as $index => $one) {
            if ($one->extension === $extension && $one->what === self::cut($what)) {
                $this->failed[$index] = new FailedFunction($extension, $one->what, $one->times + 1, $one->firstAt, max($one->lastAt, $at));

                return;
            }
        }
        $this->failed[] = new FailedFunction($extension, self::cut($what), 1, $at, $at);
    }

    public function since(\DateTimeImmutable $since): array
    {
        $failed = array_values(array_filter($this->failed, static fn(FailedFunction $one): bool => $one->lastAt > $since));
        usort($failed, static fn(FailedFunction $a, FailedFunction $b): int => [$b->lastAt, $a->extension, $a->what] <=> [$a->lastAt, $b->extension, $b->what]);

        return $failed;
    }

    public function takeUntold(string $extension, \DateTimeImmutable $quiet, \DateTimeImmutable $now): array
    {
        $this->written('What the owner is told');
        $last = $this->told[$extension] ?? null;
        if ($last !== null && $last > $quiet) {
            return [];
        }
        $untold = array_values(array_filter($this->since($last ?? new \DateTimeImmutable('@0')), static fn(FailedFunction $one): bool => $one->extension === $extension));
        if ($untold !== []) {
            $this->told[$extension] = $now;
        }

        return $untold;
    }

    public function forgetBefore(\DateTimeImmutable $before): void
    {
        $this->forget(static fn(FailedFunction $one): bool => $one->lastAt < $before);
    }

    public function forgetExtension(string $extension): void
    {
        $this->forget(static fn(FailedFunction $one): bool => $one->extension === $extension);
    }

    /** @param \Closure(FailedFunction): bool $which */
    private function forget(\Closure $which): void
    {
        $this->written('Failures');
        $this->failed = array_values(array_filter($this->failed, static fn(FailedFunction $one): bool => !$which($one)));
        // When the owner was told is kept with the failures, and goes with the last of them.
        $this->told = array_intersect_key($this->told, array_flip(array_map(static fn(FailedFunction $one): string => $one->extension, $this->failed)));
    }

    private static function cut(string $what): string
    {
        return mb_substr($what, 0, ExtensionRun::MAX_WHAT_LENGTH);
    }
}
