<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Records\Application\DeclaresFields;
use OrillaCart\Records\Application\Dto\FieldSection;
use OrillaCart\Records\Application\Dto\FieldSpec;
use OrillaCart\Records\Domain\RecordOwner;
use OrillaCart\Records\Domain\RecordRefused;
use OrillaCart\Scripting\Domain\ScriptError;
use Psr\Clock\ClockInterface;

/**
 * The fields the enabled extensions declare on the shop's products, orders and customers (`fields on product {
 * lead_time: number { label: "Lead time" } }`), for the shop to show and save (RecordFields), each value checked against
 * the declaration as a script's `fields.set` is; and read from a cell of an imported file.
 */
final readonly class ExtensionFields implements DeclaresFields
{
    /** @param ClockInterface $clock the shop's (ShopTimeClock): its zone is what a date without one is read in */
    public function __construct(private PackageService $packages, private ClockInterface $clock) {}

    /**
     * What the enabled extensions declare on one of the shop's kinds, one section per extension that declares
     * anything.
     *
     * @return list<FieldSection>
     */
    public function sections(string $kind): array
    {
        $sections = [];
        foreach ($this->packages->loaded() as $loaded) {
            $fields = [];
            foreach ($loaded->manifest->ofKind('fields') as $declaration) {
                if (($declaration['words'][0] ?? '') !== 'on' || ($declaration['words'][1] ?? '') !== $kind) {
                    continue;
                }
                foreach (ObjectDefinitions::declaredFields($declaration['props']) as $name => [$type, $options]) {
                    $fields[] = self::spec($name, $type, $options, $loaded->word(...));
                }
            }
            if ($fields !== []) {
                $sections[] = new FieldSection(RecordOwner::script($loaded->slug), $loaded->word($loaded->name), $fields);
            }
        }

        return $sections;
    }

    public function section(string $kind, string $extension): ?FieldSection
    {
        foreach ($this->sections($kind) as $section) {
            if ($section->extension === $extension) {
                return $section;
            }
        }

        return null;
    }

    public function checked(FieldSection $section, FieldSpec $field, mixed $value): mixed
    {
        try {
            return ObjectDefinitions::check($section->declared(), [$field->name => $value], false, $this->clock->now())[$field->name];
        } catch (ScriptError $e) {
            throw new RecordRefused($e->getMessage(), 'orillacart_invalid_extension_field', $e);
        }
    }

    /**
     * A cell of an imported file as the field's value: empty clears; yes, no, true, false, 1 and 0 for a boolean;
     * JSON for a list or a map.
     *
     * @throws \InvalidArgumentException for text the field does not take, with why
     */
    public function parse(FieldSection $section, FieldSpec $field, string $text): mixed
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }
        $value = match ($field->kind) {
            'boolean' => match (strtolower($text)) {
                'yes', 'true', '1', 'on' => true,
                'no', 'false', '0', 'off' => false,
                default => throw new \InvalidArgumentException(\sprintf('"%s" is not yes or no.', $text)),
            },
            'number' => is_numeric($text) ? (float) $text : throw new \InvalidArgumentException(\sprintf('"%s" is not a number.', $text)),
            'list', 'map' => \is_array($decoded = json_decode($text, true)) ? $decoded : throw new \InvalidArgumentException(\sprintf('"%s" is not JSON of a %s.', $text, $field->kind)),
            default => $text,
        };
        try {
            return $this->checked($section, $field, $value);
        } catch (RecordRefused $e) {
            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }

    /**
     * @param array<string, mixed>    $options
     * @param \Closure(string): string $word    the declared words in the language shown
     */
    private static function spec(string $name, string $kind, array $options, \Closure $word): FieldSpec
    {
        $label = $options['label'] ?? null;
        $help = $options['help'] ?? null;
        $of = [];
        foreach (\is_array($options['of'] ?? null) ? $options['of'] : [] as $choice) {
            $of[] = ObjectDefinitions::word($choice);
        }

        return new FieldSpec(
            $name,
            $kind,
            \is_string($label) && $label !== '' ? $word($label) : ucfirst(str_replace('_', ' ', $name)),
            \is_string($help) && $help !== '' ? $word($help) : null,
            ($options['required'] ?? false) === true,
            $options['default'] ?? null,
            $of,
            ($options['readonly'] ?? false) === true,
            ($options['filter'] ?? false) === true,
            ($options['column'] ?? true) !== false,
            \is_string($label) && $label !== '' ? $label : ucfirst(str_replace('_', ' ', $name)),
        );
    }
}
