<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Domain\Layout\EmailText;
use OrillaCart\Translations\Application\TranslatableType;

/** The words at the foot of every email, in the site's other languages. */
final readonly class EmailLookTranslations implements TranslatableType
{
    public const string TYPE = 'email_look';
    /** There is one look. */
    public const int ID = 1;
    public const string FOOT = 'foot';

    public function type(): string
    {
        return self::TYPE;
    }

    public function fields(): array
    {
        return [self::FOOT => EmailText::MAX_LENGTH];
    }
}
