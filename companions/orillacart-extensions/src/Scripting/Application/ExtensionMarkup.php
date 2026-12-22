<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application;

use OrillaCart\Extension\Markup\Markup;
use OrillaCart\Extension\Registry;
use OrillaCart\Scripting\Domain\ScriptError;

/** The shop's cleaning of HTML and SVG for each extension (Registry::markup()): the shop gives each id to one owner, once. */
final class ExtensionMarkup
{
    /** @var array<string, Markup> */
    private array $given = [];

    /** @param \Closure(): Registry $registry a closure: the registry asks the extensions what they register */
    public function __construct(private readonly \Closure $registry) {}

    /** @throws ScriptError when a plugin has the extension's id */
    public function of(string $extension): Markup
    {
        try {
            return $this->given[$extension] ??= ($this->registry)()->markup($extension);
        } catch (\LogicException $e) {
            throw new ScriptError(\sprintf('A plugin of this shop uses the id "%s" already: give the extension another.', $extension), 0, $e);
        }
    }
}
