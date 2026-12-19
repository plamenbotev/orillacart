<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Persistence;

use OrillaCart\Shared\Domain\RuleViolation;

/**
 * A save was refused because someone else changed the same record since it was read (design 79, PLAN 1070): saving
 * would have undone their change. Nothing was saved. Work run through Transactions::runRetrying() runs again on
 * what the database holds now; elsewhere the caller is answered 409, to look again.
 */
final class ChangedMeanwhile extends RuleViolation
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('It was changed meanwhile: look again, then make your change once more.', 'orillacart_changed_meanwhile', $previous);
    }
}
