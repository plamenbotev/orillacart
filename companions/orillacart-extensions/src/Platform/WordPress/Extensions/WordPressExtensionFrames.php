<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Catalog\Application\ProductTranslations;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Packages\Application\ExtensionAssets;
use OrillaCart\Packages\Application\ExtensionFrames;
use OrillaCart\Platform\Companion\Companion;
use OrillaCart\Platform\Companion\ExtensionsModule;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\Storefront\StorefrontScripts;
use OrillaCart\Platform\WordPress\Translations;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopLinks;
use OrillaCart\Storefront\Infrastructure\WordPress\StorefrontOrderLinks;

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
    /** The storefront's side. */
    private const string SHOP = 'orillacart-extension-storefront';
    /** The shop's blocks that ask for an address, a payment or a password, wherever the owner put them. */
    private const array PRIVATE_BLOCKS = ['orillacart/checkout', 'orillacart/account', 'orillacart/withdrawal'];
    /** Where the storefront's script puts the theme's styles (extension-frame/theme.ts). */
    private const string THEME_PLACE = '<!--orillacart-theme-->';
    /** Where that script puts the extension's scripts it fetched (extension-frame/scripts.ts). */
    private const string SCRIPTS_PLACE = '<!--orillacart-scripts-->';
    /** The theme as the page around the frame shows it, from the variables that script gives; :where, so any rule wins. */
    private const string THEMED = 'body{color:var(--oc-theme-text);font-family:var(--oc-theme-font);font-size:var(--oc-theme-size);line-height:var(--oc-theme-line)}'
        . ':where(a){color:var(--oc-theme-link)}'
        . ':where(h1,h2,h3,h4,h5,h6){color:var(--oc-theme-heading);font-family:var(--oc-theme-heading-font);font-weight:var(--oc-theme-heading-weight)}'
        . ':where(button,.wp-element-button,.wp-block-button__link){background:var(--oc-theme-button);color:var(--oc-theme-button-text);border:0;border-radius:var(--oc-theme-button-radius);padding:.6em 1.2em;cursor:pointer}'
        . ':where(button,input,select,textarea){font:inherit}';
    /** WordPress's admin styles the screen wears, by handle. */
    private const array STYLES = ['dashicons', 'buttons', 'forms', 'common', 'list-tables', 'edit'];

    /** The plugin the frames' scripts are built into: this companion's, by the name its manifest gives. */
    private Companion $plugin;

    public function __construct(private PluginContext $context, private ExtensionAssets $assets, private ShopLinks $links, private ProductTranslations $products)
    {
        $this->plugin = $context->companions->named(ExtensionsModule::NAME) ?? throw new \LogicException('The extensions companion is not loaded.');
    }

    public function enqueue(): void
    {
        $this->side(self::HOST, 'build/admin/extension-frame', []);
        wp_add_inline_script(self::HOST, 'window.orillacartFrames = ' . wp_json_encode(['admin' => admin_url()]) . ';', 'before');
        wp_enqueue_media();
    }

    public function render(string $extension, string $html, string $title, string $name, array $files = []): string
    {
        return $this->frame($extension, $this->document($extension, $html, $files), $title, $name, 'min-height:120px', []);
    }

    public function shown(string $extension, string $html, string $title, string $name, array $files, bool $themed = true): string
    {
        if (\defined('REST_REQUEST') && REST_REQUEST) {
            /* translators: %s: the name of an extension's block */
            return '<p>' . esc_html(\sprintf(__('%s shows here on the shop’s pages.', 'orillacart'), $title)) . '</p>';
        }
        if ($this->onPrivatePage()) {
            return '';
        }
        $this->side(self::SHOP, 'build/admin/extension-storefront', [StorefrontScripts::HANDLE]);
        // Printed once for the page, however many frames it has.
        if (wp_scripts()->get_data(self::SHOP, 'before') === false) {
            wp_add_inline_script(self::SHOP, 'window.orillacartShopFrames = ' . wp_json_encode(['home' => home_url('/'), 'closed' => [admin_url(), wp_login_url()], 'sheets' => $this->themeSheets()]) . ';', 'before');
        }
        $page = [
            'product' => is_singular(ProductPostType::NAME) ? $this->products->original(get_queried_object_id()) : null,
            'category' => is_tax(ProductCategoryTaxonomy::NAME) ? get_queried_object_id() : null,
        ];

        // What the shop's blocks and classes look like, then the theme over it, whose styles the page's script puts in.
        $blocks = $themed ? self::styleUrl('wp-block-library') : null;
        $styles = $themed ? ($blocks === null ? '' : \sprintf('<link rel="stylesheet" href="%s">', esc_url($blocks))) . self::THEME_PLACE . '<style>' . self::THEMED . '</style>' : '';

        // The page names the scripts and its script fetches them, so the browser keeps them for the next page.
        $fetched = $this->fetched($extension, $files);
        $given = ['page' => $page] + ($fetched === [] ? ['scripts' => array_values($this->scripts($extension, $files))] : ['missing' => __('This part of the page could not be loaded.', 'orillacart')]);

        return $this->frame($extension, $this->page($extension, $html, $files, ($fetched === [] ? '' : self::SCRIPTS_PLACE) . $styles, '', $given), $title, $name, '', $fetched, $themed);
    }

    /**
     * The frame's scripts as the page's script fetches them: each one's address, and the hash it must have to be
     * used. None when one of them is not on the site's own address (uploads on a CDN, or a folder that could not be
     * written): the frame's page then carries their text.
     *
     * @param list<string> $files
     *
     * @return list<array{name: string, url: string, integrity: string}>
     */
    private function fetched(string $extension, array $files): array
    {
        $fetched = [];
        foreach ($this->scripts($extension, $files) as $file => ['name' => $name, 'code' => $code]) {
            $url = $this->assets->url($extension, $file);
            if ($url === null || self::origin($url) !== self::origin(home_url('/'))) {
                return [];
            }
            $fetched[] = ['name' => $name, 'url' => $url, 'integrity' => 'sha256-' . base64_encode(hash('sha256', $code, true))];
        }

        return $fetched;
    }

    /**
     * The scripts among a frame's files, as text: it goes to the worker, and to no address the window could load it
     * from.
     *
     * @param list<string> $files
     *
     * @return array<string, array{name: string, code: string}> by file
     */
    private function scripts(string $extension, array $files): array
    {
        $scripts = [];
        foreach ($files as $file) {
            $code = str_ends_with($file, '.js') ? $this->assets->content($extension, $file) : null;
            if ($code !== null) {
                $scripts[$file] = ['name' => $extension . '/' . ltrim($file, '/'), 'code' => $code];
            }
        }

        return $scripts;
    }

    /**
     * The theme's stylesheets for content outside its own pages (add_editor_style), of the site's own address: the
     * frame's policy loads no other.
     *
     * @return list<string>
     */
    private function themeSheets(): array
    {
        $sheets = [];
        foreach (get_editor_stylesheets() as $url) {
            if (\is_string($url) && self::origin($url) === self::origin(home_url('/'))) {
                $sheets[] = $url;
            }
        }

        return $sheets;
    }

    /** Whether the page asks for an address, a payment or a password: no frame of an extension's shows there. */
    private function onPrivatePage(): bool
    {
        $shown = get_queried_object();

        return $this->links->isPage('checkout')
            || $this->links->isPage('account')
            || isset($_GET[StorefrontOrderLinks::RECEIPT_QUERY]) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only
            || ($shown instanceof \WP_Post && array_any(self::PRIVATE_BLOCKS, static fn(string $block): bool => has_block($block, $shown)));
    }

    /**
     * One side's script of the wire. Its words are still the core's, in the core's translations.
     *
     * @param non-empty-string       $handle
     * @param list<non-empty-string> $after  what it needs besides
     */
    private function side(string $handle, string $path, array $after): void
    {
        $meta = $this->meta($path);
        wp_enqueue_script($handle, plugins_url($path . '.js', $this->plugin->pluginFile), [...$meta['dependencies'], ...$after], $meta['version'], ['in_footer' => true, 'strategy' => 'defer']);
        wp_set_script_translations($handle, Translations::DOMAIN, $this->context->path(Translations::FOLDER));
    }

    /**
     * @param list<array{name: string, url: string, integrity: string}> $fetched the scripts the page's script brings
     */
    private function frame(string $extension, string $document, string $title, string $name, string $style, array $fetched, bool $themed = false): string
    {
        // Printed empty, its document beside it: the admin's side gives the frame its document with the key its
        // messages must carry (PLAN 968), so the screen's code runs once, never before that (PLAN 972).
        return \sprintf(
            '<iframe class="orillacart-extension-frame" data-orillacart-frame%s data-extension="%s" data-embeds="%s" data-extension-name="%s" sandbox="allow-scripts" referrerpolicy="no-referrer" title="%s" style="display:block;width:100%%;border:0;%s"%s data-document="%s"></iframe>',
            $themed ? ' data-orillacart-theme' : '',
            esc_attr($extension),
            esc_attr(implode(' ', $this->assets->embeds($extension))),
            esc_attr($name),
            esc_attr($title),
            esc_attr($style),
            $fetched === [] ? '' : ' data-scripts="' . htmlspecialchars(json_encode($fetched, \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR), \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8') . '"',
            htmlspecialchars($document, \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8'),
        );
    }

    public function document(string $extension, string $html, array $files = []): string
    {
        $styles = '';
        foreach (self::STYLES as $handle) {
            $url = self::styleUrl($handle);
            if ($url !== null) {
                $styles .= \sprintf('<link rel="stylesheet" href="%s">', esc_url($url));
            }
        }

        return $this->page($extension, $html, $files, $styles, 'wp-core-ui', ['scripts' => array_values($this->scripts($extension, $files))]);
    }

    /**
     * The document of a frame: the styles it wears, the extension's own, and the shop's script with what it starts.
     * A stylesheet is loaded from the address it is served at.
     *
     * @param list<string>         $files
     * @param array<string, mixed> $more  what else the shop's script is given: the scripts, or what it says without them
     */
    private function page(string $extension, string $html, array $files, string $styles, string $class, array $more): string
    {
        $sheets = '';
        foreach ($files as $file) {
            $url = str_ends_with($file, '.css') ? $this->assets->url($extension, $file) : null;
            $sheets .= $url === null ? '' : \sprintf('<link rel="stylesheet" href="%s">', esc_url($url));
        }
        $folder = $this->assets->folderUrl($extension);
        $runtime = $this->script('build/admin/extension-runtime');
        $worker = $this->script('build/admin/extension-worker');
        $site = self::origin(home_url('/'));
        // The uploads may be another host's (a CDN); named once when they are the site's.
        $uploads = self::origin($folder) === $site ? '' : ' ' . self::origin($folder);
        // Pictures and films of the sites the manager granted; their pages are the page's to show (embeds.ts).
        $others = implode('', array_map(static fn(string $host): string => ' https://' . $host, $this->assets->embeds($extension)));
        $policy = implode('; ', [
            "default-src 'none'",
            'script-src ' . self::source($runtime) . ' ' . self::source($worker),
            'worker-src blob:',
            "style-src {$site}{$uploads} 'unsafe-inline'",
            "img-src {$site}{$uploads}{$others} data: blob:",
            "font-src {$site}{$uploads} data:",
            "media-src {$site}{$uploads}{$others} data: blob:",
            "connect-src 'none'",
            "form-action 'none'",
            "frame-src 'none'",
            "object-src 'none'",
            "base-uri 'none'",
        ]);
        $given = $more + [
            'screen' => $html,
            'worker' => $worker,
            'broken' => __('The extension’s script has a mistake and did not start:', 'orillacart'),
        ];

        return '<!doctype html><html lang="' . esc_attr(get_bloginfo('language')) . '"><head><meta charset="utf-8">'
            . '<meta http-equiv="Content-Security-Policy" content="' . esc_attr($policy) . '">'
            . $styles
            . '<style>html,body{margin:0;padding:0;background:transparent;overflow:hidden}body{padding:1px 0}</style>'
            // Last, so it may change any of it.
            . $sheets
            . '</head><body' . ($class === '' ? '' : ' class="' . esc_attr($class) . '"') . '>'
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
