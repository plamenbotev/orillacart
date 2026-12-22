<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress;

use OrillaCart\Platform\Companion\Refusal;
use OrillaCart\Platform\PluginContext;

/**
 * What the admin hears of the companion plugins (design 81), and how the core keeps in step with them:
 * - a notice for each companion the core found and did not load, saying why and what to do;
 * - the core's own automatic update held back while an active companion does not run on the version offered,
 *   with a notice to update the companion first. It only waits: the core never downloads or installs a companion.
 */
final readonly class CompanionPlugins implements Registrar
{
    public function __construct(private PluginContext $context) {}

    public function register(): void
    {
        add_filter('auto_update_plugin', $this->autoUpdate(...), 20, 2);
        add_action('admin_notices', $this->notices(...));
        add_action('network_admin_notices', $this->notices(...));
    }

    /** Whether WordPress may update a plugin by itself: never the core to a version an active companion does not run on. */
    public function autoUpdate(mixed $update, mixed $item): mixed
    {
        if (!\is_object($item) || !isset($item->plugin) || $item->plugin !== plugin_basename($this->context->pluginFile)) {
            return $update;
        }
        $offered = isset($item->new_version) && \is_string($item->new_version) ? $item->new_version : null;

        return $offered !== null && $this->waitingFor($offered) !== [] ? false : $update;
    }

    /**
     * The active companions that do not run on this version of the core.
     *
     * @return list<string> their names
     */
    public function waitingFor(string $coreVersion): array
    {
        $names = [];
        foreach ($this->context->companions->loaded as $companion) {
            if (!$companion->runsOn($coreVersion)) {
                $names[] = $companion->name;
            }
        }

        return $names;
    }

    private function notices(): void
    {
        if (!current_user_can('activate_plugins')) {
            return;
        }
        foreach ($this->context->companions->refused as $refused) {
            $this->notice(match ($refused->refusal) {
                /* translators: %s: the companion plugin's name, such as "extensions" */
                Refusal::Unreadable => \sprintf(__('The OrillaCart companion "%s" is not loaded: its files are not as OrillaCart expects. Install it again from its download.', 'orillacart'), $refused->companion),
                /* translators: %s: the plugin's name, as it gives it to OrillaCart */
                Refusal::NotOurs => \sprintf(__('What the plugin "%s" adds to the shop is off: it tries to join OrillaCart\'s own code, which only OrillaCart\'s own plugins may. Ask its maker for a version that uses OrillaCart\'s add-on API.', 'orillacart'), $refused->companion),
                Refusal::OtherCore => \sprintf(
                    /* translators: 1: the companion's name, 2: its version, 3: the OrillaCart versions it runs on, such as "2.0.x", 4: the OrillaCart version installed */
                    __('The OrillaCart companion "%1$s" %2$s is not loaded: it runs on OrillaCart %3$s, and this site has OrillaCart %4$s. Install the companion\'s version for this OrillaCart. Until then what it adds is off.', 'orillacart'),
                    $refused->companion,
                    $refused->version ?? '',
                    ($refused->core ?? '') . '.x',
                    $this->context->version,
                ),
                /* translators: %s: the companion plugin's name */
                Refusal::Twice => \sprintf(__('The OrillaCart companion "%s" is active twice, from two folders. Deactivate one of them.', 'orillacart'), $refused->companion),
                /* translators: %s: the companion plugin's name */
                Refusal::OneSite => \sprintf(__('The OrillaCart companion "%s" is active on this site only. On a network it runs when it is active for the whole network: activate it in the network admin.', 'orillacart'), $refused->companion),
            });
        }
        $offered = $this->offeredVersion();
        $waiting = $offered === null ? [] : $this->waitingFor($offered);
        if ($offered !== null && $waiting !== []) {
            $this->notice(\sprintf(
                /* translators: 1: the OrillaCart version offered, 2: the names of the companion plugins */
                __('OrillaCart %1$s is available, but the companion plugins %2$s do not run on it yet. Update them first: OrillaCart does not update itself to it until then.', 'orillacart'),
                $offered,
                implode(', ', $waiting),
            ), 'warning');
        }
    }

    /** The version of the core WordPress offers as an update, if any. */
    private function offeredVersion(): ?string
    {
        $updates = get_site_transient('update_plugins');
        $item = \is_object($updates) && isset($updates->response) && \is_array($updates->response) ? ($updates->response[plugin_basename($this->context->pluginFile)] ?? null) : null;

        return \is_object($item) && isset($item->new_version) && \is_string($item->new_version) ? $item->new_version : null;
    }

    private function notice(string $text, string $kind = 'error'): void
    {
        printf('<div class="notice notice-%s"><p>%s</p></div>', esc_attr($kind), esc_html($text));
    }
}
