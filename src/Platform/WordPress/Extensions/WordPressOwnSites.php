<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

use OrillaCart\Shared\View\OwnSites;

/**
 * The site's own hosts: its pages', its files', those WordPress lets a redirect go to (a language on a domain of its
 * own, `allowed_redirect_hosts`), and the one its pictures are served from, which may be a CDN's.
 */
final class WordPressOwnSites implements OwnSites
{
    /** @var list<string>|null */
    private ?array $hosts = null;

    public function home(): string
    {
        return home_url('/');
    }

    public function has(string $host): bool
    {
        return \in_array($host, $this->hosts ??= $this->read(), true);
    }

    /** @return list<string> */
    private function read(): array
    {
        $urls = [home_url(), site_url(), plugins_url(), wp_upload_dir(null, false)['baseurl'], $this->picture()];
        $own = array_values(array_filter(array_map(static fn(string $url): mixed => wp_parse_url($url, \PHP_URL_HOST), $urls), \is_string(...)));
        $allowed = apply_filters('allowed_redirect_hosts', $own, '');

        return array_map(strtolower(...), [...$own, ...array_values(array_filter(\is_array($allowed) ? $allowed : [], \is_string(...)))]);
    }

    /** Where the newest file of the media library is: a plugin that moves them to a CDN says so only of a file. */
    private function picture(): string
    {
        $newest = get_posts(['post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => 1, 'fields' => 'ids']);
        $url = isset($newest[0]) && \is_int($newest[0]) ? wp_get_attachment_url($newest[0]) : false;

        return \is_string($url) ? $url : '';
    }
}
