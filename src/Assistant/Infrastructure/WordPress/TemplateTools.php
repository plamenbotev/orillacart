<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\WordPress;

use OrillaCart\Assistant\Application\CallDescription;
use OrillaCart\Assistant\Application\CallRefused;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Assistant\Infrastructure\Descriptions\Words;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Storefront\Infrastructure\WordPress\ShopTemplates;
use OrillaCart\Storefront\Infrastructure\WordPress\WrittenBlocks;

/**
 * The assistant's tools for the templates of the shop's product, category, brand and tag pages (design 85), which
 * WordPressToolSource gives and runs. What customers see waits for the owner's yes, told in the blocks' own names.
 */
final readonly class TemplateTools implements CallDescription
{
    private const int MOST = 200000;

    public function __construct(private ShopTemplates $templates) {}

    /** @return list<ToolDefinition> */
    public function tools(): array
    {
        $name = ['description' => 'product: every product page that chose no other; product_wide and product_text: the two a product can choose; category, brand, tag: their pages.', 'type' => 'string', 'enum' => ShopTemplates::NAMES];
        $product = ['description' => 'The product the trial is on.', 'type' => 'integer', 'minimum' => 1];
        $content = ['description' => 'The whole template, blocks alone (block markup, with its comments); replaces what it had.', 'type' => 'string', 'minLength' => 1, 'maxLength' => self::MOST];
        $was = ['description' => 'The was of show_template, read with the content this is made from: a template changed since is not overwritten.', 'type' => 'string', 'maxLength' => 64];

        return [
            WordPressToolSource::tool('list_templates', 'List the shop\'s templates', 'The templates the shop\'s product, category, brand and tag pages are made from, each with whether it was changed; the trials going on; and the blocks a template may have. The page of the product list is a page (list_pages); the header, the footer and the theme\'s other templates are the site\'s. Nothing changes.', [], [], true),
            WordPressToolSource::tool('show_template', 'Show template', 'One of the shop\'s templates with its blocks; nothing changes.', ['name' => $name], ['name'], true),
            WordPressToolSource::tool('try_template', 'Try a template on a product', 'Shows a new design of the product page on one draft product alone, to look at by the preview address it answers with; called again it changes the trial. Start from show_template\'s blocks. A product customers see is refused. When the owner likes it, change_template with from_trial makes it every product\'s.', ['product_id' => $product, 'content' => $content], ['product_id', 'content'], false, unasked: 'a design on a draft product nobody but the shop sees; change_template, which asks, gives it to every product'),
            WordPressToolSource::tool('end_template_trial', 'End a template\'s trial', 'Takes the design on trial off its product, which has the template it had before again; answers with the blocks taken away.', ['product_id' => $product], ['product_id'], false, Tool::CHANGES),
            WordPressToolSource::tool('change_template', 'Change template', 'Changes one of the shop\'s templates, and with it every page made from it, at once: to the content given, or to the design on trial on a product (from_trial), which ends the trial. The change is kept in the database, as the site editor keeps it, for the theme in use; reset_template takes it back. A product page without the Add to cart block gets the shop\'s buying form under the description.', [
                'name' => $name,
                'was' => $was,
                'content' => $content,
                'from_trial' => ['description' => 'Instead of content: the product whose trial it is.', 'type' => 'integer', 'minimum' => 1],
            ], ['name', 'was'], false, Tool::PUBLISHING),
            WordPressToolSource::tool('reset_template', 'Reset template', 'Gives one of the shop\'s templates back its original blocks, on every page made from it, and answers with the blocks taken away. Changes the owner made in the site editor go too.', ['name' => $name, 'was' => $was], ['name', 'was'], false, Tool::PUBLISHING),
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>|null null for a tool that is not one of these
     */
    public function answer(string $tool, array $arguments): ?array
    {
        return match ($tool) {
            'list_templates' => $this->templates->all(),
            'show_template' => $this->templates->show(self::text($arguments, 'name')),
            'try_template' => $this->templates->try(self::product($arguments, 'product_id'), self::text($arguments, 'content')),
            'end_template_trial' => $this->templates->endTrial(self::product($arguments, 'product_id')),
            'change_template' => $this->change($arguments),
            'reset_template' => $this->templates->reset(self::text($arguments, 'name'), self::text($arguments, 'was')),
            default => null,
        };
    }

    public function describe(ToolDefinition $tool, array $arguments, Caller $caller): ?string
    {
        if ($tool->name !== 'change_template' && $tool->name !== 'reset_template') {
            return null;
        }
        try {
            $title = Words::plain($this->templates->title(self::text($arguments, 'name')));
            if ($tool->name === 'reset_template') {
                return "Gives the template \"{$title}\" back its original blocks. Every page made from it changes at once, and what was changed in it goes, in the site editor too.";
            }
            $lines = ["Changes the template \"{$title}\": every page made from it looks different to customers at once."];
            if (isset($arguments['from_trial'])) {
                $product = self::product($arguments, 'from_trial');
                $lines[] = "It becomes the design on trial on the product {$product} (" . Words::plain(get_post_field('post_title', $product, 'raw')) . '), which you can look at first: ' . (get_preview_post_link($product) ?? '');
            }
            $lines[] = 'The blocks it will have, all of them:';
            $lines[] = WrittenBlocks::told($this->templates->written(self::text($arguments, 'name'), $this->content($arguments)));

            return implode("\n", $lines);
        } catch (\InvalidArgumentException $e) {
            throw new CallRefused($e->getMessage(), previous: $e);
        }
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function change(array $arguments): array
    {
        $changed = $this->templates->change(self::text($arguments, 'name'), self::text($arguments, 'was'), $this->content($arguments));
        if (isset($arguments['from_trial'])) {
            $this->templates->endTrial(self::product($arguments, 'from_trial'));
        }

        return $changed;
    }

    /** @param array<string, mixed> $arguments */
    private function content(array $arguments): string
    {
        if (isset($arguments['content']) === isset($arguments['from_trial'])) {
            throw new \InvalidArgumentException('Give either content or from_trial.');
        }

        return isset($arguments['content']) ? self::text($arguments, 'content') : $this->templates->tried(self::product($arguments, 'from_trial'));
    }

    /** @param array<string, mixed> $arguments */
    private static function text(array $arguments, string $key): string
    {
        $value = $arguments[$key] ?? null;

        return \is_string($value) && $value !== '' && mb_strlen($value) <= self::MOST ? $value : throw new \InvalidArgumentException("Give {$key}, as text.");
    }

    /** @param array<string, mixed> $arguments */
    private static function product(array $arguments, string $key): int
    {
        $value = $arguments[$key] ?? null;

        return \is_int($value) && $value > 0 ? $value : throw new \InvalidArgumentException("Give {$key}, a product's number.");
    }
}
