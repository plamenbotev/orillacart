<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Infrastructure\WordPress;

use OrillaCart\Extension\Limit\Limits;
use OrillaCart\Packages\Application\AnonymousCaller;
use OrillaCart\Shared\Security\Capability;

/**
 * The web request's caller, unless it is the shop's staff: jobs run from the command line or WP-Cron, never at the
 * end of a visitor's request, so a run there is the visitor's.
 */
final readonly class WordPressAnonymousCaller implements AnonymousCaller
{
    public function __construct(private Limits $limits) {}

    public function who(): ?string
    {
        if (\PHP_SAPI === 'cli' || wp_doing_cron() || current_user_can(Capability::MANAGE_SHOP)) {
            return null;
        }

        return $this->limits->visitor();
    }
}
