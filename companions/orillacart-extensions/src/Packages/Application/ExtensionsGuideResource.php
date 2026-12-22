<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Assistant\Application\McpResource;
use OrillaCart\Scripting\Application\ScriptGuide;

/** The written guide to extension scripts, with examples: a resource of the shop's MCP server. */
final readonly class ExtensionsGuideResource implements McpResource
{
    public function __construct(private ScriptGuide $guide) {}

    public function describe(): array
    {
        return [
            'uri' => 'orillacart://extensions/guide',
            'name' => 'extensions_guide',
            'title' => 'The guide to writing an extension',
            'description' => 'The written guide: what an extension is, each declaration with examples, what the handlers receive (events, slots, providers), objects and fields, routes and templates, tests. Read it with the reference.',
            'mimeType' => 'text/markdown',
        ];
    }

    public function text(): string
    {
        return $this->guide->markdown();
    }
}
