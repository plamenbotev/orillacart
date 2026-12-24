<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Application\Dto\EmailLookView;
use OrillaCart\Notifications\Application\Dto\UpdateEmailLook;
use OrillaCart\Notifications\Domain\EmailFont;
use OrillaCart\Notifications\Domain\EmailLook;
use OrillaCart\Notifications\Domain\EmailLookRepository;
use OrillaCart\Notifications\Domain\Layout\EmailColor;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Translations\Application\ContentTranslations;
use OrillaCart\Translations\Application\TranslationPackages;

/** The look of the emails, as the shop chooses it on the Emails screen. */
final readonly class EmailLookService
{
    public function __construct(
        private EmailLookRepository $looks,
        private Site $site,
        private ContentTranslations $translations,
        private Transactions $transactions,
        private TranslationPackages $packages,
    ) {}

    public function current(): EmailLookView
    {
        $look = $this->looks->load();
        $fonts = [];
        foreach (EmailFont::cases() as $font) {
            $fonts[$font->value] = $font->css();
        }

        return new EmailLookView(
            $look->logo,
            $look->logo === null ? null : $this->site->imageUrl($look->logo),
            $look->logoWidth,
            $look->accent,
            EmailColor::on($look->accent),
            $look->background,
            $look->paper,
            $look->ink,
            $look->font->value,
            $look->corners,
            $look->foot,
            $this->translations->of(EmailLookTranslations::TYPE, [EmailLookTranslations::ID])[EmailLookTranslations::ID][EmailLookTranslations::FOOT] ?? [],
            $fonts,
        );
    }

    /** @throws \OrillaCart\Notifications\Domain\EmailRuleViolation */
    public function update(UpdateEmailLook $command): EmailLookView
    {
        $look = $command->look();
        // In another language it may name only what it may in the site's.
        array_map(static fn(string $foot): EmailLook => new EmailLook(foot: $foot), $command->footTranslations);
        $words = $this->translations->check(EmailLookTranslations::TYPE, [EmailLookTranslations::FOOT => $look->foot === null ? [] : $command->footTranslations]);
        $this->transactions->run(function () use ($look, $words): void {
            $this->looks->save($look);
            $this->translations->write(EmailLookTranslations::TYPE, EmailLookTranslations::ID, $words);
        });
        $this->packages->changed(EmailLookPackages::KIND, EmailLookTranslations::ID);

        return $this->current();
    }
}
