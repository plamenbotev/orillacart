<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress;

use OrillaCart\Settings\Domain\LegalPageFault;
use OrillaCart\Settings\Domain\LegalPageFaults;
use OrillaCart\Settings\Domain\LegalPart;
use OrillaCart\Shared\I18n\ContentLanguages;
use OrillaCart\Shared\WordPress\ReadablePage;
use OrillaCart\Storefront\Domain\ShopPagesRepository;
use OrillaCart\Storefront\Infrastructure\WordPress\Blocks\WithdrawalBlock;

/** What is wrong with a page chosen as one the law asks for, by what the site uses it for and what it holds. */
final readonly class ChosenLegalPages implements LegalPageFaults
{
    public function __construct(
        private ShopPagesRepository $pages,
        private ContentLanguages $languages,
    ) {}

    public function of(LegalPart $part, int $page): ?LegalPageFault
    {
        $post = get_post($page);
        if (!$post instanceof \WP_Post) {
            return null;
        }

        return match (true) {
            $this->inUse($page) => LegalPageFault::InUse,
            !ReadablePage::canBe($post) => LegalPageFault::Closed,
            self::isSample($post) => LegalPageFault::Sample,
            $part === LegalPart::WithdrawalForm && !HeldBlocks::any([WithdrawalBlock::name()], $post->post_content) => LegalPageFault::NoForm,
            default => null,
        };
    }

    /** The page, or its version in another language, is one of the shop's or the blog's. */
    private function inUse(int $page): bool
    {
        $shop = $this->pages->load();
        $blog = get_option('page_for_posts');
        $used = [$shop->shop, $shop->cart, $shop->checkout, $shop->account, is_numeric($blog) && (int) $blog > 0 ? (int) $blog : null];

        return array_intersect([$page, ...array_values($this->languages->postTranslations($page))], array_filter($used, \is_int(...))) !== [];
    }

    /** As WordPress makes it: under its address, in English or the site's language, and never saved since. */
    private static function isSample(\WP_Post $page): bool
    {
        return \in_array($page->post_name, ['sample-page', __('sample-page', 'default')], true) && $page->post_modified_gmt === $page->post_date_gmt;
    }
}
