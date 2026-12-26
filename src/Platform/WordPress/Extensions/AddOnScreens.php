<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Extension\Markup\PageText;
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
     * Prints the screen: its heading and the element its script fills; beside them, for one of the settings, the list
     * of the others (the settings-nav script). Where its script draws all that itself, the element alone.
     */
    public static function show(AddedScreen $added, string $heading): void
    {
        $own = $added->screen->ownHeading;
        $listed = $added->screen->settings && !$own;
        printf(
            '<div class="wrap%s">%s%s<div id="%s"></div>%s</div>',
            $listed ? ' oc-settings' : '',
            $listed ? '<div id="' . esc_attr(AdminPageRegistrar::ELEMENT_PREFIX . AdminPageRegistrar::SETTINGS_NAV) . '"></div><div>' : '',
            $own ? '' : '<h1>' . esc_html($heading) . '</h1>',
            esc_attr($added->slug()),
            $listed ? '</div>' : '',
        );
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
        wp_add_inline_script($added->slug(), AdminPageRegistrar::FACTS . PageText::json($page) . ';', 'before');
        wp_enqueue_style('wp-components');
        if ($screen->style !== null) {
            wp_enqueue_style($added->slug(), $screen->style, ['wp-components'], $screen->version);
        }
    }
}
