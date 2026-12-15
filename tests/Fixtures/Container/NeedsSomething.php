<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Container;

/** A service whose constructor is given something: what the container makes on first use. */
final class NeedsSomething
{
    public static int $made = 0;

    public function __construct(public readonly NeedsNothing $given)
    {
        ++self::$made;
    }
}
