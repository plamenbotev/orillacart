<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

/**
 * An add-on's tables are not as it needs them yet: it is left out of this request, all it adds with it. Whoever throws
 * it has said why where someone looks (AddOnTables), so the registry does not log it again.
 */
final class TablesNotReady extends \RuntimeException
{
    /** @param bool $onHere whether the add-on is on for this site at all, and so may hold something here */
    public function __construct(string $message, ?\Throwable $previous = null, public readonly bool $onHere = true)
    {
        parent::__construct($message, 0, $previous);
    }
}
