<?php

declare(strict_types=1);

namespace OrillaCart\Extension\Assistant;

/** An AssistantTool that says in words what a call would do, for the owner who is asked to say yes to it. Since version 42. */
interface DescribesCalls
{
    /**
     * A sentence in plain text: "Cancels Ada's appointment on Monday at 10:00." Null when there is nothing to add to
     * the arguments, which the owner is shown anyway. It changes nothing.
     *
     * @param array<string, mixed> $arguments as the model sent them
     */
    public function describe(array $arguments): ?string;
}
