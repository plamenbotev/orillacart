<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Reviews\Domain\ReviewStore;
use OrillaCart\Reviews\Infrastructure\WordPress\CommentReviewStore;
use OrillaCart\Tests\Fixtures\Reviews\ReviewStoreContract;

/** The reviews as the site's comments keep them, to the same contract as the tests' (InMemoryReviewStoreTest). */
final class CommentReviewStoreTest extends ReviewStoreContract
{
    use ContractInMySql;

    private const array OPTIONS = ['comment_moderation', 'comment_previously_approved', 'comment_registration'];

    /** @var array<string, mixed> */
    private array $before = [];
    /** @var list<int> */
    private array $posts = [];
    /** @var list<int> */
    private array $users = [];

    protected function setUp(): void
    {
        foreach (self::OPTIONS as $option) {
            $this->before[$option] = get_option($option);
            // As Settings → Discussion saves them: nothing held, anyone may write.
            update_option($option, '0');
        }
        // Reviews written within a second are a flood to WordPress.
        add_filter('comment_flood_filter', '__return_false', 20);
    }

    protected function tearDown(): void
    {
        foreach ($this->posts as $post) {
            // Its comments and their meta go with it.
            wp_delete_post($post, true);
        }
        require_once ABSPATH . 'wp-admin/includes/user.php';
        foreach ($this->users as $user) {
            wp_delete_user($user);
        }
        foreach ($this->before as $option => $value) {
            $value === false ? delete_option($option) : update_option($option, $value);
        }
        remove_filter('comment_flood_filter', '__return_false', 20);
    }

    protected function reviews(): ReviewStore
    {
        return new CommentReviewStore($this->entities());
    }

    protected function product(bool $published = true, bool $open = true, bool $password = false): int
    {
        $id = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Contract 1160 product', 'post_status' => $published ? 'publish' : 'draft', 'comment_status' => $open ? 'open' : 'closed', 'post_password' => $password ? 'secret' : '']);
        self::assertIsInt($id);
        $this->posts[] = $id;

        return $id;
    }

    protected function holdNewReviews(): void
    {
        update_option('comment_moderation', '1');
    }

    protected function requireLogin(): void
    {
        update_option('comment_registration', '1');
    }

    protected function account(string $email): int
    {
        $id = wp_insert_user(['user_login' => 'contract1160' . bin2hex(random_bytes(4)), 'user_email' => $email, 'user_pass' => bin2hex(random_bytes(16))]);
        self::assertIsInt($id);
        $this->users[] = $id;

        return $id;
    }
}
