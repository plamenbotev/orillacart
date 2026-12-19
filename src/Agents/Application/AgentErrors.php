<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

/**
 * The last errors agents were answered (PLAN 695), so the owner sees what stops agents buying: which platform, what
 * it tried, the error's code and words. A few are kept, the newest first; nothing of a buyer is in them.
 */
interface AgentErrors
{
    public const int KEPT = 20;

    /**
     * The platform of an error met by a caller nothing proved to be the platform it named (an unsigned request):
     * anyone may name any profile, so it is kept under no platform's name.
     */
    public const string UNPROVEN = '';

    /** How many of the kept are an unproven caller's at most, so a stream of them never pushes the proven ones off. */
    public const int UNPROVEN_KEPT = 3;

    public function met(string $platform, string $operation, string $code, string $text, \DateTimeImmutable $at): void;

    /** @return list<array{at: string, platform: string, operation: string, code: string, text: string}> */
    public function last(): array;
}
