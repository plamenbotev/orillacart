<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

/** A picture of the media library; one deleted there since is left out of the email. In an add-on's part also one by its address. */
final readonly class PicturePiece implements EmailPiece
{
    use OnePiece;

    public const string TYPE = 'picture';
    /** As wide as the frame's inside. */
    public const int WIDEST = 600;

    public function __construct(
        /** Its id in the media library; 0 for one by its address. */
        public int $image,
        /** What it shows, for whoever does not see it; plain words. */
        public string $alt = '',
        public int $width = self::WIDEST,
        public ?Align $align = null,
        public ?Destination $leads = null,
        public ?string $source = null,
    ) {}

    public static function from(PieceFields $fields): self
    {
        $source = $fields->address('src');

        return new self($source === null ? $fields->number('image', 1, \PHP_INT_MAX, null) : 0, $fields->string('alt', 500), $fields->number('width', 16, self::WIDEST, self::WIDEST), $fields->align(), Destination::from($fields), $source);
    }

    public function toArray(): array
    {
        return ['type' => self::TYPE] + ($this->source === null ? ['image' => $this->image] : ['src' => $this->source]) + ['alt' => $this->alt, 'width' => $this->width]
            + ($this->align === null ? [] : ['align' => $this->align->value]) + ($this->leads?->toArray() ?? []);
    }

    public function texts(): array
    {
        return [$this->alt];
    }

    public function withTexts(\Closure $words): self
    {
        return new self($this->image, $words($this->alt), $this->width, $this->align, $this->leads, $this->source);
    }
}
