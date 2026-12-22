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

    /** @return list<string> what it takes, by name and in order; without a last one that takes the rest */
    public function parameters(): array
    {
        return array_values(array_map(static fn(\ReflectionParameter $taken): string => $taken->getName(), array_filter($this->method->getParameters(), static fn(\ReflectionParameter $taken): bool => !$taken->isVariadic())));
    }

    /** Another method of the class that the shop may call with one argument; null when it has none of that name. */
    public function sibling(string $name): ?self
    {
        if (!method_exists($this->added->class, $name)) {
            return null;
        }
        $method = new \ReflectionMethod($this->added->class, $name);

        return $method->isPublic() && !$method->isStatic() && $method->getNumberOfRequiredParameters() <= 1 ? new self($this->added, $method) : null;
    }

    /** Where it is, for the log and the jobs screen. */
    public function name(): string
    {
        return $this->added->class . '::' . $this->method->getName();
    }
}
