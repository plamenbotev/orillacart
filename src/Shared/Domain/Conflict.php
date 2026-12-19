<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Domain;

/**
 * A change refused because what it would make is there already (a file at a path the extension has): the thing
 * there is kept. Answered as 409, with what names the thing in the answer's data, wherever it is thrown.
 */
abstract class Conflict extends RuleViolation
{
    /**
     * What names the thing there already, for the answer's data.
     *
     * @return array<string, scalar>
     */
    abstract public function details(): array;
}
