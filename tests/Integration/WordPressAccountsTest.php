<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Customers\Application\Accounts;
use OrillaCart\Customers\Infrastructure\WordPress\OptionCustomerSettingsRepository;
use OrillaCart\Customers\Infrastructure\WordPress\WordPressAccounts;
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
