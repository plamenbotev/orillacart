<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Domain;

/**
 * The runs an extension's log keeps and shows, each way of ending with a share of its own. A visitor calls a public
 * route as often as they like: what ended well pushes no failure out of the log, nor out of what is shown of it, and
 * what visitors are refused or their browsers report pushes out neither.
 */
final class RunShares
{
    /** @var list<array{list<string>, int}> the outcomes, and how many of them are kept */
    public const array KEPT = [
        [[ExtensionRun::OK], 500],
        [[ExtensionRun::ERROR, ExtensionRun::STOPPED], 500],
        [[ExtensionRun::REFUSED, ExtensionRun::UNAVAILABLE], 500],
        [[ExtensionRun::BROWSER], 100],
    ];

    /**
     * The latest runs: each share shows its part of them, and what one leaves the newest of the others fill.
     *
     * @template T
     *
     * @param list<array<int, T>> $shares each share's latest by their number, newest first
     *
     * @return list<T> newest first
     */
    public static function latest(array $shares, int $limit): array
    {
        $each = max(1, intdiv($limit, \count(self::KEPT)));
        $shown = [];
        $rest = [];
        foreach ($shares as $runs) {
            $shown += \array_slice($runs, 0, $each, true);
            $rest += \array_slice($runs, $each, null, true);
        }
        krsort($shown);
        krsort($rest);
        $shown = \array_slice($shown, 0, $limit, true) + \array_slice($rest, 0, max(0, $limit - \count($shown)), true);
        krsort($shown);

        return array_values($shown);
    }
}
