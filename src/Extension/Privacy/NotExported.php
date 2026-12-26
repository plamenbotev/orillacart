<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Privacy;

/**
 * Thrown by a holder when a part of the add-on could not say what it keeps of the person: no export is made, and whoever
 * asked is told which part it was. Since version 56.
 */
final class NotExported extends \RuntimeException
{
    /** @param string $name what the owner knows the part by; never who the person is */
    public function __construct(public readonly string $name)
    {
        parent::__construct(\sprintf('"%s" did not say what it keeps of the person.', $name));
    }
}
