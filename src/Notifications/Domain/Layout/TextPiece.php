<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

/** A paragraph. */
final readonly class TextPiece implements EmailPiece
{
    use OnePiece;

    public const string TYPE = 'text';

    public function __construct(
        public string $text,
        public TextSize $size = TextSize::Normal,
        public TextStyle $style = new TextStyle(),
    ) {}

    public static function from(PieceFields $fields): self
    {
        return new self($fields->text('text'), $fields->choice('size', TextSize::class) ?? TextSize::Normal, TextStyle::from($fields));
    }

    public function toArray(): array
    {
        return ['type' => self::TYPE, 'text' => $this->text] + ($this->size === TextSize::Normal ? [] : ['size' => $this->size->value]) + $this->style->toArray();
    }

    public function texts(): array
    {
        return [$this->text];
    }

    public function withTexts(\Closure $words): self
    {
        return new self(EmailText::clean($words($this->text)), $this->size, $this->style);
    }
}
