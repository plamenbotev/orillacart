<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCart\Extension\Notifications\ShownEmail;
use OrillaCart\Extension\Registry;
use OrillaCart\Extension\Setting;
use OrillaCart\Extension\Storefront\ShownProduct;
use OrillaCartExtensions\Packages\Application\Adapters\DrawnEmailPart;
use OrillaCartExtensions\Packages\Application\Adapters\ScriptedEmailPart;
use OrillaCartExtensions\Packages\Application\Dto\PackageManifest;
use OrillaCartExtensions\Packages\Application\Dto\ScriptResponse;
use OrillaCartExtensions\Scripting\Application\CompiledScript;
use OrillaCartExtensions\Scripting\Application\Dto\Example;
use OrillaCartExtensions\Scripting\Application\Dto\Grant;
use OrillaCartExtensions\Scripting\Application\ExtensionMarkup;
use OrillaCartExtensions\Scripting\Application\ScriptReference;
use OrillaCartExtensions\Scripting\Application\Views;
use OrillaCartExtensions\Scripting\Domain\Ops;
use OrillaCartExtensions\Scripting\Domain\ScriptError;

/**
 * One of an extension's views as the shop would draw it, inside a test's run or a preview's (design 93): its handler is
 * called with what the shop would hand it, and the answer made into HTML by the same rules as on the shop. What
 * fails fails the run, where the shop would show nothing.
 *
 * @phpstan-type Declaration array{kind: string, words: list<string>, name: ?string, props: array<string, mixed>, functions: array<string, string>, nested: list<array<string, mixed>>, handler: ?string}
 */
final readonly class DrawnViews
{
    /** What stands for the blocks an owner puts inside a block that holds others. */
    private const string INNER = '(blocks)';

    /** @param \Closure(): Registry $registry a closure: the registry asks the extensions what they register */
    public function __construct(
        private Views $views,
        private ShownViews $shown,
        private ExtensionMarkup $markup,
        private ProductMockups $mockups,
        private \Closure $registry,
    ) {}

    /**
     * @param CompiledScript          $script what runs; the handler is called in its run
     * @param array<array-key, mixed> $given  as a view of an example has it: settings, a query or arguments, by the kind (Example::VIEWS)
     *
     * @return array{html: string, data: mixed} the HTML, and what the handler answered
     *
     * @throws ScriptError for a view the extension does not declare, or something it does not take
     */
    public function draw(CompiledScript $script, string $kind, string $name, array $given, ?int $product = null): array
    {
        $extension = $script->context()->grant->extension;
        $manifest = new PackageManifest($script->manifest());

        return match ($kind) {
            'site_block', 'product_block' => $this->block($script, $extension, self::declared($manifest, $kind, $name), $given, $product),
            'page', 'admin_page' => $this->page($script, $extension, self::declared($manifest, $kind, $name), $given),
            'route' => $this->route($script, $manifest, $name, $given),
            'slot' => $this->slot($script, $extension, $manifest, $name, array_values($given)),
            'email_part' => $this->emailPart($script, $manifest, self::declared($manifest, $kind, $name), $given),
            default => throw new ScriptError(\sprintf('A view is one of %s, not "%s".', implode(', ', array_keys(Example::VIEWS)), mb_strimwidth($kind, 0, 40, '…'))),
        };
    }

    /**
     * @param Declaration             $declaration
     * @param array<array-key, mixed> $settings
     *
     * @return array{html: string, data: mixed}
     */
    private function block(CompiledScript $script, string $extension, array $declaration, array $settings, ?int $product): array
    {
        $declared = $declaration['props']['settings'] ?? null;
        $keys = array_map(static fn(Setting $setting): string => $setting->key, \is_array($declared) ? PackageManifest::settingsOf($declared) : []);
        $unknown = array_diff(array_map(strval(...), array_keys($settings)), $keys);
        if ($unknown !== []) {
            throw new ScriptError(\sprintf('The block "%s" has no setting "%s": it has %s.', (string) $declaration['name'], reset($unknown), $keys === [] ? 'none' : implode(', ', $keys)));
        }
        $render = ScriptRunner::method($declaration, 'render');
        if ($declaration['kind'] === 'product_block') {
            $args = [Values::record($this->product($product)), $settings];
        } else {
            $context = ['post_id' => null, 'preview' => false, 'content' => ($declaration['props']['inner'] ?? false) === true ? self::INNER : ''];
            $args = ($script->program()->arity($render)[1] ?? 0) === 1 ? [$settings] : [$settings, $context];
        }
        $answer = $script->run($render, ...$args);

        return [
            'html' => $this->shown->block($extension, $declaration, $answer, $this->markup->of($extension)),
            'data' => isset($declaration['props']['template']) ? ShownViews::data($answer) : null,
        ];
    }

    private function product(?int $id): ShownProduct
    {
        return $this->mockups->shown($id ?? ProductMockups::FIRST) ?? throw new ScriptError(\sprintf('A product block is drawn for one of the product mockups, whose ids shop.catalog.list gives, not for product %d.', $id ?? 0));
    }

    /**
     * @param Declaration             $declaration
     * @param array<array-key, mixed> $query
     *
     * @return array{html: string, data: mixed}
     */
    private function page(CompiledScript $script, string $extension, array $declaration, array $query): array
    {
        $path = self::path($declaration['name']);
        $data = $declaration['handler'] === null ? [] : ShownViews::data($script->run($declaration['handler'], self::request($path, $query)));
        $template = $declaration['props']['template'] ?? null;
        if (!\is_string($template)) {
            throw new ScriptError(\sprintf('The %s "%s" names no template.', $declaration['kind'], $path));
        }
        $shown = $data + ['page' => $path];

        // As it is shown: a page is cleaned for the site; an admin screen is always its frame's to read.
        return ['html' => $declaration['kind'] === 'admin_page' ? $this->views->screen($extension, $template, $shown) : $this->shown->html($extension, $declaration, $shown), 'data' => $data];
    }

    /**
     * @param array<array-key, mixed> $query
     *
     * @return array{html: string, data: mixed}
     */
    private function route(CompiledScript $script, PackageManifest $manifest, string $name, array $query): array
    {
        [$method, $path] = str_contains(trim($name), ' ') ? explode(' ', trim($name), 2) : ['GET', $name];
        if (strtoupper($method) !== 'GET') {
            throw new ScriptError(\sprintf('What a GET route answers is shown; a %s route changes something: call its function in a test.', strtoupper($method)));
        }
        $path = self::path($path);
        $declaration = self::named($manifest, 'route', $path)[0] ?? null;
        if ($declaration === null || $declaration['handler'] === null) {
            throw new ScriptError(\sprintf('The extension declares no route "GET %s" (a path is written as declared, {id} and all).', $path));
        }
        $answer = $script->run($declaration['handler'], self::request($path, $query));
        if (!$answer instanceof ScriptResponse) {
            return ['html' => '', 'data' => Ops::plain($answer)];
        }

        return ['html' => $answer->html ?? '', 'data' => $answer->data ?? ($answer->html !== null ? null : ['status' => $answer->status, 'message' => $answer->message, 'url' => $answer->url])];
    }

    /**
     * @param list<mixed> $arguments
     *
     * @return array{html: string, data: mixed}
     */
    private function slot(CompiledScript $script, string $extension, PackageManifest $manifest, string $name, array $arguments): array
    {
        if (!isset(ScriptReference::SLOTS[$name])) {
            throw new ScriptError(\sprintf('There is no slot "%s"; the slots are %s.', $name, implode(', ', array_keys(ScriptReference::SLOTS))));
        }
        $declarations = self::named($manifest, 'slot', $name);
        if ($declarations === []) {
            throw new ScriptError(\sprintf('The extension shows nothing in the slot "%s".', $name));
        }
        $html = '';
        $data = [];
        foreach ($declarations as $declaration) {
            $context = ShownViews::slot($name, $arguments);
            $added = $declaration['handler'] === null ? [] : ShownViews::data($script->run($declaration['handler'], $context));
            $html .= $this->shown->html($extension, $declaration, $added + $context);
            $data += $added;
        }

        return ['html' => $html, 'data' => $data];
    }

    /**
     * @param Declaration             $declaration
     * @param array<array-key, mixed> $arguments the email, as the handler takes it: { kind, order, customer, product, for_shop }
     *
     * @return array{html: string, data: mixed}
     */
    private function emailPart(CompiledScript $script, PackageManifest $manifest, array $declaration, array $arguments): array
    {
        $given = \is_array($arguments[0] ?? null) ? $arguments[0] : [];
        Values::only($given, ['kind', 'order', 'customer', 'product', 'for_shop'], 'An email part');
        $id = static fn(string $record): ?int => isset($given[$record]) ? Ops::integer($given[$record]) : null;
        $email = new ShownEmail(Ops::text($given['kind'] ?? 'order_confirmation'), $id('order'), $id('customer'), $id('product'), Ops::truthy($given['for_shop'] ?? false), true);
        $pieces = ScriptedEmailPart::said($script->run(ScriptRunner::method($declaration, 'pieces'), ScriptedEmailPart::told($email)));
        try {
            $html = ($this->registry)()->emails()->drawn(new DrawnEmailPart((string) $declaration['name'], $pieces, Grant::embedsIn($manifest->needs())), $email);
        } catch (\InvalidArgumentException $e) {
            throw new ScriptError($e->getMessage(), 0, $e);
        }

        return ['html' => $html, 'data' => ['pieces' => $pieces]];
    }

    /**
     * What the extension shows: its views that can be drawn, by kind.
     *
     * @return list<Declaration>
     */
    public static function shown(PackageManifest $manifest, string $kind): array
    {
        return array_values(array_filter($manifest->ofKind($kind), static fn(array $one): bool => match ($kind) {
            'page', 'admin_page', 'slot' => \is_string($one['props']['template'] ?? null),
            'route' => strtoupper($one['words'][0] ?? 'GET') === 'GET' && $one['handler'] !== null,
            default => true,
        }));
    }

    /**
     * The declarations of a view: one, but for a slot, which may have several.
     *
     * @return list<Declaration>
     */
    public static function named(PackageManifest $manifest, string $kind, string $name): array
    {
        $paths = \in_array($kind, ['page', 'admin_page', 'route'], true);
        $name = $paths ? self::path((string) preg_replace('/^GET\s+/i', '', trim($name))) : $name;

        return array_values(array_filter(self::shown($manifest, $kind), static fn(array $one): bool => ($paths ? self::path($one['name']) : $one['name']) === $name));
    }

    /** @return Declaration */
    private static function declared(PackageManifest $manifest, string $kind, string $name): array
    {
        $declarations = self::shown($manifest, $kind);

        return self::named($manifest, $kind, $name)[0]
            ?? throw new ScriptError(\sprintf('The extension declares no %s "%s": it has %s.', $kind, $name, $declarations === [] ? 'none' : implode(', ', array_column($declarations, 'name'))));
    }

    private static function path(?string $name): string
    {
        return '/' . trim((string) $name, '/');
    }

    /**
     * What a page or a route is asked with, by a manager opening it.
     *
     * @param array<array-key, mixed> $query
     *
     * @return array<string, mixed>
     */
    private static function request(string $path, array $query): array
    {
        return ['method' => 'GET', 'path' => $path, 'params' => [], 'query' => $query, 'body' => null, 'raw' => '', 'headers' => [], 'user' => ['id' => null] + ScriptedRoutes::user(0, static fn(string $capability): bool => true)];
    }
}
