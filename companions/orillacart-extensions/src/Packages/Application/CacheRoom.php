<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCartExtensions\Scripting\Application\Host\HostRules;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * How much one extension keeps in the cache at a time: a key is bounded by its size and its 30 days, and all of
 * them together by this, so a script that keeps a value under a new key on every request cannot fill the
 * shop's database. The ledger is what the store keeps beside the values: for each key, when it expires and its
 * size: `[the second it expires, its bytes]`.
 */
final class CacheRoom
{
    /**
     * The ledger with the key kept: what expired dropped, and the script's error when the extension would keep
     * more keys or more bytes than it may. A key kept again takes the place of what it held.
     *
     * @param array<string, array{int, int}> $ledger
     *
     * @return array<string, array{int, int}>
     */
    public static function taken(array $ledger, string $key, int $bytes, int $until, int $now): array
    {
        $ledger = array_filter($ledger, static fn(array $kept): bool => $kept[0] > $now);
        unset($ledger[$key]);
        if (\count($ledger) >= HostRules::CACHE_KEYS) {
            throw new ScriptError(\sprintf('The extension keeps %d values already, the most it may: forget some (cache.forget), or keep them for a shorter time', HostRules::CACHE_KEYS));
        }
        $held = array_sum(array_column($ledger, 1));
        if ($held + $bytes > HostRules::CACHE_TOTAL_BYTES) {
            throw new ScriptError(\sprintf('The extension keeps %d bytes already, and may keep %d in all: forget some values (cache.forget), or keep them for a shorter time', $held, HostRules::CACHE_TOTAL_BYTES));
        }
        $ledger[$key] = [$until, $bytes];

        return $ledger;
    }

    /**
     * What a stored ledger holds, whatever was stored.
     *
     * @return array<string, array{int, int}>
     */
    public static function read(mixed $stored): array
    {
        $ledger = [];
        foreach (\is_array($stored) ? $stored : [] as $key => $kept) {
            if (\is_string($key) && \is_array($kept) && \is_int($kept[0] ?? null) && \is_int($kept[1] ?? null)) {
                $ledger[$key] = [$kept[0], $kept[1]];
            }
        }

        return $ledger;
    }
}
