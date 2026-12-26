<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\PHPStan\Shop\Application;

use OrillaCart\Extension\Markup\PageText;

/** What ScriptDataRuleTest reads: not loaded, only analysed. */
final class PageScripts
{
    /** @param array<string, string> $data */
    public static function open(array $data, string $text): void
    {
        $json = (string) wp_json_encode($data);
        wp_add_inline_script('shop', 'window.told = ' . wp_json_encode($data) . ';', 'before');
        wp_add_inline_script('shop', 'window.told = ' . $json);
        wp_add_inline_script('shop', $text);
        wp_add_inline_script('shop', \sprintf('go( %s );', $text));
        wp_print_inline_script_tag('go( "' . esc_js($text) . '" );');
    }

    /** @param array<string, string> $data */
    public static function written(array $data): void
    {
        $name = 'window.told = ';
        wp_add_inline_script('shop', $name . PageText::json($data) . ';', 'before');
        wp_add_inline_script('shop', \sprintf('go( %s );', PageText::json($data)));
        wp_add_inline_script('shop', <<<'JS'
            go();
            JS);
        wp_print_inline_script_tag('go();');
    }
}
