<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Data\ShopRecord;
use OrillaCart\Extension\Data\StorePart;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use Psr\Clock\ClockInterface;

/**
 * The fields the enabled extensions declare on the shop's products, orders and customers (`fields on product {
 * lead_time: number { label: "Lead time" } }`), for the shop to show and save (ExtensionStore::parts()), each value
 * checked against the declaration as a script's `fields.set` is; and read from a cell of an imported file.
 */
final readonly class ExtensionFields
{
    /** @param ClockInterface $clock the shop's (ShopTimeClock): its zone is what a date without one is read in */
    public function __construct(private PackageService $packages, private ClockInterface $clock, private SiteWords $words) {}

    /** @return list<StorePart> each enabled extension that declares any, with them */
    public function parts(): array
    {
        $parts = [];
        foreach ($this->packages->loaded() as $loaded) {
            $fields = [];
            foreach (ShopRecord::cases() as $record) {
                foreach ($this->of($loaded, $record) as $field) {
                    $fields[] = $field->on($record, $loaded->word(...), fn(mixed $value): mixed => StoredValues::kept($field->kind, $this->checked($field, $value)), $this->words->text('Required.'));
                }
            }
            if ($fields !== []) {
                $parts[] = new StorePart($loaded->slug, trim($loaded->word($loaded->name)) === '' ? $loaded->slug : $loaded->word($loaded->name), $fields);
            }
        }

        return $parts;
    }

    /** @return array<string, DeclaredField> by name */
    public function of(LoadedPackage $extension, ShopRecord $record): array
    {
        $declared = [];
        foreach ($extension->manifest->ofKind('fields') as $declaration) {
            if (($declaration['words'][0] ?? '') === 'on' && ($declaration['words'][1] ?? '') === $record->value) {
                $declared += ObjectDefinitions::declaredFields($declaration['props']);
            }
        }

        return DeclaredField::all($declared);
    }

    /**
     * @return mixed as ObjectDefinitions::check() answers it
     *
     * @throws \InvalidArgumentException for a value the field does not take, with why
     */
    private function checked(DeclaredField $field, mixed $value): mixed
    {
        try {
            return ObjectDefinitions::check([$field->name => [$field->kind, $field->options]], [$field->name => $value], false, $this->clock->now())[$field->name];
        } catch (ScriptError $e) {
            throw new \InvalidArgumentException($e->getMessage(), 0, $e);
        }
    }

    /**
     * A cell of an imported file as the field's value: empty clears; yes, no, true, false, 1 and 0 for a boolean;
     * JSON for a list or a map.
     *
     * @throws \InvalidArgumentException for text the field does not take, with why
     */
    public function parse(DeclaredField $field, string $text): mixed
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }

        return $this->checked($field, match ($field->kind) {
            'boolean' => match (strtolower($text)) {
                'yes', 'true', '1', 'on' => true,
                'no', 'false', '0', 'off' => false,
                default => throw new \InvalidArgumentException(\sprintf('"%s" is not yes or no.', $text)),
            },
            'number' => is_numeric($text) ? (float) $text : throw new \InvalidArgumentException(\sprintf('"%s" is not a number.', $text)),
            'list', 'map' => \is_array($decoded = json_decode($text, true)) ? $decoded : throw new \InvalidArgumentException(\sprintf('"%s" is not JSON of a %s.', $text, $field->kind)),
            default => $text,
        });
    }
}
