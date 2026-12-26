<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCartExtensions\Packages\Domain\ExtensionRun;

/**
 * The log of an extension's runs: every handler call and console run, with how it ended and the budget it used.
 * Bounded twice: the shop's history retention lets old runs go, and each extension keeps its latest few hundred.
 */
interface RunLog
{
    /**
     * @param array<string, mixed> $used
     */
    public function record(string $extension, string $what, string $outcome, ?string $message, array $used, \DateTimeImmutable $at): void;

    /** @return list<ExtensionRun> newest first, of each way of ending its share (RunShares) */
    public function recent(string $extension, int $limit = 50): array;

    public function forgetBefore(\DateTimeImmutable $before): void;

    /**
     * Forgets the words of every run, its message and the lines it logged; that it ran, and how it ended, stays. A person
     * was erased, and whom an extension's words name nobody can tell.
     */
    public function forgetWords(): void;

    public function forgetExtension(string $extension): void;
}
