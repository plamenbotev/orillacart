<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Integrations\Application\Dto\AuthenticatedKey;
use OrillaCart\Integrations\Domain\ApiKeyScope;
use OrillaCart\Integrations\Infrastructure\WordPress\ApiKeyRequest;
use OrillaCart\Platform\WordPress\Security\WordPressCsrfProtection;
use OrillaCart\Shared\Http\Security\CsrfProtection;
use OrillaCart\Tests\Fixtures\Http\CsrfProtectionContract;
use OrillaCart\Tests\Fixtures\Shared\FixedStaffRoles;

/** WordPress's nonces as the shop makes them, to the same contract as the tests' (FakeCsrfProtectionTest). */
final class WordPressCsrfProtectionTest extends CsrfProtectionContract
{
    /** @var list<int> */
    private array $users = [];
    private ?ApiKeyRequest $key = null;

    protected function tearDown(): void
    {
        wp_set_current_user(0);
        require_once ABSPATH . 'wp-admin/includes/user.php';
        foreach ($this->users as $user) {
            wp_delete_user($user);
        }
    }

    protected function csrf(): CsrfProtection
    {
        return new WordPressCsrfProtection($this->key ??= new ApiKeyRequest(new FixedStaffRoles()));
    }

    protected function asVisitor(): void
    {
        wp_set_current_user(0);
    }

    protected function asUser(): int
    {
        $id = wp_insert_user(['user_login' => 'contract_csrf_' . bin2hex(random_bytes(4)), 'user_pass' => wp_generate_password(), 'role' => 'subscriber']);
        self::assertIsInt($id);
        $this->users[] = $id;
        wp_set_current_user($id);

        return $id;
    }

    protected function withoutCookies(): void
    {
        $this->key ??= new ApiKeyRequest(new FixedStaffRoles());
        $this->key->key = new AuthenticatedKey(1, (int) get_current_user_id(), ApiKeyScope::Read);
    }

    protected function siteOrigin(): string
    {
        $home = parse_url(home_url());
        self::assertIsArray($home);

        return ($home['scheme'] ?? 'http') . '://' . ($home['host'] ?? '') . (isset($home['port']) ? ':' . $home['port'] : '');
    }
}
