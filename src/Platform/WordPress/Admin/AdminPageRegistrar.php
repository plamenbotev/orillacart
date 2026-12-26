<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Admin;

use OrillaCart\Extension\Markup\PageText;
use OrillaCart\Platform\WordPress\Extensions\AddedSettingsPage;
use OrillaCart\Platform\WordPress\Extensions\AddOnScreens;
use OrillaCart\Platform\WordPress\Registrar;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Shared\WordPress\AdminPage;
use OrillaCart\Shared\WordPress\MenuGroup;
use OrillaCart\Shared\WordPress\ShopMenu;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Builds the "Shop" admin menu from every AdminPage and loads each page's React app on its own screen only.
 *
 * Design 52: the menu has one entry per MenuGroup, which opens the group's first page; the group's other pages
 * are reached by the tabs the screen shows (the group and its tabs are handed to the script as
 * window.orillacartAdmin) and stay out of the menu. Hidden pages, such as the setup, have no entry at all.
 *
 * Design 88: the groups about products have their entries in the Products menu, as links: their pages keep the address
 * every screen of the shop has (admin.php?page=…), whichever menu they show in.
 */
final class AdminPageRegistrar implements Registrar
{
    public const string MENU_SLUG = ShopMenu::SLUG;
    public const string ELEMENT_PREFIX = 'orillacart-admin-';
    /** The script of the settings' list, for a screen of theirs that another plugin draws. */
    public const string SETTINGS_NAV = 'settings-nav';
    /** The class of a submenu entry that is not shown: a tab's page, or a hidden one. */
    public const string HIDDEN_CLASS = 'orillacart-menu-hidden';

    /** @var array<string, AdminPage> screen hook suffix => page */
    private array $screens = [];

    /**
     * @param iterable<AdminPage> $pages
     */
    public function __construct(
        #[AutowireIterator(AdminPage::TAG)]
        private readonly iterable $pages,
        private readonly AdminScripts $scripts,
        private readonly AddOnScreens $addOns,
    ) {}

    public function register(): void
    {
        add_action('admin_menu', $this->addMenu(...));
        add_action('admin_menu', $this->openWhatTheyMay(...), \PHP_INT_MAX);
        add_action('admin_enqueue_scripts', $this->enqueue(...));
        add_action('admin_head', static function (): void {
            printf('<style>#adminmenu .%s{display:none}</style>', self::HIDDEN_CLASS);
        });
        add_filter('submenu_file', $this->submenuFile(...));
    }

    /** @return list<AdminPage> in menu order: by group, then within it; the add-ons' among the settings */
    public function pages(): array
    {
        $pages = [...$this->pages, ...$this->addOns->settings()];
        usort($pages, static fn(AdminPage $a, AdminPage $b): int => [$a->group()->order(), $a->menuOrder(), $a->slug()] <=> [$b->group()->order(), $b->menuOrder(), $b->slug()]);

        return $pages;
    }

    /**
     * The menu's groups in order, each with its pages in order; the hidden group too, last, when it has pages.
     *
     * @return list<array{group: MenuGroup, pages: non-empty-list<AdminPage>}>
     */
    public function groups(): array
    {
        $groups = [];
        foreach ($this->pages() as $page) {
            $groups[$page->group()->value][] = $page;
        }
        $list = [];
        foreach ($groups as $pages) {
            $list[] = ['group' => $pages[0]->group(), 'pages' => $pages];
        }

        return $list;
    }

    /**
     * The page's slug in the URL: admin.php?page=<slug>. The first page of the first shown group is the top-level
     * entry itself.
     */
    public function pageSlug(AdminPage $page): string
    {
        return $page === $this->first() ? self::MENU_SLUG : self::MENU_SLUG . '-' . $page->slug();
    }

    /** The page's address within the admin, which the Products menu links to. */
    private function address(AdminPage $page): string
    {
        return 'admin.php?page=' . $this->pageSlug($page);
    }

    /**
     * The page a group's entry opens: the first its user may.
     *
     * @param non-empty-list<AdminPage> $pages
     */
    private static function entry(array $pages): AdminPage
    {
        return array_find($pages, static fn(AdminPage $page): bool => current_user_can($page->capability())) ?? $pages[0];
    }

    private function first(): ?AdminPage
    {
        foreach ($this->groups() as ['group' => $group, 'pages' => $pages]) {
            if ($group !== MenuGroup::Hidden && !$group->isAboutProducts()) {
                return $pages[0];
            }
        }

        return null;
    }

    private function addMenu(): void
    {
        $first = $this->first();
        if ($first === null) {
            return;
        }

        // The top-level entry opens the first page; WordPress repeats it as the first submenu item, under the
        // group's name.
        add_menu_page(__('Shop', 'orillacart'), __('Shop', 'orillacart'), Capability::STAFF, self::MENU_SLUG, '', 'dashicons-cart', 56);

        foreach ($this->groups() as ['group' => $group, 'pages' => $pages]) {
            // The group's entry is the first of its pages the user may open: a group whose first page asks for a
            // right they lack still shows, by the page they have.
            $entry = self::entry($pages);
            $menu = $group->isAboutProducts() ? ShopMenu::PRODUCTS : self::MENU_SLUG;
            if ($group->isAboutProducts()) {
                add_submenu_page($menu, $group->label(), $group->label(), $entry->capability(), $this->address($entry));
            }
            foreach ($pages as $page) {
                $render = function () use ($page): void {
                    if ($page instanceof AddedSettingsPage) {
                        AddOnScreens::show($page->added, $page->added->screen->title);

                        return;
                    }
                    printf('<div class="wrap" id="%s"></div>', esc_attr(self::ELEMENT_PREFIX . $page->slug()));
                };
                // The rest of a group is reached by the tabs, and hidden pages by links.
                // They stay in the submenu, unseen: WordPress opens the menu of the page it finds there.
                $shown = $page === $entry && $group !== MenuGroup::Hidden && !$group->isAboutProducts();
                $slug = $this->pageSlug($page);
                $hook = add_submenu_page($menu, $page->title(), $shown ? $group->label() : $page->title(), $page->capability(), $slug, $render);
                if (!$shown) {
                    self::hide($menu, $slug);
                }
                if (\is_string($hook)) {
                    $this->screens[$hook] = $page;
                }
            }
        }
    }

    /**
     * For staff who may not open the first page, WordPress puts a link to it before the first page they may: "Shop"
     * would open a refusal. Without that link it opens the first of theirs, an add-on's screen too. Whoever looks after
     * the products alone has no Shop menu: theirs is Products.
     */
    private function openWhatTheyMay(): void
    {
        $first = $this->first();
        if ($first !== null && !current_user_can($first->capability())) {
            remove_submenu_page(self::MENU_SLUG, self::MENU_SLUG);
            $submenu = $GLOBALS['submenu'] ?? null;
            if (!\is_array($submenu) || ($submenu[self::MENU_SLUG] ?? []) === []) {
                remove_menu_page(self::MENU_SLUG);
            }
        }
    }

    private static function hide(string $menu, string $slug): void
    {
        $submenu = &$GLOBALS['submenu'];
        if (!\is_array($submenu) || !\is_array($submenu[$menu] ?? null)) {
            return;
        }
        foreach ($submenu[$menu] as &$item) {
            if (\is_array($item) && ($item[2] ?? null) === $slug) {
                $item[4] = self::HIDDEN_CLASS;
            }
        }
    }

    private function enqueue(string $hookSuffix): void
    {
        $page = $this->screens[$hookSuffix] ?? null;
        if ($page === null) {
            return;
        }

        if ($page instanceof AddedSettingsPage) {
            AddOnScreens::load($page->added, $this->navigation($page));
            if (!$page->added->screen->ownHeading) {
                $this->scripts->enqueue(self::SETTINGS_NAV);
                wp_add_inline_script('orillacart-' . self::SETTINGS_NAV, self::told($this->navigation($page)), 'before');
            }

            return;
        }
        $this->scripts->enqueue($page->script());
        wp_add_inline_script('orillacart-' . $page->script(), self::told($this->navigation($page)), 'before');
    }

    /**
     * What the screen's frame shows (shared/ui/Page.tsx): the page, its group, and the group's tabs when it has
     * more than one page.
     *
     * @return array{page: string, group: string, tabs: list<array{id: string, label: string, href: string}>, hosts: list<string>, rights: list<string>, read_only: bool}
     */
    public function navigation(AdminPage $current): array
    {
        return self::facts($current->slug(), $current->group()->label(), $this->tabs($current), $current->capability());
    }

    /**
     * What the script of any screen is told of its page.
     *
     * @param list<array{id: string, label: string, href: string}> $tabs
     *
     * @return array{page: string, group: string, tabs: list<array{id: string, label: string, href: string}>, hosts: list<string>, rights: list<string>, read_only: bool}
     */
    public static function facts(string $page, string $group, array $tabs, string $capability): array
    {
        // The screen says so when its user may look and not change: what it still offers would be refused.
        $changing = Capability::changing($capability);

        return ['page' => $page, 'group' => $group, 'tabs' => $tabs, 'hosts' => self::hosts(), 'rights' => array_values(array_filter(Capability::all(), current_user_can(...))), 'read_only' => $changing !== null && !current_user_can($changing)];
    }

    /** @param array<string, mixed> $facts */
    public static function told(array $facts): string
    {
        return 'window.orillacartAdmin = ' . PageText::json($facts) . ';';
    }

    /**
     * The tabs of the page's group that its user may open; none for a page alone in its group.
     *
     * @return list<array{id: string, label: string, href: string}>
     */
    private function tabs(AdminPage $current): array
    {
        $tabs = [];
        foreach ($this->groups() as ['group' => $group, 'pages' => $pages]) {
            if ($group !== $current->group() || $group === MenuGroup::Hidden || \count($pages) < 2) {
                continue;
            }
            foreach ($pages as $page) {
                if (!current_user_can($page->capability())) {
                    continue;
                }
                $tabs[] = ['id' => $page->slug(), 'label' => $page->title(), 'href' => admin_url($this->address($page))];
            }
        }

        return \count($tabs) > 1 ? $tabs : [];
    }

    /**
     * The site's own hosts, which a screen may link to with a full address: the site's and the admin's, and those
     * WordPress lets redirects go to (allowed_redirect_hosts), as wp_validate_redirect() takes them.
     *
     * @return list<string>
     */
    private static function hosts(): array
    {
        $own = array_values(array_filter([wp_parse_url(home_url(), \PHP_URL_HOST), wp_parse_url(admin_url(), \PHP_URL_HOST)], \is_string(...)));
        $allowed = apply_filters('allowed_redirect_hosts', $own, '');

        return array_values(array_unique(array_map(strtolower(...), array_filter(\is_array($allowed) ? $allowed : $own, \is_string(...)))));
    }

    /** A page reached by a tab highlights its group's entry. */
    private function submenuFile(?string $submenuFile): ?string
    {
        $current = $this->current();
        if ($current === null) {
            return $submenuFile;
        }
        foreach ($this->groups() as ['group' => $group, 'pages' => $pages]) {
            if ($group === $current->group()) {
                $entry = self::entry($pages);

                return $group->isAboutProducts() ? $this->address($entry) : $this->pageSlug($entry);
            }
        }

        return $submenuFile;
    }

    private function current(): ?AdminPage
    {
        $screen = \function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen === null) {
            return null;
        }

        return $this->screens[$screen->id] ?? null;
    }
}
