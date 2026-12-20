<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

/**
 * Users of the site a contract's real side asks for (PLAN 1160): made with exactly the capabilities asked for and no
 * role, and deleted after the test with what WordPress keeps of them.
 */
trait ContractUsers
{
    /** @var list<int> */
    private array $contractUsers = [];

    /**
     * @param list<string> $capabilities held outright, besides none of a role
     */
    private function makeUser(string $name, array $capabilities = []): int
    {
        $id = wp_insert_user(['user_login' => 'contract1160' . bin2hex(random_bytes(4)), 'user_pass' => wp_generate_password(), 'display_name' => $name, 'role' => '']);
        self::assertIsInt($id);
        $this->contractUsers[] = $id;
        $user = get_userdata($id);
        self::assertInstanceOf(\WP_User::class, $user);
        foreach ($capabilities as $capability) {
            $user->add_cap($capability);
        }

        return $id;
    }

    /** A user that was there and is gone. */
    private function goneUser(): int
    {
        $id = $this->makeUser('Gone');
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($id);
        $this->contractUsers = array_values(array_diff($this->contractUsers, [$id]));

        return $id;
    }

    private function deleteUsers(): void
    {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        foreach ($this->contractUsers as $id) {
            wp_delete_user($id);
        }
        $this->contractUsers = [];
    }
}
