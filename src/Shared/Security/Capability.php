<?php

declare(strict_types=1);

namespace OrillaCart\Shared\Security;

/**
 * The WordPress capabilities the shop checks (design 78). The shop's work is divided into a few rights, most with
 * a way to look and a way to change; a role is made of them, and an API key has a role.
 *
 * MANAGE_SHOP is all of them: whoever holds it passes every check, so a route, a page or an add-on that names no
 * narrower right is a full manager's alone. Forgetting to name a right closes, never opens.
 */
final class Capability
{
    /** Everything in the shop's admin: every right below. Administrators get it on activation. */
    public const string MANAGE_SHOP = 'manage_orillacart';
    private const string PREFIX = 'orillacart_';

    /** Works in this shop: sees the Shop menu. Whoever holds any right below holds it. */
    public const string STAFF = 'orillacart_staff';

    /** Take, edit, ship and cancel orders; record returns; send invoices and order emails. */
    public const string ORDERS = 'orillacart_orders';
    public const string VIEW_ORDERS = 'orillacart_view_orders';

    /** Give money back: refunds, store credit, marking an order paid by hand. */
    public const string REFUNDS = 'orillacart_refunds';

    /** Edit, group and erase customers; looking shows their addresses and notes. */
    public const string CUSTOMERS = 'orillacart_customers';
    public const string VIEW_CUSTOMERS = 'orillacart_view_customers';

    /** Products, stock, price rules, attribute sets, filters, imports. */
    public const string CATALOG = 'orillacart_catalog';
    public const string VIEW_CATALOG = 'orillacart_view_catalog';

    /** Coupons, automatic discounts, gift cards. */
    public const string MARKETING = 'orillacart_marketing';
    public const string VIEW_MARKETING = 'orillacart_view_marketing';

    /** Home's figures and the reports: there is nothing to change. */
    public const string VIEW_REPORTS = 'orillacart_view_reports';

    /** Every settings tab, payment methods and their keys included; Status and background jobs. */
    public const string SETTINGS = 'orillacart_settings';
    public const string VIEW_SETTINGS = 'orillacart_view_settings';

    /** Extensions, API keys, webhooks, the assistant's setup. It runs code in the shop, so it amounts to all. */
    public const string EXTENSIONS = 'orillacart_extensions';
    public const string VIEW_EXTENSIONS = 'orillacart_view_extensions';

    /** A customer's own account: WordPress's "read", which every logged-in user has. */
    public const string ACCOUNT = 'read';

    /** The rights add-ons bring (extension API 41), each by its name; the shop knows them by their shape. */
    private const string ADDED = 'orillacart_addon_';

    /** What holding a right also gives: changing includes looking. */
    private const array GIVES = [
        self::ORDERS => [self::VIEW_ORDERS],
        self::REFUNDS => [self::VIEW_ORDERS],
        self::CUSTOMERS => [self::VIEW_CUSTOMERS],
        self::CATALOG => [self::VIEW_CATALOG],
        self::MARKETING => [self::VIEW_MARKETING],
        self::SETTINGS => [self::VIEW_SETTINGS],
        self::EXTENSIONS => [self::VIEW_EXTENSIONS],
    ];

    /** @return list<string> the shop's own capabilities, which the plugin grants and removes */
    public static function all(): array
    {
        return [self::MANAGE_SHOP, self::STAFF, ...self::rights()];
    }

    /** The capability of an add-on's own right (Staff\StaffRight). */
    public static function added(string $name): string
    {
        return self::ADDED . $name;
    }

    /**
     * Whether it is an add-on's right. Known by its shape and not from the add-ons there now: a role keeps what it
     * was given while its add-on is off, and a right no add-on has opens nothing.
     */
    public static function isAdded(string $capability): bool
    {
        return preg_match('/^' . self::ADDED . '[a-z][a-z0-9_]{0,39}\z/', $capability) === 1;
    }

    /**
     * What of these a role is made of: the shop's rights and the add-ons', never everything, nor being staff, nor
     * anything of WordPress.
     *
     * @param list<string> $capabilities
     *
     * @return list<string>
     */
    public static function given(array $capabilities): array
    {
        return array_values(array_filter($capabilities, static fn(string $capability): bool => \in_array($capability, self::rights(), true) || self::isAdded($capability)));
    }

    /**
     * Whether whoever holds these holds this one: a full manager's gives every right of the add-ons', which no list
     * of theirs names.
     *
     * @param list<string> $held
     */
    public static function covers(array $held, string $capability): bool
    {
        return \in_array($capability, $held, true) || (self::isAdded($capability) && \in_array(self::MANAGE_SHOP, $held, true));
    }

    /**
     * The right an add-on names by a word (`right: view_orders`), or null: an allow-list of the rights a role is
     * made of, so neither everything, nor being staff, nor anything of WordPress can be named.
     */
    public static function named(string $word): ?string
    {
        $right = self::PREFIX . $word;

        return \in_array($right, self::rights(), true) ? $right : null;
    }

    /** The word an add-on names the right by. */
    public static function word(string $right): string
    {
        return substr($right, \strlen(self::PREFIX));
    }

    /** @return list<string> the words of the rights, in their order */
    public static function words(): array
    {
        return array_map(self::word(...), self::rights());
    }

    /** @return list<string> the rights a role is made of, each way of changing before its way of looking */
    public static function rights(): array
    {
        return [
            self::ORDERS, self::VIEW_ORDERS, self::REFUNDS,
            self::CUSTOMERS, self::VIEW_CUSTOMERS,
            self::CATALOG, self::VIEW_CATALOG,
            self::MARKETING, self::VIEW_MARKETING,
            self::VIEW_REPORTS,
            self::SETTINGS, self::VIEW_SETTINGS,
            self::EXTENSIONS, self::VIEW_EXTENSIONS,
        ];
    }

    /** The right to change what this right looks at; null where there is nothing to change, or it is no such right. */
    public static function changing(string $looking): ?string
    {
        foreach (self::GIVES as $changing => $given) {
            // Refunds give looking at orders too, but an order is changed with the orders' right.
            if ($changing !== self::REFUNDS && \in_array($looking, $given, true)) {
                return $changing;
            }
        }

        return null;
    }

    /** Whether the capability is one of the shop's staff rights: not a customer's, not WordPress's. */
    public static function isStaff(string $capability): bool
    {
        return \in_array($capability, self::all(), true) || self::isAdded($capability);
    }

    /**
     * The shop's capabilities a holder of these has in effect: all of them for a full manager; looking with
     * changing; "works in this shop" with any. Only the shop's own are answered: WordPress's are not this class's.
     *
     * @param list<string> $held capabilities held outright
     *
     * @return list<string>
     */
    public static function held(array $held): array
    {
        $added = array_values(array_unique(array_filter($held, self::isAdded(...))));
        if (\in_array(self::MANAGE_SHOP, $held, true)) {
            return [...self::all(), ...$added];
        }
        $effective = [];
        foreach (self::rights() as $right) {
            if (\in_array($right, $held, true)) {
                $effective[$right] = true;
                foreach (self::GIVES[$right] ?? [] as $given) {
                    $effective[$given] = true;
                }
            }
        }
        $rights = [...array_values(array_intersect(self::rights(), array_keys($effective))), ...$added];

        return $rights !== [] || \in_array(self::STAFF, $held, true) ? [...$rights, self::STAFF] : [];
    }
}
