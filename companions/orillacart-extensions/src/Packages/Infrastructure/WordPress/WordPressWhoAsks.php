<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Infrastructure\WordPress;

use OrillaCart\Extension\Limit\Limits;
use OrillaCart\Extension\Rest\Access;
use OrillaCartExtensions\Packages\Application\WhoAsks;

/**
 * The web request's caller, unless they work for the shop: jobs run from the command line or WP-Cron, never at the end of
 * a visitor's request, so a run there is the visitor's.
 */
final readonly class WordPressWhoAsks implements WhoAsks
{
    public function __construct(private Limits $limits, private string $sapi = \PHP_SAPI) {}

    public function visitor(): ?string
    {
        if ($this->sapi === 'cli' || wp_doing_cron()) {
            return null;
        }
        foreach (Access::cases() as $access) {
            if (!\in_array($access, [Access::Anyone, Access::Server, Access::Customer], true) && current_user_can((string) $access->capability())) {
                return null;
            }
        }

        return $this->limits->visitor();
    }
}
