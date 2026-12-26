<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\WordPress;

use OrillaCart\Assistant\Application\CallDescription;
use OrillaCart\Assistant\Application\CallRefused;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Assistant\Infrastructure\Descriptions\Words;
use OrillaCart\Shared\Http\Routing\Tool;
use OrillaCart\Shared\WordPress\DefaultLayouts;
use OrillaCart\Storefront\Infrastructure\WordPress\ArrangedPages;
use OrillaCart\Storefront\Infrastructure\WordPress\BlockShape;
use OrillaCart\Storefront\Infrastructure\WordPress\WrittenBlocks;

/**
 * The tools for the parts of the cart, the checkout and the account (design 92), what each asks the owner, and what
 * any block the assistant may write is made of.
 */
final readonly class LayoutTools implements CallDescription
{
    private const int MOST = 200000;
    /** The blocks one call describes. */
    private const int DESCRIBED = 20;

    public function __construct(
        private ArrangedPages $pages,
        private DefaultLayouts $layouts,
    ) {}

    /** @return list<ToolDefinition> */
    public function tools(): array
    {
        $page = ['type' => 'string', 'enum' => ArrangedPages::NAMES];
        $language = ['description' => 'On a site in several languages, the code of the version meant ("de"); left out, the page the shop\'s settings name.', 'type' => 'string', 'maxLength' => 20];
        $content = ['description' => 'All that stands inside the page\'s block, blocks alone; replaces what was there. A state left out or holding nothing shows its original parts.', 'type' => 'string', 'minLength' => 1, 'maxLength' => self::MOST];
        $was = ['description' => 'The was of show_page_layout, read with the content this is made from: a page changed since is not overwritten.', 'type' => 'string', 'maxLength' => 64];

        return [
            WordPressToolSource::tool('show_page_layout', 'Show a page\'s layout', 'The parts of the cart, checkout or account page as blocks, in the order customers see them, also when nobody arranged them yet. The page shows one state at a time, each a block: the cart filled or empty, the checkout\'s form or the order placed, the account of a visitor or a customer. Also the blocks only this page has (parts), those customers cannot order without (needed), and the arrangement on trial, if any. Nothing changes.', ['page' => $page, 'language' => $language], ['page'], true),
            WordPressToolSource::tool('show_blocks', 'Show blocks', 'What blocks are made of, by name, up to ' . self::DESCRIBED . ': their settings with the kind of value of each, the blocks they stand in, the HTML they are saved as, and the original parts of one that holds others. Without names, the names of all that pages, products and templates may have. Nothing changes.', [
                'names' => ['description' => 'Such as orillacart/products or core/group.', 'type' => 'array', 'items' => ['type' => 'string', 'maxLength' => 100], 'maxItems' => self::DESCRIBED],
            ], [], true),
            WordPressToolSource::tool('try_page_layout', 'Try a page\'s layout', 'Shows another arrangement of the cart, checkout or account on a copy of the page nobody but the shop sees, to look at by the preview address it answers with (trial), with the owner\'s own cart; the copy takes no order. Its edit address opens it in the editor, which shows every state. Called again it changes the copy. Start from show_page_layout\'s content. When the owner likes it, change_page_layout with from_trial puts it on the page.', ['page' => $page, 'language' => $language, 'content' => $content], ['page', 'content'], false, unasked: 'a draft copy nobody but the shop sees; change_page_layout, which asks, changes the page'),
            WordPressToolSource::tool('end_page_layout_trial', 'End a page layout\'s trial', 'Deletes the copy of the page and answers with the blocks it had; the page itself stays as it is.', ['page' => $page, 'language' => $language], ['page'], false, Tool::DELETING),
            WordPressToolSource::tool('change_page_layout', 'Change a page\'s layout', 'Arranges the cart, checkout or account for customers, at once: the content given, or the one on trial (from_trial), which ends the trial. The page stays private whatever its parts, and a checkout keeps every part an order needs. reset_page_layout takes it back.', [
                'page' => $page,
                'language' => $language,
                'was' => $was,
                'content' => $content,
                'from_trial' => ['description' => 'Instead of content: the arrangement on trial.', 'type' => 'boolean'],
            ], ['page', 'was'], false, Tool::PUBLISHING),
            WordPressToolSource::tool('reset_page_layout', 'Reset a page\'s layout', 'Gives the cart, checkout or account back the parts it had before its last change here (previous), or the shop\'s original ones (original).', [
                'page' => $page,
                'language' => $language,
                'was' => $was,
                'to' => ['type' => 'string', 'enum' => ['previous', 'original']],
            ], ['page', 'was', 'to'], false, Tool::PUBLISHING),
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<array-key, mixed>|null null for a tool that is not one of these
     */
    public function answer(string $tool, array $arguments): ?array
    {
        if ($tool === 'show_blocks') {
            return $this->blocks($arguments);
        }
        $language = ToolArguments::optionalString($arguments, 'language');

        return match ($tool) {
            'show_page_layout' => $this->pages->show(self::page($arguments), $language),
            'try_page_layout' => $this->pages->try(self::page($arguments), $language, ToolArguments::requiredString($arguments, 'content', self::MOST)),
            'end_page_layout_trial' => $this->pages->endTrial(self::page($arguments), $language),
            'change_page_layout' => $this->change($arguments, $language),
            'reset_page_layout' => $this->pages->reset(self::page($arguments), $language, ToolArguments::requiredString($arguments, 'was', 64), self::toPrevious($arguments)),
            default => null,
        };
    }

    public function describe(ToolDefinition $tool, array $arguments, Caller $caller): ?string
    {
        try {
            $language = ToolArguments::optionalString($arguments, 'language');

            return match ($tool->name) {
                'end_page_layout_trial' => 'Deletes the copy with the arrangement on trial (' . $this->pages->preview(self::page($arguments), $language) . '), with what you changed in it. The page itself stays as it is.',
                'change_page_layout' => $this->saysChange($arguments, $language),
                'reset_page_layout' => $this->saysReset($arguments, $language),
                default => null,
            };
        } catch (\InvalidArgumentException $e) {
            throw new CallRefused($e->getMessage(), previous: $e);
        }
    }

    /** @param array<string, mixed> $arguments */
    private function saysChange(array $arguments, ?string $language): string
    {
        $page = self::page($arguments);
        $this->pages->mustBe($page, $language, ToolArguments::requiredString($arguments, 'was', 64));
        $lines = ['Rearranges the page ' . Words::quoted($this->pages->title($page, $language)) . ' for every customer, at once.'];
        if (($arguments['from_trial'] ?? false) === true) {
            $lines[] = 'It gets the arrangement on trial, which you can look at first: ' . $this->pages->preview($page, $language);
        }
        $lines[] = 'What it will hold, all of it:';
        $lines[] = WrittenBlocks::told($this->pages->written($page, $language, $this->content($arguments, $language)));

        return implode("\n", $lines);
    }

    /** @param array<string, mixed> $arguments */
    private function saysReset(array $arguments, ?string $language): string
    {
        $page = self::page($arguments);
        $toPrevious = self::toPrevious($arguments);
        $this->pages->mustBe($page, $language, ToolArguments::requiredString($arguments, 'was', 64));

        return 'Gives the page ' . Words::quoted($this->pages->title($page, $language)) . ' back ' . ($toPrevious ? 'the parts it had before its last change by the assistant' : 'the shop\'s original parts') . ", for every customer, at once.\nWhat it will hold, all of it:\n"
            . WrittenBlocks::told($this->pages->afterReset($page, $language, $toPrevious));
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function change(array $arguments, ?string $language): array
    {
        $page = self::page($arguments);
        $changed = $this->pages->change($page, $language, ToolArguments::requiredString($arguments, 'was', 64), $this->content($arguments, $language));
        if (($arguments['from_trial'] ?? false) === true) {
            $this->pages->endTrial($page, $language);

            return ['trial' => null] + $changed;
        }

        return $changed;
    }

    /** @param array<string, mixed> $arguments */
    private function content(array $arguments, ?string $language): string
    {
        $fromTrial = ($arguments['from_trial'] ?? false) === true;
        if (isset($arguments['content']) === $fromTrial) {
            throw new \InvalidArgumentException('Give either content or from_trial.');
        }

        return $fromTrial ? $this->pages->tried(self::page($arguments), $language) : ToolArguments::requiredString($arguments, 'content', self::MOST);
    }

    /**
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    private function blocks(array $arguments): array
    {
        $names = ToolArguments::strings($arguments, 'names') ?? [];
        if ($names === []) {
            return ['names' => WrittenBlocks::names()];
        }
        if (\count($names) > self::DESCRIBED) {
            throw new \InvalidArgumentException('Name up to ' . self::DESCRIBED . ' blocks.');
        }
        $known = [...WrittenBlocks::names(), ...$this->pages->allParts()];
        $blocks = [];
        foreach ($names as $name) {
            if (!\in_array($name, $known, true)) {
                throw new \InvalidArgumentException("The block {$name} is none the assistant may write, or this site does not have it; show_blocks without names gives those that are.");
            }
            $layout = $this->layouts->of($name);
            $blocks[] = BlockShape::about($name) + ($layout === null ? [] : ['original_parts' => $layout]);
        }

        return ['blocks' => $blocks];
    }

    /** @param array<string, mixed> $arguments */
    private static function page(array $arguments): string
    {
        return ToolArguments::requiredString($arguments, 'page', 20);
    }

    /** @param array<string, mixed> $arguments */
    private static function toPrevious(array $arguments): bool
    {
        return match ($arguments['to'] ?? null) {
            'previous' => true,
            'original' => false,
            default => throw new \InvalidArgumentException('Give to: previous or original.'),
        };
    }
}
