<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Messages;

use OrillaCart\Notifications\Domain\EmailRuleViolation;
use OrillaCart\Notifications\Domain\Layout\ButtonPiece;
use OrillaCart\Notifications\Domain\Layout\EmailLayout;
use OrillaCart\Notifications\Domain\Layout\EmailPiece;
use OrillaCart\Notifications\Domain\Layout\PartPiece;
use OrillaCart\Notifications\Domain\Layout\PicturePiece;
use OrillaCart\Notifications\Domain\Layout\TextPiece;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\I18n\Translations;

/** One of the emails the shop sends: what it starts as, and what its pieces may show (design 90). */
final readonly class EmailMessage
{
    /** Before the id of a part an add-on brings (AddOnEmailParts); none of the shop's own starts so. */
    public const string ADD_ON = 'add-on-';

    /**
     * @param string                      $name   "order-shipped"
     * @param string                      $kind   the kind of email it is written for, "order_shipped"; two emails may be of
     *                                            one kind, as a certificate approved and one refused
     * @param array<string, Text>         $values what its texts may name, by name, as the shop picks them
     * @param array<string, Text>         $places where its buttons may go
     * @param list<string>                $parts  what the shop draws in it (EmailParts)
     * @param \Closure(EmailDraft): mixed $draft  writes what it starts as
     * @param list<string>                $records whose fields of the extensions it may name: "order", "customer", "product"
     */
    public function __construct(
        public string $name,
        public string $kind,
        public array $values,
        public array $places,
        public array $parts,
        private \Closure $draft,
        public EmailNeeds $needs = new EmailNeeds(),
        public array $records = [],
        /** Written by the shop in the admin; not the frame of the extensions' own emails. */
        public bool $edited = true,
    ) {}

    /** What it starts as, in the language of the moment. */
    public function draft(Translations $words): EmailLayout
    {
        $draft = new EmailDraft($words);
        ($this->draft)($draft);

        return $draft->layout();
    }

    /**
     * Refuses what this email does not have: a value, a place or a part of another's.
     *
     * @throws EmailRuleViolation
     */
    public function check(EmailLayout $layout): void
    {
        $this->checkValues($layout->values());
        foreach ($layout->places() as $place) {
            if (!isset($this->places[$place])) {
                throw new EmailRuleViolation('No button of this email can go to "%s".', 'orillacart_email_place', values: [$place]);
            }
        }
        foreach ($layout->parts() as $part) {
            // An add-on's is taken without asking the add-on, as its fields are.
            if (!\in_array($part, $this->parts, true) && !($this->records !== [] && str_starts_with($part, self::ADD_ON))) {
                throw new EmailRuleViolation('This email has no part "%s".', 'orillacart_email_part', values: [$part]);
            }
        }
        foreach ($layout->all() as $piece) {
            if ($piece instanceof PicturePiece && $piece->source !== null) {
                throw new EmailRuleViolation('Choose the picture in the media library: an email names it by its "image".', 'orillacart_email_picture');
            }
        }
    }

    /**
     * An extension's field is taken without asking the extension: it may be off for a while, and then says nothing.
     *
     * @param list<string> $names
     *
     * @throws EmailRuleViolation
     */
    public function checkValues(array $names): void
    {
        foreach ($names as $name) {
            $field = explode('.', $name);
            if (!isset($this->values[$name]) && !(\count($field) === 3 && \in_array($field[0], $this->records, true))) {
                throw new EmailRuleViolation('This email has no value {%s}.', 'orillacart_email_value', values: [$name]);
            }
        }
    }

    /** The email with what it cannot be without put back at its end. */
    public function complete(EmailLayout $layout, Translations $words): EmailLayout
    {
        foreach ($this->missing($layout, $words) as $piece) {
            $layout = $layout->with($piece);
        }

        return $layout;
    }

    /** @return list<EmailPiece> */
    private function missing(EmailLayout $layout, Translations $words): array
    {
        $missing = [];
        foreach (array_diff($this->needs->values, $layout->values()) as $value) {
            $missing[] = new TextPiece('{' . $value . '}');
        }
        $places = array_diff($this->needs->places, $layout->places());
        if ($places !== []) {
            foreach ($this->draft($words)->all() as $piece) {
                if ($piece instanceof ButtonPiece && \in_array($piece->leads->place, $places, true)) {
                    $missing[] = $piece;
                }
            }
        }
        foreach (array_diff($this->needs->parts, $layout->parts()) as $part) {
            $missing[] = new PartPiece($part);
        }

        return $missing;
    }
}
