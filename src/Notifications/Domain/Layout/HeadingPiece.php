<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

/** A heading: the email's own, or one above a part of it. */
final readonly class HeadingPiece implements EmailPiece
{
    use OnePiece;

    public const string TYPE = 'heading';

    public function __construct(
        public string $text,
        /** 1 for the email's title, 2 for a part's. */
        public int $level = 1,
        public TextStyle $style = new TextStyle(),
    ) {}

    public static function from(PieceFields $fields): self
    {
        return new self($fields->text('text'), $fields->number('level', 1, 2, 1), TextStyle::from($fields));
    }

    public function toArray(): array
    {
        return ['type' => self::TYPE, 'text' => $this->text, 'level' => $this->level] + $this->style->toArray();
    }

    public function texts(): array
    {
        return [$this->text];
    }

    public function withTexts(\Closure $words): self
    {
        return new self(EmailText::clean($words($this->text)), $this->level, $this->style);
    }
}
