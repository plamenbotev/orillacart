<?php

declare(strict_types=1);

namespace OrillaCart\Customers\Infrastructure\WordPress;

use OrillaCart\Customers\Application\Accounts;
use OrillaCart\Customers\Application\AddressBook;
use OrillaCart\Customers\Application\Dto\CustomerRecord;
use OrillaCart\Customers\Domain\CustomerSettings;
use OrillaCart\Customers\Domain\CustomerSettingsRepository;
use OrillaCart\Geography\Application\Dto\AddressData;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\Lifecycle\LifecycleListener;
use OrillaCart\Shared\Lifecycle\RemovesShopData;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Customers are WordPress users. Those who made their account at checkout have the shop's customer role;
 * anyone logged in has an account with an address book, kept in user meta. A user is one across a network while
 * each shop of it is their own, so the meta is keyed per site with the site's table prefix, as WordPress keys
 * the roles: a shopper's address book, wishlist and cart-reminder choice at one shop are not seen at another,
 * and one shop's uninstall or erasure leaves the others' alone.
 */
final readonly class WordPressAccounts implements Accounts, LifecycleListener, RemovesShopData
{
    public const string ROLE = CustomerSettings::CUSTOMER_ROLE;
    /**
     * All a customer may hold: reading, which lets them into their account (and level_0, WordPress's old word for
     * it). An allow-list: a role or a user that holds anything else has some work on the site or in the shop (an
     * editor, the shop's own staff, another plugin's role), and is never a customer: the customers' routes read and
     * change the accounts of customers only.
     */
    private const array READING = ['read', 'level_0'];
    /** The meta's names, each behind the site's prefix: see key(). */
    public const string ADDRESSES = 'orillacart_addresses';
    public const string NO_CART_REMINDERS = 'orillacart_no_cart_reminders';
    public const string WISHLIST = 'orillacart_wishlist';
    /** Made to try the shop out (design 62). */
    public const string TEST = 'orillacart_test';

    public function __construct(
        private NormalizerInterface $normalizer,
        private DenormalizerInterface $denormalizer,
        private CustomerSettingsRepository $settings,
    ) {}

    public function find(int $id): ?CustomerRecord
    {
        $user = get_userdata($id);

        return $user instanceof \WP_User ? $this->record($user) : null;
    }

    public function isShopCustomer(int $id): bool
    {
        $user = get_userdata($id);
        if (!$user instanceof \WP_User || (is_multisite() && !is_user_member_of_blog($id))) {
            return false;
        }
        // What the user holds themselves counts too, not only their roles: a right given to one person by hand.
        if (is_super_admin($id) || !self::onlyReads($user->allcaps, array_values($user->roles))) {
            return false;
        }

        return CustomerSettings::areCustomers(array_values($user->roles), $this->customerRoles());
    }

    /**
     * Whether whoever holds these only reads.
     *
     * @param array<array-key, mixed> $capabilities as WordPress keeps them: each with whether it is granted
     * @param list<string>            $roles        a user's roles, which WordPress lists among their capabilities
     */
    private static function onlyReads(array $capabilities, array $roles = []): bool
    {
        foreach ($capabilities as $capability => $granted) {
            if ($granted !== false && !\in_array((string) $capability, [...self::READING, ...$roles], true)) {
                return false;
            }
        }

        return true;
    }

    public function availableRoles(): array
    {
        $available = [];
        foreach (wp_roles()->roles as $name => $role) {
            $capabilities = \is_array($role['capabilities'] ?? null) ? $role['capabilities'] : [];
            if (!self::onlyReads($capabilities)) {
                continue;
            }
            $available[(string) $name] = translate_user_role(\is_string($role['name'] ?? null) ? $role['name'] : (string) $name);
        }

        return $available;
    }

    /**
     * The roles whose users are the shop's customers: the ones the shop chose among those the site has and that
     * manage nothing, which a site's code may change through the `orillacart_customer_roles` filter. The shop's
     * own customer role is always one.
     *
     * @return list<string>
     */
    private function customerRoles(): array
    {
        $available = $this->availableRoles();
        $chosen = apply_filters('orillacart_customer_roles', $this->settings->load()->roles);
        $roles = array_filter(\is_array($chosen) ? $chosen : [], static fn(mixed $role): bool => \is_string($role) && isset($available[$role]));

        return array_values(array_unique([self::ROLE, ...$roles]));
    }

    public function isRegistered(string $email): bool
    {
        $id = email_exists($email);

        return \is_int($id) && (!is_multisite() || is_user_member_of_blog($id));
    }

    public function onNetwork(): bool
    {
        return is_multisite();
    }

    public function elsewhere(string $email): ?int
    {
        $id = email_exists($email);

        return \is_int($id) && is_multisite() && !is_user_member_of_blog($id) ? $id : null;
    }

    public function join(int $id): void
    {
        $joined = add_user_to_blog(get_current_blog_id(), $id, self::ROLE);
        if ($joined instanceof \WP_Error) {
            throw new RuleViolation($joined->get_error_message(), 'orillacart_registration_failed');
        }
    }

    public function idOf(string $email): ?int
    {
        $id = email_exists($email);

        return \is_int($id) ? $id : null;
    }

    public function register(string $email, #[\SensitiveParameter] string $password, string $firstName, string $lastName): int
    {
        // Not the email's first part: a username is public (author pages, comments) and would give the address away.
        do {
            $login = 'customer-' . bin2hex(random_bytes(5));
        } while (username_exists($login) !== false);
        $id = wp_insert_user([
            'user_login' => $login,
            'user_email' => $email,
            'user_pass' => $password,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'display_name' => trim("{$firstName} {$lastName}"),
            'role' => self::ROLE,
        ]);
        if ($id instanceof \WP_Error) {
            throw new RuleViolation($id->get_error_message(), 'orillacart_registration_failed');
        }

        return $id;
    }

    public function logIn(int $id): void
    {
        wp_set_current_user($id);
        wp_set_auth_cookie($id, true, is_ssl());
    }

    public function saveAddresses(int $id, AddressBook $addresses): void
    {
        if ($addresses->addresses === []) {
            delete_user_meta($id, self::key(self::ADDRESSES));

            return;
        }
        update_user_meta($id, self::key(self::ADDRESSES), [
            'addresses' => array_map(fn(AddressData $address): mixed => $this->normalizer->normalize($address, 'json'), $addresses->addresses),
            'billing' => $addresses->billingId,
            'shipping' => $addresses->shippingId,
        ]);
    }

    public function saveCartReminders(int $id, bool $on): void
    {
        if ($on) {
            delete_user_meta($id, self::key(self::NO_CART_REMINDERS));
        } else {
            update_user_meta($id, self::key(self::NO_CART_REMINDERS), '1');
        }
    }

    public function wishlist(int $id): array
    {
        $stored = get_user_meta($id, self::key(self::WISHLIST), true);

        return \is_array($stored) ? array_values(array_filter(array_map(static fn(mixed $productId): int => is_numeric($productId) ? (int) $productId : 0, $stored), static fn(int $productId): bool => $productId > 0)) : [];
    }

    public function saveWishlist(int $id, array $productIds): void
    {
        if ($productIds === []) {
            delete_user_meta($id, self::key(self::WISHLIST));
        } else {
            update_user_meta($id, self::key(self::WISHLIST), $productIds);
        }
    }

    public function markTest(int $id): void
    {
        update_user_meta($id, self::key(self::TEST), '1');
    }

    public function isTestEmail(string $email): bool
    {
        $id = email_exists($email);

        return \is_int($id) && get_user_meta($id, self::key(self::TEST), true) === '1';
    }

    public function testIds(): array
    {
        $ids = get_users(['meta_key' => self::key(self::TEST), 'meta_value' => '1', 'fields' => 'ID', 'blog_id' => 0, 'number' => -1]);

        return array_values(array_map(static fn(mixed $id): int => is_numeric($id) ? (int) $id : 0, $ids));
    }

    public function remove(int $id): void
    {
        $current = get_current_user_id();
        $reassign = $current > 0 && $current !== $id ? $current : null;
        if (is_multisite()) {
            remove_user_from_blog($id, get_current_blog_id(), $reassign ?? 0);

            return;
        }
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($id, $reassign);
    }

    public function search(?string $text, int $offset, int $limit): array
    {
        $roles = $this->customerRoles();
        $query = new \WP_User_Query(array_filter([
            // Every role of a customer is a customers' role: whoever also has another is left out, as isShopCustomer() does.
            'role__in' => $roles,
            'role__not_in' => array_values(array_diff(array_map(strval(...), array_keys(wp_roles()->roles)), $roles)),
            // The id after the day: accounts made in the same second keep one order from page to page.
            'orderby' => ['registered' => 'DESC', 'ID' => 'DESC'],
            'number' => $limit,
            'offset' => $offset,
            'count_total' => true,
            'search' => $text === null ? null : '*' . $text . '*',
            'search_columns' => $text === null ? null : ['user_email', 'user_login', 'display_name'],
        ], static fn(mixed $value): bool => $value !== null));

        $users = array_values(array_filter($query->get_results(), static fn(mixed $user): bool => $user instanceof \WP_User));

        return [array_map($this->record(...), $users), $query->get_total()];
    }

    public function activate(): void
    {
        if (get_role(self::ROLE) === null) {
            add_role(self::ROLE, 'Shop customer', ['read' => true]);
        }
    }

    public function upgrade(?string $fromVersion): void
    {
        $this->activate();
    }

    public function deactivate(): void {}

    public function uninstall(): void
    {
        // Customers keep their WordPress accounts and every other role they have (a forum's, an editor's); only the
        // shop's role goes, and one left with no role at all is a subscriber, so the account still works.
        foreach (get_users(['role' => self::ROLE]) as $user) {
            if ($user instanceof \WP_User) {
                $user->remove_role(self::ROLE);
                if ($user->roles === []) {
                    $user->add_role('subscriber');
                }
            }
        }
        remove_role(self::ROLE);
        // The shop's data about them goes.
        delete_metadata('user', 0, self::key(self::ADDRESSES), '', true);
        delete_metadata('user', 0, self::key(self::NO_CART_REMINDERS), '', true);
        delete_metadata('user', 0, self::key(self::WISHLIST), '', true);
        delete_metadata('user', 0, self::key(self::TEST), '', true);
    }

    /**
     * A meta key of this site's: the name behind the site's table prefix (wp_ on a single site, wp_3_ on the
     * third site of a network), the way WordPress keys a user's roles.
     */
    public static function key(string $name): string
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        \assert($wpdb instanceof \wpdb);

        return $wpdb->get_blog_prefix() . $name;
    }

    private function record(\WP_User $user): CustomerRecord
    {
        return new CustomerRecord(
            $user->ID,
            $user->user_email,
            $user->first_name,
            $user->last_name,
            (string) mysql2date(\DATE_ATOM, $user->user_registered, false),
            $this->addressBook($user->ID),
            get_user_meta($user->ID, self::key(self::NO_CART_REMINDERS), true) !== '1',
            \is_string($user->locale) && $user->locale !== '' ? $user->locale : null,
            get_user_meta($user->ID, self::key(self::TEST), true) === '1',
        );
    }

    /** The saved address book; an address that no longer reads is left out. */
    private function addressBook(int $id): AddressBook
    {
        $saved = get_user_meta($id, self::key(self::ADDRESSES), true);
        if (!\is_array($saved) || !\is_array($saved['addresses'] ?? null)) {
            return new AddressBook();
        }
        $addresses = [];
        foreach ($saved['addresses'] as $addressId => $address) {
            try {
                $address = \is_array($address) ? $this->denormalizer->denormalize($address, AddressData::class, 'json') : null;
            } catch (\Throwable) {
                continue;
            }
            if ($address instanceof AddressData) {
                $addresses[(string) $addressId] = $address;
            }
        }
        $id = static fn(mixed $addressId): ?string => \is_string($addressId) ? $addressId : null;

        return AddressBook::stored($addresses, $id($saved['billing'] ?? null), $id($saved['shipping'] ?? null));
    }
}
