<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Unit\Platform;

use OrillaCart\Extension\Setting;
use OrillaCart\Extension\Settings;
use OrillaCart\Tests\Fixtures\Extension\PlainSettingRules;
use PHPUnit\Framework\TestCase;

/** The shop's rules for settings, as an add-on with a screen of its own has them (design 84, PLAN 1310). */
final class AddOnSettingRulesTest extends TestCase
{
    public function testASecretStaysUntilWhereItGoesChangesAndIsNeverShown(): void
    {
        $fields = [new Setting('url', 'Address'), new Setting('key', 'Key', Setting::SECRET, required: true, goesWith: ['url'])];
        $saved = new Settings(['url' => 'https://crm.example.com', 'key' => 'k3y']);
        $rules = PlainSettingRules::make();

        self::assertSame('k3y', $rules->accept($fields, $saved, ['url' => 'https://crm.example.com', 'key' => ''], 'Acme')->text('key'));
        $moved = $rules->accept($fields, $saved, ['url' => 'https://elsewhere.example.com', 'key' => ''], 'Acme');
        self::assertSame('', $moved->text('key'));
        self::assertSame('Key', $moved->missing($fields)?->label);
        self::assertNull($saved->missing($fields));
        $shown = $rules->shown($fields, $saved);
        self::assertSame(['', ['key']], [$shown->values['key'], $shown->secrets]);
    }

    public function testASettingThatIsNotOneIsRefusedInWordsForAPerson(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"colour" is not a setting of Acme.');
        PlainSettingRules::make()->accept([], new Settings([]), ['colour' => 'red'], 'Acme');
    }
}
