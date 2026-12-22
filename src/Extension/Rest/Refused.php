<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Rest;

/** Thrown by an add-on's route that will not do what was asked: the caller is shown the message. Since version 41. */
final class Refused extends \RuntimeException
{
    /**
     * @param int                  $status    the answer's: 422 for what was sent wrongly, 404 for what is not there, any
     *                                        other of 400 to 499
     * @param string               $errorCode what a script tells the refusal by: lowercase letters, digits and
     *                                        underscores, beginning with the add-on's name. Since version 42
     * @param array<string, mixed> $details   what goes with it: `violations`, a list of `field` and `message`, for the
     *                                        fields at fault, which the assistant reads too; `retry_after`, the seconds to
     *                                        wait, for a 429; or the add-on's own. Since version 42
     */
    public function __construct(
        string $message,
        public readonly int $status = 422,
        public readonly string $errorCode = 'orillacart_addon_refused',
        public readonly array $details = [],
    ) {
        if ($status < 400 || $status > 499) {
            throw new \InvalidArgumentException(\sprintf('A refusal has a status of 400 to 499, not %d.', $status));
        }
        if (preg_match('/^[a-z][a-z0-9_]{0,79}\z/', $errorCode) !== 1) {
            throw new \InvalidArgumentException(\sprintf('The code "%s" of a refusal is not lowercase letters, digits and underscores.', $errorCode));
        }
        parent::__construct($message);
    }
}
