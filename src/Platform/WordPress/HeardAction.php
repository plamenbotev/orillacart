<?php

declare(strict_types=1);

namespace OrillaCart\Platform\WordPress;

/** A callback HookRegistrar::hear() put on an action, known by its name so that it is there once. */
final readonly class HeardAction
{
    /** @param \Closure(list<mixed>): mixed $call */
    public function __construct(public string $name, private \Closure $call) {}

    public function __invoke(mixed ...$values): void
    {
        ($this->call)(array_values($values));
    }
}
