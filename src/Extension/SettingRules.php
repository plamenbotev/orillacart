<?php

declare(strict_types=1);

namespace OrillaCart\Extension;

/**
 * The shop's rules for the settings of a gateway or courier, for settings an add-on keeps itself and shows on a screen
 * of its own (Registry::settingRules()). A saved secret never goes to the browser, and is forgotten when where it goes
 * changes (Setting::$goesWith). Seal the secrets where you keep them (Security\Secrets). Since version 42.
 */
interface SettingRules
{
    /**
     * The settings to keep after a form was sent. A setting left out stays as saved, and so does a secret sent empty,
     * unless one it goes with changed; a secret sent as false is cleared.
     *
     * @param list<Setting>              $fields      what there is to set
     * @param array<string, string|bool> $sent
     * @param string                     $of          whose settings they are, for the message: "Acme Bookings"
     * @param bool                       $keepSecrets your own code changes a setting, not a person: the secrets stay
     *
     * @throws \InvalidArgumentException with words for whoever sent it, for a setting not in $fields or a value of the wrong kind
     */
    public function accept(array $fields, Settings $saved, array $sent, string $of, bool $keepSecrets = false): Settings;

    /**
     * What a screen may show of them.
     *
     * @param list<Setting> $fields
     */
    public function shown(array $fields, Settings $saved): ShownSettings;
}
