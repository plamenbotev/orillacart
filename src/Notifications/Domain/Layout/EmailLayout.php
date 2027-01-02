<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

use OrillaCart\Notifications\Domain\EmailRuleViolation;

/** An email's subject and its pieces, from the first to the last (design 90). */
final readonly class EmailLayout
{
    public const int MOST_PIECES = 100;
    public const int LONGEST_SUBJECT = 300;

    /**
     * @param string           $subject plain words, with values
     * @param list<EmailPiece> $pieces
     */
    public function __construct(
        public string $subject,
        public array $pieces,
    ) {}

    /**
     * What came from the editor, the assistant or the database, checked whole.
     *
     * @param mixed $pieces a list of pieces, each as EmailPiece::toArray() gives it
     *
     * @throws EmailRuleViolation
     */
    public static function from(string $subject, mixed $pieces): self
    {
        $subject = trim((string) preg_replace('/\s+/u', ' ', $subject));
        if ($subject === '' || mb_strlen($subject) > self::LONGEST_SUBJECT) {
            throw new EmailRuleViolation('An email has a subject, of up to %d characters.', 'orillacart_email_subject', values: [self::LONGEST_SUBJECT]);
        }
        $layout = new self($subject, self::pieces($pieces));
        if (\count($layout->all()) > self::MOST_PIECES) {
            throw new EmailRuleViolation('An email has up to %d pieces.', 'orillacart_email_pieces', values: [self::MOST_PIECES]);
        }

        return $layout;
    }

    /**
     * @internal for ColumnsPiece
     *
     * @return list<EmailPiece>
     */
    public static function pieces(mixed $pieces, bool $columns = true): array
    {
        if (!\is_array($pieces) || !array_is_list($pieces) || \count($pieces) > self::MOST_PIECES) {
            throw new EmailRuleViolation('An email has up to %d pieces.', 'orillacart_email_pieces', values: [self::MOST_PIECES]);
        }

        return array_map(static fn(mixed $piece): EmailPiece => self::piece($piece, $columns), $pieces);
    }

    private static function piece(mixed $piece, bool $columns): EmailPiece
    {
        $type = \is_array($piece) && \is_string($piece['type'] ?? null) ? $piece['type'] : '';
        $fields = new PieceFields($type, \is_array($piece) ? $piece : []);
        $read = match ($type) {
            HeadingPiece::TYPE => HeadingPiece::from($fields),
            TextPiece::TYPE => TextPiece::from($fields),
            ListPiece::TYPE => ListPiece::from($fields),
            PicturePiece::TYPE => PicturePiece::from($fields),
            ButtonPiece::TYPE => ButtonPiece::from($fields),
            LinePiece::TYPE => new LinePiece(),
            SpacePiece::TYPE => SpacePiece::from($fields),
            PartPiece::TYPE => PartPiece::from($fields),
            ColumnsPiece::TYPE => $columns ? ColumnsPiece::from($fields) : throw new EmailRuleViolation('Columns do not go inside columns.', 'orillacart_email_columns'),
            default => throw new EmailRuleViolation('An email has no pieces of the kind "%s".', 'orillacart_email_piece', values: [$type]),
        };
        $fields->done();

        return $read;
    }

    /** @return list<array<string, mixed>> */
    public function toArray(): array
    {
        return array_map(static fn(EmailPiece $piece): array => $piece->toArray(), $this->pieces);
    }

    /**
     * The words that differ by language, each once: the subject first.
     *
     * @return list<string>
     */
    public function texts(): array
    {
        return array_values(array_unique(array_filter($this->inOrder(), static fn(string $text): bool => trim($text) !== '')));
    }

    /**
     * The words of each piece where they stand, so the same email in two languages can be read side by side.
     *
     * @return list<string>
     */
    public function inOrder(): array
    {
        return array_merge([$this->subject], ...array_map(static fn(EmailPiece $piece): array => $piece->texts(), $this->pieces));
    }

    /**
     * Words of another language for one of the email's texts, as the email keeps them: written anew by the piece that
     * holds the text, as its own words are (a paragraph cleaned, a subject's and a button's as they came, since those
     * are written out as plain words). Where two pieces hold the same text, the stricter keeping holds for both; words
     * for a text the email has not are cleaned. The one rule for a translation, when it is saved and when it is read:
     * what a language says may hold no more than what the site's own language may.
     *
     * @throws EmailRuleViolation for words too long
     */
    public function wordsFor(string $text, string $words): string
    {
        $there = $this->withTexts(static fn(string $own): string => $own === $text ? $words : $own)->inOrder();
        $kept = null;
        foreach ($this->inOrder() as $at => $own) {
            if ($own !== $text) {
                continue;
            }
            $written = $there[$at] ?? null;
            if ($written === null) {
                return EmailText::clean($words);
            }
            if ($kept === null || $written !== $words) {
                $kept = $written;
            }
        }

        return $kept ?? EmailText::clean($words);
    }

    /** @param \Closure(string): string $words */
    public function withTexts(\Closure $words): self
    {
        return new self($words($this->subject), array_map(static fn(EmailPiece $piece): EmailPiece => $piece->withTexts($words), $this->pieces));
    }

    /**
     * Every piece, those in columns too.
     *
     * @return list<EmailPiece>
     */
    public function all(): array
    {
        return array_merge(...array_map(static fn(EmailPiece $piece): array => $piece->all(), $this->pieces));
    }

    /**
     * The values the email names.
     *
     * @return list<string>
     */
    public function values(): array
    {
        return array_values(array_unique(array_merge(...array_map(EmailText::values(...), $this->texts()))));
    }

    /**
     * The places its buttons and pictures go to.
     *
     * @return list<string>
     */
    public function places(): array
    {
        $places = [];
        foreach ($this->all() as $piece) {
            $leads = $piece instanceof ButtonPiece || $piece instanceof PicturePiece ? $piece->leads : null;
            if ($leads !== null && $leads->place !== '') {
                $places[$leads->place] = $leads->place;
            }
        }

        return array_values($places);
    }

    /**
     * The parts of the shop's it shows.
     *
     * @return list<string>
     */
    public function parts(): array
    {
        $parts = [];
        foreach ($this->all() as $piece) {
            if ($piece instanceof PartPiece) {
                $parts[$piece->part] = $piece->part;
            }
        }

        return array_values($parts);
    }

    /** The email with this piece at its end. */
    public function with(EmailPiece $piece): self
    {
        return new self($this->subject, [...$this->pieces, $piece]);
    }
}
