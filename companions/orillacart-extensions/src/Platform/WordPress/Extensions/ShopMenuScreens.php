<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Platform\WordPress\Extensions;

/**
 * The screens an extension's frame may open in the admin (extension-frame/host.ts): the pages of the Shop menu and of
 * the Products menu that whoever views the page may open, by their slug in admin.php?page=<slug>. The shop's own,
 * add-ons' and extensions' screens are all there, the ones shown as tabs too. A page of no menu is not: such a page
 * asks whoever opens it for a yes (connecting an app, approving a call of the assistant), and no frame sends anyone
 * there.
 */
final class ShopMenuScreens
{
    /** The menus the shop's screens are in: Shop, and WordPress's menu of the shop's products. */
    private const array MENUS = ['orillacart', 'edit.php?post_type=orillacart_product'];
    /** A screen's slug as the shop, its add-ons and the extensions write one. */
    private const string SLUG = '/^orillacart[a-z0-9_-]*\z/';

    /**
     * Of the pages WordPress registered, each under the menu it names, the screens of the shop's menus.
     *
     * @param array<array-key, mixed> $parents WordPress's $_parent_pages: the page's slug to its menu's; a page of
     *                                         no menu has '' or null there, a menu itself false
     *
     * @return list<string>
     */
    public static function of(array $parents): array
    {
        $screens = [];
        foreach ($parents as $slug => $menu) {
            if (\is_string($slug) && \in_array($menu, self::MENUS, true) && preg_match(self::SLUG, $slug) === 1) {
                $screens[] = $slug;
            }
        }
        sort($screens, \SORT_STRING);

        return $screens;
    }

    /**
     * Those of this request, once WordPress made its menu (admin_menu): it records only the pages the user may open.
     *
     * @return list<string>
     */
    public static function registered(): array
    {
        $parents = $GLOBALS['_parent_pages'] ?? null;

        return self::of(\is_array($parents) ? $parents : []);
    }
}
