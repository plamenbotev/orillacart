<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Adapters;

use OrillaCart\Extension\Assistant\AssistantTool;
use OrillaCart\Extension\Assistant\ToolCall;
use OrillaCart\Extension\Assistant\ToolRefused;
use OrillaCartExtensions\Packages\Application\CallerRights;
use OrillaCartExtensions\Packages\Application\Dto\LoadedPackage;
use OrillaCartExtensions\Packages\Application\Dto\ScriptResponse;
use OrillaCartExtensions\Packages\Application\ScriptedRouteHandler;
use OrillaCartExtensions\Packages\Application\ScriptedRoutes;

/**
 * An extension's manager route as a tool of the assistant's: `route POST "/refunds" { who: manager }` of the extension
 * `payfast` is the tool `x_payfast_post_refunds`, unless the route says `tool: false`. The route's `title`,
 * `description`, `input` (a JSON schema of the body) and `risk` describe it (a route that is not a GET and names no risk
 * the shop knows waits for the owner's yes as one that changes something); without `input` the tool takes `params`,
 * `query` and `body` maps. The handler gets the request map a REST call would give it, as the caller, a manager.
 *
 * @phpstan-import-type Declaration from ScriptedRoutes
 */
final readonly class ScriptedRouteTool implements AssistantTool
{
    private const array RISKS = [self::MONEY, self::DELETING, self::CUSTOMERS, self::OPENING, self::PUBLISHING, self::CHANGES];

    /**
     * @param Declaration $declaration
     * @param string      $path within the extension: /refunds/{id}
     */
    public function __construct(
        private LoadedPackage $loaded,
        private array $declaration,
        private string $method,
        private string $path,
        private ScriptedRouteHandler $handler,
        private CallerRights $rights,
    ) {}

    public function name(): string
    {
        return self::nameOf($this->loaded->slug, $this->declaration, $this->method, $this->path);
    }

    /** @param Declaration $declaration */
    public static function nameOf(string $extension, array $declaration, string $method, string $path): string
    {
        $tool = $declaration['props']['tool'] ?? true;
        $suffix = \is_string($tool) ? $tool : $method . str_replace(['{', '}'], '', $path);

        return 'x_' . $extension . '_' . trim((string) preg_replace('/[^a-z0-9_]+/', '_', strtolower($suffix)), '_');
    }

    /** The routes' tools of each extension are chosen together; the shop holds their names to "x_<extension>_". */
    public function addOn(): string
    {
        return 'x ' . $this->loaded->slug;
    }

    public function title(): string
    {
        $title = $this->declaration['props']['title'] ?? null;

        return \is_string($title) ? $title : ucfirst(str_replace('_', ' ', substr($this->name(), 2)));
    }

    public function description(): string
    {
        $description = $this->declaration['props']['description'] ?? null;

        return \is_string($description) && trim($description) !== '' ? $description : \sprintf('%s %s of the extension "%s".', $this->method, $this->path, $this->loaded->name);
    }

    public function inputSchema(): array
    {
        $schema = [];
        foreach ($this->input() ?? [] as $key => $value) {
            $schema[(string) $key] = $value;
        }
        if ($schema !== []) {
            return $schema;
        }
        $params = array_fill_keys($this->placeholders(), ['type' => 'string']);
        $properties = [
            'query' => ['type' => 'object', 'description' => 'The query parameters, as a map.', 'additionalProperties' => true],
            'body' => ['type' => 'object', 'description' => 'The request body, as a map.', 'additionalProperties' => true],
        ];
        if ($params !== []) {
            $properties = ['params' => ['type' => 'object', 'description' => 'The values of the path\'s placeholders.', 'properties' => $params, 'required' => array_keys($params)], ...$properties];
        }

        return ['type' => 'object', 'properties' => $properties, 'required' => $params === [] ? [] : ['params']];
    }

    public function capability(): string
    {
        return ScriptedRoutes::rightOf($this->declaration);
    }

    public function readOnly(): bool
    {
        return $this->method === 'GET';
    }

    public function risk(): ?string
    {
        $risk = $this->declaration['props']['risk'] ?? null;
        $risk = \is_array($risk) ? ($risk['$spec'] ?? null) : $risk;

        return \is_string($risk) && \in_array($risk, self::RISKS, true) ? $risk : ($this->method === 'DELETE' ? self::DELETING : null);
    }

    public function run(array $arguments, ToolCall $call): ?array
    {
        $structured = $this->input() === null;
        $given = $structured && \is_array($arguments['params'] ?? null) ? $arguments['params'] : $arguments;
        $params = [];
        foreach ($this->placeholders() as $placeholder) {
            $value = $given[$placeholder] ?? null;
            $params[$placeholder] = \is_scalar($value) ? (string) $value : null;
        }
        $within = $this->loaded->slug . ($this->path === '/' ? '' : $this->path);
        $answer = $this->handler->handle($this->method, ScriptedRoutes::PREFIX . $within, [
            'method' => $this->method,
            'path' => $within,
            'params' => $params,
            'query' => $structured && \is_array($arguments['query'] ?? null) ? $arguments['query'] : [],
            'body' => $structured ? ($arguments['body'] ?? null) : array_diff_key($arguments, $params),
            'headers' => [],
            // Who the tool is run for: a key held to a role is told that role's rights, as its maker's screen would be.
            'user' => ScriptedRoutes::user($call->userId, $this->rights->holds(...)),
        ], onlyReads: $this->readOnly());

        return match ($answer->kind) {
            ScriptResponse::ERROR => throw new ToolRefused($answer->message, ['status' => $answer->status]),
            ScriptResponse::HTML => ['html' => $answer->html, 'data' => $answer->data],
            default => $answer->data,
        };
    }

    /** @return non-empty-array<array-key, mixed>|null */
    private function input(): ?array
    {
        $input = $this->declaration['props']['input'] ?? null;

        return \is_array($input) && $input !== [] ? $input : null;
    }

    /** @return list<string> */
    private function placeholders(): array
    {
        preg_match_all('/\{(\w+)\}/', $this->path, $names);

        return $names[1];
    }
}
