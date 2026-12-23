<?php

declare(strict_types=1);

namespace OrillaCart\Storefront\Infrastructure\WordPress\Blocks;

use OrillaCart\Shared\View\TemplateRenderer;
use OrillaCart\Shared\WordPress\BlockContext;
use OrillaCart\Shared\WordPress\BlockDefinition;
use OrillaCart\Storefront\Infrastructure\WordPress\PageData;
use OrillaCart\Storefront\Infrastructure\WordPress\PartOfPage;

/**
 * One part of a page made of blocks (design 86): drawn by the template of its name (orillacart/cart-items by
 * storefront/_cart_items.html.twig) from what the page's block read. Nothing anywhere else on the site.
 */
abstract readonly class PartBlock implements BlockDefinition
{
    public function __construct(
        private PageData $page,
        private TemplateRenderer $templates,
    ) {}

    public function render(array $attributes, BlockContext $context): string
    {
        $shown = $this->page->shown();
        $given = match (true) {
            $shown !== null => [...$shown, ...$this->read()],
            ($attributes['preview'] ?? false) === true => [...$this->page->example(), ...$this->sample()],
            default => null,
        };
        if ($given === null) {
            return '';
        }
        $part = substr(static::name(), \strlen('orillacart/'));

        $html = $this->templates->render('storefront/_' . str_replace('-', '_', $part) . '.html.twig', [...$given, ...$this->settings($attributes)]);

        return $this->drawnAnew() ? PartOfPage::of($part, $html) : PartOfPage::kept($part, $html);
    }

    /** Whether the script draws the part anew after a change; what the shopper fills in stays as they left it. */
    protected function drawnAnew(): bool
    {
        return true;
    }

    /**
     * What this part alone shows beside the page's data, read only when the page has the part.
     *
     * @return array<string, mixed>
     */
    protected function read(): array
    {
        return [];
    }

    /**
     * The same names of an example, for the editor.
     *
     * @return array<string, mixed>
     */
    protected function sample(): array
    {
        return [];
    }

    /**
     * What the owner set on the block, as its template is given it.
     *
     * @param array<string, mixed> $attributes
     *
     * @return array<string, mixed>
     */
    protected function settings(array $attributes): array
    {
        return [];
    }
}
