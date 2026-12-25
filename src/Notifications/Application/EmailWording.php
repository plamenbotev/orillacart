<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Application\Messages\EmailMessage;
use OrillaCart\Notifications\Domain\EditedEmails;
use OrillaCart\Notifications\Domain\EmailRuleViolation;
use OrillaCart\Notifications\Domain\Layout\ButtonPiece;
use OrillaCart\Notifications\Domain\Layout\EmailLayout;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\Lifecycle\Languages;
use OrillaCart\Translations\Application\ContentTranslations;
use Psr\Log\LoggerInterface;

/**
 * What an email says in the language it is written in: the shop's own, each text in the reader's language where it is
 * translated; else as the plugin has it. A text the shop left as it was is the plugin's still, and so translated with
 * it. What an email cannot be without is put back.
 */
final readonly class EmailWording
{
    public function __construct(
        private EditedEmails $emails,
        private ContentTranslations $translations,
        private Translations $words,
        private Languages $languages,
        private EmailPreviews $previews,
        private LoggerInterface $logger,
    ) {}

    public function of(EmailMessage $message): EmailLayout
    {
        $trial = $this->previews->trial();
        $trial = $trial?->name === $message->name ? $trial : null;
        $layout = $trial->layout ?? $this->edited($message);
        if ($layout === null) {
            return $message->draft($this->words);
        }
        $translated = $trial?->words;
        $kept = $translated === null ? $this->kept($message) : [];
        $provided = $this->provided($message);

        return $message->complete($layout->withTexts(static fn(string $text): string => $translated[$text] ?? $kept[EmailTranslations::field($text)] ?? $provided[$text] ?? $text));
    }

    /**
     * A picture can be gone and a button's words empty. Restore only the places nothing still leads to.
     *
     * @param list<string> $linked places the reader can reach
     *
     * @return list<ButtonPiece>
     */
    public function missingButtons(EmailMessage $message, array $linked): array
    {
        $missing = array_diff($message->needs->places, $linked);
        if ($missing === []) {
            return [];
        }
        $buttons = [];
        foreach ($message->draft($this->words)->all() as $piece) {
            if ($piece instanceof ButtonPiece && \in_array($piece->leads->place, $missing, true)) {
                $buttons[] = $piece;
            }
        }

        return $buttons;
    }

    /**
     * The plugin's own words of the email in the language of the moment, by those it has in the site's; none in the
     * site's own.
     *
     * @return array<array-key, string>
     */
    public function provided(EmailMessage $message): array
    {
        if ($this->languages->current() === $this->languages->site()) {
            return [];
        }
        $site = $this->languages->in(null, fn(): array => $message->draft($this->words)->inOrder());

        return array_filter(array_combine($site, $message->draft($this->words)->inOrder()), static fn(string $words, int|string $text): bool => $words !== (string) $text, \ARRAY_FILTER_USE_BOTH);
    }

    private function edited(EmailMessage $message): ?EmailLayout
    {
        $email = $message->edited ? $this->emails->find($message->name) : null;
        try {
            return $email?->layout();
        } catch (EmailRuleViolation $e) {
            $this->logger->error('The shop\'s own "{name}" email is not one that can be sent, so the plugin\'s is: {message}', ['name' => $message->name, 'message' => $e->getMessage()]);

            return null;
        }
    }

    /** @return array<string, string> by EmailTranslations::field() */
    private function kept(EmailMessage $message): array
    {
        $id = EmailTranslations::id($message->name);

        return $this->translations->shown(EmailTranslations::TYPE, [$id])[$id] ?? [];
    }
}
