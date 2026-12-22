<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Rest;

/** Thrown by an add-on's route that will not do what was asked: the caller is shown the message. Since version 41. */
final class Refused extends \RuntimeException
{
    /** @param int $status the answer's: 422 for what was sent wrongly, 404 for what is not there, any other of 400 to 499 */
    public function __construct(string $message, public readonly int $status = 422)
    {
        if ($status < 400 || $status > 499) {
            throw new \InvalidArgumentException(\sprintf('A refusal has a status of 400 to 499, not %d.', $status));
        }
        parent::__construct($message);
    }
}
