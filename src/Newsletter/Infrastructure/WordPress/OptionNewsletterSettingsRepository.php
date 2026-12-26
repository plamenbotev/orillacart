<?php

declare(strict_types=1);

namespace OrillaCart\Newsletter\Infrastructure\WordPress;

use OrillaCart\Newsletter\Domain\NewsletterRuleViolation;
use OrillaCart\Newsletter\Domain\NewsletterSettings;
use OrillaCart\Newsletter\Domain\NewsletterSettingsRepository;
use OrillaCart\Shared\Lifecycle\LifecycleListener;
use OrillaCart\Shared\Lifecycle\RemovesShopData;

final readonly class OptionNewsletterSettingsRepository implements NewsletterSettingsRepository, LifecycleListener, RemovesShopData
{
    public const string OPTION = 'orillacart_newsletter';

    public function load(): NewsletterSettings
    {
        $stored = get_option(self::OPTION);
        if (!\is_array($stored)) {
            return new NewsletterSettings();
        }
        try {
            return new NewsletterSettings(
                ($stored['offered'] ?? false) === true,
                \is_string($stored['consent'] ?? null) ? $stored['consent'] : NewsletterSettings::DEFAULT_CONSENT,
                self::holders($stored['lists'] ?? null),
                ($stored['confirm_new'] ?? true) !== false,
                self::holders($stored['left'] ?? null),
            );
        } catch (NewsletterRuleViolation) {
            return new NewsletterSettings();
        }
    }

    public function save(NewsletterSettings $settings): void
    {
        update_option(self::OPTION, ['offered' => $settings->offered, 'consent' => $settings->consent, 'lists' => $settings->lists, 'confirm_new' => $settings->confirmNew, 'left' => $settings->left], true);
    }

    /** @return array<string, string> whose each list is, by its id */
    private static function holders(mixed $stored): array
    {
        $holders = [];
        foreach (\is_array($stored) ? $stored : [] as $list => $holder) {
            if (\is_string($list) && \is_string($holder)) {
                $holders[$list] = $holder;
            }
        }

        return $holders;
    }

    public function activate(): void {}

    public function upgrade(?string $fromVersion): void {}

    public function deactivate(): void {}

    public function uninstall(): void
    {
        delete_option(self::OPTION);
    }
}
