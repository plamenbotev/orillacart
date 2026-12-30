<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Domain\EditedEmails;
use OrillaCart\Notifications\Domain\EmailRuleViolation;
use OrillaCart\Shared\Persistence\Transactions;
use OrillaCart\Translations\Application\ContentTranslations;
use OrillaCart\Translations\Application\TranslationPackages;

/** The emails the owner laid out anew: whether one is, and how it is forgotten, its translations with it. */
final readonly class LaidOutEmails
{
    public function __construct(
        private EditedEmails $emails,
        private ContentTranslations $translations,
        private Transactions $transactions,
        private TranslationPackages $packages,
    ) {}

    /** The subject the owner gave it, as they wrote it; null while it goes as it starts. */
    public function subject(string $name): ?string
    {
        try {
            return $this->emails->find($name)?->layout()->subject;
        } catch (EmailRuleViolation) {
            // Kept before a rule it breaks now: its readers get it as it starts.
            return null;
        }
    }

    public function forget(string $name): void
    {
        $id = EmailTranslations::id($name);
        $removed = $this->transactions->run(function () use ($name, $id): bool {
            $email = $this->emails->find($name);
            if ($email === null) {
                return false;
            }
            $this->emails->remove($email);
            $this->translations->forget(EmailTranslations::TYPE, [$id]);

            return true;
        });
        if ($removed) {
            $this->packages->removed(EmailPackages::KIND, $id);
        }
    }
}
