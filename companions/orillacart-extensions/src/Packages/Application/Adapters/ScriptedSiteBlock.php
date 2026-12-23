<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Markup\Markup;
use OrillaCart\Extension\Setting;
use OrillaCart\Extension\Storefront\BlockEditor;
use OrillaCart\Extension\Storefront\BlockPlace;
use OrillaCart\Extension\Storefront\PlacedSiteBlock;
use OrillaCart\Extension\Storefront\StandsBeside;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\Dto\PackageManifest;
use OrillaCartExtensions\Packages\Application\ExtensionAssets;
use OrillaCartExtensions\Packages\Application\ExtensionBox;
use OrillaCartExtensions\Packages\Application\ExtensionFrames;
use OrillaCartExtensions\Packages\Application\ScriptRunner;
use OrillaCartExtensions\Packages\Application\ShownViews;
use OrillaCartExtensions\Packages\Application\Values;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;

/**
 * `site_block "id" { title, description, settings: { heading: text { label: "Heading" } },
 * inner: true, editor: "tabs-editor.js"; fn render(settings, context) }`: a block for anywhere on the site, with
 * settings the owner fills as an extension's own are declared, and a block's own kinds (design 73: image, link,
 * color, product, category, rich_text, list). What the script renders is cleaned as a post's HTML is, so a script
 * cannot put a script tag on the storefront (design 83). With
 * `inner: true` the owner places blocks inside it: `context.content` marks where they go (after the block's own
 * HTML when it is left out). `editor` is a script of its own that edits the settings, in a sandboxed frame.
 * With a `template`, render answers its data, and with `assets` the block shows in a frame of its own (ShownViews).
 */
final class ScriptedSiteBlock extends ScriptedProvider implements PlacedSiteBlock, StandsBeside
{
    use TakesItsPlace;

    public function __construct(
        LoadedPackage $loaded,
        array $declaration,
        ScriptRunner $runner,
        private readonly Markup $markup,
        private readonly ?ExtensionAssets $assets = null,
        private readonly ?ExtensionFrames $frames = null,
        private readonly ?ShownViews $views = null,
    ) {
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

    public function settings(): array
    {
        $settings = $this->declaration['props']['settings'] ?? null;

        // Labels and help in the language the shop reads, as the extension's other words.
        return array_map($this->translated(...), \is_array($settings) ? PackageManifest::settingsOf($settings) : []);
    }

    public function inner(): bool
    {
        return ($this->declaration['props']['inner'] ?? false) === true;
    }

    public function render(array $settings): string
    {
        return $this->renderIn($settings, new BlockPlace());
    }

    public function renderIn(array $settings, BlockPlace $place): string
    {
        // Where the inner blocks go: a mark the script places, which no cleaning touches, replaced after.
        $mark = $this->inner() ? 'orillacart-content-' . bin2hex(random_bytes(8)) : '';
        try {
            $context = ['post_id' => $place->postId, 'preview' => $place->preview, 'content' => $mark];
            // A render written before it had a context (render(settings)) is called as written.
            $takes = ScriptRunner::takes($this->loaded, ScriptRunner::method($this->declaration, 'render'));
            $html = $this->call('render', $takes === 1 ? [$settings] : [$settings, $context]);
        } catch (HandlerFailed) {
            return '';
        }
        if (ShownViews::files($this->declaration) !== []) {
            return $this->views?->show($this->loaded, $this->declaration, ShownViews::data($html)) ?? '';
        }
        $html = isset($this->declaration['props']['template']) ? ($this->views?->html($this->loaded->slug, $this->declaration, ShownViews::data($html)) ?? '') : Values::text($html);
        if ($mark === '') {
            $html = $this->markup->html($html);
        } else {
            // Cleaned whole, so the block's elements around the mark stay open around it; the mark is replaced only
            // where it stands as an element's content, never inside a tag (`<div title="mark">`), where the inner
            // blocks' own quotes and brackets would close an attribute of the extension's.
            $clean = $this->markup->html($html);
            if (self::onlyAsContent($clean, $mark)) {
                $html = str_contains($clean, $mark) ? str_replace($mark, $place->content, $clean) : $clean . $place->content;
            } else {
                // Each part around the mark is cleaned by itself: the part before a mark inside a tag is no tag at
                // all, and prints as text.
                $parts = array_map(fn(string $part): string => $this->markup->html($part), explode($mark, $html));
                $html = \count($parts) === 1 ? $parts[0] . $place->content : implode($place->content, $parts);
            }
        }

        return $html === '' ? '' : ExtensionBox::around($html, $this->loaded->slug);
    }

    /**
     * Whether each mark in the cleaned HTML stands between tags, not inside one: there every "<" begins a tag and
     * every ">" in a value is an entity, so the last "<" before it is closed by a ">" after it.
     */
    private static function onlyAsContent(string $clean, string $mark): bool
    {
        $offset = 0;
        while (($at = strpos($clean, $mark, $offset)) !== false) {
            $before = substr($clean, 0, $at);
            $open = strrpos($before, '<');
            $close = strrpos($before, '>');
            if ($open !== false && ($close === false || $close < $open)) {
                return false;
            }
            $offset = $at + \strlen($mark);
        }

        return true;
    }

    public function editor(): ?BlockEditor
    {
        $file = $this->declaration['props']['editor'] ?? null;
        if (!\is_string($file) || !str_ends_with($file, '.js') || $this->assets === null || $this->frames === null) {
            return null;
        }
        if ($this->assets->url($this->loaded->slug, $file) === null) {
            return null;
        }

        $slug = $this->loaded->slug;

        return new BlockEditor($this->frames->document($slug, '<div id="editor"></div>', [$file]), $slug, $this->loaded->name);
    }

    private function translated(Setting $setting): Setting
    {
        return new Setting(
            $setting->key,
            $this->loaded->word($setting->label),
            $setting->type,
            $setting->required,
            $setting->help === '' ? '' : $this->loaded->word($setting->help),
            array_map($this->loaded->word(...), $setting->choices),
            $setting->goesWith,
            array_map($this->translated(...), $setting->fields),
        );
    }
}
