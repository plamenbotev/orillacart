<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

/** A picture of the media library. One deleted there since is left out of the email. */
final readonly class PicturePiece implements EmailPiece
{
    use OnePiece;

    public const string TYPE = 'picture';
    /** As wide as the frame's inside. */
    public const int WIDEST = 600;

    public function __construct(
        public int $image,
        /** What it shows, for whoever does not see it; plain words. */
        public string $alt = '',
        public int $width = self::WIDEST,
        public ?Align $align = null,
        public ?Destination $leads = null,
    ) {}

    public static function from(PieceFields $fields): self
    {
        return new self($fields->number('image', 1, \PHP_INT_MAX, null), $fields->string('alt', 500), $fields->number('width', 16, self::WIDEST, self::WIDEST), $fields->align(), Destination::from($fields));
    }

    public function toArray(): array
    {
        return ['type' => self::TYPE, 'image' => $this->image, 'alt' => $this->alt, 'width' => $this->width]
            + ($this->align === null ? [] : ['align' => $this->align->value]) + ($this->leads?->toArray() ?? []);
    }

    public function texts(): array
    {
        return [$this->alt];
    }

    public function withTexts(\Closure $words): self
    {
        return new self($this->image, $words($this->alt), $this->width, $this->align, $this->leads);
    }
}
