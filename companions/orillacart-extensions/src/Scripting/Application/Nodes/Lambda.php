<?php

declare(strict_types=1);

namespace OrillaCart\Scripting\Application\Nodes;

use OrillaCart\Scripting\Application\Cell;
use OrillaCart\Scripting\Application\Context;
use OrillaCart\Scripting\Application\Frame;
use OrillaCart\Scripting\Domain\Ops;
use OrillaCart\Scripting\Domain\ScriptError;

/**
 * `fn(params) { … }` as a value: a PHP closure that shares the cells of the variables it sees with the function that
 * made it, known to Ops by how many arguments it takes.
 */
final readonly class Lambda implements Expression
{
    /** @param list<string> $captured */
    public function __construct(private Body $body, private array $captured) {}

    public function value(Context $c, Frame $f): \Closure
    {
        $shared = [];
        foreach ($this->captured as $name) {
            $shared[$name] = $f->cells[$name] ??= new Cell();
        }
        $body = $this->body;

        return Ops::made(static function (mixed ...$args) use ($body, $c, $shared): mixed {
            if (\count($args) < $body->least) {
                throw new ScriptError(\sprintf('The function takes at least %d argument%s, not %d', $body->least, $body->least === 1 ? '' : 's', \count($args)));
            }

            return $body->call($c, array_values($args), $shared);
        }, $body->least, $body->most);
    }
}
