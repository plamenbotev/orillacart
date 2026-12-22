<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Packages\Application\ExtensionAssets;
use OrillaCart\Packages\Application\ExtensionFrames;
use OrillaCart\Platform\Companion\Companion;
use OrillaCart\Platform\Companion\ExtensionsModule;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\Translations;

/**
 * An extension's screen in the admin, in a frame of its own (design 83): a sandboxed iframe with no
 * `allow-same-origin`, so it has an origin of its own (no cookies, no nonce, nothing of the admin's page in reach). Its
 * document is the shop's: one script (assets/admin/extension-frame/runtime.ts), which starts the extension's in a
 * worker and draws what the worker asks and an allow-list names. The Content-Security-Policy runs only the shop's two
 * files in the window, whatever is drawn there, and connects nowhere. `orillacart`, in the worker, is the way out, by
 * messages the admin's side (extension-frame/index.ts) checks one by one.
 */
final readonly class WordPressExtensionFrames implements ExtensionFrames
{
    /** The admin's side of the frames, which answers their messages. */
    public const string HOST = 'orillacart-extension-frame';
    /** WordPress's admin styles the screen wears, by handle. */
    private const array STYLES = ['dashicons', 'buttons', 'forms', 'common', 'list-tables', 'edit'];

    /** The plugin the frames' scripts are built into: this companion's, by the name its manifest gives. */
    private Companion $plugin;

    public function __construct(private PluginContext $context, private ExtensionAssets $assets)
    {
        $this->plugin = $context->companions->named(ExtensionsModule::NAME) ?? throw new \LogicException('The extensions companion is not loaded.');
    }

    public function enqueue(): void
    {
        $meta = $this->meta('build/admin/extension-frame');
        wp_enqueue_script(self::HOST, plugins_url('build/admin/extension-frame.js', $this->plugin->pluginFile), $meta['dependencies'], $meta['version'], ['in_footer' => true]);
        // Its words are still the core's, in the core's translations.
        wp_set_script_translations(self::HOST, Translations::DOMAIN, $this->context->path(Translations::FOLDER));
        wp_add_inline_script(self::HOST, 'window.orillacartFrames = ' . wp_json_encode(['admin' => admin_url()]) . ';', 'before');
        wp_enqueue_media();
    }

    public function render(string $extension, string $html, string $title, string $name, array $files = []): string
    {
        $document = $this->document($extension, $html, $files);

        // Printed empty, its document beside it: the admin's side gives the frame its document with the key its
        // messages must carry (PLAN 968), so the screen's code runs once, never before that (PLAN 972).
        return \sprintf(
            '<iframe class="orillacart-extension-frame" data-orillacart-frame data-extension="%s" data-extension-name="%s" sandbox="allow-scripts" referrerpolicy="no-referrer" title="%s" style="display:block;width:100%%;border:0;min-height:120px" data-document="%s"></iframe>',
            esc_attr($extension),
            esc_attr($name),
            esc_attr($title),
            htmlspecialchars($document, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8'),
        );
    }

    public function document(string $extension, string $html, array $files = []): string
    {
        // A stylesheet is loaded from the address it is served at; a script's text goes to the worker, and to no
        // address the window could load it from.
        $sheets = '';
        $scripts = [];
        foreach ($files as $file) {
            if (str_ends_with($file, '.css')) {
                $url = $this->assets->url($extension, $file);
                $sheets .= $url === null ? '' : \sprintf('<link rel="stylesheet" href="%s">', esc_url($url));
            } elseif (str_ends_with($file, '.js')) {
                $code = $this->assets->content($extension, $file);
                if ($code !== null) {
                    $scripts[] = ['name' => $extension . '/' . ltrim($file, '/'), 'code' => $code];
                }
            }
        }
        $folder = $this->assets->folderUrl($extension);
        $runtime = $this->script('build/admin/extension-runtime');
        $worker = $this->script('build/admin/extension-worker');
        $site = self::origin(home_url('/'));
        // The uploads may be another host's (a CDN); named once when they are the site's.
        $uploads = self::origin($folder) === $site ? '' : ' ' . self::origin($folder);
        $policy = implode('; ', [
            "default-src 'none'",
            'script-src ' . self::source($runtime) . ' ' . self::source($worker),
            'worker-src blob:',
            "style-src {$site}{$uploads} 'unsafe-inline'",
            "img-src {$site}{$uploads} data: blob:",
            "font-src {$site}{$uploads} data:",
            "media-src {$site}{$uploads} data: blob:",
            "connect-src 'none'",
            "form-action 'none'",
            "frame-src 'none'",
            "object-src 'none'",
            "base-uri 'none'",
        ]);
        $styles = '';
        foreach (self::STYLES as $handle) {
            $url = self::styleUrl($handle);
            if ($url !== null) {
                $styles .= \sprintf('<link rel="stylesheet" href="%s">', esc_url($url));
            }
        }
        $given = [
            'screen' => $html,
            'worker' => $worker,
            'scripts' => $scripts,
            'broken' => __('The extension’s script has a mistake and did not start:', 'orillacart'),
        ];
        return '<!doctype html><html lang="' . esc_attr(get_bloginfo('language')) . '"><head><meta charset="utf-8">'
            . '<meta http-equiv="Content-Security-Policy" content="' . esc_attr($policy) . '">'
            . $styles . $sheets
            . '<style>html,body{margin:0;padding:0;background:transparent;overflow:hidden}body{padding:1px 0}</style>'
            . '</head><body class="wp-core-ui">'
            // No "<" in it: nothing of the extension's can end the element it is held in.
            . '<script type="application/json" id="orillacart-frame">' . json_encode($given, \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_THROW_ON_ERROR) . '</script>'
            . '<script src="' . esc_url($runtime) . '"></script></body></html>';
    }

    /** The address of one of the shop's own scripts for the frame, with its version. */
    private function script(string $path): string
    {
        return plugins_url($path . '.js', $this->plugin->pluginFile) . '?ver=' . rawurlencode($this->meta($path)['version']);
    }

    /** A URL as a policy names one file: no query string, which a policy never matches against. */
    private static function source(string $url): string
    {
        return explode('?', $url, 2)[0];
    }

    /** scheme://host[:port] of a URL. */
    private static function origin(string $url): string
    {
        $parts = wp_parse_url($url);
        if (!\is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return "'none'";
        }

        return $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
    }

    /** The full URL of one of WordPress's registered stylesheets, as the admin loads it. */
    private static function styleUrl(string $handle): ?string
    {
        $styles = wp_styles();
        $style = $styles->registered[$handle] ?? null;
        $src = $style?->src;
        if (!\is_string($src) || $src === '') {
            return null;
        }
        if (preg_match('#^(https?:)?//#', $src) !== 1) {
            $src = $styles->base_url . $src;
        }
        $version = \is_string($style->ver) ? $style->ver : get_bloginfo('version');

        return add_query_arg('ver', $version, $src);
    }

    /**
     * @return array{dependencies: list<non-empty-string>, version: string}
     */
    private function meta(string $path): array
    {
        $file = $this->plugin->path($path . '.asset.php');
        $meta = is_file($file) ? require $file : [];
        $dependencies = [];
        foreach (\is_array($meta) && \is_array($meta['dependencies'] ?? null) ? $meta['dependencies'] : [] as $handle) {
            if (\is_string($handle) && $handle !== '') {
                $dependencies[] = $handle;
            }
        }

        return ['dependencies' => $dependencies, 'version' => \is_array($meta) && \is_string($meta['version'] ?? null) ? $meta['version'] : $this->plugin->version];
    }
}
