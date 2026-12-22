<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Application;

/**
 * A resource the shop's MCP server lists and serves besides its own, such as the extensions companion's guide and
 * reference to the script language (design 81). Tagged by its interface (Kernel).
 */
interface McpResource
{
    public const string TAG = 'orillacart.mcp_resource';

    /**
     * How resources/list names it.
     *
     * @return array{uri: string, name: string, title: string, description: string, mimeType: string}
     */
    public function describe(): array;

    /** Its text, as resources/read serves it. */
    public function text(): string;
}
