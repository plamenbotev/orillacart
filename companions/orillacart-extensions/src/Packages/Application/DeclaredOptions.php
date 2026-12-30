<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Setting;
use OrillaCartExtensions\Scripting\Application\ExtensionDeclarations;

/**
 * The types a setting or a field may be declared as and what each may say of itself: `gift: text { label: "Gift" }`.
 * What the editors offer (bin/script-docs writes it for them); what reads an option is PackageManifest for settings,
 * and ObjectDefinitions and DeclaredField for fields.
 */
final readonly class DeclaredOptions
{
    /** The types of setting an extension, a payment method and a shipping method have. */
    public const array SETTINGS = [Setting::TEXT, Setting::SECRET, Setting::BOOLEAN, Setting::NUMBER, Setting::CHOICE];

    /**
     * By where they are declared: `settings`, a site_block's settings (`block`), an object's fields (`object`), and the
     * fields on each of the shop's records.
     *
     * @return array{settings: array<string, list<string>>, block: array<string, list<string>>, object: array<string, list<string>>, fields: array<string, array<string, list<string>>>}
     */
    public static function all(): array
    {
        $fields = [];
        foreach (ExtensionDeclarations::OWNERS as $owner) {
            $fields[$owner] = self::each(ObjectDefinitions::FIELD_KINDS, static fn(string $type): array => ['label', 'help', 'required', 'default', ...self::ofField($type), 'readonly', 'column', ...(\in_array($type, ['list', 'map', ...ObjectDefinitions::REFERENCES], true) ? [] : ['shared']), ...($owner === 'product' && !\in_array($type, ['map', 'datetime'], true) ? ['filter'] : [])]);
        }

        return [
            'settings' => self::each(self::SETTINGS, self::ofSetting(...)),
            // What a block is set to stands in the page it is on: no place for a secret.
            'block' => self::each([...array_values(array_diff(self::SETTINGS, [Setting::SECRET])), ...Setting::BLOCK_TYPES], self::ofSetting(...)),
            'object' => self::each(ObjectDefinitions::FIELD_KINDS, static fn(string $type): array => ['required', 'default', ...self::ofField($type)]),
            'fields' => $fields,
        ];
    }

    /** @return list<string> */
    private static function ofSetting(string $type): array
    {
        return ['label', 'required', 'help', ...match ($type) {
            Setting::CHOICE => ['of'],
            Setting::SECRET => ['goes_with'],
            Setting::LIST => ['fields'],
            default => [],
        }];
    }

    /** @return list<string> */
    private static function ofField(string $type): array
    {
        return match ($type) {
            'text' => ['longest'],
            'choice' => ['of'],
            default => [],
        };
    }

    /**
     * @param list<string>                   $types
     * @param \Closure(string): list<string> $options
     *
     * @return array<string, list<string>>
     */
    private static function each(array $types, \Closure $options): array
    {
        return array_combine($types, array_map($options, $types));
    }
}
