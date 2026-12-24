<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Notifications\Application\Site;
use OrillaCart\Tests\Fixtures\Notifications\SiteContract;

/** The site as emails name it, as config/services.php wires it, to the same contract as the tests' (FakeSiteTest). */
final class WordPressSiteTest extends SiteContract
{
    /** @var list<int> */
    private array $posts = [];
    private ?int $userId = null;

    protected function tearDown(): void
    {
        foreach ($this->posts as $post) {
            wp_delete_post($post, true);
        }
        if ($this->userId !== null) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($this->userId);
        }
    }

    protected function site(): Site
    {
        return SiteWiring::get(Site::class);
    }

    protected function product(): int
    {
        $id = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Site contract lamp', 'post_status' => 'publish'], true);
        self::assertIsInt($id);
        $this->posts[] = $id;

        return $id;
    }

    protected function goneProduct(): int
    {
        $id = $this->product();
        wp_delete_post($id, true);

        return $id;
    }

    protected function picture(): int
    {
        $id = wp_insert_attachment(['post_title' => 'Site contract logo', 'post_mime_type' => 'image/png', 'post_status' => 'inherit'], 'site-contract.png');
        self::assertIsInt($id);
        $this->posts[] = $id;

        return $id;
    }

    protected function user(): array
    {
        $email = 'site-contract-' . bin2hex(random_bytes(4)) . '@mail-contract.org';
        $id = wp_insert_user(['user_login' => 'site-contract-' . bin2hex(random_bytes(4)), 'user_email' => $email, 'user_pass' => wp_generate_password()]);
        self::assertIsInt($id);
        $this->userId = $id;

        return [$id, $email];
    }
}
