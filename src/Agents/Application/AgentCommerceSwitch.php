<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

/** Whether the shop sells through shoppers' agents: the owner switches it on in Shop › Integrations. */
interface AgentCommerceSwitch
{
    /** Which platforms' agents are served (PLAN 674): every one, only those the owner named, or every one but those. */
    public const string ANY = 'any';
    public const string ONLY = 'only';
    public const string EXCEPT = 'except';
    public const array WHICH = [self::ANY, self::ONLY, self::EXCEPT];

    public function on(): bool;

    public function set(bool $on): void;

    /**
     * Whether only agents that sign their requests are served (AgentSignatures). Off, a signature is checked when
     * a request has one, and a request without is taken.
     */
    public function signaturesRequired(): bool;

    public function requireSignatures(bool $required): void;

    /** @return self::ANY|self::ONLY|self::EXCEPT */
    public function whichPlatforms(): string;

    /** @return list<string> the hosts the owner named, in lower case: the only ones served, or the ones turned away */
    public function namedPlatforms(): array;

    /**
     * @param self::ANY|self::ONLY|self::EXCEPT $which
     * @param list<string>                      $hosts
     */
    public function choosePlatforms(string $which, array $hosts): void;
}
