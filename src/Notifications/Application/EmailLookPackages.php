<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Domain\EmailLookRepository;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Translations\Application\Dto\PackageString;
use OrillaCart\Translations\Application\Dto\TranslationPackage;
use OrillaCart\Translations\Application\TranslationPackageSource;

/** The words at the foot of the emails, for the translation service. */
final readonly class EmailLookPackages implements TranslationPackageSource
{
    public const string KIND = 'email_look';

    public function __construct(private EmailLookRepository $look) {}

    public function kind(): string
    {
        return self::KIND;
    }

    public function title(): string
    {
        return 'OrillaCart email look';
    }

    public function package(int $id): ?TranslationPackage
    {
        $foot = $id === EmailLookTranslations::ID ? $this->look->load()->foot : null;

        return $foot === null ? null : TranslationPackage::of(self::KIND, $id, 'foot of the emails', [
            new PackageString(EmailLookTranslations::TYPE, $id, EmailLookTranslations::FOOT, $foot, Text::of('Words at the foot'), true),
        ]);
    }

    public function ids(): iterable
    {
        return [EmailLookTranslations::ID];
    }
}
