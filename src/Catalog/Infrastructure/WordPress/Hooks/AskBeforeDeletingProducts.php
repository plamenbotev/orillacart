<?php

declare(strict_types=1);

namespace OrillaCart\Catalog\Infrastructure\WordPress\Hooks;

use OrillaCart\Catalog\Application\ProductService;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Shared\Domain\RuleViolation;
use OrillaCart\Shared\I18n\Translations;
use OrillaCart\Shared\WordPress\AsHook;

/**
 * Whether a product may be deleted for good (design 84), asked where WordPress lets a deletion be stopped, so every way
 * to it passes here: its screens, its REST API, WP-CLI, and the daily emptying of its trash, which leaves a refused
 * product there and goes on with the next. Whoever deletes it is told why not, where WordPress would only say it failed.
 */
#[AsHook('pre_delete_post', method: 'deleting', filter: true, arguments: 2)]
#[AsHook('rest_request_after_callbacks', method: 'answered', filter: true, arguments: 3)]
final class AskBeforeDeletingProducts
{
    private static bool $asks = true;
    /** @var array{int, RuleViolation}|null the last product that stayed, and why */
    private ?array $refused = null;

    public function __construct(
        private readonly ProductService $products,
        private readonly Translations $translations,
    ) {}

    /**
     * Deletes without asking, for what the shop made itself and takes back: a product it could not finish, sample data.
     *
     * @param \Closure(): mixed $delete
     *
     * @param-immediately-invoked-callable $delete
     */
    public static function unasked(\Closure $delete): void
    {
        $asked = self::$asks;
        self::$asks = false;
        try {
            $delete();
        } finally {
            self::$asks = $asked;
        }
    }

    public function deleting(mixed $stopped, \WP_Post $post): mixed
    {
        if ($stopped !== null || !self::$asks || $post->post_type !== ProductPostType::NAME) {
            return $stopped;
        }
        try {
            $this->products->mayDelete($post->ID);
        } catch (RuleViolation $e) {
            $this->refused = [$post->ID, $e];
            if (self::onThePostsScreens()) {
                /* translators: 1: a product's name 2: why it stays */
                wp_die(esc_html(\sprintf(__('“%1$s” was not deleted. %2$s', 'orillacart'), $post->post_title, $this->translations->text($e->text))), '', ['response' => 422, 'back_link' => true]);
            }

            return false;
        }

        return null;
    }

    /** WordPress's REST API says only that the post cannot be deleted. */
    public function answered(mixed $answer, mixed $handler, \WP_REST_Request $request): mixed
    {
        [$id, $refusal] = $this->refused ?? [0, null];
        if ($refusal === null || !$answer instanceof \WP_Error || $answer->get_error_code() !== 'rest_cannot_delete' || !is_numeric($request['id']) || (int) $request['id'] !== $id) {
            return $answer;
        }

        return new \WP_Error($refusal->errorCode, $this->translations->text($refusal->text), ['status' => 422]);
    }

    /** The screens that end with an error page of WordPress's own when a post is not deleted. */
    private static function onThePostsScreens(): bool
    {
        global $pagenow;

        return is_admin() && !wp_doing_ajax() && !wp_doing_cron() && \in_array($pagenow, ['post.php', 'edit.php'], true);
    }
}
