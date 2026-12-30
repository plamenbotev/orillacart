<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Tests\Unit\Packages;

use OrillaCart\Extension\Data\ShopRecord;
use OrillaCartExtensions\Packages\Application\DeclaredField;
use OrillaCartExtensions\Packages\Application\DeclaredOptions;
use OrillaCartExtensions\Packages\Application\Dto\PackageManifest;
use OrillaCartExtensions\Scripting\Application\ScriptReference;
use PHPUnit\Framework\TestCase;

/** What the editors offer in a setting's or a field's braces is what the shop takes there, and what its reference says. */
final class DeclaredOptionsTest extends TestCase
{
    public function testEveryTypeAndOptionIsInTheReference(): void
    {
        $offered = DeclaredOptions::all();
        $said = ScriptReference::KINDS;
        self::assertSame(['product', 'order', 'customer'], array_keys($offered['fields']));
        self::assertWordsIn($said['settings'] . ' goes_with', $offered['settings']);
        self::assertWordsIn($said['object fields'], $offered['object']);
        foreach ($offered['fields'] as $types) {
            self::assertWordsIn($said['object fields'] . $said['fields on product|order|customer'], $types);
        }
        self::assertArrayNotHasKey('secret', $offered['block']);
    }

    public function testEverySettingTypeOfferedIsRead(): void
    {
        $offered = DeclaredOptions::all();
        foreach ($offered['settings'] + $offered['block'] as $type => $options) {
            $settings = PackageManifest::settingsOf(['one' => ['$spec' => $type, 'of' => ['a' => 'A'], 'fields' => ['title' => ['$spec' => 'text']], 'goes_with' => ['two']]]);

            self::assertSame([$type], array_map(static fn($setting): string => $setting->type, $settings));
            self::assertSame(\in_array('fields', $options, true), ($settings[0]->fields ?? []) !== [], $type);
            self::assertSame(\in_array('goes_with', $options, true), ($settings[0]->goesWith ?? null) !== null, $type);
        }
    }

    public function testAFilterIsOfferedWhereTheShopMakesOne(): void
    {
        foreach (DeclaredOptions::all()['fields'] as $owner => $types) {
            foreach ($types as $type => $options) {
                $field = DeclaredField::all(['one' => [$type, ['filter' => true, 'of' => ['a']]]])['one']->on(ShopRecord::from($owner));

                self::assertSame(\in_array('filter', $options, true), $field->filter !== null, $owner . ' ' . $type);
            }
        }
    }

    public function testSharingIsOfferedWhereTheShopTakesIt(): void
    {
        foreach (DeclaredOptions::all()['fields'] as $owner => $types) {
            foreach ($types as $type => $options) {
                $field = DeclaredField::all(['one' => [$type, ['shared' => true, 'of' => ['a']]]])['one']->on(ShopRecord::from($owner));

                self::assertSame(\in_array('shared', $options, true), $field->shared, $owner . ' ' . $type);
            }
        }
    }

    /** @param array<string, list<string>> $types */
    private static function assertWordsIn(string $said, array $types): void
    {
        foreach ($types as $type => $options) {
            foreach ([$type, ...$options] as $word) {
                self::assertMatchesRegularExpression('/\b' . $word . '\b/', $said);
            }
        }
    }
}
