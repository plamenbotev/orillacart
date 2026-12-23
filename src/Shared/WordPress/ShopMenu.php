<?php

declare(strict_types=1);

namespace OrillaCart\Shared\WordPress;

/** The Shop menu, for the screens that extensions and add-ons bring: they go after the shop's own groups, before System. */
final class ShopMenu
{
    public const string SLUG = 'orillacart';
    /** WordPress's menu of the shop's products. */
    public const string PRODUCTS = 'edit.php?post_type=orillacart_product';
    private const string SYSTEM = self::SLUG . '-status';

    /**
     * Adds a screen for whoever holds the capability.
     *
     * @param string           $slug   admin.php?page=<slug>
     * @param string           $label  what the menu says, as text
     * @param \Closure(): void $render prints the screen
     *
     * @return string|null the screen's hook suffix; null when this user may not open it
     */
    public static function add(string $slug, string $title, string $label, string $capability, \Closure $render): ?string
    {
        // WordPress prints a menu's title as HTML.
        $hook = add_submenu_page(self::SLUG, $title, esc_html($label), $capability, $slug, $render, self::beforeSystem());

        return \is_string($hook) ? $hook : null;
    }

    /** Where in the submenu the System entry is; null to go last. */
    private static function beforeSystem(): ?int
    {
        $submenu = $GLOBALS['submenu'] ?? null;
        $items = \is_array($submenu) ? ($submenu[self::SLUG] ?? null) : null;
        if (!\is_array($items)) {
            return null;
        }
        $position = 0;
        foreach ($items as $item) {
            if (\is_array($item) && ($item[2] ?? null) === self::SYSTEM) {
                return $position;
            }
            ++$position;
        }

        return null;
    }
}
