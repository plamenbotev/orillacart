<?php

declare(strict_types=1);

namespace OrillaCart\Shared\WordPress;

use OrillaCart\Shared\Http\RedirectTargets;

/** The site's own addresses, as WordPress lets a redirect go to them. */
final readonly class WordPressRedirectTargets implements RedirectTargets
{
    public function sameSite(string $url): ?string
    {
        $safe = $url === '' ? '' : wp_validate_redirect(wp_sanitize_redirect($url), '');

        return $safe === '' ? null : $safe;
    }
}
