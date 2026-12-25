<?php

declare(strict_types=1);

defined('WP_UNINSTALL_PLUGIN') || exit;

// The plugin is deleted: what it can make again goes. Its files went when it was switched off, and the extensions and
// what they keep stay in the shop's tables, so installed again it goes on where it was.
(static function (): void {
    $forget = static function (): void {
        foreach (['orillacart_extensions_build', 'orillacart_extensions_running', 'orillacart_extensions_mark', 'orillacart_extension_captures', 'orillacart_extension_shopper_values', 'orillacart_extension_failure_mail'] as $option) {
            delete_option($option);
        }
        foreach (['orillacart_extensions_not_ready', 'orillacart_extension_files_check'] as $transient) {
            delete_transient($transient);
        }
    };
    if (!is_multisite()) {
        $forget();

        return;
    }
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site) {
        switch_to_blog((int) $site);
        $forget();
        restore_current_blog();
    }
})();
