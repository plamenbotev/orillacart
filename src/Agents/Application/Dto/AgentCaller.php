<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application\Dto;

/**
 * Who asks for a session (PLAN 1331): the profile the request names, whether a signature of the whole request
 * proved it is that platform's, and the buyer whose account link the request came with.
 */
final readonly class AgentCaller
{
    public function __construct(
        public string $agent,
        public bool $proven = false,
        public ?LinkedBuyer $buyer = null,
    ) {}
}
