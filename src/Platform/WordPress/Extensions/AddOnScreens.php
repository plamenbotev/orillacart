<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Platform\WordPress\Admin\AdminPageRegistrar;
use OrillaCart\Shared\WordPress\AsHook;
use OrillaCart\Shared\WordPress\ShopMenu;

/**
 * The add-ons' screens in the Shop menu (Registry::adminScreen(), design 84): each a heading and an empty element that
 * its script fills, for whoever holds the right it names; its files load on that screen only. Those that are settings are
 * put in the menu with the shop's own tabs, by AdminPageRegistrar.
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
            if ($screen->settings) {
                continue;
            }
            $hook = ShopMenu::add($added->slug(), $screen->title, $screen->menuTitle ?? $screen->title, $added->capability, static fn() => self::show($added, $screen->title));
            if ($hook !== null) {
                $this->shown[$hook] = $added;
            }
        }
    }

    public function enqueue(string $hookSuffix): void
    {
        $added = $this->shown[$hookSuffix] ?? null;
        if ($added !== null) {
            self::load($added, AdminPageRegistrar::facts($added->screen->id, $added->screen->title, [], $added->capability));
        }
    }

    /** @return list<AddedSettingsPage> the screens that are tabs of Shop › Settings (AdminPageRegistrar) */
    public function settings(): array
    {
        return array_values(array_map(static fn(AddedScreen $added): AddedSettingsPage => new AddedSettingsPage($added), array_filter($this->extensions->adminScreens(), static fn(AddedScreen $added): bool => $added->screen->settings)));
    }

    /**
     * Prints the screen: its heading, the tabs it is one of, and the element its script fills. Where that script draws
     * the first two itself, the element alone.
     *
     * @param list<array{id: string, label: string, href: string}> $tabs
     */
    public static function show(AddedScreen $added, string $heading, array $tabs = [], string $current = ''): void
    {
        echo '<div class="wrap">';
        if (!$added->screen->ownHeading) {
            printf('<h1>%s</h1>', esc_html($heading));
            if ($tabs !== []) {
                echo '<nav class="nav-tab-wrapper">';
                foreach ($tabs as $tab) {
                    printf('<a class="nav-tab%s" href="%s"%s>%s</a>', $tab['id'] === $current ? ' nav-tab-active' : '', esc_url($tab['href']), $tab['id'] === $current ? ' aria-current="page"' : '', esc_html($tab['label']));
                }
                echo '</nav>';
            }
        }
        printf('<div id="%s"></div></div>', esc_attr($added->slug()));
    }

    /**
     * Its files, on its own page, with what they are told of the page.
     *
     * @param array<string, mixed> $page AdminPageRegistrar::facts()
     */
    public static function load(AddedScreen $added, array $page): void
    {
        $screen = $added->screen;
        wp_enqueue_script($added->slug(), $screen->script, $screen->dependencies, $screen->version, ['in_footer' => true]);
        wp_add_inline_script($added->slug(), AdminPageRegistrar::told($page), 'before');
        wp_enqueue_style('wp-components');
        if ($screen->style !== null) {
            wp_enqueue_style($added->slug(), $screen->style, ['wp-components'], $screen->version);
        }
    }
}
