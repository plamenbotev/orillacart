<?php

declare(strict_types=1);

namespace OrillaCartExtensions\Scripting\Application\Nodes;

use OrillaCartExtensions\Scripting\Application\Cell;
use OrillaCartExtensions\Scripting\Application\Context;
use OrillaCartExtensions\Scripting\Application\Frame;

/**
 * A function of the program: its label and line for the stack, its parameters and their defaults, the variables it
 * declares, its statements. Each call is a frame of its own, with the cells it shares when it was made as a value.
 */
final readonly class Body
{
    /** How many arguments it takes at least: up to its last parameter without a default. */
    public int $least;
    /** How many it takes at most. */
    public int $most;

    /**
     * @param list<array{0: string, 1: bool, 2: string|int|float|bool|null}> $params each name, whether it has a default, and the default
     * @param list<string>                                                 $locals
     * @param list<Statement>                                              $statements
     */
    public function __construct(private string $label, private int $line, private array $params, private array $locals, private array $statements)
    {
        $least = 0;
        foreach ($params as $index => [, $hasDefault]) {
            if (!$hasDefault) {
                $least = $index + 1;
            }
        }
        $this->least = $least;
        $this->most = \count($params);
    }

    /**
     * @param list<mixed>         $args
     * @param array<string, Cell> $shared
     */
    public function call(Context $c, array $args, array $shared): mixed
    {
        $c->step();
        $c->enter($this->label, $this->line);
        try {
            $f = new Frame($shared);
            foreach ($this->params as $index => [$name, , $default]) {
                $f->cells[$name] = new Cell(\array_key_exists($index, $args) ? $args[$index] : $default);
            }
            foreach ($this->locals as $name) {
                $f->cells[$name] = new Cell();
            }
            foreach ($this->statements as $statement) {
                if ($statement->run($c, $f) === Statement::RETURN) {
                    return $f->returned;
                }
            }

            return $c->result(null);
        } finally {
            $c->leave();
        }
    }
}
