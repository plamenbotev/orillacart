<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Extension\Notifications\OwnEmail;
use OrillaCart\Notifications\Application\Messages\EmailDraft;
use OrillaCart\Notifications\Application\Messages\EmailMessage;
use OrillaCart\Notifications\Application\Messages\EmailMessages;
use OrillaCart\Notifications\Domain\EmailNotFound;
use OrillaCart\Notifications\Domain\EmailRuleViolation;
use OrillaCart\Notifications\Domain\Layout\EmailLayout;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Shared\View\OwnSites;
use Psr\Log\LoggerInterface;

/**
 * The emails the owner may lay out: the shop's, and those add-ons declare (design 91), which are named "add-on-" and
 * their id. An add-on's says only the values it is sent with, as text, and leads only where the add-on may.
 */
final readonly class EditableEmails
{
    private const string NAME = '/^[a-z][a-z0-9_]{0,39}\z/';

    public function __construct(
        private InstalledExtensions $extensions,
        private Site $site,
        private OwnSites $own,
        private LoggerInterface $logger,
    ) {}

    /** @return list<EmailMessage> */
    public function all(): array
    {
        $all = array_values(array_filter(EmailMessages::all(), static fn(EmailMessage $message): bool => $message->edited));
        foreach ($this->extensions->ownEmails() as $email) {
            try {
                $all[] = $this->message($email);
            } catch (\Throwable $e) {
                $this->logger->warning('The email "{email}" of an extension is left out: {message}', ['email' => $email->id(), 'message' => $e->getMessage(), 'exception' => $e]);
            }
        }

        return $all;
    }

    /** Null for a name of none, as an add-on's that is off. */
    public function find(string $name): ?EmailMessage
    {
        return EmailMessages::editable($name) ?? array_find($this->all(), static fn(EmailMessage $message): bool => $message->name === $name);
    }

    public function declared(string $id): ?OwnEmail
    {
        return array_find($this->extensions->ownEmails(), static fn(OwnEmail $email): bool => $email->id() === $id);
    }

    /** @throws EmailRuleViolation for names that are none */
    public function message(OwnEmail $email): EmailMessage
    {
        $values = $email->values();
        $places = $email->places();
        foreach ([...array_keys($values), ...array_keys($places)] as $name) {
            if (preg_match(self::NAME, (string) $name) !== 1 || \in_array($name, ['site_name', 'shop'], true) || (isset($values[$name], $places[$name]))) {
                throw new EmailRuleViolation('"%s" cannot name a value or a place of an email: lowercase letters, digits and underscores, each name once, and neither site_name nor shop.', 'orillacart_email_value', values: [(string) $name]);
            }
        }

        return new EmailMessage(
            EmailMessage::ADD_ON . $email->id(),
            EmailMessages::EXTENSION,
            ['site_name' => Text::of('The shop’s name')] + self::labels($values),
            ['shop' => Text::of('The shop')] + self::labels($places),
            [],
            function (EmailDraft $draft) use ($email): EmailDraft {
                $layout = EmailLayout::from($email->subject(), $email->pieces());
                AddOnLinks::check($layout, $this->own, $email->sites(...));

                return $draft->written($layout);
            },
            title: $email->title(),
            addOn: $email->addOn(),
        );
    }

    /**
     * What an add-on's email is sent with, for the writer.
     *
     * @param array<string, string> $said by the names of its values and places; one left out says nothing
     *
     * @return array<string, mixed>
     *
     * @throws EmailRuleViolation for a name it does not have, or a place on a site the add-on does not name
     */
    public function context(OwnEmail $email, array $said): array
    {
        $values = $email->values();
        $places = $email->places();
        $unknown = array_diff_key($said, $values, $places);
        if ($unknown !== []) {
            throw new EmailRuleViolation('This email has no value {%s}.', 'orillacart_email_value', values: [(string) array_key_first($unknown)]);
        }
        AddOnLinks::checkAll(array_values(array_filter(array_intersect_key($said, $places), static fn(string $address): bool => $address !== '')), $this->own, $email->sites(...));
        $given = [];
        foreach (array_keys($values) as $name) {
            $given[$name] = nl2br(self::escaped($said[$name] ?? ''), false);
        }
        foreach (array_keys($places) as $name) {
            $given["to_{$name}"] = self::escaped($said[$name] ?? '');
        }

        return [EmailComposer::GIVEN => $given];
    }

    /**
     * What an add-on's email says in a preview.
     *
     * @return array<string, mixed>
     */
    public function sample(string $name): array
    {
        $email = $this->declared(substr($name, \strlen(EmailMessage::ADD_ON))) ?? throw new EmailNotFound($name);

        return $this->context($email, array_intersect_key($email->samples(), $email->values()) + $email->values() + array_map(fn(): string => $this->site->url(), $email->places()));
    }

    /**
     * As they are: an add-on's words are in their language already, and none is looked up among the shop's.
     *
     * @param array<string, string> $named
     *
     * @return array<string, Text>
     */
    private static function labels(array $named): array
    {
        return array_map(static fn(string $label): Text => Text::of('%s', $label), $named);
    }

    private static function escaped(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }
}
