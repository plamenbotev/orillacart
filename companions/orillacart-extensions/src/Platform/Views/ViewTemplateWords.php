<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Platform\Views;

use OrillaCartExtensions\Packages\Application\TemplateWords;
use OrillaCartExtensions\Scripting\Application\ExtensionMarkup;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Scripting\Domain\View\ViewNode;
use OrillaCartExtensions\Scripting\Domain\View\ViewParser;
use OrillaCartExtensions\Scripting\Domain\View\ViewSyntaxError;

/**
 * An extension's templates read as the shop renders them (design 83): their words for translators (design 57),
 * what stops one reading, and what in their own text a page would not keep (design 73), each with its line.
 */
final readonly class ViewTemplateWords implements TemplateWords
{
    public function __construct(private ExtensionMarkup $markup) {}

    public function of(string $path, string $source): array
    {
        try {
            return self::words(ViewParser::parse($source));
        } catch (ViewSyntaxError) {
            return [];
        }
    }

    /**
     * @param list<ViewNode> $nodes
     *
     * @return list<array{text: string, plural: ?string, context: string, line: int}>
     */
    private static function words(array $nodes): array
    {
        $words = [];
        foreach ($nodes as $node) {
            if ($node->kind === ViewNode::WORDS) {
                $words[] = ['text' => $node->text, 'plural' => null, 'context' => '', 'line' => $node->line];
            } elseif ($node->kind === ViewNode::SECTION) {
                $words = [...$words, ...self::words($node->nodes)];
            }
        }

        return $words;
    }

    public function problem(string $extension, string $path, string $source): ?array
    {
        try {
            ViewParser::parse($source);
        } catch (ViewSyntaxError $e) {
            return ['line' => $e->sourceLine, 'message' => $e->getMessage()];
        }

        return null;
    }

    public function code(string $path, string $source, string $extension, bool $screen = false, array $sites = []): array
    {
        // The template's own text: its tags blanked, their lines kept.
        $text = (string) preg_replace_callback('/\{\{.*?\}\}/s', static fn(array $tag): string => preg_replace('/[^\n]/', ' ', $tag[0]) ?? '', $source);
        try {
            $taken = $this->markup->written($extension, $sites)->takenOut($text);
        } catch (ScriptError $e) {
            return [['line' => 1, 'message' => $e->getMessage()]];
        }
        $found = [];
        foreach ($taken as $one) {
            // A screen's frame has its own list of what may stand in it: only what runs nowhere is said of it.
            if ($one->runs || !$screen) {
                $found[] = ['line' => $one->line, 'message' => $one->why . ($one->runs ? ' An extension\'s code runs in a frame of its own.' : '')];
            }
        }

        return $found;
    }
}
