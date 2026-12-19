<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application\Dto;

/**
 * What a change to an agent's session leaves to answer: the session and what the change met. It is answered once
 * the change is kept, as pricing it may ask couriers, tax services and extensions, which nothing asks inside a
 * transaction (design 79).
 */
final readonly class AgentReply
{
    /**
     * @param list<array<string, string>> $messages
     */
    public function __construct(
        public string $session,
        public array $messages = [],
    ) {}
}
