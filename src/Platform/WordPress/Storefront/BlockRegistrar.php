<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Storefront;

use OrillaCart\Extension\Markup\PageText;
use OrillaCart\Platform\DependencyInjection\TaggedKeyPass;
use OrillaCart\Platform\KernelSite;
use OrillaCart\Platform\PluginContext;
use OrillaCart\Platform\WordPress\OfOneSite;
use OrillaCart\Platform\WordPress\Registrar;
use OrillaCart\Platform\WordPress\SiteKernels;
use OrillaCart\Shared\Container\LocatedServices;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockDefinition;
use OrillaCart\Shared\WordPress\DefaultLayouts;
use OrillaCart\Shared\WordPress\HoldsBlocks;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * Registers the shop's blocks on init from their block.json (blocks/<name>), so the editor, translations and the
 * block directory read them as WordPress expects. A block is built only when a page renders it. The editor is
 * given the default layout of each block that holds others (assets/admin/blocks/page-blocks.tsx).
 */
final readonly class BlockRegistrar implements Registrar, OfOneSite
{
    /**
     * @param ServiceLocator<BlockDefinition> $blocks by name
     */
    public function __construct(
        #[AutowireLocator(BlockDefinition::TAG, indexAttribute: TaggedKeyPass::KEY)]
        private ServiceLocator $blocks,
        private PluginContext $context,
        private DefaultLayouts $layouts,
        private KernelSite $site,
    ) {}

    public function site(): int
    {
        return $this->site->id;
    }

    public function register(): void
    {
        add_action('init', $this->registerBlocks(...));
        add_action('enqueue_block_editor_assets', $this->giveLayouts(...));
    }

    public function registerBlocks(): void
    {
        foreach (LocatedServices::classes($this->blocks) as $name => $class) {
            if (!is_a($class, BlockDefinition::class, true)) {
                continue;
            }
            register_block_type($this->context->path('blocks/' . substr($name, \strlen('orillacart/'))), [
                // On the shop of the site the page is drawn for; nothing where that site has no shop.
                'render_callback' => fn(array $attributes, string $content = '', ?\WP_Block $block = null): string => SiteKernels::onProcessSite(
                    $this,
                    $this->context,
                    static fn(self $there): string => $there->render($name, $attributes, $content, $block),
                    static fn(): string => '',
                ),
                'skip_inner_blocks' => is_a($class, HoldsBlocks::class, true),
            ]);
        }
    }

    /**
     * The block as this container's shop draws it.
     *
     * @param array<mixed> $attributes
     */
    public function render(string $name, array $attributes, string $content, ?\WP_Block $block): string
    {
        return self::wrap($this->blocks->get($name)->render(self::named($attributes), BlockContext::of($content, $block)));
    }

    public function giveLayouts(): void
    {
        wp_add_inline_script(StorefrontScripts::EDITOR, 'window.orillacartLayouts = ' . PageText::json($this->layouts->all()) . ';', 'before');
    }

    /**
     * Wraps the block in the element block supports style, with its alignment and class names.
     */
    private static function wrap(string $html): string
    {
        return $html === '' ? '' : \sprintf('<div %s>%s</div>', get_block_wrapper_attributes(), $html);
    }

    /**
     * @param array<mixed> $attributes
     *
     * @return array<string, mixed>
     */
    private static function named(array $attributes): array
    {
        return array_filter($attributes, \is_string(...), ARRAY_FILTER_USE_KEY);
    }
}
