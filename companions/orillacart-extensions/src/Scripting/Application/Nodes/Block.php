<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Cell;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

/**
 * The statements of a block (a branch, a loop's body, a try or its catch). Each time it runs its variables are new
 * cells, which parts them from any function an earlier pass made, so a function made in one pass of a loop keeps
 * that pass's values.
 */
final readonly class Block
{
    /**
     * @param list<string>    $fresh      the variables it declares
     * @param list<Statement> $statements
     */
    public function __construct(private array $fresh, private array $statements) {}

    public function run(Context $c, Frame $f): int
    {
        foreach ($this->fresh as $fresh) {
            $f->cells[$fresh] = new Cell();
        }

        return $this->statements($c, $f);
    }

    /**
     * A pass of a loop, or a catch: its own variables set after the block's are made new.
     *
     * @param ?string $key the loop's key variable, when it names one
     */
    public function pass(Context $c, Frame $f, ?string $key, mixed $k, string $name, mixed $value): int
    {
        foreach ($this->fresh as $fresh) {
            $f->cells[$fresh] = new Cell();
        }
        if ($key !== null) {
            $f->cells[$key]->v = $k;
        }
        $f->cells[$name]->v = $value;

        return $this->statements($c, $f);
    }

    private function statements(Context $c, Frame $f): int
    {
        foreach ($this->statements as $statement) {
            $done = $statement->run($c, $f);
            if ($done !== Statement::NEXT) {
                return $done;
            }
        }

        return Statement::NEXT;
    }
}
