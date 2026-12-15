<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application\Dto;

/** Whom a request's link token acts for: the customer, through which link, allowed what. */
final readonly class LinkedBuyer
{
    /**
     * @param list<string> $scopes
     */
    public function __construct(
        public int $linkId,
        public int $customerId,
        public string $platform,
        public array $scopes,
    ) {}

    public function may(string $scope): bool
    {
        return \in_array($scope, $this->scopes, true);
    }
}
