<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Security\WordPressAuthorization;
use OrillaCart\Shared\Http\Security\Authorization;
use OrillaCart\Tests\Fixtures\Http\AuthorizationContract;

/** Who the request is as WordPress answers, with the shop's rights hooked in, to the same contract as the tests' (FakeAuthorizationTest). */
final class WordPressAuthorizationTest extends AuthorizationContract
{
    /** @var list<int> */
    private array $users = [];

    protected function tearDown(): void
    {
        wp_set_current_user(0);
        require_once ABSPATH . 'wp-admin/includes/user.php';
        foreach ($this->users as $user) {
            wp_delete_user($user);
        }
    }

    protected function authorization(): Authorization
    {
        return new WordPressAuthorization();
    }

    protected function asVisitor(): void
    {
        wp_set_current_user(0);
    }

    protected function asUser(array $capabilities): int
    {
        $id = wp_insert_user(['user_login' => 'contract_auth_' . bin2hex(random_bytes(4)), 'user_pass' => wp_generate_password(), 'role' => '']);
        self::assertIsInt($id);
        $this->users[] = $id;
        $user = new \WP_User($id);
        foreach ($capabilities as $capability) {
            $user->add_cap($capability);
        }
        wp_set_current_user($id);

        return $id;
    }
}
