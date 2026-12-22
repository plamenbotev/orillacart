<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Integration;

use OrillaCart\Platform\PluginContext;

/** The plugin's context as the test site boots it, so a container or an entity manager a test makes is the site's. */
final class SiteContext
{
    public static function now(): PluginContext
    {
        return new PluginContext(\dirname(__DIR__, 2) . '/orillacart.php', ORILLACART_VERSION);
    }
}
