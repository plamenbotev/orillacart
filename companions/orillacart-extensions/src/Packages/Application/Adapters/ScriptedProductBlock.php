<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Markup\Markup;
use OrillaCart\Extension\Storefront\ProductBlock;
use OrillaCart\Extension\Storefront\ShownProduct;
use OrillaCart\Extension\Storefront\StandsBeside;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\ExtensionBox;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Application\ShownViews;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;

/**
 * `product_block "id" { title, description; fn render(product, settings) }`: a block for product pages; what the
 * script renders is cleaned as a post's HTML is, so a script cannot put a script tag on the storefront (design 83). With a `template`,
 * render answers its data, and with `assets` it shows in a frame of its own (ShownViews).
 */
final class ScriptedProductBlock extends ScriptedProvider implements ProductBlock, StandsBeside
{
    use TakesItsPlace;

    public function __construct(LoadedPackage $loaded, array $declaration, ScriptRunner $runner, private readonly Markup $markup, private readonly ?ShownViews $views = null)
    {
        parent::__construct($loaded, $declaration, $runner);
    }

    public function title(): string
    {
        $title = $this->declaration['props']['title'] ?? null;

        return \is_string($title) ? $this->loaded->word($title) : parent::title();
    }

    public function description(): string
    {
        $description = $this->declaration['props']['description'] ?? null;

        return \is_string($description) ? $this->loaded->word($description) : '';
    }

    public function render(ShownProduct $product, array $settings): string
    {
        try {
            $html = $this->call('render', [Values::record($product), $settings]);
        } catch (HandlerFailed) {
            return '';
        }
        if (isset($this->declaration['props']['template'])) {
            return $this->views?->show($this->loaded, $this->declaration, ShownViews::data($html)) ?? '';
        }

        $html = $this->markup->html(Values::text($html));

        return $html === '' ? '' : ExtensionBox::around($html, $this->loaded->slug);
    }
}
