<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress\Extensions;

/** A method of an add-on's class that the shop calls (AddedClass). */
final readonly class AddedMethod
{
    public function __construct(
        private AddedClass $added,
        private \ReflectionMethod $method,
    ) {}

    /** @param list<mixed> $arguments in order; those the method has no place for are left out */
    public function call(array $arguments): mixed
    {
        return $this->method->invoke($this->added->object(), ...($this->method->isVariadic() ? $arguments : \array_slice($arguments, 0, $this->method->getNumberOfParameters())));
    }

    /** Where it is, for the log and the jobs screen. */
    public function name(): string
    {
        return $this->added->class . '::' . $this->method->getName();
    }
}
