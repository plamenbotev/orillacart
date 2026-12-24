<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Infrastructure\WordPress;

use OrillaCart\Notifications\Domain\EmailFont;
use OrillaCart\Notifications\Domain\EmailLook;
use OrillaCart\Notifications\Domain\EmailLookRepository;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Lifecycle\LifecycleListener;
use OrillaCart\Shared\Lifecycle\RemovesShopData;
use Psr\Log\LoggerInterface;

/** Keeps the emails' look in one WordPress option, read only where an email is written. */
final readonly class OptionEmailLookRepository implements EmailLookRepository, LifecycleListener, RemovesShopData
{
    public const string OPTION = 'orillacart_email_look';

    public function __construct(private LoggerInterface $logger) {}

    public function load(): EmailLook
    {
        $stored = get_option(self::OPTION);
        if (!\is_array($stored)) {
            return new EmailLook();
        }
        $usual = new EmailLook();
        $text = static fn(string $key, string $default): string => \is_string($stored[$key] ?? null) ? $stored[$key] : $default;
        $number = static fn(string $key, int $default): int => \is_int($stored[$key] ?? null) ? $stored[$key] : $default;
        try {
            return new EmailLook(
                \is_int($stored['logo'] ?? null) ? $stored['logo'] : null,
                $number('logo_width', $usual->logoWidth),
                $text('accent', $usual->accent),
                $text('background', $usual->background),
                $text('paper', $usual->paper),
                $text('ink', $usual->ink),
                EmailFont::tryFrom($text('font', '')) ?? $usual->font,
                $number('corners', $usual->corners),
                \is_string($stored['foot'] ?? null) ? $stored['foot'] : null,
            );
        } catch (RuleViolation) {
            $this->logger->warning('The stored look of the emails is not valid, using the usual one.');

            return $usual;
        }
    }

    public function save(EmailLook $look): void
    {
        update_option(self::OPTION, [
            'logo' => $look->logo,
            'logo_width' => $look->logoWidth,
            'accent' => $look->accent,
            'background' => $look->background,
            'paper' => $look->paper,
            'ink' => $look->ink,
            'font' => $look->font->value,
            'corners' => $look->corners,
            'foot' => $look->foot,
        ], false);
    }

    public function activate(): void {}

    public function upgrade(?string $fromVersion): void {}

    public function deactivate(): void {}

    public function uninstall(): void
    {
        delete_option(self::OPTION);
    }
}
