<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Platform\WordPress\Extensions\AddOnSettingRules;

/** The shop's rules for settings, with their messages in English. */
final class PlainSettingRules
{
    public static function make(): AddOnSettingRules
    {
        return new AddOnSettingRules(PlainTranslations::make());
    }
}
