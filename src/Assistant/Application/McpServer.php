<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Application;

use OrillaCart\Assistant\Application\Dto\ApprovalRequest;
use OrillaCart\Assistant\Application\Dto\AssistantChoices;
use OrillaCart\Assistant\Application\Dto\CallApproval;
use OrillaCart\Assistant\Application\Dto\Caller;
use OrillaCart\Assistant\Application\Dto\McpReply;
use OrillaCart\Assistant\Application\Dto\ToolDefinition;
use OrillaCart\Assistant\Application\Dto\ToolOutcome;
use OrillaCart\Extension\Assistant\AssistantText;
use OrillaCart\Extension\Assistant\Told;
use OrillaCart\Shared\Extension\InstalledExtensions;
use OrillaCart\Shared\Security\SecretKeys;

/**
 * The shop's MCP server: one JSON-RPC message in, one answer out, over Streamable HTTP with JSON answers.
 *
 * It speaks revision 2026-07-28, where every request carries its protocol version and the client's capabilities
 * in `_meta` and the HTTP headers repeat the method and the tool's name, and the earlier revisions whose
 * clients start with `initialize`. No session is kept: each request stands alone, as both allow.
 */
final readonly class McpServer
{
    public const string MODERN = '2026-07-28';

    /** Revisions with the initialize handshake, newest first. */
    public const array LEGACY = ['2025-11-25', '2025-06-18', '2025-03-26'];

    private const string META_VERSION = 'io.modelcontextprotocol/protocolVersion';
    private const string META_CAPABILITIES = 'io.modelcontextprotocol/clientCapabilities';
    private const string META_SERVER = 'io.modelcontextprotocol/serverInfo';

    private const int PARSE_ERROR = -32700;
    private const int INVALID_REQUEST = -32600;
    private const int METHOD_NOT_FOUND = -32601;
    private const int INVALID_PARAMS = -32602;
    private const int HEADER_MISMATCH = -32020;
    private const int UNSUPPORTED_VERSION = -32022;

    /** Methods whose `Mcp-Name` header repeats a parameter. */
    private const array NAMED = ['tools/call' => 'name', 'prompts/get' => 'name', 'resources/read' => 'uri'];

    /** How long a client may keep the list of tools, in milliseconds: they change when add-ons do. */
    private const int LIST_TTL = 300_000;

    /** How long the owner has to answer whether a risky tool may run, in seconds. */
    private const int ASK_TTL = 900;

    /** The most of what a call would do a client's question carries; the shop's approval page shows all of it. */
    private const int ASK_MOST = 4000;

    /** The owner's yes, as the client's form asks for it. */
    private const string CONFIRM = 'confirm';

    /** The shop at a glance, as a resource. */
    private const array OVERVIEW = [
        'uri' => 'orillacart://shop',
        'name' => 'shop',
        'title' => 'The shop at a glance',
        'description' => 'The shop\'s name and address, country and currency, whether visitors can order, and what still stops it from selling.',
        'mimeType' => 'application/json',
    ];

    /** The shop's REST API, for an extension's template or page script that calls the shop (the cart, the account). */
    private const array REST_API = [
        'uri' => 'orillacart://rest-api',
        'name' => 'rest_api',
        'title' => 'The shop\'s REST API',
        'description' => 'Every route of the shop\'s REST API with its inputs and who may call it: for an extension\'s template or page script that calls the shop from the browser (window.orillacart.api), and for anything the tools do not cover.',
        'mimeType' => 'text/markdown',
    ];

    /** The addresses of the shop's own texts, which no add-on's may have. */
    public const array TEXTS = [self::OVERVIEW['uri'], self::REST_API['uri']];

    /** Ways to start, for the owner to pick in their client. */
    private const array PROMPTS = [
        'set_up_shop' => [
            'name' => 'set_up_shop',
            'title' => 'Set up my shop',
            'description' => 'Walks the owner through the setup: their business, where they sell, tax, shipping, payments, legal pages and emails; shows the plan and applies it when they agree.',
            'text' => <<<'TEXT'
                Help me set up my shop so that it is ready to sell and follows the rules where I sell.

                1. Read the shop resource (or show_readiness) and show_setup_answers to see what is done.
                2. Ask me about my business, one step at a time, in plain words: who and where I sell to, whether I am registered for VAT or sales tax, how I ship, how I take payment, and who sends the emails. show_country_profile tells you what my country asks.
                3. Save each step's answers with its tool (setup_answer_business, setup_answer_selling, setup_answer_tax, and so on), correcting what a refusal names.
                4. Call plan_setup and tell me, in plain words, what would be created, changed, kept or replaced. Point out anything marked as a warning.
                5. Only when I say yes, call apply_setup with the plan's fingerprint. Then show_readiness, and tell me what still stops the shop or is advised.

                Do not invent legal facts: the legal pages are drafts for me or a lawyer to check.
                TEXT,
        ],
        'review_orders' => [
            'name' => 'review_orders',
            'title' => 'Review today\'s orders',
            'description' => 'Goes through the day\'s orders and the ones that need attention, and says what to do about each; changes nothing unasked.',
            'text' => <<<'TEXT'
                Review my orders for today.

                Use list_orders with placed_from set to the start of today in the shop's time zone, and again with attention: true for the orders that need me. For each order that needs something (unpaid, on hold, backordered, a failed payment, not shipped when it should be), say what it needs and what you would do. Then give me the day's count and total.

                Do not change anything until I say which actions to take.
                TEXT,
        ],
        'running_low' => [
            'name' => 'running_low',
            'title' => 'What is running low',
            'description' => 'Finds the products whose stock is at or below their stockroom\'s low-stock warning, and suggests what to reorder.',
            'text' => <<<'TEXT'
                Tell me what is running low.

                Use list_stockrooms for each stockroom's low-stock warning, then page through show_stock_sheet for each stockroom. List the products and variations at or below the warning, and those owed on backorder, with how many are left. Suggest how many to reorder, from what sold lately (show_products_report) if you can.

                Do not change any stock levels.
                TEXT,
        ],
    ];

    /** The tools that reach the ones not listed, for a key that is not listed all of them. */
    public const string FIND = 'find_tools';
    public const string DESCRIBE = 'describe_tool';
    public const string RUN = 'run_tool';
    /** The same for tools that only read, so an app whose user lets reading through need not ask for these. */
    public const string READ = 'run_reading_tool';

    /** The finder's names, which no other tool may take. */
    public const array FINDER = [self::FIND, self::DESCRIBE, self::RUN, self::READ];

    /** Why a yes did not run the call: it ran once on it already. */
    private const string USED_ALREADY = "The owner's yes was used already: the call ran once on it. If it should run again, call it again for a new yes.";

    /** Why a yes did not run the call: what it would do is not what the owner read. */
    private const string CHANGED_SINCE = 'What the call would do changed since the owner was asked, so their yes does not cover it: nothing was done. Call it again to ask them about it as it is now.';

    /** The risks in words, for the question the owner is asked. */
    private const array RISK_WORDS = [
        'money' => 'Money moves.',
        'deleting' => 'Something is deleted.',
        'customers' => 'Customers hear of it.',
        'opening' => 'The shop opens or closes, or many settings change at once.',
        'publishing' => 'What customers read or agree to changes.',
        'changes' => 'Something else in the shop changes.',
        'code' => 'It runs code whose effects depend on it: money may move, customers may hear of it, the shop may change.',
    ];

    public function __construct(
        private AssistantTools $tools,
        private AssistantContext $context,
        private RequestStates $states,
        private CallApprovals $approvals,
        private RestReference $restApi,
        private InstalledExtensions $extensions,
    ) {}

    /**
     * @param mixed                 $message the decoded body; null when it was not JSON
     * @param array<string, string> $headers the request's headers, names in lower case
     */
    public function handle(mixed $message, array $headers, Caller $caller): McpReply
    {
        if ($message === null) {
            return self::error(400, null, self::PARSE_ERROR, 'The body is not JSON.');
        }
        if (!\is_array($message) || array_is_list($message)) {
            return self::error(400, null, self::INVALID_REQUEST, 'Send one JSON-RPC request per POST; batches are not taken.');
        }
        $id = \is_string($message['id'] ?? null) || \is_int($message['id'] ?? null) ? $message['id'] : null;
        $method = $message['method'] ?? null;
        if (($message['jsonrpc'] ?? null) !== '2.0' || !\is_string($method)) {
            return self::error(400, $id, self::INVALID_REQUEST, 'Not a JSON-RPC 2.0 request.');
        }
        $params = \is_array($message['params'] ?? null) ? $message['params'] : [];
        if (!\array_key_exists('id', $message)) {
            // A notification: initialized, cancelled. Nothing is kept, so each is taken and needs no answer.
            return new McpReply(202, null);
        }
        if ($id === null) {
            return self::error(400, null, self::INVALID_REQUEST, 'A request\'s id is a string or a number, never null.');
        }
        if ($method === 'initialize') {
            return $this->initialize($id, $params);
        }

        $version = $this->version($method, $params, $headers);
        if ($version instanceof McpReply) {
            return $version->body === null ? $version : new McpReply($version->status, ['id' => $id] + $version->body);
        }
        $modern = $version === self::MODERN;
        $meta = \is_array($params['_meta'] ?? null) ? $params['_meta'] : [];

        $result = match ($method) {
            'server/discover' => $this->discover(),
            'ping' => [],
            'tools/list' => $this->listTools($caller, $modern),
            'tools/call' => $this->callTool($params, $caller, $modern, $meta),
            'prompts/list' => self::list('prompts', array_map(static fn(array $prompt): array => array_diff_key($prompt, ['text' => true]), array_values(self::PROMPTS)), $modern),
            'prompts/get' => $this->prompt($params),
            'resources/list' => self::list('resources', [self::OVERVIEW, ...array_map(static fn(AssistantText $text): array => ['uri' => $text->uri, 'name' => $text->name, 'title' => $text->title, 'description' => $text->description, 'mimeType' => $text->type], $this->extensions->assistantTexts()), self::REST_API], $modern),
            'resources/read' => $this->resource($params),
            'resources/templates/list' => self::list('resourceTemplates', [], $modern),
            default => null,
        };
        if ($result === null) {
            return self::error($modern ? 404 : 200, $id, self::METHOD_NOT_FOUND, "The shop has no method {$method}.");
        }
        if ($result instanceof McpReply) {
            return $result->body === null ? $result : new McpReply($result->status, ['id' => $id] + $result->body);
        }
        if ($modern) {
            $result += ['resultType' => 'complete'];
            $meta = \is_array($result['_meta'] ?? null) ? $result['_meta'] : [];
            $result['_meta'] = $meta + [self::META_SERVER => $this->serverInfo()];
        }

        return new McpReply(200, ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result === [] ? new \stdClass() : $result]);
    }

    /**
     * The versions the shop speaks, newest first.
     *
     * @return list<string>
     */
    public static function versions(): array
    {
        return [self::MODERN, ...self::LEGACY];
    }

    /**
     * The handshake of the earlier revisions: the client's version when the shop speaks it, else the newest of them.
     *
     * @param array<array-key, mixed> $params
     */
    private function initialize(int|string $id, array $params): McpReply
    {
        $asked = $params['protocolVersion'] ?? null;

        return new McpReply(200, ['jsonrpc' => '2.0', 'id' => $id, 'result' => [
            'protocolVersion' => \is_string($asked) && \in_array($asked, self::LEGACY, true) ? $asked : self::LEGACY[0],
            'capabilities' => self::capabilities(),
            'serverInfo' => $this->serverInfo(),
            'instructions' => $this->context->instructions(),
        ]]);
    }

    /**
     * The revision a request speaks, from its `_meta` and its headers, or the error that refuses it. A modern
     * request must repeat its version, method and name in the headers, and the headers must say what the body
     * says. A request without either is from a client older than the version header.
     *
     * @param array<array-key, mixed> $params
     * @param array<string, string>   $headers
     */
    private function version(string $method, array $params, array $headers): string|McpReply
    {
        $meta = \is_array($params['_meta'] ?? null) ? $params['_meta'] : [];
        $declared = $meta[self::META_VERSION] ?? null;
        $header = $headers['mcp-protocol-version'] ?? null;
        if ($declared === null) {
            if ($header === null) {
                return '2025-03-26';
            }
            if (\in_array($header, self::LEGACY, true)) {
                return $header;
            }
            if ($header === self::MODERN) {
                return self::error(400, null, self::HEADER_MISMATCH, 'MCP-Protocol-Version says ' . self::MODERN . ' but the request has no io.modelcontextprotocol/protocolVersion in _meta.');
            }

            return self::unsupported($header);
        }
        if (!\is_string($declared)) {
            return self::error(400, null, self::INVALID_REQUEST, 'io.modelcontextprotocol/protocolVersion must be a string.');
        }
        if ($header !== null && $header !== $declared) {
            return self::error(400, null, self::HEADER_MISMATCH, "MCP-Protocol-Version says {$header} but _meta says {$declared}.");
        }
        if (!\in_array($declared, self::versions(), true)) {
            return self::unsupported($declared);
        }
        if ($declared !== self::MODERN) {
            return $declared;
        }
        if ($header === null) {
            return self::error(400, null, self::HEADER_MISMATCH, 'The MCP-Protocol-Version header is missing.');
        }
        if (($headers['mcp-method'] ?? null) !== $method) {
            return self::error(400, null, self::HEADER_MISMATCH, isset($headers['mcp-method']) ? "Mcp-Method says {$headers['mcp-method']} but the body says {$method}." : 'The Mcp-Method header is missing.');
        }
        if (isset(self::NAMED[$method])) {
            $named = $params[self::NAMED[$method]] ?? null;
            $given = isset($headers['mcp-name']) ? self::decoded($headers['mcp-name']) : null;
            if ($given === null) {
                return self::error(400, null, self::HEADER_MISMATCH, 'The Mcp-Name header is missing or not readable.');
            }
            if ($given !== $named) {
                return self::error(400, null, self::HEADER_MISMATCH, 'Mcp-Name does not match the body.');
            }
        }

        return $declared;
    }

    /** A header value, decoded when it uses the base64 sentinel: =?base64?…?=. */
    private static function decoded(string $value): ?string
    {
        if (preg_match('/^=\?base64\?([A-Za-z0-9+\/=]*)\?=$/D', $value, $match) === 1) {
            $decoded = base64_decode($match[1], true);

            return $decoded === false ? null : $decoded;
        }

        return $value;
    }

    private static function unsupported(string $requested): McpReply
    {
        return new McpReply(400, ['jsonrpc' => '2.0', 'id' => null, 'error' => [
            'code' => self::UNSUPPORTED_VERSION,
            'message' => 'Unsupported protocol version',
            'data' => ['supported' => self::versions(), 'requested' => $requested],
        ]]);
    }

    /** @return array<string, mixed> */
    private function discover(): array
    {
        return [
            'supportedVersions' => self::versions(),
            'capabilities' => self::capabilities(),
            'instructions' => $this->context->instructions(),
            'ttlMs' => self::LIST_TTL,
            'cacheScope' => 'private',
        ];
    }

    /** @return array<string, mixed> */
    private static function capabilities(): array
    {
        return ['tools' => ['listChanged' => false], 'prompts' => ['listChanged' => false], 'resources' => ['listChanged' => false, 'subscribe' => false]];
    }

    /**
     * @param array<array-key, mixed> $params
     *
     * @return array<string, mixed>|McpReply
     */
    private function prompt(array $params): array|McpReply
    {
        $prompt = self::PROMPTS[\is_string($params['name'] ?? null) ? $params['name'] : ''] ?? null;
        if ($prompt === null) {
            return self::error(200, null, self::INVALID_PARAMS, 'No such prompt; prompts/list names them.');
        }

        return ['description' => $prompt['description'], 'messages' => [['role' => 'user', 'content' => ['type' => 'text', 'text' => $prompt['text']]]]];
    }

    /**
     * @param array<array-key, mixed> $params
     *
     * @return array<string, mixed>|McpReply
     */
    private function resource(array $params): array|McpReply
    {
        $uri = $params['uri'] ?? null;
        $text = array_find($this->extensions->assistantTexts(), static fn(AssistantText $text): bool => $text->uri === $uri);
        if ($text !== null) {
            return ['contents' => [['uri' => $text->uri, 'mimeType' => $text->type, 'text' => ($text->text)()]]];
        }
        if ($uri === self::REST_API['uri']) {
            return ['contents' => [['uri' => self::REST_API['uri'], 'mimeType' => 'text/markdown', 'text' => $this->restApi->markdown()]]];
        }
        if ($uri !== self::OVERVIEW['uri']) {
            return self::error(200, null, self::INVALID_PARAMS, 'No such resource; resources/list names them.');
        }
        $text = json_encode($this->context->overview(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return ['contents' => [['uri' => self::OVERVIEW['uri'], 'mimeType' => 'application/json', 'text' => $text === false ? '{}' : $text]]];
    }

    /** @return array{name: string, title: string, version: string} */
    private function serverInfo(): array
    {
        return ['name' => 'orillacart', 'title' => $this->context->shopName(), 'version' => $this->context->version()];
    }

    /** @return array<string, mixed> */
    private function listTools(Caller $caller, bool $modern): array
    {
        $tools = $caller->choices->list === AssistantChoices::FIND_ON_DEMAND ? [] : $this->tools->offered($caller);
        if ($caller->choices->list === AssistantChoices::EVERYDAY) {
            $tools = array_values(array_filter($tools, static fn(ToolDefinition $tool): bool => \in_array($tool->name, EverydayTools::NAMES, true)));
        }
        if ($caller->choices->list !== AssistantChoices::ALL_TOOLS) {
            $tools = [...self::finders($caller), ...$tools];
        }

        return self::list('tools', array_map(static fn(ToolDefinition $tool): array => $tool->toMcp(), $tools), $modern);
    }

    /**
     * The tools that reach the ones not listed; a key that only reads has no use for the one that runs a change.
     *
     * @return list<ToolDefinition>
     */
    private static function finders(Caller $caller): array
    {
        $name = ['type' => 'string', 'minLength' => 1, 'maxLength' => 128];

        $run = static fn(string $called, string $title, string $description, bool $reads): ToolDefinition => new ToolDefinition($called, $title, $description, ['type' => 'object', 'properties' => ['name' => $name, 'arguments' => ['type' => 'object']], 'required' => ['name'], 'additionalProperties' => false], $reads, false, $reads, null, 'Assistant', 'manage_orillacart', unasked: $reads ? null : 'runs another tool, which asks for itself');
        $finders = [
            new ToolDefinition(self::DESCRIBE, 'Describe tool', 'One of the shop\'s tools in full: what it does, what it risks, and its arguments as JSON Schema. Find it with find_tools; run it with run_tool, or run_reading_tool when it only reads.', ['type' => 'object', 'properties' => ['name' => $name], 'required' => ['name'], 'additionalProperties' => false], true, false, true, null, 'Assistant', 'manage_orillacart'),
            new ToolDefinition(self::FIND, 'Find tools', 'The shop has far more tools than are listed, for every screen of its admin: look here before you say something cannot be done. Gives those whose name, title or description has the words (refund, stock, tax, setup…), or all of an area; nothing changes. Each comes with its name, what it does and whether it only reads.', ['type' => 'object', 'properties' => ['words' => ['type' => 'string', 'maxLength' => 200], 'area' => ['type' => 'string', 'maxLength' => 100]], 'additionalProperties' => false], true, false, true, null, 'Assistant', 'manage_orillacart'),
            $run(self::READ, 'Run reading tool', 'Runs one of the shop\'s tools that only read (read_only in find_tools), with its arguments as describe_tool gives them; nothing changes.', true),
        ];

        return $caller->readOnly ? $finders : [...$finders, $run(self::RUN, 'Run tool', 'Runs one of the shop\'s tools with its arguments, as describe_tool gives them. Some ask the owner first.', false)];
    }

    /**
     * The finders' answers: tools found, one described.
     *
     * @param array<string, mixed> $arguments
     */
    private function find(string $name, array $arguments, Caller $caller): ToolOutcome
    {
        $offered = $this->tools->offered($caller);
        if ($name === self::DESCRIBE) {
            foreach ($offered as $tool) {
                if ($tool->name === ($arguments['name'] ?? null)) {
                    return ToolOutcome::done($tool->toMcp() + ['area' => $tool->area, 'risk' => $tool->risk]);
                }
            }

            return ToolOutcome::refused('No tool of that name; find_tools lists them.');
        }
        $words = \is_string($arguments['words'] ?? null) ? preg_split('/\W+/u', mb_strtolower($arguments['words']), -1, PREG_SPLIT_NO_EMPTY) : [];
        $area = \is_string($arguments['area'] ?? null) ? mb_strtolower($arguments['area']) : null;
        $scored = [];
        foreach ($offered as $tool) {
            if ($area !== null && mb_strtolower($tool->area) !== $area) {
                continue;
            }
            $text = mb_strtolower($tool->name . ' ' . $tool->title . ' ' . $tool->description);
            $score = 0;
            foreach (\is_array($words) ? $words : [] as $word) {
                $score += substr_count(mb_strtolower($tool->name), $word) * 3 + substr_count($text, $word);
            }
            if ($words === [] || $score > 0) {
                $scored[] = [$score, $tool];
            }
        }
        usort($scored, static fn(array $a, array $b): int => [$b[0], $a[1]->name] <=> [$a[0], $b[1]->name]);
        $found = array_map(static fn(array $pair): array => ['name' => $pair[1]->name, 'description' => $pair[1]->description, 'area' => $pair[1]->area, 'read_only' => $pair[1]->readOnly, 'risk' => $pair[1]->risk], \array_slice($scored, 0, 40));

        return ToolOutcome::done(['tools' => $found, 'areas' => array_values(array_unique(array_map(static fn(ToolDefinition $tool): string => $tool->area, $offered)))]);
    }

    /**
     * @param list<mixed> $items
     *
     * @return array<string, mixed>
     */
    private static function list(string $key, array $items, bool $modern): array
    {
        $list = [$key => $items];

        // Each key sees its own tools, so shared caches may not keep the list.
        return $modern ? $list + ['ttlMs' => self::LIST_TTL, 'cacheScope' => 'private'] : $list;
    }

    /**
     * @param array<array-key, mixed> $params
     * @param array<array-key, mixed> $meta
     *
     * @return array<string, mixed>|McpReply
     */
    private function callTool(array $params, Caller $caller, bool $modern, array $meta): array|McpReply
    {
        $name = $params['name'] ?? null;
        $arguments = $params['arguments'] ?? [];
        if (!\is_string($name)) {
            return self::error(200, null, self::INVALID_PARAMS, 'Name the tool to call.');
        }
        if (!\is_array($arguments) || ($arguments !== [] && array_is_list($arguments))) {
            return self::error(200, null, self::INVALID_PARAMS, 'The arguments must be an object.');
        }
        $arguments = array_filter($arguments, \is_string(...), ARRAY_FILTER_USE_KEY);
        if (json_encode($arguments) === false) {
            // A number JSON cannot hold (1e999 is read as infinity) or text that is not UTF-8: the call could not
            // be told apart from others in the owner's yes, nor shown to them, so it is not run.
            return self::error(200, null, self::INVALID_PARAMS, 'The arguments hold a number that is not finite or text that is not UTF-8: send finite numbers and UTF-8 text.');
        }
        if ($caller->choices->list !== AssistantChoices::ALL_TOOLS) {
            if ($name === self::FIND || $name === self::DESCRIBE) {
                return self::toolResult($this->find($name, $arguments, $caller), $modern);
            }
            if ($name === self::RUN || $name === self::READ) {
                $inner = $arguments['name'] ?? null;
                if (!\is_string($inner) || \in_array($inner, self::FINDER, true)) {
                    return self::error(200, null, self::INVALID_PARAMS, "{$name} runs one of the shop's tools: name it.");
                }
                if ($name === self::READ && $this->tools->find($inner, $caller)?->readOnly === false) {
                    return self::toolResult(ToolOutcome::refused("{$inner} changes something: run it with run_tool."), $modern);
                }

                return $this->callTool(['name' => $inner, 'arguments' => $arguments['arguments'] ?? []] + array_intersect_key($params, ['inputResponses' => true, 'requestState' => true]), $caller, $modern, $meta);
            }
        }
        $tool = $this->tools->find($name, $caller);
        if ($tool === null) {
            return self::error(200, null, self::INVALID_PARAMS, "Unknown tool: {$name}");
        }
        if ($this->tools->asksFirst($tool, $caller) || $this->tools->reachesOut($arguments, $caller)) {
            try {
                $asked = $this->ask($tool, $arguments, $params, $caller, $modern, $meta);
            } catch (CallRefused $e) {
                $asked = self::toolResult(ToolOutcome::refused($e->getMessage()), $modern);
            }
            if ($asked !== null) {
                return $asked;
            }
        }
        $outcome = $this->tools->call($name, $arguments, $caller);
        if ($outcome === null) {
            return self::error(200, null, self::INVALID_PARAMS, "Unknown tool: {$name}");
        }

        return self::toolResult($outcome, $modern);
    }

    /**
     * Asks the owner before a tool whose risk they want to be asked about: through the client (MCP elicitation,
     * a form with one yes), and runs it only on the retry that carries their yes and the state the question was
     * asked with, once. Null when the owner said yes; else the question, or why the tool did not run.
     *
     * @param array<string, mixed>    $arguments
     * @param array<array-key, mixed> $params
     * @param array<array-key, mixed> $meta
     *
     * @return array<string, mixed>|null
     */
    private function ask(ToolDefinition $tool, array $arguments, array $params, Caller $caller, bool $modern, array $meta): ?array
    {
        if (\is_string($arguments['file_url'] ?? null) && $this->tools->asksFirst($tool, $caller)) {
            // The yes would be for an address, and whoever serves it could change the file after: the file itself
            // comes with the call, so the yes is for what it holds.
            return self::toolResult(ToolOutcome::refused("{$tool->name} waits for the owner's yes, which must cover the file itself: send it as file_base64, not file_url."), $modern);
        }
        $capabilities = \is_array($meta[self::META_CAPABILITIES] ?? null) ? $meta[self::META_CAPABILITIES] : [];
        $elicitation = $capabilities['elicitation'] ?? null;
        $digest = hash('sha256', $tool->name . "\n" . json_encode(self::sorted($arguments), JSON_THROW_ON_ERROR));
        $page = $this->approvals->find($caller, $digest);
        if ($caller->keyId === null || $caller->choices->answer === AssistantChoices::ON_PAGE) {
            // The app holds the key and would carry the answer: only the owner's page, behind their login, says yes.
            // A caller without a key (an application password, a script in a logged-in browser) has no choice kept
            // for it that says the app may be trusted with the answer, so the page it is.
            return $this->approvalPage($tool, $arguments, $caller, $digest, $modern, $modern && \is_array($elicitation) && isset($elicitation['url']));
        }
        if (!$modern || !\is_array($elicitation) || ($elicitation !== [] && !isset($elicitation['form'])) || ($page !== null && $page->state !== CallApproval::WAITING)) {
            // Answered on the shop's page (where a long question is read whole), that answer holds.
            return $this->approvalPage($tool, $arguments, $caller, $digest, $modern);
        }
        $responses = \is_array($params['inputResponses'] ?? null) ? $params['inputResponses'] : [];
        $state = $params['requestState'] ?? null;
        $answer = \is_array($responses[self::CONFIRM] ?? null) ? $responses[self::CONFIRM] : null;
        if ($answer !== null && \is_string($state)) {
            $asked = $this->states->redeem($state);
            if ($asked !== null && ($asked['user'] ?? null) === $caller->userId && ($asked['key'] ?? null) === $caller->keyId && ($asked['call'] ?? null) === $digest) {
                if (($asked['what'] ?? null) !== self::digestOf($this->what($tool, $arguments, $caller))) {
                    // The yes is for what the owner read; the shop changed since (an order's items, a balance).
                    return self::toolResult(ToolOutcome::refused(self::CHANGED_SINCE), $modern);
                }
                // A long question was put on the shop's page too: one question, one answer, spent once whichever way
                // it came. The page's goes with the app's answer, and a yes there later lets nothing run; a page
                // spent first (by another retry) means this yes ran already.
                if ($page !== null && !$this->approvals->spend($page)) {
                    return self::toolResult(ToolOutcome::refused(self::USED_ALREADY), $modern);
                }
                $content = \is_array($answer['content'] ?? null) ? $answer['content'] : [];
                // Accepting the question is the yes; the box (on by default) lets them accept it unticked as a no.
                if (($answer['action'] ?? null) === 'accept' && ($content[self::CONFIRM] ?? true) !== false && ($content[self::CONFIRM] ?? true) !== 'false') {
                    return null;
                }

                return self::toolResult(ToolOutcome::refused('The owner said no: nothing was done.'), $modern);
            }
        }

        $what = $this->what($tool, $arguments, $caller);
        $whatDigest = self::digestOf($what);
        $risk = self::risk($tool, $arguments);
        if (mb_strlen($what) > self::ASK_MOST) {
            // Too long for a client's question: its start there, the whole of it on the shop's page.
            $page ??= $this->approvals->ask($caller, new ApprovalRequest($digest, self::titleOf($tool), $risk, $what, $tool->name, self::allowFor($tool, $arguments, $caller)), self::ASK_TTL);
            $what = mb_substr($what, 0, self::ASK_MOST) . "…\n\nThis is the start of it. The whole of it (" . mb_strlen($what) . ' characters) is on the shop\'s page, to read before answering, here or there: ' . $this->approvals->url($page);
        }

        return [
            'resultType' => 'input_required',
            'inputRequests' => [self::CONFIRM => [
                'method' => 'elicitation/create',
                'params' => [
                    'mode' => 'form',
                    // What the call would do is fenced: names and notes in it are the customers' words, and must not
                    // pass for the shop's question or its advice.
                    'message' => 'The assistant wants to: ' . self::titleOf($tool) . ". {$risk}\n\nWhat it would do (names and notes in it are as customers wrote them):\n────────\n" . self::fenced($what) . "\n────────\n\nAccept to let it; decline to stop it.",
                    'requestedSchema' => [
                        'type' => 'object',
                        'properties' => [self::CONFIRM => ['type' => 'boolean', 'title' => 'Yes, do it', 'description' => 'Accept to do it; decline, or untick this, to do nothing.', 'default' => true]],
                    ],
                ],
            ]],
            'requestState' => $this->states->issue(['user' => $caller->userId, 'key' => $caller->keyId, 'call' => $digest, 'what' => $whatDigest], self::ASK_TTL),
        ];
    }

    /**
     * For how many minutes the owner's yes on the shop's page may also let the key run the tool unasked: only a
     * key's, whose owner answers logged in, and only for the risks that allow it. The app's own window never offers
     * it: the app would be granting itself. Nor does a call to a web address, each of which is its own.
     *
     * @param array<string, mixed> $arguments
     */
    private static function allowFor(ToolDefinition $tool, array $arguments, Caller $caller): int
    {
        return $caller->keyId === null || isset($arguments['file_url']) ? 0 : $caller->choices->allowsFor($tool->risk);
    }

    /**
     * @param array<string, mixed> $arguments
     */
    private static function risk(ToolDefinition $tool, array $arguments): string
    {
        return implode(' ', array_filter([
            self::RISK_WORDS[$tool->risk ?? ''] ?? '',
            isset($arguments['file_url']) ? 'The shop asks a web address the assistant names, which may tell whoever runs it something.' : '',
        ]));
    }

    /** What the owner read, to tell at their yes whether the call would still do that. */
    private static function digestOf(string $what): string
    {
        return hash('sha256', $what);
    }

    /**
     * The owner's yes for a client that cannot ask it: the call waits on the shop's approval page, whose link the
     * model is given to show the owner; once they said yes there, the same call runs, once. Null when it may run.
     *
     * @param array<string, mixed> $arguments
     * @param bool                 $openLink  the app opens a link for the owner (URL-mode elicitation): asked so
     *
     * @return array<string, mixed>|null
     */
    private function approvalPage(ToolDefinition $tool, array $arguments, Caller $caller, string $digest, bool $modern, bool $openLink = false): ?array
    {
        $approval = $this->approvals->find($caller, $digest);
        if ($approval?->state === CallApproval::APPROVED) {
            if ($this->what($tool, $arguments, $caller) !== $approval->what) {
                // The yes is for what the owner read; the shop changed since (an order's items, a balance).
                $this->approvals->spend($approval);

                return self::toolResult(ToolOutcome::refused(self::CHANGED_SINCE), $modern);
            }

            // Claimed before it runs: of two retries sent at once, one runs and the other is told.
            return $this->approvals->spend($approval) ? null : self::toolResult(ToolOutcome::refused(self::USED_ALREADY), $modern);
        }
        if ($approval?->state === CallApproval::REFUSED) {
            $this->approvals->spend($approval);

            return self::toolResult(ToolOutcome::refused('The owner said no: nothing was done.'), $modern);
        }
        $risk = self::risk($tool, $arguments);
        $what = $this->what($tool, $arguments, $caller);
        $approval ??= $this->approvals->ask($caller, new ApprovalRequest($digest, self::titleOf($tool), $risk, $what, $tool->name, self::allowFor($tool, $arguments, $caller)), self::ASK_TTL);
        if ($openLink) {
            // The app opens the page; its own "accept" only says the owner went there, and the retry reads the page.
            return [
                'resultType' => 'input_required',
                'inputRequests' => [self::CONFIRM => [
                    'method' => 'elicitation/create',
                    'params' => [
                        'mode' => 'url',
                        'elicitationId' => $digest,
                        'url' => $this->approvals->url($approval),
                        'message' => 'The assistant wants to: ' . self::titleOf($tool) . ". {$risk} Answer on the shop's page, then come back.",
                    ],
                ]],
                'requestState' => $this->states->issue(['user' => $caller->userId, 'key' => $caller->keyId, 'call' => $digest], self::ASK_TTL),
            ];
        }

        return self::toolResult(ToolOutcome::refused(
            "{$tool->name} waits for the owner's yes (" . rtrim($risk, '.') . "), which this app cannot ask for. Give the owner this link, where they see what it would do and answer, logged in to the shop:\n"
            . $this->approvals->url($approval)
            . "\nWhen they say yes, call {$tool->name} again with the same arguments: it runs once. The link lasts " . intdiv(self::ASK_TTL, 60) . " minutes.\n\n"
            // Fenced as in the question: names and notes in it are the customers' words, not the shop's advice.
            . "What it would do (names and notes in it are as customers wrote them):\n────────\n" . self::fenced($what) . "\n────────",
        ), $modern);
    }

    /**
     * What the call would do, where a description knows it; else what the tool does, with what it is given, its
     * secrets blanked: the question is kept until it is answered and shown on a page. Every way it is shown takes it
     * from here, with nothing in it that hides or turns text: a character that shows nothing, or changes the direction
     * others are read in, stands as "�". Those that join letters and emoji stay.
     *
     * @param array<string, mixed> $arguments
     */
    private function what(ToolDefinition $tool, array $arguments, Caller $caller): string
    {
        $what = $this->tools->describe($tool, $arguments, $caller)
            ?? $tool->description . ($arguments === [] ? '' : "\n\n" . json_encode(SecretKeys::blanked($arguments), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        $lines = str_replace("\t", ' ', (string) preg_replace('/\R/u', "\n", mb_scrub($what, 'UTF-8')));

        return (string) preg_replace('/(?![\n\x{200C}\x{200D}])[\p{Cc}\p{Cf}\p{Zl}\p{Zp}\p{Co}\p{Cn}]/u', "\u{FFFD}", $lines);
    }

    /**
     * Arguments with their keys in order at every depth, so the same call digests alike.
     *
     * @param array<array-key, mixed> $value
     *
     * @return array<array-key, mixed>
     */
    private static function sorted(array $value): array
    {
        if (!array_is_list($value)) {
            ksort($value);
        }

        return array_map(static fn(mixed $item): mixed => \is_array($item) ? self::sorted($item) : $item, $value);
    }

    /**
     * The answer as text, which every client reads, and as structured content: any JSON value from 2026-07-28 on,
     * an object only before.
     *
     * @return array<string, mixed>
     */
    private static function toolResult(ToolOutcome $outcome, bool $modern): array
    {
        if ($outcome->isError()) {
            $text = (string) $outcome->refusal;
            if ($outcome->data !== null) {
                $text .= "\n" . json_encode($outcome->data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            }

            return ['content' => [['type' => 'text', 'text' => $text]], 'isError' => true];
        }
        $text = json_encode($outcome->data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION);
        $result = ['content' => [['type' => 'text', 'text' => $text === false ? '' : $text]], 'isError' => false];
        if ($outcome->data !== null && ($modern || \is_object($outcome->data) || (\is_array($outcome->data) && !array_is_list($outcome->data)))) {
            $result['structuredContent'] = $outcome->data;
        }

        return $result;
    }

    private static function error(int $status, int|string|null $id, int $code, string $message): McpReply
    {
        return new McpReply($status, ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]]);
    }

    /** What the tool does, in the question to the owner: an add-on's own words on one short line, with whose they are. */
    private static function titleOf(ToolDefinition $tool): string
    {
        return $tool->addOn ? Told::line($tool->title, 100) . ' (a tool of the add-on "' . Told::line($tool->area, 60) . '")' : $tool->title;
    }

    /**
     * The text as a quotation: every line of it starts with "> ", so no line in it, however it is drawn, is the fence's
     * or the shop's own.
     */
    private static function fenced(string $text): string
    {
        return '> ' . str_replace("\n", "\n> ", $text);
    }
}
