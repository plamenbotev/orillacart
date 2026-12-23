<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

use OrillaCart\Catalog\Application\ProductTranslations;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductCategoryTaxonomy;
use OrillaCart\Catalog\Infrastructure\WordPress\Content\ProductPostType;
use OrillaCart\Extension\Storefront\Page;
use OrillaCart\Settings\Application\LegalSettingsService;

/** The page a request shows, as add-ons ask for it (design 84, PLAN 1309); the one owner of which pages are private. */
final readonly class ShownPage implements Page
{
    private const string CHECKOUT = 'orillacart/checkout';
    /** The shop's blocks that ask for an address, a payment or a password, wherever the owner put them. */
    private const array PRIVATE_BLOCKS = [self::CHECKOUT, 'orillacart/account', 'orillacart/withdrawal'];
    /** The shop's links that open something of one person's, on whatever page they land. */
    private const array PRIVATE_LINKS = [
        StorefrontOrderLinks::RECEIPT_QUERY,
        StorefrontOrderLinks::LOOKUP_QUERY,
        StorefrontAccountLinks::CONFIRM_QUERY,
        StorefrontEmailConfirmationLinks::QUERY,
        StorefrontWithdrawalLinks::QUERY,
    ];
    /** A synced pattern in a post's content, by the post that holds its blocks. */
    private const string PATTERN = '/<!-- wp:(?:core\/)?block \{.*?"ref":(\d+)/s';

    public function __construct(
        private ShopLinks $links,
        private LegalSettingsService $legal,
        private ProductTranslations $products,
    ) {}

    public function product(): ?int
    {
        return self::isKnown() && is_singular(ProductPostType::NAME) ? $this->products->original(get_queried_object_id()) : null;
    }

    public function category(): ?int
    {
        return self::isKnown() && is_tax(ProductCategoryTaxonomy::NAME) ? get_queried_object_id() : null;
    }

    public function isPrivate(): bool
    {
        if (!self::isKnown() || self::isOpenedByLink()) {
            return true;
        }
        $shown = get_queried_object();

        return $this->links->isPage('checkout')
            || $this->links->isPage('account')
            || $this->links->isShown($this->legal->current()->withdrawalForm)
            || ($shown instanceof \WP_Post && self::holds(self::PRIVATE_BLOCKS, $shown->post_content));
    }

    public function isCheckout(): bool
    {
        if (!self::isKnown() || self::isOpenedByLink()) {
            return false;
        }
        $shown = get_queried_object();
        $content = $shown instanceof \WP_Post ? $shown->post_content : '';

        return ($this->links->isPage('checkout') || self::holds([self::CHECKOUT], $content))
            && !$this->links->isPage('account')
            && !$this->links->isShown($this->legal->current()->withdrawalForm)
            && !self::holds(array_values(array_diff(self::PRIVATE_BLOCKS, [self::CHECKOUT])), $content);
    }

    /** Whether a link of the shop's to something of one person's opened the page. */
    private static function isOpenedByLink(): bool
    {
        return array_any(self::PRIVATE_LINKS, static fn(string $query): bool => isset($_GET[$query])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only
    }

    /** Whether WordPress has asked for the page's posts yet: before, and in the admin and the REST API, no page is shown. */
    private static function isKnown(): bool
    {
        $query = $GLOBALS['wp_query'] ?? null;

        return !is_admin() && $query instanceof \WP_Query && isset($query->query);
    }

    /**
     * @param list<string> $blocks any of these
     * @param list<int>    $within the synced patterns this content is in, so one that holds itself ends
     */
    private static function holds(array $blocks, string $content, array $within = []): bool
    {
        if (array_any($blocks, static fn(string $block): bool => has_block($block, $content))) {
            return true;
        }
        preg_match_all(self::PATTERN, $content, $found);
        foreach (array_diff(array_map(intval(...), $found[1]), $within) as $id) {
            $pattern = get_post($id);
            if ($pattern instanceof \WP_Post && self::holds($blocks, $pattern->post_content, [...$within, $id])) {
                return true;
            }
        }

        return false;
    }
}
