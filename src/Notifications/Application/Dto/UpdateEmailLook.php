<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application\Dto;

use OrillaCart\Notifications\Domain\EmailFont;
use OrillaCart\Notifications\Domain\EmailLook;
use OrillaCart\Notifications\Domain\Layout\EmailText;
use Symfony\Component\Validator\Constraints as Assert;

/** Command: how the frame of every email looks. A colour is written as #2271b1. */
final readonly class UpdateEmailLook
{
    /** @param array<string, string> $footTranslations the words at the foot in the site's other languages, by locale */
    public function __construct(
        /** A picture of the media library; null for the shop's name in its place. */
        #[Assert\Positive]
        public ?int $logo = null,
        #[Assert\Range(min: EmailLook::NARROWEST_LOGO, max: EmailLook::WIDEST_LOGO)]
        public int $logoWidth = EmailLook::USUAL_LOGO,
        /** Buttons and links. */
        #[Assert\CssColor(formats: Assert\CssColor::HEX_LONG)]
        public string $accent = '#2271b1',
        /** Around the email. */
        #[Assert\CssColor(formats: Assert\CssColor::HEX_LONG)]
        public string $background = '#f4f4f5',
        /** Behind its words. */
        #[Assert\CssColor(formats: Assert\CssColor::HEX_LONG)]
        public string $paper = '#ffffff',
        /** Its words. */
        #[Assert\CssColor(formats: Assert\CssColor::HEX_LONG)]
        public string $ink = '#1e1e1e',
        #[Assert\Choice(callback: [EmailFont::class, 'values'])]
        public string $font = 'system',
        /** How round the corners of the email and its buttons are, in pixels. */
        #[Assert\Range(min: 0, max: EmailLook::ROUNDEST)]
        public int $corners = 6,
        /** The words at the foot, with links and {site_name}; null or empty for the shop's name with a link to it. */
        #[Assert\Length(max: EmailText::MAX_LENGTH)]
        public ?string $foot = null,
        #[Assert\All([new Assert\Type('string'), new Assert\Length(max: EmailText::MAX_LENGTH)])]
        public array $footTranslations = [],
    ) {}

    public function look(): EmailLook
    {
        return new EmailLook($this->logo, $this->logoWidth, $this->accent, $this->background, $this->paper, $this->ink, EmailFont::from($this->font), $this->corners, $this->foot);
    }
}
