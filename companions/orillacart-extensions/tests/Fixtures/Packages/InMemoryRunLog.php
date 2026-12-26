<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Fixtures\Packages;

use OrillaCart\Tests\Fixtures\ImmediateTransactions;
use OrillaCart\Tests\Fixtures\WrittenInTransactions;
use OrillaCartExtensions\Packages\Application\RunLog;
use OrillaCartExtensions\Packages\Domain\ExtensionRun;
use OrillaCartExtensions\Packages\Domain\RunShares;

/** Held to RunLogContract with the database's. */
final class InMemoryRunLog implements RunLog
{
    use WrittenInTransactions;

    /** @var list<array{string, ExtensionRun}> the extension and its run, oldest first */
    private array $runs = [];

    public function __construct(?ImmediateTransactions $transactions = null)
    {
        $this->transactions = $transactions;
    }

    public function record(string $extension, string $what, string $outcome, ?string $message, array $used, \DateTimeImmutable $at): void
    {
        $this->written('A run');
        $this->runs[] = [$extension, new ExtensionRun(mb_substr($what, 0, ExtensionRun::MAX_WHAT_LENGTH), $outcome, $message === null ? null : mb_substr($message, 0, 2000), $used, $at)];
    }

    public function recent(string $extension, int $limit = 50): array
    {
        $limit = max(1, min($limit, 200));

        return RunShares::latest(array_map(fn(array $share): array => \array_slice(array_reverse(array_map(
            static fn(array $run): ExtensionRun => $run[1],
            array_filter($this->runs, static fn(array $run): bool => $run[0] === $extension && \in_array($run[1]->outcome(), $share[0], true)),
        ), true), 0, $limit, true), RunShares::KEPT), $limit);
    }

    public function forgetBefore(\DateTimeImmutable $before): void
    {
        $this->forget(static fn(string $extension, ExtensionRun $run): bool => $run->ranAt() < $before);
    }

    public function forgetWords(): void
    {
        $this->written('Runs');
        $this->runs = array_map(static fn(array $run): array => [$run[0], new ExtensionRun($run[1]->what(), $run[1]->outcome(), null, array_diff_key($run[1]->used(), ['log' => true]), $run[1]->ranAt())], $this->runs);
    }

    public function forgetExtension(string $extension): void
    {
        $this->forget(static fn(string $of): bool => $of === $extension);
    }

    /** @param \Closure(string, ExtensionRun): bool $which */
    private function forget(\Closure $which): void
    {
        $this->written('Runs');
        $this->runs = array_values(array_filter($this->runs, static fn(array $run): bool => !$which(...$run)));
    }
}
