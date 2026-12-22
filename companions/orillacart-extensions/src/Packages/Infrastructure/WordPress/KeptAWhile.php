<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress;

/** The one place that keeps a transient: for a second at least, as WordPress keeps one of 0 seconds for ever. */
final class KeptAWhile
{
    public static function keep(string $name, mixed $value, int $seconds): void
    {
        set_transient($name, $value, max(1, $seconds));
    }
}
