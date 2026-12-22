<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Dto;

use OrillaCartExtensions\Scripting\Application\ScriptReference;

/** What one run may use. The shop's ceiling; an extension's manager may tighten it, never loosen it beyond. */
final readonly class Budget
{
    public function __construct(
        public int $steps = 100000,
        public float $seconds = 2.0,
        public int $calls = 5000,
        public int $httpCalls = 5,
        public int $queries = 50,
        public int $emails = 5,
        public int $jobs = 100,
        public int $bytes = 16 * 1024 * 1024,
    ) {}

    /** For a run about a cart or an order: queries for each of its items besides, so a full cart is looked up as a small one is. */
    public static function about(int $items): self
    {
        return new self(queries: ScriptReference::LIMITS['queries'] + ScriptReference::LIMITS['queries_per_item'] * max(0, $items));
    }
}
