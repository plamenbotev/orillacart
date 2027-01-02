<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Application\Dto\EmailLookView;
use OrillaCart\Notifications\Application\Dto\UpdateEmailLook;
use OrillaCart\Notifications\Domain\EmailFont;
use OrillaCart\Notifications\Domain\EmailLook;
use OrillaCart\Notifications\Domain\EmailLookRepository;
use OrillaCart\Notifications\Domain\EmailRuleViolation;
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
            self::feet($this->translations->of(EmailLookTranslations::TYPE, [EmailLookTranslations::ID])[EmailLookTranslations::ID][EmailLookTranslations::FOOT] ?? [], strict: false),
            $fonts,
        );
    }

    /** @throws EmailRuleViolation */
    public function update(UpdateEmailLook $command): EmailLookView
    {
        $look = $command->look();
        $words = $this->translations->check(EmailLookTranslations::TYPE, [EmailLookTranslations::FOOT => $look->foot === null ? [] : self::feet($command->footTranslations, strict: true)]);
        $this->transactions->run(function () use ($look, $words): void {
            $this->looks->save($look);
            $this->translations->write(EmailLookTranslations::TYPE, EmailLookTranslations::ID, $words);
        });
        $this->packages->changed(EmailLookPackages::KIND, EmailLookTranslations::ID);

        return $this->current();
    }

    /**
     * The foot's words in other languages as the look keeps its own: cleaned, and naming only what the site's may.
     * The one rule for them, when they are saved and when they are read, whoever wrote them.
     *
     * @param array<string, string> $feet   by locale
     * @param bool                  $strict whether words the look cannot keep are refused, or left out
     *
     * @return array<string, string>
     *
     * @throws EmailRuleViolation
     */
    private static function feet(array $feet, bool $strict): array
    {
        $kept = [];
        foreach ($feet as $locale => $foot) {
            try {
                $kept[$locale] = new EmailLook(foot: $foot)->foot ?? '';
            } catch (EmailRuleViolation $e) {
                if ($strict) {
                    throw $e;
                }
            }
        }

        return $kept;
    }
}
