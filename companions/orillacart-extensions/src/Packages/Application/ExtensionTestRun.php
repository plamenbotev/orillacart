<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/**
 * Whether an extension's own tests are running now (design 69): each runs in a transaction rolled back after it,
 * and what fails in one belongs to the test's report. A handler failing in a test is not the live extension
 * failing: it does not count towards stopping it, nor goes in its run log (PLAN 1144). Those are counted once the
 * work around a run ends, kept or rolled back, which for a test is after its own rollback; so a test run says so
 * here, where the counting looks.
 *
 * The request's, not a container's: a second container on the same handle runs inside the same test.
 */
final class ExtensionTestRun
{
    private static int $depth = 0;

    /**
     * Runs the work as part of a test run.
     *
     * @template T
     *
     * @param \Closure(): T $work
     * @param-immediately-invoked-callable $work
     *
     * @return T
     */
    public static function during(\Closure $work): mixed
    {
        ++self::$depth;
        try {
            return $work();
        } finally {
            --self::$depth;
        }
    }

    public static function underway(): bool
    {
        return self::$depth > 0;
    }
}
