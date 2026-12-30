<?php

declare(strict_types=1);

namespace OrillaCart\Notifications\Application;

use OrillaCart\Notifications\Application\Dto\EmailPartView;
use OrillaCart\Notifications\Application\Messages\EmailMessage;
use OrillaCart\Notifications\Application\Messages\EmailParts;
use OrillaCart\Notifications\Domain\EmailLook;
use OrillaCart\Notifications\Domain\EmailLookRepository;
use OrillaCart\Notifications\Domain\EmailSettingsRepository;
use OrillaCart\Notifications\Domain\Layout\EmailText;
use OrillaCart\Ordering\Application\Dto\OrderView;
use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Translations\Application\ContentTranslations;

/**
 * Makes an email of its pieces (design 90): the values and parts they show are drawn by the templates in emails/, the
 * pieces written as EmailHtml, and the frame with the shop's look put around them.
 */
final readonly class EmailComposer
{
    /** In what an email is written with: what an add-on's says, as HTML, by name; no template draws those. */
    public const string GIVEN = 'given_values';
    private const string PIECES = 'emails/pieces.html.twig';
    private const string FRAME = 'emails/layout.html.twig';

    public function __construct(
        private TemplateRenderer $templates,
        private EmailWording $wording,
        private EmailLookRepository $looks,
        private EmailFields $fields,
        private AddOnEmailParts $addOns,
        private EmailSettingsRepository $settings,
        private Site $site,
        private ContentTranslations $translations,
        private EmailPreviews $previews,
    ) {}

    /**
     * @param array<string, mixed> $context what the email is about, with site_name and site_url
     *
     * @return array{string, string} its subject, plain, and its HTML; in the language of the moment
     */
    public function compose(EmailMessage $message, array $context): array
    {
        $layout = $this->wording->of($message);
        $look = $this->previews->trial()->look ?? $this->looks->load();
        $foot = $this->foot($look);
        $context['look'] = [
            'accent' => $look->accent,
            'background' => $look->background,
            'paper' => $look->paper,
            'ink' => $look->ink,
            'font' => $look->font->css(),
            'corners' => $look->corners,
            'logo' => $look->logo === null ? null : $this->site->imageUrl($look->logo),
            'logo_width' => $look->logoWidth,
        ];

        $previewing = $this->previews->trial() !== null;
        $named = array_values(array_unique([...$layout->values(), ...EmailText::values($foot ?? '')]));
        $places = array_unique([...$layout->places(), ...$message->needs->places]);
        $given = array_filter(\is_array($context[self::GIVEN] ?? null) ? $context[self::GIVEN] : [], \is_string(...));
        $shown = [...array_filter($named, static fn(string $name): bool => isset($message->values[$name])), ...array_map(static fn(string $place): string => "to_{$place}", $places)];
        [$values, $parts] = $this->drawn(
            array_values(array_filter($shown, static fn(string $name): bool => !isset($given[$name]))),
            array_values(array_filter($named, static fn(string $name): bool => str_contains($name, '.'))),
            $previewing ? $message->parts : array_values(array_intersect($layout->parts(), $message->parts)),
            $context,
        );
        $values += array_intersect_key($given, array_flip($shown));
        $brought = $previewing ? array_map(static fn(EmailPartView $part): string => $part->name, $this->addOns->offered($message)) : array_values(array_diff($layout->parts(), $message->parts));
        $parts += $this->addOns->drawn($brought, $message, $look, $context, $previewing);
        if ($previewing) {
            $this->previews->drew($parts);
        }

        $linked = [];
        $html = new EmailHtml($look, $values, $parts, $this->site->imageUrl(...), static function (string $place) use (&$linked): void {
            $linked[] = $place;
        });
        $subject = EmailText::filled($layout->subject, static fn(string $name): ?string => isset($values[$name]) ? EmailText::words($values[$name]) : null) ?? '';
        $context['subject'] = trim((string) preg_replace('/\s+/u', ' ', $subject));
        $context['body'] = $html->of($layout->pieces);
        $context['body'] .= $html->of($this->wording->missingButtons($message, $linked));
        $context['look']['foot'] = $foot === null ? null : $html->text($foot);

        return [$context['subject'], $this->templates->render(self::FRAME, $context)];
    }

    /**
     * @param list<string>         $values  blocks of emails/values.html.twig
     * @param list<string>         $fields  the extensions' fields
     * @param list<string>         $parts
     * @param array<string, mixed> $context
     *
     * @return array{array<string, string>, array<string, string>} the values and the parts, as HTML, by name
     */
    private function drawn(array $values, array $fields, array $parts, array $context): array
    {
        $order = $context['order'] ?? null;
        // No text the shop shows has it: it is new for every email.
        $mark = '<!--' . bin2hex(random_bytes(16)) . '-->';
        $drawn = array_map(trim(...), explode($mark, $this->templates->render(self::PIECES, [
            'email_values' => $values,
            'email_fields' => $fields === [] ? [] : $this->fields->of($fields, $context),
            'email_parts' => $parts,
            'item_fields' => $order instanceof OrderView && \in_array(EmailParts::ORDER_ITEMS, $parts, true) ? $this->fields->ofItems($this->settings->load()->itemFields, $order) : [],
            'email_mark' => $mark,
        ] + $context)));
        $names = [...$values, ...$fields];
        $count = \count($names);

        return [array_combine($names, \array_slice($drawn, 0, $count)), array_combine($parts, \array_slice($drawn, $count, \count($parts)))];
    }

    /** The words at the foot, in the reader's language. A look being tried shows its own. */
    private function foot(EmailLook $look): ?string
    {
        if ($look->foot === null || $this->previews->trial()?->look !== null) {
            return $look->foot;
        }
        $translated = $this->translations->translated(EmailLookTranslations::TYPE, [EmailLookTranslations::ID], EmailLookTranslations::FOOT)[EmailLookTranslations::ID] ?? null;

        return $translated === null ? $look->foot : EmailText::clean($translated);
    }
}
