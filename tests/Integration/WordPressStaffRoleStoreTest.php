<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Security\WordPressStaffRoles;
use OrillaCart\Shared\Security\Capability;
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

    /** Removed and added again, a role is gone between the two writes: whoever holds it has no rights then. */
    public function testAChangeAndARestoreWriteTheRolesOnceAndTheRoleIsAlwaysThere(): void
    {
        $store = $this->store();
        $slug = $store->add('Contract packer', [Capability::ORDERS]);
        get_role($slug)?->add_cap('upload_files');
        $this->heldByOne($slug);
        $holder = array_last($this->users);
        self::assertIsInt($holder);

        $written = [];
        $note = static function (mixed $roles) use (&$written): mixed {
            $written[] = $roles;

            return $roles;
        };
        add_filter('pre_update_option_' . wp_roles()->role_key, $note);
        try {
            self::assertTrue($store->change($slug, 'Contract picker', [Capability::VIEW_REPORTS]));
            self::assertTrue($store->change(self::ORDER_DESK, 'Contract desk', [Capability::VIEW_REPORTS]));
            self::assertTrue($store->restore(self::ORDER_DESK));
        } finally {
            remove_filter('pre_update_option_' . wp_roles()->role_key, $note);
        }

        self::assertCount(3, $written, 'one write for each change');
        foreach ($written as $roles) {
            self::assertIsArray($roles);
            self::assertArrayHasKey($slug, $roles);
            self::assertArrayHasKey(self::ORDER_DESK, $roles);
        }
        $role = get_role($slug);
        self::assertNotNull($role);
        self::assertSame('Contract picker', wp_roles()->role_names[$slug] ?? null);
        self::assertTrue($role->has_cap('upload_files'), 'what it holds of WordPress stays');
        self::assertTrue($role->has_cap('read'));
        self::assertTrue($role->has_cap(Capability::VIEW_REPORTS));
        self::assertFalse($role->has_cap(Capability::ORDERS));
        // As the next request reads them: from what was stored, not from this request's objects.
        wp_roles()->for_site();
        self::assertSame('Contract picker', wp_roles()->role_names[$slug] ?? null);
        self::assertSame(['read', 'upload_files', Capability::VIEW_REPORTS], array_values(array_intersect(array_keys(array_filter(get_role($slug)->capabilities ?? [])), ['upload_files', 'read', Capability::VIEW_REPORTS, Capability::ORDERS])));
        clean_user_cache($holder);
        $user = new \WP_User($holder);
        self::assertSame([$slug], array_values($user->roles), 'its holders keep it');
        self::assertTrue($user->has_cap(Capability::VIEW_REPORTS));
        self::assertTrue($user->has_cap('upload_files'));
        self::assertFalse($user->has_cap(Capability::ORDERS));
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
