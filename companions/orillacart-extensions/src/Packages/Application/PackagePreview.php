<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\Dto\PreviewExtension;
use OrillaCartExtensions\Packages\Application\Dto\PreviewView;
use OrillaCartExtensions\Packages\Application\Dto\ScriptResponse;
use OrillaCartExtensions\Packages\Domain\HandlerFailed;
use OrillaCartExtensions\Packages\Domain\PackageNotFound;
use OrillaCartExtensions\Packages\Domain\PackageRuleViolation;
use OrillaCartExtensions\Scripting\Application\ScriptReference;
use OrillaCartExtensions\Scripting\Application\Views;
use OrillaCartExtensions\Scripting\Domain\Ops;

/**
 * An extension's views rendered on demand (`POST /addons/extensions/{id}/preview`, the assistant's extensions_preview):
 * what a page, an admin page, a slot or a GET route would show, for whoever writes the extension without
 * opening a browser. The handler runs as the shop runs it, as a manager, with the query or arguments given, but
 * only reading: a preview shows, and the assistant calls it without asking the owner, so nothing it runs may
 * change the shop, mail, call out or push a job (a handler that tries is refused, as on a read-only key). A route
 * that changes something is called as its own tool, which asks when the owner said to. A refusal is the answer,
 * an error what the screen would say.
 */
final readonly class PackagePreview
{
    public function __construct(
        private PackageService $packages,
        private ScriptRunner $runner,
        private Views $views,
        private ShownViews $shown,
        private ShownSlots $slots,
        private ReadingRuns $reading,
    ) {}

    /**
     * @throws PackageNotFound
     * @throws PackageRuleViolation for a view the extension does not declare, or one that fails
     */
    public function render(string $slug, PreviewExtension $command): PreviewView
    {
        // Every run below only reads, the other extensions' slots included: they run as part of this one.
        $this->reading->enter(true);
        try {
            return $this->view($this->loaded($slug), $slug, $command);
        } finally {
            $this->reading->leave(true);
        }
    }

    /**
     * @throws PackageRuleViolation
     */
    private function view(LoadedPackage $loaded, string $slug, PreviewExtension $command): PreviewView
    {
        if ($command->kind === PreviewExtension::SLOT) {
            if (!isset(ScriptReference::SLOTS[$command->name])) {
                throw new PackageRuleViolation('There is no slot "%1$s"; the slots are %2$s.', 'orillacart_extension_no_such_view', values: [$command->name, implode(', ', array_keys(ScriptReference::SLOTS))]);
            }

            return new PreviewView($this->slots->render($command->name, $command->arguments), null);
        }
        if ($command->kind === PreviewExtension::ROUTE) {
            return $this->route($loaded, $command);
        }
        $path = '/' . trim($command->name, '/');
        foreach ($loaded->manifest->ofKind($command->kind) as $declaration) {
            if ('/' . trim((string) $declaration['name'], '/') !== $path) {
                continue;
            }
            $template = $declaration['props']['template'] ?? null;
            if (!\is_string($template)) {
                throw new PackageRuleViolation('The %1$s "%2$s" names no template.', 'orillacart_extension_no_such_view', values: [$command->kind, $path]);
            }
            $data = $declaration['handler'] === null ? [] : $this->handled($loaded, (string) $declaration['handler'], [self::request($path, $command->query)]);

            $shown = $data + ['page' => $path];
            // As it is shown: a page is cleaned for the site; what shows in a frame, an admin screen always, is the frame's to read.
            $html = $command->kind === PreviewExtension::ADMIN_PAGE ? $this->views->screen($slug, $template, $shown) : $this->shown->html($slug, $declaration, $shown);

            return new PreviewView($html, $data);
        }

        throw new PackageRuleViolation('The extension declares no %1$s "%2$s".', 'orillacart_extension_no_such_view', values: [$command->kind, $path]);
    }

    private function route(LoadedPackage $loaded, PreviewExtension $command): PreviewView
    {
        $split = preg_split('/\s+/', trim($command->name), 2);
        $parts = $split === false ? [] : $split;
        [$method, $path] = \count($parts) === 2 ? [strtoupper($parts[0]), $parts[1]] : ['GET', $parts[0] ?? '/'];
        $path = '/' . trim($path, '/');
        if ($method !== 'GET') {
            throw new PackageRuleViolation('A preview shows what a GET route answers; a %s route changes something, so call it as its own tool, which asks first when the owner said so.', 'orillacart_extension_preview_reads', values: [$method]);
        }
        foreach ($loaded->manifest->ofKind('route') as $declaration) {
            if (strtoupper($declaration['words'][0] ?? 'GET') !== $method || '/' . trim((string) $declaration['name'], '/') !== $path || $declaration['handler'] === null) {
                continue;
            }
            $request = ['method' => $method] + self::request($path, $command->query);
            try {
                $answer = $this->runner->run($loaded, (string) $declaration['handler'], [$request], onlyReads: true);
            } catch (HandlerFailed $e) {
                throw new PackageRuleViolation('The handler %1$s: %2$s', 'orillacart_extension_view_failed', values: [$e->kind === HandlerFailed::REFUSED ? 'refused' : 'failed', $e->getMessage()]);
            }
            if ($answer instanceof ScriptResponse) {
                if ($answer->kind === ScriptResponse::HTML && $answer->html !== null) {
                    return new PreviewView($answer->html, $answer->data);
                }

                return new PreviewView('', $answer->data ?? ['status' => $answer->status, 'message' => $answer->message, 'url' => $answer->url]);
            }
            $plain = Ops::plain($answer);

            return new PreviewView('', \is_array($plain) ? self::map($plain) : ['result' => $plain]);
        }

        throw new PackageRuleViolation('The extension declares no route "%1$s %2$s" (a path is written as declared, {id} and all; a route with parameters is called as a tool instead).', 'orillacart_extension_no_such_view', values: [$method, $path]);
    }

    /**
     * @param list<mixed> $args
     *
     * @return array<string, mixed>
     */
    private function handled(LoadedPackage $loaded, string $method, array $args): array
    {
        try {
            $answer = $this->runner->run($loaded, $method, $args, onlyReads: true);
        } catch (HandlerFailed $e) {
            throw new PackageRuleViolation('The handler %s: %s', 'orillacart_extension_view_failed', values: [$e->kind === HandlerFailed::REFUSED ? 'refused' : 'failed', $e->getMessage()]);
        }

        return ShownViews::data($answer);
    }

    /**
     * @param array<mixed> $value
     *
     * @return array<string, mixed>
     */
    private static function map(array $value): array
    {
        $map = [];
        foreach ($value as $key => $item) {
            $map[(string) $key] = $item;
        }

        return $map;
    }

    private function loaded(string $slug): LoadedPackage
    {
        foreach ($this->packages->loaded() as $loaded) {
            if ($loaded->slug === $slug) {
                return $loaded;
            }
        }
        $this->packages->package($slug);

        throw new PackageRuleViolation('The extension is not enabled: enable it to preview its views.', 'orillacart_extension_not_enabled');
    }

    /**
     * @param array<string, mixed>      $query
     *
     * @return array<string, mixed>
     */
    private static function request(string $path, array $query): array
    {
        return ['method' => 'GET', 'path' => $path, 'params' => [], 'query' => $query, 'body' => null, 'raw' => '', 'headers' => [], 'user' => ['id' => null] + ScriptedRoutes::user(0, static fn(string $capability): bool => true)];
    }
}
