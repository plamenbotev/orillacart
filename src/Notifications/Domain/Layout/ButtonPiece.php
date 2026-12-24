<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain\Layout;

use OrillaCart\Notifications\Domain\EmailRuleViolation;

/** Words that lead somewhere, as a button or as a plain link. */
final readonly class ButtonPiece implements EmailPiece
{
    use OnePiece;

    public const string TYPE = 'button';

    public function __construct(
        /** Plain words. */
        public string $text,
        public Destination $leads,
        /** Drawn as a link in a line of its own, for what matters less than the email's button. */
        public bool $link = false,
        public ?Align $align = null,
    ) {}

    public static function from(PieceFields $fields): self
    {
        return new self(
            $fields->string('text', 200),
            Destination::from($fields) ?? throw new EmailRuleViolation('Choose where the button "%s" goes.', 'orillacart_email_button_nowhere', values: [$fields->string('text', 200)]),
            $fields->flag('link'),
            $fields->align(),
        );
    }

    public function toArray(): array
    {
        return ['type' => self::TYPE, 'text' => $this->text] + $this->leads->toArray() + ($this->link ? ['link' => true] : []) + ($this->align === null ? [] : ['align' => $this->align->value]);
    }

    public function texts(): array
    {
        return [$this->text];
    }

    public function withTexts(\Closure $words): self
    {
        return new self($words($this->text), $this->leads, $this->link, $this->align);
    }
}
