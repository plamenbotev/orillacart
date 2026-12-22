<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

/**
 * Where a statement stands: its line, and in the debug build its variables, told to the context before it runs.
 */
final readonly class At
{
    /** @param list<string>|null $vars the variables the debug build gives; null in the normal build */
    public function __construct(public int $line, private ?array $vars) {}

    public function tell(Context $c, Frame $f): void
    {
        if ($this->vars === null) {
            $c->at($this->line);

            return;
        }
        $values = [];
        foreach ($this->vars as $name) {
            $values[$name] = isset($f->cells[$name]) ? $f->cells[$name]->v : null;
        }
        $c->at($this->line, $values);
    }
}
