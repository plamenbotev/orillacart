<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Customers\Application\Accounts;
use OrillaCart\Customers\Domain\AccountMode;
use OrillaCart\Customers\Domain\CustomerSettings;
use OrillaCart\Customers\Infrastructure\WordPress\OptionCustomerSettingsRepository;
use OrillaCart\Customers\Infrastructure\WordPress\WordPressAccounts;
use OrillaCart\Platform\WordPress\Security\ShopCapabilities;
use OrillaCart\Shared\Security\Capability;
use OrillaCart\Tests\Fixtures\Customers\AccountsContract;
use Symfony\Component\PropertyInfo\Extractor\ReflectionExtractor;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;

/** The customer accounts as WordPress's users, made and deleted, to the same contract as the tests' (InMemoryAccountsTest). */
final class WordPressAccountsTest extends AccountsContract
{
    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        $this->clean();
    }

    protected function accounts(): Accounts
    {
        $serializer = new Serializer([new ObjectNormalizer(null, null, null, new ReflectionExtractor())]);

        return new WordPressAccounts($serializer, $serializer, new OptionCustomerSettingsRepository());
    }

    protected function staff(string $email): int
    {
        $id = wp_insert_user(['user_login' => 'staff-' . bin2hex(random_bytes(5)), 'user_email' => $email, 'user_pass' => wp_generate_password(24), 'role' => 'administrator']);
        self::assertIsInt($id);

        return $id;
    }

    public function testOnlyWhoeverReadsAloneIsACustomerWhateverTheShopWasToldOfTheirRole(): void
    {
        $accounts = $this->accounts();
        $was = get_option(OptionCustomerSettingsRepository::OPTION);
        try {
            // Told that authors and the shop's order desk are customers: they are not on offer, so they are not taken.
            new OptionCustomerSettingsRepository()->save(new CustomerSettings(AccountMode::Optional, true, [CustomerSettings::CUSTOMER_ROLE, 'author', ShopCapabilities::ORDER_DESK]));
            foreach (['author', ShopCapabilities::ORDER_DESK] as $role) {
                $id = wp_insert_user(['user_login' => 'works-' . bin2hex(random_bytes(5)), 'user_email' => self::EMAIL . $role . '@example.com', 'user_pass' => wp_generate_password(24), 'role' => $role]);
                self::assertIsInt($id);
                self::assertFalse($accounts->isShopCustomer($id), $role);
            }

            $id = $accounts->register(self::EMAIL . 'given@example.com', 'correct horse battery', 'Ann', 'Example');
            self::assertTrue($accounts->isShopCustomer($id));
            // A right given to the one person by hand: they work in the shop now.
            new \WP_User($id)->add_cap(Capability::VIEW_ORDERS);
            self::assertFalse($accounts->isShopCustomer($id), 'what the user holds themselves counts, not only their role');
        } finally {
            $was === false ? delete_option(OptionCustomerSettingsRepository::OPTION) : update_option(OptionCustomerSettingsRepository::OPTION, $was);
        }
    }

    /** Deletes the test's own users, with what WordPress keeps of them. */
    private function clean(): void
    {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        foreach (get_users(['search' => self::EMAIL . '*', 'search_columns' => ['user_email'], 'number' => -1]) as $user) {
            if ($user instanceof \WP_User) {
                wp_delete_user($user->ID);
            }
        }
    }
}
