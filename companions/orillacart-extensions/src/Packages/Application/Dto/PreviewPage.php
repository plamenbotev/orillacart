<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

/** A preview with the document its sandboxed frame is given, for the owner's Preview. */
final readonly class PreviewPage
{
    public function __construct(public string $document, public PreviewView $view) {}
}
