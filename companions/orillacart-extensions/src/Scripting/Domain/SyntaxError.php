<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Domain;

/** The source cannot be read: where, and what was expected. */
final class SyntaxError extends \RuntimeException
{
    /** What is wrong, without the place. */
    public readonly string $problem;

    public function __construct(string $message, public readonly int $sourceLine, public readonly int $sourceColumn)
    {
        $this->problem = $message;
        parent::__construct(\sprintf('%s (line %d, column %d)', $message, $sourceLine, $sourceColumn));
    }
}
