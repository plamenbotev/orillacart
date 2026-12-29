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

    /**
     * Rows of plain values kept under the name, as a cache of a service's answers keeps them; null when none are
     * kept, or what is there is anything else.
     *
     * @return list<array<string, string|int|bool|null>>|null
     */
    public static function rows(string $name): ?array
    {
        $rows = get_transient($name);
        if (!\is_array($rows) || !array_is_list($rows)) {
            return null;
        }
        $kept = [];
        foreach ($rows as $row) {
            if (!\is_array($row)) {
                return null;
            }
            $values = [];
            foreach ($row as $key => $value) {
                if (!\is_string($key) || !(\is_string($value) || \is_int($value) || \is_bool($value) || $value === null)) {
                    return null;
                }
                $values[$key] = $value;
            }
            $kept[] = $values;
        }

        return $kept;
    }
}
