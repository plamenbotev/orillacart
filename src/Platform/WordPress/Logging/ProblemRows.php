<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Logging;

/**
 * Where the shop's logger keeps the problems the shop manager reads (ShopLogger): written once whatever becomes of
 * the work they were logged in.
 *
 * @phpstan-type Problem array{table: string, fingerprint: string, level: string, message: string, about: string, count: int, first: string, last: string}
 */
interface ProblemRows
{
    /**
     * Keeps the problems, each counted onto its row, and no more rows a site than ShopLogger::MAX_ROWS.
     *
     * @param list<Problem> $problems
     */
    public function keep(array $problems): void;
}
