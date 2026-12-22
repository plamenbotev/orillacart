<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCart\Extension\Markup\Markup;
use OrillaCart\Extension\Registry;

/** The shop's cleaning of HTML and SVG for each extension (Registry::markup()). */
final readonly class ExtensionMarkup
{
    /** @param \Closure(): Registry $registry a closure: the registry asks the extensions what they register */
    public function __construct(private \Closure $registry) {}

    public function of(string $extension): Markup
    {
        return ($this->registry)()->markup($extension);
    }
}
