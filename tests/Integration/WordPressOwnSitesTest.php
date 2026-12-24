<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\WordPress\Extensions\WordPressOwnSites;
use OrillaCart\Shared\View\OwnSites;
use OrillaCart\Tests\Fixtures\View\OwnSitesContract;

/** The site's side, as config/services.php wires it, to the same contract as the tests' (FakeOwnSitesTest). */
final class WordPressOwnSitesTest extends OwnSitesContract
{
    protected function own(): OwnSites
    {
        return SiteWiring::get(OwnSites::class);
    }

    public function testAPictureMovedToAnotherHostAndALanguagesDomainAreTheShops(): void
    {
        self::assertFalse(new WordPressOwnSites()->has('cdn.example'));

        $id = wp_insert_attachment(['post_mime_type' => 'image/png', 'post_title' => 'Moved'], 'moved.png');
        $cdn = static fn(string $url, int $of): string => $of === $id ? 'https://CDN.example/moved.png' : $url;
        $domain = static fn(array $hosts): array => [...$hosts, 'shop.example.bg'];
        add_filter('wp_get_attachment_url', $cdn, 10, 2);
        add_filter('allowed_redirect_hosts', $domain);
        try {
            $own = new WordPressOwnSites();
            self::assertTrue($own->has('cdn.example'));
            self::assertTrue($own->has('shop.example.bg'));
        } finally {
            remove_filter('wp_get_attachment_url', $cdn);
            remove_filter('allowed_redirect_hosts', $domain);
            wp_delete_attachment($id, true);
        }
    }
}
