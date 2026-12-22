<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\SettingRules;
use OrillaCart\Extension\Settings;
use OrillaCart\Extension\ShownSettings;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Extension\SettingValues;
use OrillaCart\Shared\I18n\Translations;

/** SettingValues, for settings add-ons keep themselves (design 84, PLAN 1310). */
final readonly class AddOnSettingRules implements SettingRules
{
    public function __construct(private Translations $translations) {}

    public function accept(array $fields, Settings $saved, array $sent, string $of, bool $keepSecrets = false): Settings
    {
        try {
            return new Settings(SettingValues::accept($fields, $saved->all(), $sent, $of, $keepSecrets));
        } catch (RuleViolation $e) {
            throw new \InvalidArgumentException($this->translations->text($e->text), 0, $e);
        }
    }

    public function shown(array $fields, Settings $saved): ShownSettings
    {
        return new ShownSettings(...SettingValues::shown($fields, $saved->all()));
    }
}
