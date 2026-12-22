<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Shared\WordPress\AsHook;
use OrillaCart\Shared\WordPress\ShopMenu;

/**
 * The add-ons' screens in the Shop menu (Registry::adminScreen(), design 84): each a heading and an empty element that
 * its script fills, for whoever holds the right it names; its files load on that screen only.
 */
#[AsHook('admin_menu', method: 'register', priority: 20)]
#[AsHook('admin_enqueue_scripts', method: 'enqueue')]
final class AddOnScreens
{
    /** @var array<string, AddedScreen> the screens this user may open, by hook suffix */
    private array $shown = [];

    public function __construct(private readonly WordPressExtensions $extensions) {}

    public function register(): void
    {
        $this->shown = [];
        foreach ($this->extensions->adminScreens() as $added) {
            $screen = $added->screen;
            $hook = ShopMenu::add($added->slug(), $screen->title, $screen->menuTitle ?? $screen->title, $added->capability, static function () use ($added): void {
                printf('<div class="wrap"><h1>%s</h1><div id="%s"></div></div>', esc_html($added->screen->title), esc_attr($added->slug()));
            });
            if ($hook !== null) {
                $this->shown[$hook] = $added;
            }
        }
    }

    public function enqueue(string $hookSuffix): void
    {
        $added = $this->shown[$hookSuffix] ?? null;
        if ($added === null) {
            return;
        }
        $screen = $added->screen;
        wp_enqueue_script($added->slug(), $screen->script, $screen->dependencies, $screen->version, ['in_footer' => true]);
        wp_enqueue_style('wp-components');
        if ($screen->style !== null) {
            wp_enqueue_style($added->slug(), $screen->style, ['wp-components'], $screen->version);
        }
    }
}
