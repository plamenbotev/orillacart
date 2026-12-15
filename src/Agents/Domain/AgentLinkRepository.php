<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Domain;

interface AgentLinkRepository
{
    public function find(int $id): ?AgentLink;

    public function forPair(int $customerId, string $clientId): ?AgentLink;

    public function withAccessHash(string $hash): ?AgentLink;

    /** The link whose refresh token, or the one before it, has this hash, read under its row's lock. */
    public function forRefresh(string $hash): ?AgentLink;

    /**
     * Gives the customer's link with the client these scopes and this pair of tokens, making it if there is none:
     * one statement, so two at once leave one link.
     *
     * @param list<string> $scopes
     */
    public function grant(int $customerId, string $clientId, string $platform, array $scopes, string $accessHash, \DateTimeImmutable $accessExpiresAt, string $refreshHash, \DateTimeImmutable $refreshExpiresAt, \DateTimeImmutable $now): void;

    /** @return list<AgentLink> newest first */
    public function ofCustomer(int $customerId): array;

    public function save(AgentLink $link): void;

    public function remove(AgentLink $link): void;

    public function removeOfCustomer(int $customerId): int;

    /**
     * Removes the links of platforms other than these.
     *
     * @param list<string> $platforms
     */
    public function removeOutside(array $platforms): int;

    /** Removes the links whose refresh token ran out before then: nothing can use them any more. */
    public function removeExpired(\DateTimeImmutable $before): int;
}
