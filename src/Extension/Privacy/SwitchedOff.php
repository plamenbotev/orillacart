<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Privacy;

/**
 * Thrown by HoldsPersonalData when a part of the add-on that keeps something of people is switched off, and so cannot
 * give it out or forget it: nothing is erased, and whoever asked is told what to switch on. Since version 54.
 */
final class SwitchedOff extends \RuntimeException
{
    /** @param string $name what the owner knows the part by */
    public function __construct(public readonly string $name)
    {
        parent::__construct(\sprintf('"%s" is switched off.', $name));
    }
}
