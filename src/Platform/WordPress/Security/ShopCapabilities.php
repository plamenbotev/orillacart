<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Security;

use OrillaCart\Settings\Domain\SettingsRepository;
use OrillaCart\Shared\Lifecycle\LifecycleListener;
use OrillaCart\Shared\Security\Capability;

/**
 * Gives administrators the shop's capability and makes the shop's staff roles (design 78); on uninstall takes the
 * capabilities from every role and removes the roles. When the shop keeps its data, the narrower roles as the owner
 * left them (and the roles they made) are kept with it and made again on the next activation, so their staff keep
 * their roles (review OC-009).
 *
 * A shop manager runs the whole shop and edits the site's content like an editor, but cannot change users, plugins
 * or WordPress settings. The narrower roles hold only the rights of their work, and of WordPress only what lets
 * them into the admin.
 */
final readonly class ShopCapabilities implements LifecycleListener
{
    public const string SHOP_MANAGER = 'orillacart_shop_manager';
    public const string ORDER_DESK = 'orillacart_order_desk';
    public const string ORDER_DESK_REFUNDS = 'orillacart_order_desk_refunds';
    public const string CATALOG_EDITOR = 'orillacart_catalog_editor';
    public const string MARKETER = 'orillacart_marketer';
    public const string BOOKKEEPER = 'orillacart_bookkeeper';

    /** The narrower roles kept through an uninstall that kept the shop's data: slug => name and capabilities. */
    public const string KEPT_OPTION = 'orillacart_kept_staff_roles';

    /**
     * The narrower roles as shipped: the rights each holds outright, and what of WordPress it needs besides
     * reading. The widest first.
     *
     * @var array<string, array{name: string, rights: list<string>, wordpress: list<string>}>
     */
    private const array NARROWER = [
        self::ORDER_DESK_REFUNDS => ['name' => 'Order desk with refunds', 'rights' => [Capability::ORDERS, Capability::REFUNDS, Capability::VIEW_CUSTOMERS, Capability::VIEW_CATALOG], 'wordpress' => []],
        self::ORDER_DESK => ['name' => 'Order desk', 'rights' => [Capability::ORDERS, Capability::VIEW_CUSTOMERS, Capability::VIEW_CATALOG], 'wordpress' => []],
        // Product pictures are the site's media.
        self::CATALOG_EDITOR => ['name' => 'Catalog editor', 'rights' => [Capability::CATALOG], 'wordpress' => ['upload_files']],
        self::MARKETER => ['name' => 'Marketer', 'rights' => [Capability::MARKETING, Capability::VIEW_CATALOG, Capability::VIEW_REPORTS], 'wordpress' => []],
        self::BOOKKEEPER => ['name' => 'Bookkeeper', 'rights' => [Capability::VIEW_REPORTS, Capability::VIEW_ORDERS], 'wordpress' => []],
    ];

    /** @return list<string> the roles the shop ships, the widest first */
    public static function shipped(): array
    {
        return [self::SHOP_MANAGER, ...array_keys(self::NARROWER)];
    }

    /**
     * What a narrower role holds as shipped: its capabilities, the shop's rights in effect among them; null for a
     * role the shop does not ship, and for Shop manager, which is not made of rights.
     *
     * @return array<string, true>|null
     */
    public static function asShipped(string $slug): ?array
    {
        $shipped = self::NARROWER[$slug] ?? null;

        return $shipped === null ? null : array_fill_keys(['read', ...$shipped['wordpress'], ...Capability::held($shipped['rights'])], true);
    }

    /**
     * What of WordPress a narrower role may carry to a key held to it: reading, and what the shop ships it with.
     *
     * @return list<string>
     */
    public static function beside(string $slug): array
    {
        return ['read', ...(self::NARROWER[$slug]['wordpress'] ?? [])];
    }

    public function __construct(private SettingsRepository $settings) {}

    public function activate(): void
    {
        $this->restoreKept();
        $administrator = get_role('administrator');
        // The one that is all of them: the rights follow from it (StaffRights), so a new right needs no upgrade.
        $administrator?->add_cap(Capability::MANAGE_SHOP);

        $manager = get_role(self::SHOP_MANAGER) ?? add_role(self::SHOP_MANAGER, 'Shop manager', ['read' => true]);
        if ($manager !== null) {
            // An editor's capabilities, or the least a manager needs where a site has removed the editor role.
            $editor = get_role('editor');
            $content = $editor === null ? ['read' => true, 'upload_files' => true] : $editor->capabilities;
            foreach (array_keys(array_filter($content)) as $capability) {
                $manager->add_cap($capability);
            }
            // Raw HTML in posts runs as script for everyone who views them: the site's administrators decide that.
            $manager->remove_cap('unfiltered_html');
            $manager->add_cap(Capability::MANAGE_SHOP);
        }

        foreach (self::NARROWER as $slug => $shipped) {
            // Made once: a role the owner changed since (Staff roles) stays as they left it.
            if (get_role($slug) !== null) {
                continue;
            }
            add_role($slug, $shipped['name'], self::asShipped($slug) ?? ['read' => true]);
        }
    }

    public function upgrade(?string $fromVersion): void
    {
        // A version may add roles; adding is idempotent.
        $this->activate();
    }

    public function deactivate(): void {}

    public function uninstall(): void
    {
        if ($this->settings->load()->removeDataOnUninstall) {
            delete_option(self::KEPT_OPTION);
        } else {
            update_option(self::KEPT_OPTION, self::narrowerAsTheyAre(), false);
        }
        foreach (wp_roles()->role_objects as $role) {
            foreach (array_filter(array_map(strval(...), array_keys($role->capabilities)), Capability::isStaff(...)) as $capability) {
                $role->remove_cap($capability);
            }
        }
        // The shop's own: those it ships, and those the owner made on Staff roles.
        foreach ([...self::shipped(), ...WordPressStaffRoles::made()] as $slug) {
            remove_role($slug);
        }
    }

    /**
     * The narrower roles as they are now, shipped and made, each by its name and what it holds of the allow-list
     * a narrower role may hold.
     *
     * @return array<string, array{name: string, capabilities: list<string>}>
     */
    private static function narrowerAsTheyAre(): array
    {
        $kept = [];
        foreach ([...array_keys(self::NARROWER), ...WordPressStaffRoles::made()] as $slug) {
            $role = get_role($slug);
            if ($role === null) {
                continue;
            }
            $held = array_keys(array_filter($role->capabilities, static fn(mixed $granted): bool => $granted === true));
            $kept[$slug] = ['name' => (string) (wp_roles()->role_names[$slug] ?? $slug), 'capabilities' => self::allowed($slug, array_map(strval(...), $held))];
        }

        return $kept;
    }

    /**
     * Makes again the roles an uninstall kept, those not there now; what the option holds is read as from outside:
     * only the shop's slugs, and of each only what a narrower role may hold.
     */
    private function restoreKept(): void
    {
        $kept = get_option(self::KEPT_OPTION);
        if (!\is_array($kept)) {
            return;
        }
        foreach ($kept as $slug => $role) {
            $slug = (string) $slug;
            $ours = isset(self::NARROWER[$slug]) || WordPressStaffRoles::isMade($slug);
            if (!$ours || get_role($slug) !== null || !\is_array($role) || !\is_string($role['name'] ?? null) || !\is_array($role['capabilities'] ?? null)) {
                continue;
            }
            $name = mb_substr(trim(sanitize_text_field($role['name'])), 0, 100);
            $capabilities = self::allowed($slug, array_values(array_filter($role['capabilities'], \is_string(...))));
            add_role($slug, $name === '' ? $slug : $name, array_fill_keys(['read', ...$capabilities], true));
        }
        delete_option(self::KEPT_OPTION);
    }

    /**
     * @param list<string> $held
     *
     * @return list<string> what of these a narrower role may hold: reading, what the shop ships it with of
     *                      WordPress, and the shop's rights and the add-ons'
     */
    private static function allowed(string $slug, array $held): array
    {
        return array_values(array_intersect($held, [...self::beside($slug), ...Capability::given($held), Capability::STAFF]));
    }
}
