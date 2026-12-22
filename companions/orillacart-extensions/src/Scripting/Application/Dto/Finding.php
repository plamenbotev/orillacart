<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Dto;

/** What the static check found: where, and what is wrong. */
final readonly class Finding
{
    public string $message;

    public function __construct(public int $line, public int $column, string $message)
    {
        // A message may quote the source, and a source may hold bytes that are no text: a finding is sent as JSON,
        // which carries only UTF-8.
        $this->message = mb_scrub($message, 'UTF-8');
    }

    public function __toString(): string
    {
        return \sprintf('%s (line %d, column %d)', $this->message, $this->line, $this->column);
    }
}
