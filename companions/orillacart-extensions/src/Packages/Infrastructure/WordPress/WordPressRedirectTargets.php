<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress;

use OrillaCartExtensions\Packages\Application\RedirectTargets;

/** The site's own addresses as WordPress validates a redirect: a path, the home host, or an `allowed_redirect_hosts` host. */
final readonly class WordPressRedirectTargets implements RedirectTargets
{
    public function sameSite(string $url): ?string
    {
        $safe = $url === '' ? '' : wp_validate_redirect(wp_sanitize_redirect($url), '');

        return $safe === '' ? null : $safe;
    }

    public function isOwnHost(string $host): bool
    {
        return array_any([home_url(), site_url(), admin_url()], static fn(string $url): bool => strcasecmp((string) wp_parse_url($url, \PHP_URL_HOST), $host) === 0);
    }
}
