<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Security\WordPressStaffRoles;
use OrillaCart\Shared\Users\StaffRoleStore;
use OrillaCart\Tests\Fixtures\Shared\StaffRoleStoreContract;

/** The shop's staff roles as WordPress keeps and changes them, to the same contract as the tests' (InMemoryStaffRoleStoreTest). */
final class WordPressStaffRoleStoreTest extends StaffRoleStoreContract
{
    /** @var list<int> */
    private array $users = [];

    protected function setUp(): void
    {
        $this->clean();
    }

    protected function tearDown(): void
    {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        foreach ($this->users as $user) {
            wp_delete_user($user);
        }
        $this->clean();
    }

    protected function store(): StaffRoleStore
    {
        return new WordPressStaffRoles();
    }

    protected function heldByOne(string $slug): void
    {
        $id = wp_insert_user(['user_login' => 'contract_role_' . bin2hex(random_bytes(4)), 'user_pass' => wp_generate_password(), 'role' => $slug]);
        self::assertIsInt($id);
        $this->users[] = $id;
    }

    /** The roles the test made taken away, and the order desk as the shop ships it. */
    private function clean(): void
    {
        foreach (WordPressStaffRoles::made() as $slug) {
            if (str_starts_with((string) (wp_roles()->role_names[$slug] ?? ''), 'Contract ')) {
                remove_role($slug);
            }
        }
        new WordPressStaffRoles()->restore(self::ORDER_DESK);
    }
}
