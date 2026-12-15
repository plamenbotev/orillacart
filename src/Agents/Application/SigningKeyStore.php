<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

/**
 * Where the shop's signing keys are kept (ShopSigningKeys): the private halves sealed, as everything that would
 * let someone act as the shop.
 *
 * @phpstan-type KeptKey array{kid: string, jwk: array<string, string>, private: string, created: int, retired: ?int}
 */
interface SigningKeyStore
{
    /**
     * @return list<KeptKey> newest first; `private` is the key as PEM, or "" when it can no longer be opened
     */
    public function all(): array;

    /**
     * Keeps the shop's first keys.
     *
     * @param list<KeptKey> $keys
     *
     * @return bool false when another request kept some at the same moment: those are the shop's
     */
    public function begin(array $keys): bool;

    /** @param list<KeptKey> $keys */
    public function replace(array $keys): void;
}
