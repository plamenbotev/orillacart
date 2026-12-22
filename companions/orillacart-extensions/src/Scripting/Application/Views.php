<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCart\Extension\Shop;
use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;
use OrillaCartExtensions\Scripting\Domain\CleanHtml;
use OrillaCartExtensions\Scripting\Domain\EmptyMap;
use OrillaCartExtensions\Scripting\Domain\Money;
use OrillaCartExtensions\Scripting\Domain\NumberedMap;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;
use OrillaCartExtensions\Scripting\Domain\View\ViewNode;
use OrillaCartExtensions\Scripting\Domain\View\ViewParser;
use OrillaCartExtensions\Scripting\Domain\View\ViewSyntaxError;

/**
 * Renders an extension's templates (design 83): the one owner of what a template prints. A template is read into
 * plain nodes (ViewParser) once a request, and rendered by walking them with the data the script prepared. Every
 * value is escaped, but the HTML the host cleaned (CleanHtml); what the whole template made is cleaned again as
 * the extension's HTML (Markup) before it reaches a page; a frame's screen is read by the frame (screen()). Nothing is compiled, written as code or included.
 *
 * Each node rendered is a step and what it prints is held to the room the run has left: in a run (`view()`)
 * against the run's budget, and outside one (a slot's or a page's template) against a budget of its own.
 */
final class Views
{
    /** How deep partials nest: one that includes itself stops here. */
    public const int PARTIALS = 8;

    /** Outside a run: the steps and bytes one template may take. */
    public const int STEPS = 100_000;
    public const int BYTES = 2_000_000;

    /** @var array<string, list<ViewNode>> templates read this request, by extension, path and checksum */
    private static array $read = [];

    /**
     * @param ?Shop $shop how money is written, as the shop writes prices; without it (a test of the language), as a script's text
     */
    public function __construct(private readonly ViewSources $sources, private readonly ExtensionMarkup $markup, private readonly ?Shop $shop = null) {}

    /**
     * The template rendered with the data, cleaned as the extension's HTML.
     *
     * @throws ScriptError     for a template the extension has not, one that is not a template, or a value it cannot print
     * @throws BudgetExceeded  when it takes more steps or bytes than the run has left
     */
    public function render(string $extension, string $path, mixed $data, ?Context $c = null): string
    {
        return $this->markup->of($extension)->template($this->made($extension, $path, $data, $c));
    }

    /**
     * The template rendered for a frame, as written: never for a page. A page's rules (no form, no canvas, names of
     * the extension's own) protect what stands around the HTML, and a frame has nothing of the shop's around it: its
     * document takes this as text, reads it without running it and draws of it what the frame's list allows
     * (extension-frame/allowed.ts).
     *
     * @throws ScriptError     as render()
     * @throws BudgetExceeded  as render()
     */
    public function screen(string $extension, string $path, mixed $data): string
    {
        return $this->made($extension, $path, $data, null);
    }

    private function made(string $extension, string $path, mixed $data, ?Context $c): string
    {
        return $this->nodes(new ViewRender($extension, $c, self::STEPS, self::BYTES), $this->tree($extension, $path), [$data], 0);
    }

    /** The same, as a value a script holds and another template prints as it stands (`view()`). */
    public function value(string $extension, string $path, mixed $data, Context $c): CleanHtml
    {
        return CleanHtml::cleaned($this->markup->of($extension)->template($this->made($extension, $path, $data, $c), true));
    }

    /** @return list<ViewNode> */
    private function tree(string $extension, string $path): array
    {
        $path = ltrim($path, '/');
        if (preg_match(ViewParser::PATH, $path) !== 1) {
            throw new ScriptError(\sprintf('"%s" is not a template of the extension: write a path in its templates folder such as "card.html"', $path));
        }
        $source = $this->sources->source($extension, $path) ?? throw new ScriptError(\sprintf('The extension has no template "%s"', $path));
        $key = $extension . ':' . $path . ':' . hash('xxh128', $source);
        if (!isset(self::$read[$key])) {
            try {
                self::$read[$key] = ViewParser::parse($source);
            } catch (ViewSyntaxError $e) {
                throw new ScriptError(\sprintf('The template "%s" does not read, on line %d: %s', $path, $e->sourceLine, $e->getMessage()));
            }
        }

        return self::$read[$key];
    }

    /**
     * @param list<ViewNode> $nodes
     * @param list<mixed>    $scopes the data, then each section's item, innermost last
     */
    private function nodes(ViewRender $render, array $nodes, array $scopes, int $depth): string
    {
        $html = '';
        foreach ($nodes as $node) {
            $render->step();
            $part = match ($node->kind) {
                ViewNode::TEXT => $node->text,
                ViewNode::VALUE => $this->printed(self::find($scopes, $node->path), $node),
                ViewNode::WORDS => htmlspecialchars($this->sources->word($render->extension, $node->text), \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5),
                ViewNode::PARTIAL => $this->partial($render, $node->text, $scopes, $depth),
                ViewNode::SECTION => $this->section($render, $node, $scopes, $depth),
            };
            $render->prints(\strlen($part));
            $html .= $part;
        }

        return $html;
    }

    /** @param list<mixed> $scopes */
    private function section(ViewRender $render, ViewNode $node, array $scopes, int $depth): string
    {
        $items = self::items(self::find($scopes, $node->path));
        if ($node->inverted) {
            return $items === [] ? $this->nodes($render, $node->nodes, $scopes, $depth) : '';
        }
        $html = '';
        foreach ($items as $item) {
            $html .= $this->nodes($render, $node->nodes, [...$scopes, $item], $depth);
        }

        return $html;
    }

    /** @param list<mixed> $scopes */
    private function partial(ViewRender $render, string $path, array $scopes, int $depth): string
    {
        if ($depth >= self::PARTIALS) {
            throw new ScriptError(\sprintf('Partials nest at most %d deep: "%s" is one too many', self::PARTIALS, $path));
        }

        return $this->nodes($render, $this->tree($render->extension, $path), $scopes, $depth + 1);
    }

    /**
     * What a section repeats over: each item of a list, a map or a value that is set once, nothing when it is
     * empty, false or missing.
     *
     * @return list<mixed>
     */
    private static function items(mixed $value): array
    {
        if ($value instanceof NumberedMap) {
            return [$value];
        }
        if (\is_array($value) && array_is_list($value)) {
            return $value;
        }
        if ($value instanceof EmptyMap || $value instanceof \stdClass && get_object_vars($value) === []) {
            return [];
        }

        return \is_array($value) || \is_object($value) || Ops::truthy($value) ? [$value] : [];
    }

    /**
     * The value a path names: its first name from the innermost scope that has it, the rest read from that.
     *
     * @param list<mixed>  $scopes
     * @param list<string> $path
     */
    private static function find(array $scopes, array $path): mixed
    {
        if ($path === []) {
            return $scopes[\count($scopes) - 1] ?? null;
        }
        $value = null;
        for ($i = \count($scopes) - 1; $i >= 0; --$i) {
            if (self::has($scopes[$i], $path[0])) {
                $value = $scopes[$i];
                break;
            }
        }
        foreach ($path as $name) {
            $value = self::member($value, $name);
        }

        return $value;
    }

    private static function has(mixed $scope, string $name): bool
    {
        return match (true) {
            \is_array($scope) => \array_key_exists($name, $scope),
            $scope instanceof NumberedMap => \array_key_exists($name, $scope->items),
            $scope instanceof \ArrayObject => $scope->offsetExists($name),
            $scope instanceof \stdClass => property_exists($scope, $name),
            default => false,
        };
    }

    private static function member(mixed $value, string $name): mixed
    {
        return match (true) {
            \is_array($value) => $value[$name] ?? null,
            $value instanceof NumberedMap => $value->items[$name] ?? null,
            $value instanceof \ArrayObject => $value->offsetExists($name) ? $value->offsetGet($name) : null,
            $value instanceof \stdClass => $value->{$name} ?? null,
            default => null,
        };
    }

    /** Money as the shop writes prices, in its own currency, never converted. */
    public function price(Money $amount): string
    {
        try {
            return $this->shop?->money((string) $amount, Ops::currencyOf($amount)) ?? Ops::text($amount);
        } catch (\InvalidArgumentException $e) {
            throw new ScriptError($e->getMessage(), 0, $e);
        }
    }

    private function printed(mixed $value, ViewNode $node): string
    {
        if ($value instanceof CleanHtml) {
            return $value->html;
        }
        if ($value instanceof Money) {
            return htmlspecialchars($this->price($value), \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5);
        }
        if ($value === null || \is_scalar($value)) {
            return htmlspecialchars(Ops::text($value), \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5);
        }

        throw new ScriptError(\sprintf('{{ %s }} is %s: a template prints text, numbers and the HTML of html.clean() or view(); repeat a list with {{#%1$s}}…{{/%1$s}}', $node->written(), Ops::kind($value)));
    }
}
