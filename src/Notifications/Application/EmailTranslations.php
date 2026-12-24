<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Domain\Layout\EmailText;
use OrillaCart\Translations\Application\TranslatableType;

/**
 * The words of the emails the shop wrote, in the site's other languages: each text of an email under a key of its own
 * words, so the email is laid out once and a text said twice is translated once. One changed since is a new text.
 */
final readonly class EmailTranslations implements TranslatableType
{
    public const string TYPE = 'email';

    public function type(): string
    {
        return self::TYPE;
    }

    public function fields(): array
    {
        return ['words.{key}' => EmailText::MAX_LENGTH];
    }

    /** An email's id among what is translated: a number of its name, the same on every site. */
    public static function id(string $email): int
    {
        return crc32($email) & 0x7FFFFFFF;
    }

    public static function field(string $text): string
    {
        return 'words.' . hash('xxh128', $text);
    }
}
