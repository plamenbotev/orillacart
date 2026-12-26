<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Privacy;

/**
 * Thrown by a holder when a part of the add-on did not forget the person: whoever asked is told which. Since version 55.
 */
final class NotErased extends \RuntimeException
{
    /** @param string $name what the owner knows the part by; never who the person is */
    public function __construct(public readonly string $name)
    {
        parent::__construct(\sprintf('"%s" did not erase what it keeps of the person.', $name));
    }
}
