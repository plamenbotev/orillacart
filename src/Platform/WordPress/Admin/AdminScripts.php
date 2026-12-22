<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Admin;

use OrillaCart\Platform\Companion\Companion;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\Translations;
use OrillaCart\Settings\Application\SettingsService;

/**
 * Loads an admin script built by @wordpress/scripts, with the dependencies and version its .asset.php lists,
 * and the stylesheet built from the styles it imports.
 */
final readonly class AdminScripts
{
    /** Where @wordpress/scripts builds the admin screens, in the core and in each companion. */
    public const string FOLDER = Companion::ADMIN_SCRIPTS_FOLDER;

    public function __construct(
        private PluginContext $context,
        private SettingsService $settings,
    ) {}

    public function enqueue(string $script): void
    {
        $handle = $this->load($script);
        $settings = $this->settings->current();
        // How the shop shows amounts, for the screens' own formatting (orders/labels.ts): as the storefront does,
        // with the separators of the site's language.
        $locale = $GLOBALS['wp_locale'] ?? null;
        $format = $locale instanceof \WP_Locale ? $locale->number_format : [];
        wp_add_inline_script($handle, 'window.orillacartMoney = ' . wp_json_encode([
            'currency' => $settings->currency,
            'sign' => $settings->currencySign,
            'position' => $settings->currencyPosition,
            'decimals' => $settings->priceDecimals,
            'thousands' => \is_string($format['thousands_sep'] ?? null) ? $format['thousands_sep'] : ',',
            'point' => \is_string($format['decimal_point'] ?? null) ? $format['decimal_point'] : '.',
        ]) . ';', 'before');
        // The shop's time zone, in which dates are entered and shown (shared/dates.ts): a name or an offset.
        wp_add_inline_script($handle, 'window.orillacartTimeZone = ' . wp_json_encode(wp_timezone_string()) . ';', 'before');
        // Where exports and files download from (shared/exports.ts), with a nonce for each kind of download: the
        // address keeps it (history, server logs), so it lets no more than that download.
        $downloads = ['orillacart_export_orders', 'orillacart_export_products', 'orillacart_export_subscribers', 'orillacart_exemption_file', 'orillacart_order_upload'];
        wp_add_inline_script($handle, 'window.orillacartExport = ' . wp_json_encode(['url' => admin_url('admin-post.php'), 'nonces' => array_combine($downloads, array_map(wp_create_nonce(...), $downloads))]) . ';', 'before');
        wp_enqueue_script($handle);
        wp_enqueue_style('wp-components');
        if (wp_style_is($handle, 'registered')) {
            wp_enqueue_style($handle);
        }
    }

    /**
     * Registers the script and the styles it imports, and first the plugin's own scripts it needs, such as
     * the shared DataViews (handle orillacart-dataviews, built as build/admin/dataviews.js).
     *
     * @return non-empty-string the script's handle
     */
    private function load(string $script): string
    {
        $handle = 'orillacart-' . $script;
        if (wp_script_is($handle, 'registered')) {
            return $handle;
        }
        [$file, $folder, $domain, $languages] = $this->locate($script);
        $asset = $folder . '/' . $script . '.asset.php';
        $meta = is_file($asset) ? require $asset : [];
        $dependencies = \is_array($meta) && \is_array($meta['dependencies'] ?? null) ? array_values(array_filter($meta['dependencies'], static fn(mixed $handle): bool => \is_string($handle) && $handle !== '')) : [];
        $version = \is_array($meta) && \is_string($meta['version'] ?? null) ? $meta['version'] : $this->context->version;

        $styles = ['wp-components'];
        foreach ($dependencies as $dependency) {
            if (str_starts_with($dependency, 'orillacart-')) {
                $this->load(substr($dependency, \strlen('orillacart-')));
                if (wp_style_is($dependency, 'registered')) {
                    $styles[] = $dependency;
                }
            }
        }

        $url = plugins_url(self::FOLDER . '/' . $script . '.js', $file);
        wp_register_script($handle, $url === '' ? false : $url, $dependencies, $version, ['in_footer' => true]);
        wp_set_script_translations($handle, $domain, $languages);
        // Styles the script imports are built next to it.
        if (is_file($folder . '/' . $script . '.css')) {
            wp_register_style($handle, plugins_url(self::FOLDER . '/' . $script . '.css', $file), $styles, $version);
            wp_style_add_data($handle, 'rtl', 'replace');
        } elseif (\count($styles) > 1) {
            // No styles of its own, but those of the scripts it needs.
            wp_register_style($handle, false, $styles, $version);
        }

        return $handle;
    }

    /**
     * Whose build holds the script: the core's, else the companion's that built it (design 81), with the plugin
     * file its address is made from and the words it is translated with.
     *
     * @return array{string, string, string, string} plugin file, build folder, text domain, languages folder
     */
    private function locate(string $script): array
    {
        foreach ($this->context->companions->loaded as $companion) {
            if (!is_file($this->context->path(self::FOLDER . '/' . $script . '.js')) && is_file($companion->path(self::FOLDER . '/' . $script . '.js'))) {
                // A companion with no text domain of its own speaks the core's words, from the core's translations.
                return $companion->textDomain === null
                    ? [$companion->pluginFile, $companion->path(self::FOLDER), Translations::DOMAIN, $this->context->path(Translations::FOLDER)]
                    : [$companion->pluginFile, $companion->path(self::FOLDER), $companion->textDomain, $companion->path(Companion::LANGUAGES_FOLDER)];
            }
        }

        return [$this->context->pluginFile, $this->context->path(self::FOLDER), Translations::DOMAIN, $this->context->path(Translations::FOLDER)];
    }
}
