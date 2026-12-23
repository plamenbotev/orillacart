<?php

declare(strict_types=1);

namespace OrillaCart\Agents\Infrastructure\WordPress;

use OrillaCart\Agents\Application\LinkedAccounts;
use OrillaCart\Shared\Lifecycle\LifecycleListener;
use OrillaCart\Shared\Lifecycle\OutsideTheSite;
use OrillaCart\Shared\Lifecycle\RemovesShopData;

/**
 * The moment in the account's metadata, under one key for every site of a network, which share their accounts.
 */
final readonly class UserMetaLinkedAccounts implements LinkedAccounts, LifecycleListener, OutsideTheSite, RemovesShopData
{
    public const string KEY = 'orillacart_agent_links_ended';

    public function endAt(int $customerId, \DateTimeImmutable $moment): void
    {
        if (get_userdata($customerId) !== false && $moment->getTimestamp() > self::ended($customerId)) {
            update_user_meta($customerId, self::KEY, (string) $moment->getTimestamp());
        }
    }

    public function holds(int $customerId, \DateTimeImmutable $givenAt): bool
    {
        return $customerId > 0 && get_userdata($customerId) !== false && $givenAt->getTimestamp() > self::ended($customerId);
    }

    public function activate(): void {}

    public function upgrade(?string $fromVersion): void {}

    public function deactivate(): void {}

    public function uninstall(): void
    {
        delete_metadata('user', 0, self::KEY, '', true);
    }

    private static function ended(int $customerId): int
    {
        $kept = get_user_meta($customerId, self::KEY, true);

        return is_numeric($kept) ? (int) $kept : 0;
    }
}
