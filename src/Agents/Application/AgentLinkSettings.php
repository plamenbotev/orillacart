<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Application;

/**
 * Whether buyers may link their account to a platform's agents (design 76), and which platforms may ask: the
 * owner's choices in Shop › Integrations. Off, and with no platform named, until the owner says.
 */
interface AgentLinkSettings
{
    /** A platform is named by its host: letters, digits, dots and hyphens, as a web address has it. */
    public const string HOST = '/^(?=.{4,100}$)[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$/D';
    public const int MOST_PLATFORMS = 50;

    public function on(): bool;

    public function set(bool $on): void;

    /** @return list<string> hosts, in lower case */
    public function platforms(): array;

    /** @param list<string> $hosts */
    public function setPlatforms(array $hosts): void;
}
