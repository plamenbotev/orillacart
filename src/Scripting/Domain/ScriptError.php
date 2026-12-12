<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Domain;

/** The script did something a value cannot do: divided by zero, added a string to a map, read a member of null. */
final class ScriptError extends \RuntimeException implements Catchable
{
    public function __construct(string $message = '', int $code = 0, ?\Throwable $previous = null)
    {
        // A message names what the script gave, which may be bytes that are no text: it is read as JSON and in a log.
        parent::__construct(mb_scrub($message, 'UTF-8'), $code, $previous);
    }

    public function value(): array
    {
        return ['kind' => 'error', 'message' => $this->getMessage(), 'data' => null];
    }
}
