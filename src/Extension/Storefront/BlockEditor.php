<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Storefront;

/**
 * A site block's own editing screen (API 28): the document of a sandboxed frame in the block's sidebar. Its script
 * runs in a worker the frame's own script starts (design 83), reads and sets the block's settings through
 * orillacart.block, and may call the routes of the scripted extension it names (`/addons/x/<extension>/…`; '' for none).
 */
final readonly class BlockEditor
{
    public function __construct(
        public string $document,
        public string $extension = '',
        /** The extension's name, which the editor puts before the screen's notices (API 33); '' for the extension's id. */
        public string $name = '',
    ) {}
}
