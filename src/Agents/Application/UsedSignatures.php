<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

/**
 * The agents' signatures the shop has taken, each until it would expire anyway, so a copy sent again is refused
 * (PLAN 1093). A claim is the one check: of two requests carrying the same signature, sent at once, one is taken.
 */
interface UsedSignatures
{
    /**
     * Takes the signature: true the first time, false while one with the same bytes is kept.
     *
     * @param string             $signature the signature's bytes; only their digest is kept
     * @param \DateTimeImmutable $until     when the signature stops holding, after which a copy is stale anyway
     */
    public function claim(string $signature, \DateTimeImmutable $until): bool;
}
