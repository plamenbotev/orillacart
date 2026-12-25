<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Platform\WordPress;

use OrillaCartExtensions\Packages\Application\ExtensionFrames;
use OrillaCartExtensions\Packages\Application\ShownSlots;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\Admin\ExtensionFilesHealth;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\Admin\ScriptedAdminPages;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\Blocks\ExtensionPageBlock;
use OrillaCartExtensions\Packages\Infrastructure\WordPress\ExtensionCommand;
use OrillaCartExtensions\Platform\OwnPlugin;
use OrillaCartExtensions\Scripting\Application\ScriptReference;
use OrillaCartExtensions\Scripting\Infrastructure\WordPress\ScriptCommand;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * This plugin's own hooks, block, commands and checks: the one place that puts them on WordPress. On a network each
 * site has services of its own while a hook is put once, so what WordPress calls asks the current site's; a site where
 * the shop has not started answers nothing. Each service is made only when it is asked.
 */
final class OnWordPress
{
    private const string PREFIX = 'orillacart_';
    /** The checks of Site Health, by their ids there. */
    private const array CHECKS = ['orillacart_extension_files' => ExtensionFilesHealth::class, 'orillacart_extension_programs' => PreparedProgramsHealth::class];

    private const array COMMANDS = ['orillacart extension' => ExtensionCommand::class, 'orillacart script' => ScriptCommand::class];

    private static bool $hooked = false;
    /** @var array<int, self> by the site's id */
    private static array $sites = [];

    public function __construct(
        #[AutowireLocator([ShownSlots::class, ExtensionFrames::class, ScriptedAdminPages::class, ExtensionsScreen::class, ExtensionPageBlock::class, ExtensionFilesHealth::class, PreparedProgramsHealth::class, OwnLifecycle::class, ExtensionCommand::class, ScriptCommand::class])]
        private readonly ContainerInterface $services,
        private readonly OwnPlugin $plugin,
    ) {}

    public function start(): void
    {
        self::$sites[get_current_blog_id()] = $this;
        if (self::$hooked) {
            return;
        }
        self::$hooked = true;
        foreach (array_keys(ScriptReference::SLOTS) as $slot) {
            add_action(self::PREFIX . $slot, static function (mixed ...$arguments) use ($slot): void {
                echo self::here(ShownSlots::class)?->render($slot, array_values($arguments)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered by ShownViews, cleaned or in its frame
            }, 10, 5);
        }
        add_action('admin_menu', static function (): void {
            self::here(ScriptedAdminPages::class)?->register();
        }, 20);
        add_action('admin_enqueue_scripts', static function (string $screen): void {
            self::here(ScriptedAdminPages::class)?->enqueue($screen);
        });
        // After the shop loaded the screen's own files.
        add_action('admin_enqueue_scripts', static function (): void {
            self::here(ExtensionsScreen::class)?->finish();
        }, 20);
        // In the editor this one loads in the document the blocks are in, a frame of the editor's own.
        add_action('enqueue_block_assets', static function (): void {
            if (is_admin()) {
                self::here(ExtensionFrames::class)?->enqueueInTheEditor();
            }
        });
        add_filter('site_status_tests', self::tests(...));
        add_filter('debug_information', self::info(...));
        // After the shop brought its tables up to date (init), before anything is shown.
        add_action('wp_loaded', static function (): void {
            self::here(OwnLifecycle::class)?->begin();
        }, 6);
        add_action('deactivated_plugin', $this->switchedOff(...), 10, 2);
        if (did_action('init') > 0) {
            $this->block();
        } else {
            add_action('init', $this->block(...));
        }
        // The commands are for whoever is at a terminal, not for a request that reached the site some other way.
        if (\PHP_SAPI === 'cli' && \defined('WP_CLI') && WP_CLI === true) {
            foreach (self::COMMANDS as $name => $command) {
                \WP_CLI::add_command($name, $this->own($command));
            }
        }
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $service
     *
     * @return T|null the current site's
     */
    private static function here(string $service): ?object
    {
        return (self::$sites[get_current_blog_id()] ?? null)?->own($service);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $service
     *
     * @return T
     */
    private function own(string $service): object
    {
        $own = $this->services->get($service);

        return $own instanceof $service ? $own : throw new \LogicException($service . ' is not in the container.');
    }

    /** This plugin was switched off, or the shop it works in: it takes its files down, on every site when it is off on all. */
    private function switchedOff(string $plugin, bool $networkWide = false): void
    {
        if ($plugin !== plugin_basename($this->plugin->file) && !str_ends_with($plugin, '/orillacart.php')) {
            return;
        }
        // It works on the site WordPress is switched to, whichever site's it is.
        $lifecycle = $this->own(OwnLifecycle::class);
        if (!$networkWide || !is_multisite()) {
            $lifecycle->end();

            return;
        }
        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $site) {
            switch_to_blog($site);
            try {
                $lifecycle->end();
            } finally {
                restore_current_blog();
            }
        }
    }

    /** The Extension page block; the shop's script gives it its settings in the editor (assets/admin/blocks). */
    private function block(): void
    {
        register_block_type($this->plugin->path('blocks/extension-page'), [
            'render_callback' => static function (array $attributes): string {
                $html = self::here(ExtensionPageBlock::class)?->render($attributes) ?? '';

                return $html === '' ? '' : \sprintf('<div %s>%s</div>', get_block_wrapper_attributes(), $html);
            },
        ]);
    }

    private static function tests(mixed $tests): mixed
    {
        if (!\is_array($tests)) {
            return $tests;
        }
        $direct = \is_array($tests['direct'] ?? null) ? $tests['direct'] : [];
        foreach (self::CHECKS as $id => $check) {
            $direct[$id] = ['label' => $check::label(), 'test' => static fn(): array => self::tested($id)];
        }
        $tests['direct'] = $direct;

        return $tests;
    }

    /** @return array<string, mixed> as Site Health shows a test */
    private static function tested(string $id): array
    {
        $check = self::here(self::CHECKS[$id] ?? ExtensionFilesHealth::class);
        try {
            $found = $check?->check();
        } catch (\Throwable $e) {
            $found = ['status' => 'recommended', 'label' => __('A check of the extensions could not run', 'orillacart-extensions'), 'description' => $e->getMessage()];
        }
        $found ??= ['status' => 'good', 'label' => __('The shop is not on here', 'orillacart-extensions'), 'description' => ''];

        return [
            'label' => $found['label'],
            'status' => $found['status'],
            'badge' => ['label' => __('Shop', 'orillacart-extensions'), 'color' => ['good' => 'blue', 'critical' => 'red'][$found['status']] ?? 'orange'],
            'description' => $found['description'] === '' ? '' : '<p>' . esc_html($found['description']) . '</p>',
            'actions' => '',
            'test' => $id,
        ];
    }

    private static function info(mixed $info): mixed
    {
        $files = self::here(ExtensionFilesHealth::class);
        if (\is_array($info) && $files !== null) {
            $info['orillacart_extensions'] = ['label' => 'OrillaCart Extensions', 'fields' => $files->info()];
        }

        return $info;
    }
}
