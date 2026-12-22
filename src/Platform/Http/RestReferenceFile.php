<?php

declare(strict_types=1);

namespace OrillaCart\Platform\Http;

use OrillaCart\Assistant\Application\RestReference;
use OrillaCart\Platform\PluginContext;

/** The REST API's reference as the plugin ships it, written by bin/rest-docs. */
final readonly class RestReferenceFile implements RestReference
{
    public const string FILE = 'docs/rest-api.md';

    public function __construct(private PluginContext $context) {}

    public function markdown(): string
    {
        $path = $this->context->path(self::FILE);
        $text = is_readable($path) ? file_get_contents($path) : false;

        return $text === false ? '' : $text;
    }
}
