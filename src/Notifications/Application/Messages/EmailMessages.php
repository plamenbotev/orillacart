<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Messages;

use OrillaCart\Shared\Domain\Text;

/** Every email the shop sends, by name; each group of them says its own. */
final class EmailMessages
{
    /** What an extension's own words are sent in: the frame, their subject as the title, and them. */
    public const string EXTENSION = 'extension';

    /** @var array<string, EmailMessage>|null */
    private static ?array $all = null;

    /** @return array<string, EmailMessage> */
    public static function all(): array
    {
        if (self::$all === null) {
            self::$all = [];
            foreach ([...OrderMessages::all(), ...CustomerMessages::all(), ...LinkMessages::all(), ...ShopMessages::all(), self::extension()] as $message) {
                self::$all[$message->name] = $message;
            }
        }

        return self::$all;
    }

    public static function get(string $name): EmailMessage
    {
        return self::all()[$name] ?? throw new \InvalidArgumentException(\sprintf('There is no email "%s".', $name));
    }

    /** One the shop may write itself; null for any other name. */
    public static function editable(string $name): ?EmailMessage
    {
        $message = self::all()[$name] ?? null;

        return $message?->edited === true ? $message : null;
    }

    private static function extension(): EmailMessage
    {
        $subject = Text::of('%s', '{subject}');

        return new EmailMessage(self::EXTENSION, self::EXTENSION, ['subject' => $subject], [], [EmailParts::BODY], static fn(EmailDraft $draft): EmailDraft => $draft->subject($subject)->title($subject)->parts(EmailParts::BODY), edited: false);
    }
}
