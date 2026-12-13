<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Customers\Infrastructure\WordPress\WordPressAccounts;
use OrillaCart\Reviews\Infrastructure\WordPress\CommentReviewStore;
use OrillaCart\Reviews\Infrastructure\WordPress\OptionReviewSettingsRepository;

/**
 * Reviews in a real WordPress: comments of their own type with their stars, moderated by the site's discussion
 * settings, shown under the product's buying form instead of the theme's comments, which take none.
 */
final class ReviewsTest extends RestTestCase
{
    private int $lamp;
    /** @var array<string, mixed> */
    private array $options = [];
    private \Closure $limits;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['comment_moderation', 'comment_previously_approved', 'comment_registration', OptionReviewSettingsRepository::OPTION] as $option) {
            $this->options[$option] = get_option($option);
        }
        // As Settings → Discussion saves them: WordPress compares them as strings.
        update_option('comment_moderation', '0');
        update_option('comment_previously_approved', '0');
        update_option('comment_registration', '0');
        delete_option(OptionReviewSettingsRepository::OPTION);
        // Tests write more reviews an hour than a visitor may.
        $this->limits = static fn(array $limits): array => ['reviews' => [1000, 3600]] + $limits;
        add_filter('orillacart_rate_limits', $this->limits, 20);
        // Two reviews within a second are a flood to WordPress.
        add_filter('comment_flood_filter', '__return_false', 20);

        $this->actAs('administrator');
        $id = wp_insert_post(['post_type' => ProductPostType::NAME, 'post_title' => 'Brass lamp', 'post_status' => 'publish', 'comment_status' => 'open']);
        self::assertIsInt($id);
        $this->lamp = $id;
        self::assertSame(200, $this->request('PUT', "/products/{$id}", ['price' => '40', 'stock_mode' => 'always_available'], nonce: true)->get_status());
        wp_set_current_user(0);
    }

    protected function tearDown(): void
    {
        wp_delete_post($this->lamp, true);
        foreach ($this->options as $option => $value) {
            $value === false ? delete_option($option) : update_option($option, $value);
        }
        remove_filter('orillacart_rate_limits', $this->limits, 20);
        remove_filter('comment_flood_filter', '__return_false', 20);
        global $wpdb;
        \assert($wpdb instanceof \wpdb);
        $wpdb->query("DELETE FROM {$wpdb->prefix}orillacart_products");
        parent::tearDown();
    }

    public function testAGuestsReviewIsACommentWithItsStarsAndTheProductPageShowsIt(): void
    {
        $written = $this->request('POST', "/products/{$this->lamp}/reviews", ['rating' => 4, 'text' => "Warm light.\nGood for reading.", 'name' => 'Bob', 'email' => 'bob@example.com'], nonce: true);
        self::assertSame(201, $written->get_status(), (string) wp_json_encode($written->get_data()));
        self::assertSame(['held', null], [$this->data($written)['status'], $this->data($written)['review']], 'a guest is told the same whatever became of the review; it is out, as the comment below shows');

        $comments = get_comments(['post_id' => $this->lamp, 'type' => CommentReviewStore::TYPE]);
        self::assertIsArray($comments);
        self::assertCount(1, $comments);
        $comment = $comments[0];
        self::assertInstanceOf(\WP_Comment::class, $comment);
        self::assertSame(['Bob', 'bob@example.com', '4', '0'], [$comment->comment_author, $comment->comment_author_email, get_comment_meta((int) $comment->comment_ID, CommentReviewStore::RATING, true), get_comment_meta((int) $comment->comment_ID, CommentReviewStore::VERIFIED, true)]);

        $again = $this->request('POST', "/products/{$this->lamp}/reviews", ['rating' => 1, 'text' => 'Changed my mind.', 'name' => 'Bob', 'email' => 'bob@example.com'], nonce: true);
        // A guest is answered as one whose review waits: the answer does not tell which emails reviewed.
        self::assertSame([201, 'held', null], [$again->get_status(), $this->data($again)['status'], $this->data($again)['review']]);
        wp_spam_comment((int) $comment->comment_ID);
        $spammed = $this->request('POST', "/products/{$this->lamp}/reviews", ['rating' => 1, 'text' => 'Buy cheap watches.', 'name' => 'Bob', 'email' => 'bob@example.com'], nonce: true);
        self::assertSame([201, 'held'], [$spammed->get_status(), $this->data($spammed)['status']], 'marked spam, not a new reviewer');
        self::assertCount(1, get_comments(['post_id' => $this->lamp, 'type' => CommentReviewStore::TYPE, 'status' => ['approve', 'hold', 'spam']]), 'neither was kept');
        wp_unspam_comment((int) $comment->comment_ID);

        // The shop answers from the Comments screen.
        $this->actAs('administrator');
        wp_insert_comment(['comment_post_ID' => $this->lamp, 'comment_parent' => (int) $comment->comment_ID, 'comment_content' => 'Thank you, Bob!', 'comment_author' => 'The shop', 'comment_approved' => 1, 'user_id' => get_current_user_id()]);
        wp_set_current_user(0);

        $page = $this->data($this->request('GET', "/products/{$this->lamp}/reviews"));
        self::assertIsArray($page['rating']);
        self::assertSame(['4.0', 1], [$page['rating']['average'], $page['rating']['count']]);
        self::assertIsArray($page['reviews']);
        self::assertIsArray($page['reviews'][0]);
        $replies = $page['reviews'][0]['replies'];
        self::assertIsArray($replies);
        self::assertIsArray($replies[0]);
        self::assertSame('Thank you, Bob!', $replies[0]['text']);

        $html = $this->productPage();
        self::assertStringContainsString('id="reviews"', $html);
        self::assertStringContainsString('Warm light.<br />', $html, 'the words as written, their lines kept');
        self::assertStringContainsString('<strong class="orillacart-review__author">Bob</strong>', $html);
        self::assertStringContainsString('Thank you, Bob!', $html);
        self::assertStringContainsString('data-orillacart-review-form', $html, 'another visitor may review it too');
        self::assertStringContainsString('/templates/wordpress/no-comments.php', $this->productPage(static fn(): mixed => apply_filters('comments_template', 'comments.php')), 'the theme\'s comments do not show');
    }

    public function testACustomerWithoutANameIsSignedCustomerInTheSitesLanguage(): void
    {
        $id = $this->actAs(WordPressAccounts::ROLE);
        wp_update_user(['ID' => $id, 'first_name' => '', 'last_name' => '', 'user_email' => 'nameless@example.com']);

        $written = $this->request('POST', "/products/{$this->lamp}/reviews", ['rating' => 5, 'text' => 'Bright.'], nonce: true);
        self::assertSame(201, $written->get_status(), (string) wp_json_encode($written->get_data()));
        $comments = get_comments(['post_id' => $this->lamp, 'type' => CommentReviewStore::TYPE, 'user_id' => $id]);
        self::assertIsArray($comments);
        self::assertInstanceOf(\WP_Comment::class, $comments[0] ?? null);
        self::assertSame('Customer', $comments[0]->comment_author);
        wp_set_current_user(0);
    }

    public function testTheSitesDiscussionSettingsHoldReviewsAndMayAskGuestsToLogIn(): void
    {
        update_option('comment_moderation', '1');
        $held = $this->request('POST', "/products/{$this->lamp}/reviews", ['rating' => 5, 'text' => 'Lovely.', 'name' => 'Eve', 'email' => 'eve@example.com'], nonce: true);
        self::assertSame('held', $this->data($held)['status']);
        self::assertNull($this->data($held)['review'], 'answered as a guest whose email is an account\'s is: the two cannot be told apart');
        self::assertNull($this->data($this->request('GET', "/products/{$this->lamp}/reviews"))['rating'], 'a review waiting for approval counts for nothing');

        update_option('comment_registration', '1');
        $guest = $this->request('POST', "/products/{$this->lamp}/reviews", ['rating' => 5, 'text' => 'Lovely.', 'name' => 'Ann', 'email' => 'ann@example.com'], nonce: true);
        self::assertSame('orillacart_review_log_in', $this->data($guest)['code']);
        self::assertStringContainsString('Log in to review this product.', $this->productPage());
    }

    public function testTheShopMayTakeNoReviewsAndAProductMayCloseItsOwn(): void
    {
        wp_update_post(['ID' => $this->lamp, 'comment_status' => 'closed']);
        $closed = $this->request('POST', "/products/{$this->lamp}/reviews", ['rating' => 5, 'text' => 'Lovely.', 'name' => 'Eve', 'email' => 'eve@example.com'], nonce: true);
        self::assertSame('orillacart_reviews_closed', $this->data($closed)['code']);
        self::assertStringNotContainsString('id="reviews"', $this->productPage(), 'no reviews and none to take');

        wp_update_post(['ID' => $this->lamp, 'comment_status' => 'open']);
        $this->actAs('administrator');
        self::assertSame(200, $this->request('PUT', '/review-settings', ['policy' => 'off'], nonce: true)->get_status());
        wp_set_current_user(0);
        self::assertSame('orillacart_reviews_off', $this->data($this->request('POST', "/products/{$this->lamp}/reviews", ['rating' => 5, 'text' => 'Lovely.', 'name' => 'Eve', 'email' => 'eve@example.com'], nonce: true))['code']);
        self::assertStringNotContainsString('id="reviews"', $this->productPage());
    }

    public function testTheThemesCommentFormTakesNoCommentOnAProduct(): void
    {
        $died = static function (): \Closure {
            return static function (string $message): never {
                throw new \RuntimeException($message);
            };
        };
        add_filter('wp_die_handler', $died);
        $_SERVER['REMOTE_ADDR'] ??= '127.0.0.1';
        try {
            wp_handle_comment_submission(['comment_post_ID' => $this->lamp, 'comment' => 'A plain comment.', 'author' => 'Mallory', 'email' => 'mallory@example.com']);
            self::fail('the theme\'s form commented on a product');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('Review the product from its page.', $e->getMessage());
        } finally {
            remove_filter('wp_die_handler', $died);
        }
        self::assertSame(0, (int) get_comments(['post_id' => $this->lamp, 'count' => true]));
    }

    public function testOnlyWhoSpeaksForTheShopAnswersAReviewAndWordPressOwnApiTakesNoOtherCommentOnAProduct(): void
    {
        self::assertSame(201, $this->request('POST', "/products/{$this->lamp}/reviews", ['rating' => 2, 'text' => 'Flickers.', 'name' => 'Bob', 'email' => 'bob@example.com'], nonce: true)->get_status());
        $reviews = get_comments(['post_id' => $this->lamp, 'type' => CommentReviewStore::TYPE]);
        self::assertIsArray($reviews);
        self::assertInstanceOf(\WP_Comment::class, $reviews[0] ?? null);
        $review = (int) $reviews[0]->comment_ID;
        // WordPress's own route for comments, which the theme's form's filters never see.
        $comment = static function (array $params): \WP_REST_Response {
            $request = new \WP_REST_Request('POST', '/wp/v2/comments');
            $request->set_header('Content-Type', 'application/json');
            $request->set_body((string) wp_json_encode($params));

            return rest_do_request($request);
        };

        // A customer as they are: with an email, so WordPress's own checks pass and the shop's guard answers.
        $customer = wp_insert_user(['user_login' => 'reviews-customer-' . wp_generate_password(6, false), 'user_email' => 'reviews-customer-' . wp_generate_password(6, false) . '@example.com', 'user_pass' => wp_generate_password(), 'role' => WordPressAccounts::ROLE]);
        self::assertIsInt($customer);
        wp_set_current_user($customer);
        $posed = $comment(['post' => $this->lamp, 'parent' => $review, 'content' => 'We are sorry: here is a refund link.', 'author_name' => 'The shop', 'author_email' => 'shop@example.com']);
        self::assertSame(403, $posed->get_status(), (string) wp_json_encode($posed->get_data()));
        self::assertSame('orillacart_review_from_page', $this->data($posed)['code']);
        self::assertSame(403, $comment(['post' => $this->lamp, 'content' => 'A plain comment.'])->get_status(), 'nor a comment of its own');
        self::assertSame(1, (int) get_comments(['post_id' => $this->lamp, 'count' => true]), 'only the review');
        // However a comment got under the review, it is the shop's answer only from someone who speaks for the shop.
        wp_insert_comment(['comment_post_ID' => $this->lamp, 'comment_parent' => $review, 'comment_content' => 'Call this number for a refund.', 'comment_author' => 'The shop', 'comment_approved' => 1, 'user_id' => $customer]);
        wp_insert_comment(['comment_post_ID' => $this->lamp, 'comment_parent' => $review, 'comment_content' => 'Nobody wrote this.', 'comment_author' => 'The shop', 'comment_approved' => 1]);

        $manager = $this->actAs('administrator');
        // With an email, as WordPress's own route asks of who comments: the tests' users are made without one.
        self::assertSame($manager, wp_update_user(['ID' => $manager, 'user_email' => 'reviews-manager@example.com']));
        // Read again: WordPress keeps the current user as it was when set.
        wp_set_current_user(0);
        wp_set_current_user($manager);
        $answered = $comment(['post' => $this->lamp, 'parent' => $review, 'content' => 'A new lamp is on its way.']);
        self::assertSame(201, $answered->get_status(), (string) wp_json_encode($answered->get_data()));
        $answer = $this->data($answered)['id'];
        self::assertIsInt($answer);
        self::assertSame('1', get_comment_meta($answer, CommentReviewStore::SHOPS_ANSWER, true));
        wp_set_comment_status($answer, 'approve');
        self::assertSame(403, $comment(['post' => $this->lamp, 'content' => 'A plain comment.'])->get_status(), 'a manager answers reviews, and writes no comment of their own either');
        wp_set_current_user(0);

        $texts = function (): array {
            $page = $this->data($this->request('GET', "/products/{$this->lamp}/reviews"));
            self::assertIsArray($page['reviews']);
            self::assertIsArray($page['reviews'][0]);
            self::assertIsArray($page['reviews'][0]['replies']);

            return array_column($page['reviews'][0]['replies'], 'text');
        };
        self::assertSame(['A new lamp is on its way.'], $texts());
        self::assertStringNotContainsString('Call this number', $this->productPage());

        // The answer was the shop's when it was written: it stays one after its writer left the shop.
        $user = get_user_by('id', $manager);
        self::assertInstanceOf(\WP_User::class, $user);
        $user->set_role('subscriber');
        try {
            self::assertSame(['A new lamp is on its way.'], $texts());
        } finally {
            $user->set_role('administrator');
            require_once ABSPATH . 'wp-admin/includes/user.php';
            wp_delete_user($customer);
        }
    }

    public function testAProductThatIsNotPublishedOrHasAPasswordGivesAnEmptyPageOfReviewsAndTakesNone(): void
    {
        self::assertSame(201, $this->request('POST', "/products/{$this->lamp}/reviews", ['rating' => 4, 'text' => 'Warm light.', 'name' => 'Bob', 'email' => 'bob@example.com'], nonce: true)->get_status());
        $empty = ['rating' => null, 'reviews' => [], 'page' => 1, 'pages' => 1];
        self::assertNotSame($empty, $this->data($this->request('GET', "/products/{$this->lamp}/reviews")));

        foreach (['draft', 'private', 'trash'] as $status) {
            $status === 'trash' ? wp_trash_post($this->lamp) : wp_update_post(['ID' => $this->lamp, 'post_status' => $status]);
            self::assertSame($empty, $this->data($this->request('GET', "/products/{$this->lamp}/reviews")), $status);
            if ($status === 'trash') {
                wp_untrash_post($this->lamp);
            }
        }
        wp_update_post(['ID' => $this->lamp, 'post_status' => 'publish', 'post_password' => 'brass', 'comment_status' => 'open']);
        self::assertSame($empty, $this->data($this->request('GET', "/products/{$this->lamp}/reviews")), 'with a password');
        $written = $this->request('POST', "/products/{$this->lamp}/reviews", ['rating' => 1, 'text' => 'Never saw it.', 'name' => 'Eve', 'email' => 'eve@example.com'], nonce: true);
        self::assertSame([422, 'orillacart_reviews_closed'], [$written->get_status(), $this->data($written)['code']]);

        wp_update_post(['ID' => $this->lamp, 'post_password' => '']);
        self::assertNotSame($empty, $this->data($this->request('GET', "/products/{$this->lamp}/reviews")));
    }

    /**
     * The product's page, or what $render returns while WordPress shows it.
     *
     * @param (\Closure(): mixed)|null $render
     */
    private function productPage(?\Closure $render = null): string
    {
        global $wp_query, $wp_the_query, $post;
        $wp_query = new \WP_Query(['p' => $this->lamp, 'post_type' => ProductPostType::NAME]);
        $wp_the_query = $wp_query;
        $wp_query->the_post();
        try {
            $html = $render !== null ? $render() : apply_filters('the_content', '');
            self::assertIsString($html);

            return $html;
        } finally {
            wp_reset_postdata();
            $wp_query = $wp_the_query = new \WP_Query();
            $post = null;
        }
    }
}
