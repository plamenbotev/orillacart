<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application;

use OrillaCartExtensions\Scripting\Domain\BudgetExceeded;

/**
 * One rendering of a template (Views): whose it is, and what it may take. In a run each node is a step of the run
 * and what it prints is held to the room the run has left; outside one, to limits of its own.
 *
 * @internal of Views
 */
final class ViewRender
{
    private int $steps = 0;
    private int $bytes = 0;

    public function __construct(public readonly string $extension, private readonly ?Context $c, private readonly int $mostSteps, private readonly int $mostBytes) {}

    public function step(): void
    {
        if ($this->c !== null) {
            $this->c->step();

            return;
        }
        if (++$this->steps > $this->mostSteps) {
            throw new BudgetExceeded(\sprintf('The template took more than %d steps', $this->mostSteps));
        }
    }

    public function prints(int $bytes): void
    {
        $this->bytes += $bytes;
        if ($this->c !== null) {
            $this->c->makes($this->bytes);

            return;
        }
        if ($this->bytes > $this->mostBytes) {
            throw new BudgetExceeded(\sprintf('The template made more than %d bytes', $this->mostBytes));
        }
    }
}
