<?php

declare(strict_types=1);

namespace OrillaCart\Assistant\Infrastructure\WordPress;

use OrillaCart\Exchange\Application\WrittenTexts;
use OrillaCart\Storefront\Infrastructure\WordPress\WrittenBlocks;

/**
 * The texts of a file of products the assistant sent, held to the blocks its own tools may write (design 85).
 */
final readonly class ImportedTexts implements WrittenTexts
{
    public function __construct(private WrittenBlocks $blocks) {}

    public function written(string $text): string
    {
        return trim($text) === '' ? $text : $this->blocks->page($text, '');
    }
}
