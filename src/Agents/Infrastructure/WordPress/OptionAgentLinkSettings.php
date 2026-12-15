<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\AgentLinkSettings;
use OrillaCart\Shared\Lifecycle\LifecycleListener;
use OrillaCart\Shared\Lifecycle\RemovesShopData;

final readonly class OptionAgentLinkSettings implements AgentLinkSettings, LifecycleListener, RemovesShopData
{
    public const string OPTION = 'orillacart_agent_linking';
    public const string PLATFORMS = 'orillacart_agent_link_platforms';

    public function on(): bool
    {
        return get_option(self::OPTION) === '1';
    }

    public function set(bool $on): void
    {
        update_option(self::OPTION, $on ? '1' : '0', true);
    }

    public function platforms(): array
    {
        $kept = get_option(self::PLATFORMS, []);
        $hosts = [];
        foreach (\is_array($kept) ? $kept : [] as $host) {
            if (\is_string($host) && preg_match(self::HOST, $host) === 1) {
                $hosts[] = $host;
            }
        }

        return \array_slice(array_values(array_unique($hosts)), 0, self::MOST_PLATFORMS);
    }

    public function setPlatforms(array $hosts): void
    {
        update_option(self::PLATFORMS, array_values($hosts), true);
    }

    public function activate(): void {}

    public function upgrade(?string $fromVersion): void {}

    public function deactivate(): void {}

    public function uninstall(): void
    {
        delete_option(self::OPTION);
        delete_option(self::PLATFORMS);
    }
}
