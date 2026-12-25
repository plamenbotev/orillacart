<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

/** Command: one of the extension's views drawn on made-up data, in the situation of one of its examples or in none. */
final readonly class PreviewExtension
{
    /**
     * @param string                       $kind    one of Example::VIEWS
     * @param string                       $name    as the script declares it; a route is a GET route, "/path" or "GET /path"
     * @param array<array-key, mixed>|null $given   the settings, query or arguments, by the kind; null for what the example gives
     * @param string|null                  $example one of the extension's examples, by name
     * @param int|null                     $product the product mockup a product block shows, by its id; null for the first
     */
    public function __construct(
        public string $kind,
        public string $name,
        public ?array $given = null,
        public ?string $example = null,
        public ?int $product = null,
    ) {}
}
