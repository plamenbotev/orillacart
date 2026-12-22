<?php

declare(strict_types=1);

namespace OrillaCart\Packages\Application;

use OrillaCart\Assistant\Application\McpResource;
use OrillaCart\Scripting\Application\ScriptReference;

/** The extension script language, for an agent writing an extension: a resource of the shop's MCP server. */
final readonly class ExtensionsReferenceResource implements McpResource
{
    public function __construct(private ScriptReference $reference) {}

    public function describe(): array
    {
        return [
            'uri' => 'orillacart://extensions/reference',
            'name' => 'extensions_reference',
            'title' => 'How to write an extension',
            'description' => 'The script language extensions are written in, the declarations the shop takes, every host function with what it takes and needs, what each event hands its handler and what each template slot passes. The guide (extensions_guide) explains them.',
            'mimeType' => 'application/json',
        ];
    }

    public function text(): string
    {
        $text = json_encode($this->reference->reference(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        return $text === false ? '{}' : $text;
    }
}
