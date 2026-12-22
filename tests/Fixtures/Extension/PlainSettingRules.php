<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Extension;

use OrillaCart\Platform\WordPress\Extensions\AddOnSettingRules;
use OrillaCart\Shared\Domain\Text;
use OrillaCart\Shared\I18n\Translations;

/** The shop's rules for settings, with their messages in English. */
final class PlainSettingRules
{
    public static function make(): AddOnSettingRules
    {
        return new AddOnSettingRules(new class implements Translations {
            public function text(Text|string $text): string
            {
                return (string) $text;
            }

            public function message(string $template, array $parameters = [], ?int $count = null): string
            {
                return $template;
            }

            public function word(string $text, string $context = ''): string
            {
                return $text;
            }

            public function plural(string $single, string $plural, int $count, string $context = ''): string
            {
                return $count === 1 ? $single : $plural;
            }
        });
    }
}
