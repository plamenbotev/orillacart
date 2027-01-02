<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Languages\OneLanguage;
use OrillaCart\Settings\Domain\LegalPageFault;
use OrillaCart\Settings\Domain\LegalPageFaults;
use OrillaCart\Settings\Domain\LegalPart;
use OrillaCart\Storefront\Infrastructure\WordPress\ChosenLegalPages;
use OrillaCart\Storefront\Infrastructure\WordPress\OptionShopPagesRepository;
use OrillaCart\Tests\Fixtures\Settings\LegalPageFaultsContract;

/** The site's judge of legal pages, to the same contract as the tests' (InMemoryLegalPageFaultsTest). */
final class ChosenLegalPagesTest extends LegalPageFaultsContract
{
    private mixed $shopPages;
    private mixed $blog;
    /** @var list<int> */
    private array $made = [];

    protected function setUp(): void
    {
        $this->shopPages = get_option(OptionShopPagesRepository::OPTION);
        $this->blog = get_option('page_for_posts');
    }

    protected function tearDown(): void
    {
        $this->shopPages === false ? delete_option(OptionShopPagesRepository::OPTION) : update_option(OptionShopPagesRepository::OPTION, $this->shopPages);
        update_option('page_for_posts', $this->blog);
        foreach ($this->made as $post) {
            wp_delete_post($post, true);
        }
    }

    public function testTheBlogsPageIsInUse(): void
    {
        $page = $this->make('News');
        self::assertNull($this->faults()->of(LegalPart::Terms, $page));

        update_option('page_for_posts', $page);

        self::assertSame(LegalPageFault::InUse, $this->faults()->of(LegalPart::Terms, $page));
    }

    public function testTheFormMayBeInASyncedPattern(): void
    {
        $pattern = $this->make('Withdrawal form', '<!-- wp:orillacart/withdrawal /-->', 'wp_block');

        self::assertNull($this->faults()->of(LegalPart::WithdrawalForm, $this->make('Withdraw', "<!-- wp:block {\"ref\":{$pattern}} /-->")));
    }

    public function testTheSamplePageOnceWrittenIsAnyPage(): void
    {
        $page = $this->samplePage();
        wp_update_post(['ID' => $page, 'post_content' => 'Our terms.', 'post_name' => 'sample-page']);
        global $wpdb;
        self::assertInstanceOf(\wpdb::class, $wpdb);
        $wpdb->update($wpdb->posts, ['post_modified_gmt' => '2030-01-01 00:00:00', 'post_name' => 'sample-page'], ['ID' => $page]);
        clean_post_cache($page);

        self::assertNull($this->faults()->of(LegalPart::Terms, $page));
    }

    protected function faults(): LegalPageFaults
    {
        return new ChosenLegalPages(new OptionShopPagesRepository(), new OneLanguage());
    }

    protected function pageInUse(): int
    {
        $page = $this->make('Cart');
        update_option(OptionShopPagesRepository::OPTION, ['cart' => $page]);

        return $page;
    }

    protected function samplePage(): int
    {
        // The site may have the real one: WordPress would number the address of a second.
        $address = static fn(): string => 'sample-page';
        add_filter('wp_unique_post_slug', $address);
        $page = $this->make('Sample Page', 'This is an example page.');
        remove_filter('wp_unique_post_slug', $address);

        return $page;
    }

    protected function closedPages(): array
    {
        $secret = $this->make('Trade terms');
        wp_update_post(['ID' => $secret, 'post_password' => 'trade']);
        $draft = $this->make('Terms, not yet');
        wp_update_post(['ID' => $draft, 'post_status' => 'draft', 'post_password' => 'trade']);
        $private = $this->make('Staff handbook');
        wp_update_post(['ID' => $private, 'post_status' => 'private']);

        return [$secret, $draft, $private];
    }

    public function testADraftIsStillToBePublishedAndIsNotClosed(): void
    {
        $draft = $this->make('Terms, being written');
        wp_update_post(['ID' => $draft, 'post_status' => 'draft']);

        self::assertNull($this->faults()->of(LegalPart::Terms, $draft));
    }

    protected function pageWithForm(): int
    {
        return $this->make('Withdraw', '<!-- wp:orillacart/withdrawal /-->');
    }

    protected function pageWithoutForm(): int
    {
        return $this->make('Withdraw', '<!-- wp:paragraph --><p>Write to us.</p><!-- /wp:paragraph -->');
    }

    private function make(string $title, string $content = '', string $type = 'page'): int
    {
        $id = wp_insert_post(['post_type' => $type, 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $content], true);
        self::assertIsInt($id);
        $this->made[] = $id;

        return $id;
    }
}
