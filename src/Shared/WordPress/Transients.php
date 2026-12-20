<?php

declare(strict_types=1);

namespace OrillaCart\Shared\WordPress;

use OrillaCart\Shared\Domain\Contract;

/**
 * The one owner of set_transient() (design 79, PLAN 1193): WordPress keeps a transient of 0 seconds for ever, so
 * a cached answer, a code or an approval asked to be kept for no time (a lifetime worked out to 0) would never
 * end. Every transient of the shop's is kept for at least a second; PHPStan refuses set_transient() elsewhere.
 */
final class Transients
{
    /** Keeps the value under the name for so many seconds, at least one; whether WordPress kept it. */
    public static function keep(string $name, mixed $value, int $seconds): bool
    {
        Contract::holds($seconds > 0, \sprintf('A transient is kept for a time of at least a second, not %d: WordPress keeps one of 0 seconds for ever.', $seconds));

        return set_transient($name, $value, max(1, $seconds));
    }
}
