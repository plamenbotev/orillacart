<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Domain\View;

/** A template that is not one: what is wrong, and on which line. */
final class ViewSyntaxError extends \RuntimeException
{
    public function __construct(string $message, public readonly int $sourceLine)
    {
        parent::__construct($message);
    }
}
