<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Domain;

/**
 * A rule of the code, not of the shop's data (design 79): no mail sent inside a transaction, no save outside one.
 * Broken, it throws in the tests and with WP_DEBUG, where it is a mistake to fix; on a live shop it is reported to
 * the log with its trace and the work goes on, so a shop is never stopped by a mistake it can live with, and the
 * mistake is still seen. Data that must hold (money, stock) is an invariant instead, and always throws.
 *
 * PHP's own assert() is not used for this: production servers switch it off, and the code cannot switch it on.
 */
final class Contract
{
    private static bool $strict = true;
    /** @var (\Closure(ContractBroken): void)|null */
    private static ?\Closure $report = null;

    /**
     * How broken contracts are handled from now on: thrown when strict, else given to $report. Strict until told
     * otherwise, so tests and tools without WordPress throw.
     *
     * @param (\Closure(ContractBroken): void)|null $report
     */
    public static function configure(bool $strict, ?\Closure $report = null): void
    {
        self::$strict = $strict;
        self::$report = $report;
    }

    /**
     * @throws ContractBroken when $condition is false and contracts are strict
     */
    public static function holds(bool $condition, string $rule): void
    {
        if ($condition) {
            return;
        }
        $broken = new ContractBroken($rule);
        if (self::$strict || self::$report === null) {
            throw $broken;
        }
        (self::$report)($broken);
    }
}
