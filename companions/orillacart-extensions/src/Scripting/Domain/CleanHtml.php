<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Domain;

/**
 * HTML a host function cleaned (`html.clean()`) or a template made (`view()`): the one value a template prints as
 * it stands (design 83). A script holds and passes it on but cannot make one: only the host does, after cleaning.
 */
final readonly class CleanHtml
{
    private function __construct(public string $html) {}

    /** HTML that went through the shop's cleaning (HtmlCleaner) or a template's escaping: never a script's text. */
    public static function cleaned(string $html): self
    {
        return new self($html);
    }
}
