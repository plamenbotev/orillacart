<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

/** Which plugins are on for this site: an add-on names its main file where the shop keeps something for it. */
final class AddOnPlugins
{
    /**
     * Refuses to keep anything for a plugin that is not on for this site.
     *
     * @param string $what what is to be kept, for the message: "The tables of "bookings""
     *
     * @throws TablesNotReady  when the process is on another site than it began on, with the plugins it began with
     * @throws \LogicException for a file that is not an active plugin's
     */
    public static function mustBeOn(string $plugin, string $what): void
    {
        if (self::isOn($plugin)) {
            return;
        }
        if (is_multisite() && ms_is_switched()) {
            throw new TablesNotReady('the plugin is not on for this site', onHere: false);
        }

        throw new \LogicException(\sprintf('%s name %s, which is not the main file of an active plugin.', $what, $plugin));
    }

    /** Whether the plugin is on for this site: there, for the whole network, or as one WordPress always loads. */
    public static function isOn(string $plugin): bool
    {
        $active = get_option('active_plugins');

        return \is_array($active) && \in_array($plugin, $active, true)
            || self::isOnForNetwork($plugin)
            || is_file(WPMU_PLUGIN_DIR . '/' . $plugin);
    }

    public static function isOnForNetwork(string $plugin): bool
    {
        $active = is_multisite() ? get_site_option('active_sitewide_plugins') : null;

        return \is_array($active) && isset($active[$plugin]);
    }
}
