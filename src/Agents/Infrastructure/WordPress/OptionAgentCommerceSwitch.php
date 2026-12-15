<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\AgentCommerceSwitch;
use OrillaCart\Agents\Application\AgentLinkSettings;

final readonly class OptionAgentCommerceSwitch implements AgentCommerceSwitch
{
    public const string OPTION = 'orillacart_agent_commerce';
    public const string SIGNATURES = 'orillacart_agent_signatures';
    public const string WHICH_PLATFORMS = 'orillacart_agent_platforms';
    public const string NAMED_PLATFORMS = 'orillacart_agent_platform_names';

    public function on(): bool
    {
        return get_option(self::OPTION) === '1';
    }

    public function set(bool $on): void
    {
        update_option(self::OPTION, $on ? '1' : '0', true);
    }

    public function signaturesRequired(): bool
    {
        return get_option(self::SIGNATURES) === 'required';
    }

    public function requireSignatures(bool $required): void
    {
        update_option(self::SIGNATURES, $required ? 'required' : 'present', true);
    }

    public function whichPlatforms(): string
    {
        return match (get_option(self::WHICH_PLATFORMS)) {
            self::ONLY => self::ONLY,
            self::EXCEPT => self::EXCEPT,
            default => self::ANY,
        };
    }

    public function namedPlatforms(): array
    {
        $kept = get_option(self::NAMED_PLATFORMS, []);
        $hosts = [];
        foreach (\is_array($kept) ? $kept : [] as $host) {
            if (\is_string($host) && preg_match(AgentLinkSettings::HOST, $host) === 1) {
                $hosts[] = $host;
            }
        }

        return \array_slice(array_values(array_unique($hosts)), 0, AgentLinkSettings::MOST_PLATFORMS);
    }

    public function choosePlatforms(string $which, array $hosts): void
    {
        update_option(self::WHICH_PLATFORMS, $which, true);
        update_option(self::NAMED_PLATFORMS, array_values($hosts), true);
    }
}
