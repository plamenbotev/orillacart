<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application\Dto;

/** What of an extension can be looked at before it is enabled: its views, and the situations it brings. */
final readonly class PreviewableViews
{
    /**
     * @param list<array{kind: string, name: string, title: string}>                                                 $views
     * @param list<array{name: string, title: string, shows: list<array{kind: string, name: string, given: mixed}>}> $examples
     * @param string                                                                                                 $version of the saved files, which are drawn
     * @param bool                                                                                                   $live    whether customers have these files now
     */
    public function __construct(public array $views, public array $examples, public string $version, public bool $live) {}
}
