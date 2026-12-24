<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCart\Extension\Markup\Markup;
use OrillaCart\Extension\Registry;

/**
 * The shop's cleaning of HTML and SVG for each extension (Registry::markup()), which leads to and loads from the shop's own
 * site and those a manager agreed to for it, and no other: a picture of another site tells it who looks, and its address
 * can carry what the extension knows of them.
 */
final readonly class ExtensionMarkup
{
    /**
     * @param \Closure(): Registry    $registry a closure: the registry asks the extensions what they register
     * @param \Closure(): AgreedSites $sites    a closure: who knows them needs this
     */
    public function __construct(private \Closure $registry, private \Closure $sites) {}

    public function of(string $extension): Markup
    {
        return $this->with($extension, fn(): array => ($this->sites)()->embeds($extension));
    }

    /**
     * For an extension being written, which no manager was asked about yet.
     *
     * @param list<string> $sites those its files name
     */
    public function written(string $extension, array $sites): Markup
    {
        return $this->with($extension, static fn(): array => $sites);
    }

    /** @param \Closure(): list<string> $sites */
    private function with(string $extension, \Closure $sites): Markup
    {
        return ($this->registry)()->markup($extension)->within($sites);
    }
}
