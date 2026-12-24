<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Domain;

use OrillaCart\Notifications\Domain\Layout\EmailColor;
use OrillaCart\Notifications\Domain\Layout\EmailText;

/** The frame every email of the shop has (design 90): its logo, colours, font, corners and the words at its foot. */
final readonly class EmailLook
{
    public const int NARROWEST_LOGO = 40;
    public const int WIDEST_LOGO = 400;
    public const int USUAL_LOGO = 180;
    public const int ROUNDEST = 24;
    /** The values the words at the foot may name. */
    public const array FOOT_VALUES = ['site_name'];

    public string $accent;
    public string $background;
    public string $paper;
    public string $ink;
    /** The words at the foot, as EmailText; null for the shop's name with a link to it. */
    public ?string $foot;

    public function __construct(
        /** A picture of the media library; the shop's name stands there without one. */
        public ?int $logo = null,
        public int $logoWidth = self::USUAL_LOGO,
        /** Buttons and links. */
        string $accent = '#2271b1',
        /** Around the email. */
        string $background = '#f4f4f5',
        /** Behind its words. */
        string $paper = '#ffffff',
        /** Its words. */
        string $ink = '#1e1e1e',
        public EmailFont $font = EmailFont::System,
        /** The corners of the email and its buttons, in pixels. */
        public int $corners = 6,
        ?string $foot = null,
    ) {
        if ($logo !== null && $logo < 1) {
            throw new EmailRuleViolation('Choose the logo from the media library.', 'orillacart_email_logo');
        }
        if ($logoWidth < self::NARROWEST_LOGO || $logoWidth > self::WIDEST_LOGO) {
            throw new EmailRuleViolation('The logo is %1$d to %2$d pixels wide.', 'orillacart_email_logo', values: [self::NARROWEST_LOGO, self::WIDEST_LOGO]);
        }
        if ($corners < 0 || $corners > self::ROUNDEST) {
            throw new EmailRuleViolation('Corners are round by 0 to %d pixels.', 'orillacart_email_corners', values: [self::ROUNDEST]);
        }
        $this->accent = self::color($accent);
        $this->background = self::color($background);
        $this->paper = self::color($paper);
        $this->ink = self::color($ink);
        $foot = $foot === null ? '' : EmailText::clean($foot);
        foreach (EmailText::values($foot) as $value) {
            if (!\in_array($value, self::FOOT_VALUES, true)) {
                throw new EmailRuleViolation('This email has no value {%s}.', 'orillacart_email_value', values: [$value]);
            }
        }
        $this->foot = $foot === '' ? null : $foot;
    }

    private static function color(string $color): string
    {
        return EmailColor::of($color) ?? throw new EmailRuleViolation('"%s" is not a colour: write one as #2271b1.', 'orillacart_email_color', values: [$color]);
    }
}
