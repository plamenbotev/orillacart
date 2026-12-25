<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Domain\EmailLook;
use OrillaCart\Notifications\Domain\Layout\Align;
use OrillaCart\Notifications\Domain\Layout\ButtonPiece;
use OrillaCart\Notifications\Domain\Layout\ColumnsPiece;
use OrillaCart\Notifications\Domain\Layout\Destination;
use OrillaCart\Notifications\Domain\Layout\EmailColor;
use OrillaCart\Notifications\Domain\Layout\EmailPiece;
use OrillaCart\Notifications\Domain\Layout\EmailText;
use OrillaCart\Notifications\Domain\Layout\HeadingPiece;
use OrillaCart\Notifications\Domain\Layout\LinePiece;
use OrillaCart\Notifications\Domain\Layout\ListPiece;
use OrillaCart\Notifications\Domain\Layout\PartPiece;
use OrillaCart\Notifications\Domain\Layout\PicturePiece;
use OrillaCart\Notifications\Domain\Layout\SpacePiece;
use OrillaCart\Notifications\Domain\Layout\TextPiece;
use OrillaCart\Notifications\Domain\Layout\TextStyle;

/**
 * An email's pieces as the HTML mail programs show (design 90): tables where columns and buttons are, every style in its
 * element, and Outlook, which knows neither inline blocks nor padding on a link, told in its own comments. Every text is
 * an EmailText and every value is written for HTML before it comes here.
 */
final readonly class EmailHtml
{
    private const int INSIDE = 536;

    /**
     * @param array<string, string>  $values   by name, as HTML; "to_order" is the place "order"
     * @param array<string, string>  $parts    the shop's drawings, by name
     * @param \Closure(int): ?string $pictures a picture's address, by its id in the media library
     * @param (\Closure(string): void)|null $linked told of each place a visible link leads to
     */
    public function __construct(
        private EmailLook $look,
        private array $values,
        private array $parts,
        private \Closure $pictures,
        private ?\Closure $linked = null,
    ) {}

    /** @param list<EmailPiece> $pieces */
    public function of(array $pieces, int $width = self::INSIDE): string
    {
        return implode("\n", array_filter(array_map(fn(EmailPiece $piece): string => $this->piece($piece, $width), $pieces), static fn(string $html): bool => $html !== ''));
    }

    /** A text with its values, its links in the shop's colour; null when it has nothing to say. */
    public function text(string $text): ?string
    {
        $filled = EmailText::filled($text, fn(string $name): ?string => $this->values[$name] ?? null);
        if ($filled === null || trim(strip_tags($filled)) === '') {
            return null;
        }

        return str_replace('<a href=', "<a style=\"color:{$this->look->accent};\" href=", $filled);
    }

    private function piece(EmailPiece $piece, int $width): string
    {
        return match (true) {
            $piece instanceof HeadingPiece => $this->heading($piece),
            $piece instanceof TextPiece => $this->paragraph($piece),
            $piece instanceof ListPiece => $this->list($piece),
            $piece instanceof ButtonPiece => $this->button($piece),
            $piece instanceof PicturePiece => $this->picture($piece, $width),
            $piece instanceof LinePiece => '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td style="padding:12px 0;"><div style="border-top:1px solid #e4e4e7;font-size:1px;line-height:1px;">&nbsp;</div></td></tr></table>',
            $piece instanceof SpacePiece => "<div style=\"height:{$piece->height}px;font-size:1px;line-height:{$piece->height}px;mso-line-height-rule:exactly;\">&nbsp;</div>",
            $piece instanceof ColumnsPiece => $this->columns($piece, $width),
            $piece instanceof PartPiece => trim($this->parts[$piece->part] ?? ''),
            default => '',
        };
    }

    private function heading(HeadingPiece $piece): string
    {
        $text = $this->text($piece->text);
        if ($text === null) {
            return '';
        }

        return $piece->level === 1
            ? '<h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;' . self::styled($piece->style) . "\">{$text}</h1>"
            : '<h2 style="margin:24px 0 8px;font-size:17px;line-height:1.3;' . self::styled($piece->style) . "\">{$text}</h2>";
    }

    private function paragraph(TextPiece $piece): string
    {
        $text = $this->text($piece->text);

        return $text === null ? '' : "<p style=\"margin:0 0 16px;font-size:{$piece->size->pixels()}px;line-height:1.5;" . self::styled($piece->style) . "\">{$text}</p>";
    }

    private function list(ListPiece $piece): string
    {
        $items = array_filter(array_map($this->text(...), $piece->items), \is_string(...));
        $tag = $piece->numbered ? 'ol' : 'ul';

        return $items === [] ? '' : "<{$tag} style=\"margin:0 0 16px;padding-left:24px;\">" . implode('', array_map(static fn(string $item): string => "<li style=\"margin:0 0 4px;\">{$item}</li>", $items)) . "</{$tag}>";
    }

    /** One that leads nowhere, as to the tracking of a courier without any, is left out. */
    private function button(ButtonPiece $piece): string
    {
        $text = EmailText::filled(EmailText::plain($piece->text), fn(string $name): ?string => $this->values[$name] ?? null);
        if ($text === null || trim($text) === '') {
            return '';
        }
        $address = $this->address($piece->leads);
        if ($address === null) {
            return '';
        }
        if ($piece->link) {
            return '<p style="margin:0 0 16px;' . self::across($piece->align) . "\"><a href=\"{$address}\" style=\"color:{$this->look->accent};\">{$text}</a></p>";
        }
        $corners = min($this->look->corners, 20);
        $ink = EmailColor::on($this->look->accent);

        return '<table role="presentation" cellpadding="0" cellspacing="0"' . ($piece->align === null ? '' : " align=\"{$piece->align->value}\"") . ' style="margin:0 ' . match ($piece->align) {
            Align::Center => 'auto 16px',
            Align::Right => '0 16px auto',
            Align::Left, null => '0 16px',
        } . ";border-collapse:separate;\"><tr><td bgcolor=\"{$this->look->accent}\" style=\"background:{$this->look->accent};border-radius:{$corners}px;mso-padding-alt:10px 18px;\"><a href=\"{$address}\" style=\"display:inline-block;padding:10px 18px;color:{$ink};font-weight:600;text-decoration:none;border-radius:{$corners}px;mso-padding-alt:0;\">{$text}</a></td></tr></table>"
            // An aligned table floats: what follows starts under it.
            . ($piece->align === null ? '' : '<div style="clear:both;font-size:1px;line-height:1px;">&nbsp;</div>');
    }

    private function picture(PicturePiece $piece, int $width): string
    {
        $source = $piece->source ?? ($this->pictures)($piece->image);
        if ($source === null) {
            return '';
        }
        $wide = min($piece->width, $width);
        $alt = EmailText::filled($piece->alt, fn(string $name): ?string => isset($this->values[$name]) ? EmailText::words($this->values[$name]) : null) ?? '';
        $image = '<img src="' . self::attribute($source) . "\" width=\"{$wide}\" alt=\"" . self::attribute($alt) . "\" style=\"display:inline-block;border:0;width:{$wide}px;max-width:100%;height:auto;\">";
        $address = $piece->leads === null ? null : $this->address($piece->leads);

        return '<p style="margin:0 0 16px;' . self::across($piece->align) . '">' . ($address === null ? $image : "<a href=\"{$address}\">{$image}</a>") . '</p>';
    }

    /** Beside each other where there is room: Outlook by its own table, a phone one under the other. */
    private function columns(ColumnsPiece $piece, int $width): string
    {
        $shares = $piece->widths->of(\count($piece->columns));
        $html = '<!--[if mso]><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><![endif]--><div style="font-size:0;margin:0 -8px;">';
        foreach ($piece->columns as $at => $pieces) {
            $wide = intdiv(($width + 16) * $shares[$at], 100);
            $html .= "<!--[if mso]><td width=\"{$shares[$at]}%\" valign=\"top\" style=\"padding:0 8px;\"><![endif]-->"
                . "<div class=\"oc-column\" style=\"display:inline-block;width:100%;max-width:{$wide}px;vertical-align:top;font-size:15px;line-height:1.5;\"><div style=\"padding:0 8px;\">"
                . $this->of($pieces, max(16, $wide - 16))
                . '</div></div><!--[if mso]></td><![endif]-->';
        }

        return $html . '</div><!--[if mso]></tr></table><![endif]-->';
    }

    /** Where it leads, written for an attribute; null for nowhere. */
    private function address(Destination $leads): ?string
    {
        if ($leads->place === '') {
            return self::attribute($leads->url);
        }
        $address = trim($this->values['to_' . $leads->place] ?? '');

        if ($address === '') {
            return null;
        }
        if ($this->linked !== null) {
            ($this->linked)($leads->place);
        }

        return $address;
    }

    private static function styled(TextStyle $style): string
    {
        return self::across($style->align)
            . ($style->color === null ? '' : "color:{$style->color};")
            . ($style->background === null ? '' : "background:{$style->background};padding:12px 16px;border-radius:4px;");
    }

    private static function across(?Align $align): string
    {
        return $align === null ? '' : "text-align:{$align->value};";
    }

    private static function attribute(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
    }
}
