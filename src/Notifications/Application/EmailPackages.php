<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Application\Messages\EmailMessages;
use OrillaCart\Notifications\Domain\EditedEmail;
use OrillaCart\Notifications\Domain\EditedEmails;
use OrillaCart\Notifications\Domain\EmailRuleViolation;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Translations\Application\Dto\PackageString;
use OrillaCart\Translations\Application\Dto\TranslationPackage;
use OrillaCart\Translations\Application\TranslationPackageSource;

/** The words of an email the shop wrote, for the translation service. One not written by it is the plugin's, translated with it. */
final readonly class EmailPackages implements TranslationPackageSource
{
    public const string KIND = 'email';

    public function __construct(private EditedEmails $emails) {}

    public function kind(): string
    {
        return self::KIND;
    }

    public function title(): string
    {
        return 'OrillaCart email';
    }

    public function package(int $id): ?TranslationPackage
    {
        foreach ($this->emails->all() as $email) {
            if (EmailTranslations::id($email->name()) === $id && EmailMessages::editable($email->name()) !== null) {
                return self::of($id, $email);
            }
        }

        return null;
    }

    public function ids(): iterable
    {
        foreach ($this->emails->all() as $email) {
            yield EmailTranslations::id($email->name());
        }
    }

    private static function of(int $id, EditedEmail $email): ?TranslationPackage
    {
        try {
            $layout = $email->layout();
        } catch (EmailRuleViolation) {
            return null;
        }

        return TranslationPackage::of(self::KIND, $id, str_replace('-', ' ', $email->name()), array_map(
            static fn(string $text): PackageString => new PackageString(EmailTranslations::TYPE, $id, EmailTranslations::field($text), $text, $text === $layout->subject ? Text::of('Subject') : Text::of('Text'), true),
            $layout->texts(),
        ));
    }
}
