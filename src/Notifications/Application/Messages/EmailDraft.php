<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Messages;

use OrillaCart\Notifications\Domain\Layout\ButtonPiece;
use OrillaCart\Notifications\Domain\Layout\Destination;
use OrillaCart\Notifications\Domain\Layout\EmailLayout;
use OrillaCart\Notifications\Domain\Layout\EmailPiece;
use OrillaCart\Notifications\Domain\Layout\EmailText;
use OrillaCart\Notifications\Domain\Layout\HeadingPiece;
use OrillaCart\Notifications\Domain\Layout\LinePiece;
use OrillaCart\Notifications\Domain\Layout\PartPiece;
use OrillaCart\Notifications\Domain\Layout\TextPiece;
use OrillaCart\Notifications\Domain\Layout\TextSize;
use OrillaCart\Notifications\Domain\Layout\TextStyle;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\I18n\Translations;

/** An email the shop starts with, written in the language of the moment: its words, plain, with values by name. */
final class EmailDraft
{
    /** @var list<EmailPiece> */
    private array $pieces = [];
    private string $subject = '';

    public function __construct(private readonly Translations $words) {}

    public function subject(Text $words): self
    {
        $this->subject = $this->words->text($words);

        return $this;
    }

    /** Whole, as an add-on wrote it. */
    public function written(EmailLayout $layout): self
    {
        $this->subject = $layout->subject;
        $this->pieces = $layout->pieces;

        return $this;
    }

    public function title(Text $words): self
    {
        return $this->add(new HeadingPiece($this->plain($words)));
    }

    public function heading(Text $words): self
    {
        return $this->add(new HeadingPiece($this->plain($words), 2));
    }

    public function text(Text $words): self
    {
        return $this->add(new TextPiece($this->plain($words)));
    }

    /** A paragraph of one value: a sentence the shop writes as the order, the refund or the shipment is. */
    public function value(string $name): self
    {
        return $this->add(new TextPiece('{' . $name . '}'));
    }

    /** What matters less: why the email came, what to do when it was not asked for. */
    public function small(Text $words): self
    {
        return $this->add(new TextPiece($this->plain($words), TextSize::Small, new TextStyle(color: '#71717a')));
    }

    /** What someone wrote, set apart. */
    public function quote(string $value, string $background = '#f4f4f5'): self
    {
        return $this->add(new TextPiece('{' . $value . '}', TextSize::Normal, new TextStyle(background: $background)));
    }

    public function button(Text $words, string $place): self
    {
        return $this->add(new ButtonPiece($this->words->text($words), Destination::place($place)));
    }

    public function link(Text $words, string $place): self
    {
        return $this->add(new ButtonPiece($this->words->text($words), Destination::place($place), true));
    }

    public function line(): self
    {
        return $this->add(new LinePiece());
    }

    public function parts(string ...$names): self
    {
        foreach ($names as $name) {
            $this->add(new PartPiece($name));
        }

        return $this;
    }

    public function layout(): EmailLayout
    {
        return new EmailLayout($this->subject, $this->pieces);
    }

    private function add(EmailPiece $piece): self
    {
        $this->pieces[] = $piece;

        return $this;
    }

    private function plain(Text $words): string
    {
        return EmailText::plain($this->words->text($words));
    }
}
