<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Packages\Application;

/** What the enabled extensions print in the storefront's slots. */
interface ShownSlots
{
    /**
     * @param string      $slot      one of ScriptReference::SLOTS
     * @param list<mixed> $arguments what the template gave the slot
     *
     * @return string HTML to print in the slot, '' for nothing
     */
    public function render(string $slot, array $arguments): string;
}
