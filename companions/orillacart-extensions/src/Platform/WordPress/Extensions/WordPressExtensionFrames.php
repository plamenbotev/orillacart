<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Platform\WordPress\Extensions;

use OrillaCart\Extension\Markup\PageText;
use OrillaCart\Extension\Storefront\Page;
use OrillaCartExtensions\Packages\Application\Dto\ShownFrame;
use OrillaCartExtensions\Packages\Application\ExtensionAssets;
use OrillaCartExtensions\Packages\Application\ExtensionFrames;
use OrillaCartExtensions\Packages\Application\FrameSettings;
use OrillaCartExtensions\Packages\Application\ShopperValuesSetting;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\CartFunctions;
use OrillaCartExtensions\Platform\OwnPlugin;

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
    private const string EDITOR = 'orillacart-extension-editor';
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
    /** What a manager grants for a frame on the checkout. */
    private const string ON_CHECKOUT = 'checkout:show';
    /** And for what it keeps in the shopper's browser. */
    private const string KEEPS = 'browser:keep';
    /** WordPress's admin styles the screen wears, by handle. */
    private const array STYLES = ['dashicons', 'buttons', 'forms', 'common', 'list-tables', 'edit'];

    /**
     * How a frame's page begins. Its body holds what is placed by hand, so its height is known (fit.ts), and is
     * never the window's, as the admin's styles would have it; a dialog over
     * the page opens on the visitor's screen, which the frame is told of, not in the middle of the frame.
     */
    private const string BASE = 'html,body{height:auto;margin:0;padding:0;background:transparent}html{overflow:hidden}body{padding:1px 0;position:relative}'
        . ':where(dialog:modal){top:max(0px,var(--oc-screen-top,0px));bottom:auto;margin-block:1rem;max-height:calc(var(--oc-screen-height,100vh) - 2rem);overflow:auto}';

    public function __construct(private OwnPlugin $plugin, private ExtensionAssets $assets, private Page $page, private FrameSettings $settings, private ShopperValuesSetting $shopperValues) {}

    public function enqueue(): void
    {
        $this->side(self::HOST, 'extension-frame', []);
        wp_add_inline_script(self::HOST, 'window.orillacartFrames = ' . PageText::json(['admin' => admin_url()]) . ';', 'before');
        wp_enqueue_media();
    }

    public function render(string $extension, string $html, string $title, string $name, array $files = []): string
    {
        $embeds = $this->assets->embeds($extension);

        return $this->frame($extension, $this->document($extension, $html, $files), $title, $name, 'min-height:120px', [], $embeds, $this->forms($extension, $embeds));
    }

    public function enqueueInTheEditor(): void
    {
        $this->side(self::EDITOR, 'extension-editor', []);
    }

    /**
     * The frame in the block editor: drawn as shoppers see it and out of reach, so a click on it chooses the block, and
     * nothing it asks for is done (preview.ts). It has its scripts in it, as no script of the shop's page brings them.
     */
    private function edited(string $extension, ShownFrame $shown): string
    {
        $embeds = $this->assets->embeds($extension);
        $given = ['page' => ['product' => null, 'category' => null], 'shop' => $this->shop($extension, $shown->files), 'scripts' => array_values($this->scripts($extension, $shown->files))];
        $document = $this->page($extension, $shown->html, $this->sheets($extension, $shown->files), $shown->themed ? self::link('wp-block-library') . $this->theme() : '', '', $given, $embeds);

        return '<div inert>' . self::whose($shown->name) . $this->frame($extension, $document, $shown->title, $shown->name, self::tall($shown->height), [], $embeds, ' data-orillacart-preview') . '</div>';
    }

    /** Whether WordPress draws a block for the page being edited: the one answer of its REST API with a preview in it. */
    private static function isEdited(): bool
    {
        $wp = $GLOBALS['wp'] ?? null;
        $route = $wp instanceof \WP ? $wp->query_vars['rest_route'] ?? '' : '';

        return \is_string($route) && str_starts_with($route, '/wp/v2/block-renderer/');
    }

    private static function tall(?int $height): string
    {
        return $height === null ? '' : "height:{$height}px";
    }

    public function shown(string $extension, ShownFrame $shown): string
    {
        if (\defined('REST_REQUEST') && REST_REQUEST) {
            /* translators: %s: the name of an extension's block */
            return self::isEdited() ? $this->edited($extension, $shown) : '<p>' . PageText::closed(esc_html(\sprintf(__('%s shows here on the shop’s pages.', 'orillacart-extensions'), $shown->title))) . '</p>';
        }
        $files = $shown->files;
        $themed = $shown->themed;
        // No frame of an extension's shows where the shop asks for a payment or a password, nor on the checkout one the
        // manager did not let there (design 87).
        $checkout = $this->page->isCheckout() && $this->assets->allows($extension, self::ON_CHECKOUT);
        if (!$checkout && $this->page->isPrivate()) {
            return '';
        }
        $this->side(self::SHOP, 'extension-storefront', [Page::SCRIPT]);
        // Printed once for the page, however many frames it has.
        if (wp_scripts()->get_data(self::SHOP, 'before') === false) {
            wp_add_inline_script(self::SHOP, 'window.orillacartShopFrames = ' . PageText::json(['home' => home_url('/'), 'closed' => [admin_url(), wp_login_url()], 'rest' => rest_get_url_prefix(), 'sheets' => $this->themeSheets(), 'keeps' => $this->shopperValues->get()]) . ';', 'before');
        }
        $product = $this->page->product();
        $page = ['product' => $product, 'category' => $this->page->category()];

        // What the shop's blocks and classes look like, then the theme over it, whose styles the page's script puts in.
        $styles = $themed ? self::link('wp-block-library') . self::THEME_PLACE . '<style>' . self::THEMED . '</style>' : '';

        // The page names the scripts and its script fetches them, so the browser keeps them for the next page.
        $fetched = $this->fetched($extension, $files);
        $given = ($shown->meanwhile === '' ? [] : ['waits' => true]) + ['page' => $page, 'shop' => $this->shop($extension, $files)] + ($fetched === [] ? ['scripts' => array_values($this->scripts($extension, $files))] : ['missing' => __('This part of the page could not be loaded.', 'orillacart-extensions')]);

        // Other sites' pages and pictures show in no frame on the checkout.
        $embeds = $checkout ? [] : $this->assets->embeds($extension);
        $document = $this->page($extension, $shown->html, $this->sheets($extension, $files), ($fetched === [] ? '' : self::SCRIPTS_PLACE) . $styles, '', $given, $embeds);
        $more = ($themed ? ' data-orillacart-theme' : '') . ($checkout ? ' data-place="checkout"' . ($this->assets->allows($extension, CartFunctions::PERMISSION) ? '' : ' data-cart="closed"') : '');
        // What the page's script tells it of: what the shopper chose of the product, and the cart where that was granted.
        $more .= ($product === null ? '' : ' data-product="' . $product . '"')
            . ($this->assets->allows($extension, CartFunctions::READING) || $this->assets->allows($extension, CartFunctions::PERMISSION) ? ' data-reads-cart' : '')
            . (!$checkout && $this->assets->allows($extension, self::KEEPS) ? ' data-keeps="' . $this->assets->installation($extension) . '"' : '');
        // What stands there meanwhile keeps the place, and the page's script takes it away as the frame shows.
        $meanwhile = $shown->meanwhile === '' ? '' : \sprintf('<div data-orillacart-meanwhile%s>%s</div>', $shown->height === null ? '' : ' style="min-height:' . $shown->height . 'px"', $shown->meanwhile);
        $more .= $this->forms($extension, $embeds);
        $frame = $meanwhile . $this->frame($extension, $document, $shown->title, $shown->name, self::tall($meanwhile === '' ? $shown->height : 0), $fetched, $embeds, $more);

        // The page's script leaves it, the shopper's work in it and all, where a page drawn anew has the same one.
        return \sprintf('<div data-orillacart-stays="%s">%s%s</div>', substr(hash('sha256', $frame), 0, 16), self::whose($shown->name), $frame);
    }

    /**
     * Whose part of the page it is, above the frame and out of its reach: a form in it is not taken for the shop's. On
     * every page, as no list of fields tells one that is drawn as a password's from another.
     */
    private static function whose(string $name): string
    {
        /* translators: %s: the name of an extension */
        return '<p class="orillacart-extension-name"><small>' . PageText::closed(esc_html(\sprintf(__('Added by %s', 'orillacart-extensions'), $name))) . '</small></p>';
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
     * @param list<string> $files
     *
     * @return array<string, mixed>
     */
    private function shop(string $extension, array $files): array
    {
        return $this->settings->of($extension, array_values(array_column($this->scripts($extension, $files), 'code')));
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

    /**
     * One side's script of the wire.
     *
     * @param non-empty-string       $handle
     * @param non-empty-string       $name
     * @param list<non-empty-string> $after  what it needs besides
     */
    private function side(string $handle, string $name, array $after): void
    {
        $script = $this->plugin->script($name);
        wp_enqueue_script($handle, $script['url'], [...$script['dependencies'], ...$after], $script['version'], ['in_footer' => true, 'strategy' => 'defer']);
        wp_set_script_translations($handle, 'orillacart-extensions', $this->plugin->path('languages'));
    }

    /**
     * Of the sites a frame shows, those granted forms and windows of their own, as an attribute.
     *
     * @param list<string> $embeds
     */
    private function forms(string $extension, array $embeds): string
    {
        $forms = $embeds === [] ? [] : $this->assets->embedForms($extension);

        return $forms === [] ? '' : ' data-embed-forms="' . PageText::closed(esc_attr(implode(' ', $forms))) . '"';
    }

    /**
     * @param list<array{name: string, url: string, integrity: string}> $fetched the scripts the page's script brings
     * @param list<string>                                              $embeds  the other sites it shows
     * @param string                                                    $more    attributes the page's script reads
     */
    private function frame(string $extension, string $document, string $title, string $name, string $style, array $fetched, array $embeds, string $more = ''): string
    {
        // Printed empty, its document beside it: the admin's side gives the frame its document with the key its
        // messages must carry (PLAN 968), so the screen's code runs once, never before that (PLAN 972).
        return \sprintf(
            '<iframe class="orillacart-extension-frame" data-orillacart-frame%s data-extension="%s" data-embeds="%s" data-extension-name="%s" sandbox="allow-scripts" referrerpolicy="no-referrer" title="%s" style="display:block;width:100%%;border:0;%s"%s data-document="%s"></iframe>',
            $more,
            PageText::closed(esc_attr($extension)),
            PageText::closed(esc_attr(implode(' ', $embeds))),
            PageText::closed(esc_attr($name)),
            PageText::closed(esc_attr($title)),
            PageText::closed(esc_attr($style)),
            $fetched === [] ? '' : ' data-scripts="' . PageText::escaped(json_encode($fetched, \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR)) . '"',
            PageText::escaped($document),
        );
    }

    public function document(string $extension, string $html, array $files = []): string
    {
        $styles = implode('', array_map(self::link(...), self::STYLES));

        return $this->page($extension, $html, $this->sheets($extension, $files), $styles, 'wp-core-ui', ['shop' => $this->shop($extension, $files), 'scripts' => array_values($this->scripts($extension, $files))], $this->assets->embeds($extension));
    }

    public function previewed(string $extension, string $html, array $files, string $place, bool $themed, array $embeds): string
    {
        $styles = match (true) {
            $place === self::IN_THE_ADMIN => implode('', array_map(self::link(...), self::STYLES)),
            $place === self::IN_AN_EMAIL, !$themed => '',
            default => self::link('wp-block-library') . $this->theme(),
        };
        $sheets = '';
        foreach ($files as $file) {
            $css = str_ends_with($file, '.css') ? $this->assets->content($extension, $file) : null;
            $sheets .= $css === null ? '' : self::style($this->withPictures($extension, $file, $css));
        }
        $given = ['shop' => $this->shop($extension, $files), 'scripts' => array_values($this->scripts($extension, $files))]
            + ($place === self::ON_THE_SHOP ? ['page' => ['product' => null, 'category' => null]] : []);

        return $this->page($extension, $html, $sheets, $styles, $place === self::IN_THE_ADMIN ? 'wp-core-ui' : '', $given, $embeds);
    }

    /**
     * The theme as its settings say it: no page of the shop is around a preview, whose script would read it from there.
     * A theme without such settings shows the browser's own look.
     */
    private function theme(): string
    {
        $values = '';
        foreach ([
            'text' => ['color', 'text'], 'background' => ['color', 'background'], 'font' => ['typography', 'fontFamily'],
            'size' => ['typography', 'fontSize'], 'line' => ['typography', 'lineHeight'],
            'link' => ['elements', 'link', 'color', 'text'], 'heading' => ['elements', 'heading', 'color', 'text'],
            'heading-font' => ['elements', 'heading', 'typography', 'fontFamily'], 'heading-weight' => ['elements', 'heading', 'typography', 'fontWeight'],
            'button' => ['elements', 'button', 'color', 'background'], 'button-text' => ['elements', 'button', 'color', 'text'],
            'button-radius' => ['elements', 'button', 'border', 'radius'],
        ] as $name => $path) {
            $value = wp_get_global_styles($path);
            // A plain value of CSS; a map (a corner each) or one of another shape is left out.
            if ((\is_string($value) || \is_int($value) || \is_float($value)) && preg_match('/^[\w\s.,#%()\'"+*\/-]+\z/', (string) $value) === 1) {
                $values .= "--oc-theme-{$name}:{$value};";
            }
        }

        return self::style(wp_get_global_stylesheet()) . self::style(":root{{$values}}" . self::THEMED);
    }

    /** CSS in the document itself: nothing in it ends the element that holds it. */
    private static function style(string $css): string
    {
        return '<style>' . preg_replace('~</(?=style)~i', '<\\/', $css) . '</style>';
    }

    /** A stylesheet with the extension's own pictures in it, as a preview has none of them at an address. */
    private function withPictures(string $extension, string $sheet, string $css): string
    {
        $folder = str_contains($sheet, '/') ? \dirname($sheet) . '/' : '';

        return (string) preg_replace_callback('/url\(\s*(["\']?)([a-z0-9_.\/-]+\.svg)\1\s*\)/i', function (array $found) use ($extension, $folder): string {
            $picture = $this->assets->content($extension, $folder . $found[2]);

            return $picture === null ? $found[0] : 'url("data:image/svg+xml;base64,' . base64_encode($picture) . '")';
        }, $css);
    }

    /**
     * The extension's stylesheets, each loaded from the address it is served at.
     *
     * @param list<string> $files
     */
    private function sheets(string $extension, array $files): string
    {
        $sheets = '';
        foreach ($files as $file) {
            $url = str_ends_with($file, '.css') ? $this->assets->url($extension, $file) : null;
            $sheets .= $url === null ? '' : \sprintf('<link rel="stylesheet" href="%s">', esc_url($url));
        }

        return $sheets;
    }

    /** One of WordPress's registered stylesheets, as HTML; nothing for one it has not. */
    private static function link(string $handle): string
    {
        $url = self::styleUrl($handle);

        return $url === null ? '' : \sprintf('<link rel="stylesheet" href="%s">', esc_url($url));
    }

    /**
     * The document of a frame: the styles it wears, the extension's own, and the shop's script with what it starts.
     *
     * @param string               $sheets the extension's own stylesheets, as HTML
     * @param array<string, mixed> $more  what else the shop's script is given: the scripts, or what it says without them
     * @param list<string>         $embeds the other sites whose pictures and films it may show
     */
    private function page(string $extension, string $html, string $sheets, string $styles, string $class, array $more, array $embeds): string
    {
        $folder = $this->assets->folderUrl($extension);
        $runtime = $this->script('extension-runtime');
        $worker = $this->script('extension-worker');
        $site = self::origin(home_url('/'));
        // The uploads may be another host's (a CDN); named once when they are the site's.
        $uploads = self::origin($folder) === $site ? '' : ' ' . self::origin($folder);
        // Pictures and films of the sites the manager granted; their pages are the page's to show (embeds.ts).
        $others = implode('', array_map(static fn(string $host): string => ' https://' . $host, $embeds));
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
            'broken' => __('The extension’s script has a mistake and did not start:', 'orillacart-extensions'),
            'stopped' => __('This part of the page asked for more than it may hold and was stopped.', 'orillacart-extensions'),
        ];

        return '<!doctype html><html lang="' . esc_attr(get_bloginfo('language')) . '"' . (is_rtl() ? ' dir="rtl"' : '') . '><head><meta charset="utf-8">'
            . '<meta http-equiv="Content-Security-Policy" content="' . esc_attr($policy) . '">'
            . $styles
            . '<style>' . self::BASE . '</style>'
            // Last, so it may change any of it.
            . $sheets
            . '</head><body' . ($class === '' ? '' : ' class="' . esc_attr($class) . '"') . '>'
            // No "<" in it: nothing of the extension's can end the element it is held in.
            . '<script type="application/json" id="orillacart-frame">' . json_encode($given, \JSON_HEX_TAG | \JSON_HEX_AMP | \JSON_UNESCAPED_UNICODE | \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_THROW_ON_ERROR) . '</script>'
            . '<script src="' . esc_url($runtime) . '"></script></body></html>';
    }

    /**
     * The address of one of the shop's own scripts for the frame, with its version.
     *
     * @param non-empty-string $name
     */
    private function script(string $name): string
    {
        $script = $this->plugin->script($name);

        return $script['url'] . '?ver=' . rawurlencode($script['version']);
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
        // As WordPress prints it: one that replaces the other in a shop written from right to left.
        if (is_rtl() && ($style->extra['rtl'] ?? null) === 'replace') {
            $suffix = \is_string($style->extra['suffix'] ?? null) ? $style->extra['suffix'] : '';
            $src = str_replace("{$suffix}.css", "-rtl{$suffix}.css", $src);
        }
        if (preg_match('#^(https?:)?//#', $src) !== 1) {
            $src = $styles->base_url . $src;
        }
        $version = \is_string($style->ver) ? $style->ver : get_bloginfo('version');

        return add_query_arg('ver', $version, $src);
    }
}
