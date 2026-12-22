<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\ActiveCompanions;

/**
 * The plugin's context as the test site boots it: the core with the companions active there (design 81), so a
 * container or an entity manager a test makes is the site's, the companions' services, entities and migrations in.
 */
final class SiteContext
{
    public static function now(): PluginContext
    {
        return ActiveCompanions::context(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION);
    }
}
