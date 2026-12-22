<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Platform\WordPress;

use OrillaCart\Extension\Admin\AdminScreen;
use OrillaCart\Extension\Rest\Access;
use OrillaCartExtensions\Platform\OwnPlugin;

/** Shop › Settings › Extensions: the extensions written in the script language (design 56). */
final readonly class ExtensionsScreen
{
    private const string ID = 'extensions';
    /** The page's address (admin.php?page=…) and the handle the shop loads its script and styles under. */
    private const string HANDLE = 'orillacart-addon-' . self::ID;

    public function __construct(private OwnPlugin $plugin) {}

    public function screen(): AdminScreen
    {
        $script = $this->plugin->script('extensions');

        return new AdminScreen(
            self::ID,
            __('Extensions', 'orillacart-extensions'),
            Access::ViewExtensions,
            $script['url'],
            $script['dependencies'],
            $script['version'],
            plugins_url('build/admin/extensions.css', $this->plugin->file),
            settings: true,
            ownHeading: true,
        );
    }

    /** What the shop does not do for a screen: its script's translations, and its styles for a language read from right to left. */
    public function finish(): void
    {
        if (wp_script_is(self::HANDLE)) {
            wp_set_script_translations(self::HANDLE, 'orillacart-extensions', $this->plugin->path('languages'));
            wp_style_add_data(self::HANDLE, 'rtl', 'replace');
        }
    }
}
