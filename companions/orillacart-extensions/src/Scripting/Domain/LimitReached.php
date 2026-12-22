<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Domain;

/**
 * A limit the shop holds across runs was reached: the extension's emails, HTTP calls, jobs or orders of the hour, or
 * a visitor's requests to it. Like any budget the script cannot catch it, so it cannot go on writing or sending
 * past it; the run ends `unavailable`, with `retry_after` in seconds, as a provider down for a while, and is not
 * counted as the extension failing.
 */
final class LimitReached extends BudgetExceeded
{
    /** @param array{retry_after: int, too_many?: bool} $data */
    public function __construct(string $message, public readonly array $data)
    {
        parent::__construct($message);
    }

    /**
     * How the run ended, as a failure of the script's is shown (Catchable::value): `unavailable`, with the data.
     *
     * @return array{kind: string, message: string, data: array{retry_after: int, too_many?: bool}}
     */
    public function value(): array
    {
        return ['kind' => ScriptFailure::UNAVAILABLE, 'message' => $this->getMessage(), 'data' => $this->data];
    }
}
