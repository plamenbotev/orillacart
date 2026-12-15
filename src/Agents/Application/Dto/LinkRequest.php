<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application\Dto;

/** A platform's request that a buyer link their account, checked: who asks, where the answer goes, for what. */
final readonly class LinkRequest
{
    /**
     * @param list<string> $scopes
     */
    public function __construct(
        public string $clientId,
        /** The client's host: the name the buyer is shown. */
        public string $platform,
        /** What the client calls itself: its own word, shown as such. */
        public string $name,
        public string $redirectUri,
        public string $codeChallenge,
        public ?string $state,
        public array $scopes,
    ) {}
}
